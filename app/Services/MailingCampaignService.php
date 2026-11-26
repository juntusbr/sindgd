<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Repositories\MailingEmailTemplateRepository;
use App\Repositories\MailingRecipientRepository;
use App\Security\DataMasker;
use PDO;
use Throwable;

final class MailingCampaignService
{
    private const LIMIT_EXPORT = 10000;

    /**
     * @param array<string, mixed> $filters
     * @return array{
     *     rows: array<int, array<string, mixed>>,
     *     will_send: int,
     *     recipient_count: int,
     *     ignored_count: int,
     *     sendable_preview: array<int, array<string, mixed>>,
     *     ignored_preview: array<int, array<string, mixed>>
     * }
     */
    public function preview(int $tenantId, array $filters, ?array $settings = null): array
    {
        $settings ??= $this->mailingSettings($tenantId);
        $destination = in_array($filters['destination'] ?? '', ['contribuinte', 'escritorio'], true)
            ? (string) $filters['destination'] : 'contribuinte';
        $emailOnlyEscritorio = $destination === 'escritorio' && (int) ($filters['email_only'] ?? 0) === 1;
        $dbFilters = $emailOnlyEscritorio ? array_merge($filters, ['email_only' => 0]) : $filters;
        $rawRows = (new MailingRecipientRepository())->recipientRows($tenantId, $dbFilters, self::LIMIT_EXPORT);
        if ($emailOnlyEscritorio) {
            $rawRows = array_values(array_filter(
                $rawRows,
                static fn (array $r): bool => trim((string) ($r['accountant_email'] ?? '')) !== ''
            ));
        }
        $rows = [];
        $sendable = [];
        $ignored = [];
        $recipientCount = 0;

        foreach ($rawRows as $row) {
            $eligibleRecipients = [];
            $targets = $this->resolveMailingEmailTargets($row, $settings);
            $emails = array_map(static fn (array $target): string => (string) $target['email'], $targets);

            foreach ($targets as $target) {
                $email = (string) $target['email'];
                $candidate = $row;
                $candidate['resolved_email'] = $email;
                $candidate['resolved_source_group'] = (string) $target['source_group'];

                if (!$this->isEmailEligible($tenantId, $candidate)) {
                    continue;
                }

                $rows[] = $candidate;
                $eligibleRecipients[] = [
                    'email' => DataMasker::maskEmail($email),
                    'source_group' => (string) $target['source_group'],
                ];
                $recipientCount++;
            }

            if ($eligibleRecipients !== []) {
                $sendable[] = [
                    'company_id' => (int) $row['id'],
                    'accountant_id' => (int) ($row['accountant_id'] ?? 0),
                    'accountant' => (string) ($row['accountant_name'] ?? ''),
                    'contribuinte' => (string) ($row['razao_social'] ?? ''),
                    'cnpj' => DataMasker::maskDocument((string) ($row['cnpj'] ?? '')),
                    'cidade' => trim((string) ($row['city_name'] ?? '') . '/' . (string) ($row['city_uf'] ?? ''), '/'),
                    'recipients' => $eligibleRecipients,
                ];
                continue;
            }

            $ignored[] = [
                'company_id' => (int) $row['id'],
                'accountant_id' => (int) ($row['accountant_id'] ?? 0),
                'contribuinte' => (string) ($row['razao_social'] ?? ''),
                'cnpj' => DataMasker::maskDocument((string) ($row['cnpj'] ?? '')),
                'cidade' => trim((string) ($row['city_name'] ?? '') . '/' . (string) ($row['city_uf'] ?? ''), '/'),
                'reason' => $emails === []
                    ? $this->missingEmailReason($row, $settings)
                    : 'E-mail disponível está em opt-out ou sem consentimento válido.',
            ];
        }

        if (($settings['email_recipient'] ?? 'company') === 'accountant') {
            $rows = $this->groupCampaignRowsByRecipient($rows);
            $sendable = $this->groupCampaignPreviewByRecipient($sendable);
            $recipientCount = count($rows);
        }

        return [
            'rows' => $rows,
            'will_send' => count($sendable),
            'recipient_count' => $recipientCount,
            'ignored_count' => count($ignored),
            'sendable_preview' => $sendable,
            'ignored_preview' => $ignored,
        ];
    }

    /**
     * @param array<string, mixed> $filters
     * @return array<string, mixed>
     */
    public function create(int $tenantId, int $userId, int $templateId, string $campaignName, string $campaignMessage, array $filters): array
    {
        $templates = new MailingEmailTemplateRepository();
        $template = $templates->fetch($tenantId, $templateId > 0 ? $templateId : $templates->defaultId($tenantId, $userId));
        if ($template === null || (int) ($template['status'] ?? 0) !== 1) {
            return ['status' => 'invalid_template'];
        }

        $preview = $this->preview($tenantId, $filters, $this->mailingSettings($tenantId));
        $rows = $preview['rows'];
        if ($rows === []) {
            return ['status' => 'no_recipients'];
        }

        $storedFilters = $this->campaignStoredFilters($filters, $campaignMessage);
        $duplicateCampaign = $this->pendingDuplicateCampaign($tenantId, (int) $template['id'], $storedFilters);
        if ($duplicateCampaign !== null) {
            return [
                'status' => 'duplicate',
                'campaign_id' => (int) $duplicateCampaign['id'],
                'campaign_status' => (string) $duplicateCampaign['status'],
            ];
        }

        $bodyHtmlTemplate = $this->campaignBodyTemplate((string) $template['body_html'], $campaignMessage);
        $bodyTextTemplate = $template['body_text'] !== null
            ? $this->campaignBodyTemplate((string) $template['body_text'], $campaignMessage)
            : null;

        $pdo = Database::getInstance()->getConnection();
        $startedTransaction = $this->beginTransaction($pdo);

        try {
            $pdo->prepare(
                'INSERT INTO mailing_email_campaigns
                    (tenant_id, template_id, name, subject, filters_json, status, queued_count, created_by)
                 VALUES
                    (:tenant_id, :template_id, :name, :subject, :filters_json, "queued", :queued_count, :created_by)'
            )->execute([
                'tenant_id' => $tenantId,
                'template_id' => (int) $template['id'],
                'name' => $campaignName,
                'subject' => (string) $template['subject'],
                'filters_json' => json_encode($storedFilters, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'queued_count' => count($rows),
                'created_by' => $userId > 0 ? $userId : null,
            ]);
            $campaignId = (int) $pdo->lastInsertId();
            $insert = $pdo->prepare(
                'INSERT IGNORE INTO mailing_email_queue
                    (tenant_id, campaign_id, company_id, recipient_email, recipient_name, subject,
                     body_html, body_text, opt_out_token, status)
                 VALUES
                    (:tenant_id, :campaign_id, :company_id, :recipient_email, :recipient_name, :subject,
                     :body_html, :body_text, :opt_out_token, "queued")'
            );

            foreach ($rows as $row) {
                $recipientEmail = strtolower(trim((string) ($row['resolved_email'] ?? $row['email_1'] ?? '')));
                $companyId = array_key_exists('campaign_company_id', $row)
                    ? ($row['campaign_company_id'] !== null ? (int) $row['campaign_company_id'] : null)
                    : (int) $row['id'];
                $recipientName = (string) ($row['campaign_recipient_name'] ?? $row['razao_social']);
                $token = hash('sha256', $tenantId . '|' . (int) ($companyId ?? 0) . '|' . $recipientEmail . '|' . random_bytes(16));
                $htmlContext = $this->mailContext($row, $tenantId, $token, $campaignMessage, true);
                $textContext = $this->mailContext($row, $tenantId, $token, $campaignMessage, false);

                $insert->execute([
                    'tenant_id' => $tenantId,
                    'campaign_id' => $campaignId,
                    'company_id' => $companyId,
                    'recipient_email' => $recipientEmail,
                    'recipient_name' => $recipientName,
                    'subject' => $this->renderMailTemplate((string) $template['subject'], $textContext),
                    'body_html' => $this->wrapEmailHtml($this->renderMailTemplate($bodyHtmlTemplate, $htmlContext)),
                    'body_text' => $bodyTextTemplate !== null ? $this->renderMailTemplate($bodyTextTemplate, $textContext) : null,
                    'opt_out_token' => $token,
                ]);
                $queueId = (int) $pdo->lastInsertId();
                $this->emailLog($pdo, $tenantId, $campaignId, $queueId > 0 ? $queueId : null, $companyId, 'queued', 'queued', $recipientEmail, 'Destinatário enfileirado.');
            }

            $this->commit($pdo, $startedTransaction);

            return [
                'status' => 'created',
                'campaign_id' => $campaignId,
                'queued_count' => count($rows),
                'template_id' => (int) $template['id'],
                'filters' => $filters,
            ];
        } catch (Throwable $exception) {
            $this->rollBack($pdo, $startedTransaction);
            throw $exception;
        }
    }

    /** @return array<string, mixed> */
    public function mailingSettings(int $tenantId): array
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT email_recipient, company_email_policy, accountant_email_policy, include_company_copy
             FROM tenant_mailing_settings
             WHERE tenant_id = :tenant_id
             LIMIT 1'
        );
        $statement->execute(['tenant_id' => $tenantId]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);

        return $row !== false ? $row : [
            'email_recipient' => 'company',
            'company_email_policy' => 'email_1',
            'accountant_email_policy' => 'primary',
            'include_company_copy' => 0,
        ];
    }

    private function isEmailEligible(int $tenantId, array $row): bool
    {
        $email = strtolower(trim((string) ($row['resolved_email'] ?? $row['email_1'] ?? '')));
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return false;
        }

        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT 1 FROM mailing_opt_outs WHERE tenant_id = :tenant_id AND email_hash = :hash LIMIT 1'
        );
        $statement->execute(['tenant_id' => $tenantId, 'hash' => hash('sha256', $email)]);

        return !$statement->fetchColumn();
    }

    private function resolveMailingEmailTargets(array $row, array $settings): array
    {
        $targets = [];
        if (($settings['email_recipient'] ?? 'company') === 'accountant') {
            foreach ($this->accountantEmails($row, (string) ($settings['accountant_email_policy'] ?? 'primary')) as $email) {
                $targets[] = ['email' => $email, 'source_group' => 'accountant'];
            }
            if (!empty($settings['include_company_copy'])) {
                foreach ($this->companyEmails($row, (string) ($settings['company_email_policy'] ?? 'email_1')) as $email) {
                    $targets[] = ['email' => $email, 'source_group' => 'company_copy'];
                }
            }
            if ($this->uniqueValidEmailTargets($targets) === []) {
                foreach ($this->companyEmails($row, (string) ($settings['company_email_policy'] ?? 'email_1')) as $email) {
                    $targets[] = ['email' => $email, 'source_group' => 'company'];
                }
            }

            return $this->uniqueValidEmailTargets($targets);
        }

        foreach ($this->companyEmails($row, (string) ($settings['company_email_policy'] ?? 'email_1')) as $email) {
            $targets[] = ['email' => $email, 'source_group' => 'company'];
        }

        return $this->uniqueValidEmailTargets($targets);
    }

    private function uniqueValidEmailTargets(array $targets): array
    {
        $result = [];
        foreach ($targets as $target) {
            $email = trim((string) ($target['email'] ?? ''));
            $key = mb_strtolower($email);
            if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) && !isset($result[$key])) {
                $result[$key] = [
                    'email' => $email,
                    'source_group' => (string) ($target['source_group'] ?? 'company'),
                ];
            }
        }

        return array_values($result);
    }

    /** @param array<int, array<string, mixed>> $rows */
    private function groupCampaignRowsByRecipient(array $rows): array
    {
        $groups = [];
        foreach ($rows as $row) {
            $email = strtolower(trim((string) ($row['resolved_email'] ?? '')));
            if ($email === '') {
                continue;
            }

            $source = (string) ($row['resolved_source_group'] ?? 'company');
            $key = $source . '|' . $email;
            if (!isset($groups[$key])) {
                $recipientIsAccountant = $source === 'accountant';
                $base = $row;
                $base['campaign_company_id'] = $recipientIsAccountant ? null : (int) $row['id'];
                $base['campaign_recipient_name'] = $recipientIsAccountant
                    ? (string) (($row['accountant_name'] ?? '') ?: 'Escritório')
                    : (string) ($row['razao_social'] ?? '');
                if ($recipientIsAccountant) {
                    $base['razao_social'] = (string) $base['campaign_recipient_name'];
                    $base['nome_fantasia'] = '';
                    $base['cnpj'] = '';
                    $base['city_name'] = '';
                    $base['city_uf'] = '';
                }
                $base['campaign_company_count'] = 0;
                $base['campaign_companies'] = [];
                $base['campaign_recipient_source'] = $source;
                $groups[$key] = $base;
            }

            $companyId = (int) ($row['id'] ?? 0);
            if ($companyId > 0) {
                $groups[$key]['campaign_companies'][$companyId] = [
                    'id' => $companyId,
                    'name' => (string) ($row['razao_social'] ?? ''),
                    'document' => (string) ($row['cnpj'] ?? ''),
                    'city' => trim((string) ($row['city_name'] ?? '') . '/' . (string) ($row['city_uf'] ?? ''), '/'),
                ];
                $groups[$key]['campaign_company_count'] = count($groups[$key]['campaign_companies']);
            }
        }

        return array_values(array_map(static function (array $row): array {
            $row['campaign_companies'] = array_values($row['campaign_companies'] ?? []);
            return $row;
        }, $groups));
    }

    /** @param array<int, array<string, mixed>> $rows */
    private function groupCampaignPreviewByRecipient(array $rows): array
    {
        $groups = [];
        $individual = [];
        foreach ($rows as $row) {
            foreach ($row['recipients'] ?? [] as $recipient) {
                $email = (string) ($recipient['email'] ?? '');
                if ($email === '') {
                    continue;
                }

                if (($recipient['source_group'] ?? '') !== 'accountant') {
                    $copy = $row;
                    $copy['recipients'] = [['email' => $email]];
                    unset($copy['accountant']);
                    $individual[] = $copy;
                    continue;
                }

                $key = mb_strtolower($email);
                if (!isset($groups[$key])) {
                    $groups[$key] = [
                        'company_id' => 0,
                        'accountant_id' => (int) ($row['accountant_id'] ?? 0),
                        'contribuinte' => (string) (($row['accountant'] ?? '') ?: 'Escritório'),
                        'cnpj' => '',
                        'cidade' => 'Carteira consolidada',
                        'recipients' => [['email' => $email]],
                        'company_count' => 0,
                        'companies' => [],
                    ];
                }

                $companyId = (int) ($row['company_id'] ?? 0);
                if ($companyId > 0 && !isset($groups[$key]['companies'][$companyId])) {
                    $groups[$key]['companies'][$companyId] = (string) ($row['contribuinte'] ?? '');
                    $groups[$key]['company_count'] = count($groups[$key]['companies']);
                }
            }
        }

        $grouped = array_values(array_map(static function (array $row): array {
            $count = (int) ($row['company_count'] ?? 0);
            $row['cidade'] = $count > 0 ? "{$count} contribuinte(s) vinculados" : (string) ($row['cidade'] ?? '');
            unset($row['companies'], $row['company_count']);
            return $row;
        }, $groups));

        return [...$grouped, ...$individual];
    }

    private function missingEmailReason(array $row, array $settings): string
    {
        if (($settings['email_recipient'] ?? 'company') === 'accountant') {
            if ((int) ($row['accountant_id'] ?? 0) <= 0) {
                return 'Contribuinte sem escritório vinculado para envio ao escritório.';
            }

            if ((int) ($row['accountant_status'] ?? 1) !== 1) {
                return 'Escritório inativo (e-mail ignorado) e contribuinte sem e-mail válido.';
            }

            return 'Escritório sem e-mail válido conforme a política de envio.';
        }

        if ($this->uniqueValidEmails($this->accountantEmails($row, 'all')) !== []) {
            return 'Contribuinte sem e-mail válido pela política atual. O escritório possui e-mail, mas a Mala Direta está configurada para enviar ao contribuinte.';
        }

        return 'Contribuinte sem e-mail válido conforme a política de envio.';
    }

    private function companyEmails(array $row, string $policy): array
    {
        $fields = $policy === 'all' ? ['email_1', 'email_2', 'email_3'] : [$policy];
        return array_map(static fn (string $field): string => (string) ($row[$field] ?? ''), $fields);
    }

    private function accountantEmails(array $row, string $policy): array
    {
        // Escritório inativo nunca é usado como destinatário, mesmo com e-mail cadastrado —
        // trata como "sem e-mail de escritório", acionando o fallback pro contribuinte já existente.
        if ((int) ($row['accountant_status'] ?? 1) !== 1) {
            return [];
        }

        $contacts = array_filter(array_map('trim', explode(',', (string) ($row['accountant_contact_emails'] ?? ''))));
        $general = trim((string) ($row['accountant_general_email'] ?? $row['accountant_email'] ?? ''));
        if ($policy === 'general') {
            return [$general];
        }
        if ($policy === 'all') {
            return [...$contacts, $general];
        }
        return [$contacts[0] ?? $general];
    }

    private function uniqueValidEmails(array $emails): array
    {
        $result = [];
        foreach ($emails as $email) {
            $email = trim((string) $email);
            $key = mb_strtolower($email);
            if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) && !isset($result[$key])) {
                $result[$key] = $email;
            }
        }
        return array_values($result);
    }

    private function campaignStoredFilters(array $filters, string $campaignMessage): array
    {
        $stored = $filters;
        $stored['_campaign_message_hash'] = $campaignMessage !== '' ? hash('sha256', $campaignMessage) : '';
        ksort($stored);

        return $stored;
    }

    private function pendingDuplicateCampaign(int $tenantId, int $templateId, array $storedFilters): ?array
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT id, status
             FROM mailing_email_campaigns
             WHERE tenant_id = :tenant_id
               AND template_id = :template_id
               AND filters_json = :filters_json
               AND status IN ("queued", "processing")
             ORDER BY id DESC
             LIMIT 1'
        );
        $statement->execute([
            'tenant_id' => $tenantId,
            'template_id' => $templateId,
            'filters_json' => json_encode($storedFilters, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);

        return $row !== false ? $row : null;
    }

    private function campaignBodyTemplate(string $template, string $campaignMessage): string
    {
        if ($campaignMessage === '' || str_contains($template, '{mensagem}')) {
            return $template;
        }

        return rtrim($template) . "\n\n{mensagem}";
    }

    private function campaignMessageForTemplate(string $message, bool $html): string
    {
        $message = trim($message);
        if ($message === '') {
            return '';
        }

        if (!$html) {
            return $message;
        }

        $escaped = htmlspecialchars($message, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $paragraphs = preg_split('/\R{2,}/', $escaped) ?: [$escaped];

        return implode('', array_map(static function (string $paragraph): string {
            return '<p>' . nl2br(trim($paragraph), false) . '</p>';
        }, array_filter($paragraphs, static fn (string $paragraph): bool => trim($paragraph) !== '')));
    }

    private function mailContext(array $row, int $tenantId, string $token, string $campaignMessage = '', bool $html = false): array
    {
        $sender = $this->senderProfile($tenantId);
        $baseUrl = rtrim((string) (getenv('APP_BASE_URL') ?: ''), '/');
        $optOutPath = '/mala-direta/descadastro/?token=' . rawurlencode($token);
        $companies = is_array($row['campaign_companies'] ?? null) ? $row['campaign_companies'] : [];
        $privacyUrl = $this->tenantPrivacyUrl((string) ($sender['subdominio'] ?? ''));
        $logoTag = $this->tenantLogoTag((string) ($sender['logo'] ?? ''), (string) ($sender['name'] ?? ''), $baseUrl, $html);
        $logoSmTag = $this->tenantLogoTag((string) ($sender['logo'] ?? ''), (string) ($sender['name'] ?? ''), $baseUrl, $html, 40, 120);

        return [
            'logo' => $logoTag,
            'logo_assinatura' => $logoSmTag,
            'contribuinte' => (string) ($row['razao_social'] ?? ''),
            'fantasia' => (string) ($row['nome_fantasia'] ?? ''),
            'cnpj' => (string) ($row['cnpj'] ?? ''),
            'cidade' => (string) ($row['city_name'] ?? ''),
            'uf' => (string) ($row['city_uf'] ?? ''),
            'escritorio' => (string) (($row['accountant_name'] ?? '') ?: ($row['campaign_recipient_name'] ?? '')),
            'quantidade_contribuintes' => (string) (int) ($row['campaign_company_count'] ?? ($companies !== [] ? count($companies) : 1)),
            'contribuintes_lista' => $this->campaignCompanyList($companies, $html),
            'sindicato' => (string) ($sender['name'] ?? 'Sindicato'),
            'opt_out_url' => ($baseUrl !== '' ? $baseUrl : '') . $optOutPath,
            'privacy_url' => $privacyUrl,
            'mensagem' => $this->campaignMessageForTemplate($campaignMessage, $html),
            'link_boleto' => $this->latestBoletoLink($row, $tenantId, $baseUrl, $html),
            'link_boleto_sindical' => $this->latestBoletoLink($row, $tenantId, $baseUrl, $html, 'sindical'),
            'link_boleto_patronal' => $this->latestBoletoLink($row, $tenantId, $baseUrl, $html, 'patronal'),
        ];
    }

    /** @param array<int, array<string, string>> $companies */
    private function campaignCompanyList(array $companies, bool $html): string
    {
        if ($companies === []) {
            return '';
        }

        $items = array_slice($companies, 0, 120);
        $remaining = count($companies) - count($items);
        if (!$html) {
            $lines = array_map(static function (array $company): string {
                $document = trim((string) ($company['document'] ?? ''));
                $city = trim((string) ($company['city'] ?? ''));
                return '- ' . trim((string) ($company['name'] ?? '') . ($document !== '' ? ' - ' . $document : '') . ($city !== '' ? ' - ' . $city : ''));
            }, $items);
            if ($remaining > 0) {
                $lines[] = "- Mais {$remaining} contribuinte(s).";
            }

            return implode("\n", $lines);
        }

        $htmlItems = array_map(static function (array $company): string {
            $label = trim((string) ($company['name'] ?? '') . (($company['document'] ?? '') !== '' ? ' - ' . (string) $company['document'] : '') . (($company['city'] ?? '') !== '' ? ' - ' . (string) $company['city'] : ''));
            return '<li>' . htmlspecialchars($label, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</li>';
        }, $items);
        if ($remaining > 0) {
            $htmlItems[] = '<li>Mais ' . $remaining . ' contribuinte(s).</li>';
        }

        return '<ul>' . implode('', $htmlItems) . '</ul>';
    }

    private function latestBoletoLink(array $row, int $tenantId, string $baseUrl, bool $html = true, ?string $category = null): string
    {
        $companyId = array_key_exists('campaign_company_id', $row)
            ? ($row['campaign_company_id'] !== null ? (int) $row['campaign_company_id'] : 0)
            : (int) ($row['id'] ?? 0);

        if ($companyId > 0) {
            return $this->boletoPublicUrl($companyId, $tenantId, $baseUrl, $category);
        }

        // Accountant mode: one link per company, rendered as a list
        $companies = is_array($row['campaign_companies'] ?? null) ? $row['campaign_companies'] : [];
        if ($companies === []) {
            return '';
        }

        $companyIds = array_values(array_filter(
            array_map(static fn (array $c): int => (int) ($c['id'] ?? 0), $companies),
            static fn (int $id): bool => $id > 0
        ));
        if ($companyIds === []) {
            return '';
        }

        // Single batch query — latest open boleto per company (first row per company_id = most recent)
        $placeholders = implode(',', array_fill(0, count($companyIds), '?'));
        $categoryJoin = $category !== null
            ? "INNER JOIN contribution_types ct ON ct.id = b.contribution_type_id AND ct.category = ?"
            : '';
        $pdo = Database::getInstance()->getConnection();
        $stmt = $pdo->prepare(
            "SELECT b.company_id, b.id FROM boletos b
             {$categoryJoin}
             WHERE b.tenant_id = ? AND b.company_id IN ({$placeholders}) AND b.deleted_at IS NULL AND b.status = 'open'
             ORDER BY b.company_id, b.exercise_year DESC, b.due_date DESC"
        );
        $params = $category !== null
            ? [$category, $tenantId, ...$companyIds]
            : [$tenantId, ...$companyIds];
        $stmt->execute($params);

        $latestByCompany = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $bRow) {
            $cId = (int) $bRow['company_id'];
            if (!isset($latestByCompany[$cId])) {
                $latestByCompany[$cId] = (int) $bRow['id'];
            }
        }

        if ($latestByCompany === []) {
            return '';
        }

        $tokenService = new BoletoPublicTokenService();
        $items = [];
        foreach ($companies as $company) {
            $cId = (int) ($company['id'] ?? 0);
            if ($cId <= 0 || !isset($latestByCompany[$cId])) {
                continue;
            }
            $token = $tokenService->getOrCreate($tenantId, $latestByCompany[$cId]);
            $url = ($baseUrl !== '' ? $baseUrl : '') . '/boleto/?token=' . rawurlencode($token);
            $name = (string) ($company['name'] ?? '');
            if ($html) {
                $safeUrl = htmlspecialchars($url, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
                $safeName = htmlspecialchars($name, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
                $items[] = '<li>' . $safeName . ' – <a href="' . $safeUrl . '">Ver boleto</a></li>';
            } else {
                $items[] = '- ' . $name . ': ' . $url;
            }
        }

        if ($items === []) {
            return '';
        }

        return $html ? '<ul>' . implode('', $items) . '</ul>' : implode("\n", $items);
    }

    private function boletoPublicUrl(int $companyId, int $tenantId, string $baseUrl, ?string $category = null): string
    {
        $pdo = Database::getInstance()->getConnection();
        if ($category !== null) {
            $stmt = $pdo->prepare(
                "SELECT b.id FROM boletos b
                 INNER JOIN contribution_types ct ON ct.id = b.contribution_type_id AND ct.category = :category
                 WHERE b.company_id = :company_id AND b.tenant_id = :tenant_id AND b.deleted_at IS NULL AND b.status = 'open'
                 ORDER BY b.exercise_year DESC, b.due_date DESC
                 LIMIT 1"
            );
            $stmt->execute(['category' => $category, 'company_id' => $companyId, 'tenant_id' => $tenantId]);
        } else {
            $stmt = $pdo->prepare(
                "SELECT id FROM boletos
                 WHERE company_id = :company_id AND tenant_id = :tenant_id AND deleted_at IS NULL AND status = 'open'
                 ORDER BY exercise_year DESC, due_date DESC
                 LIMIT 1"
            );
            $stmt->execute(['company_id' => $companyId, 'tenant_id' => $tenantId]);
        }

        $boletoId = $stmt->fetchColumn();

        if ($boletoId === false) {
            return '';
        }

        $token = (new BoletoPublicTokenService())->getOrCreate($tenantId, (int) $boletoId);

        return ($baseUrl !== '' ? $baseUrl : '') . '/boleto/?token=' . rawurlencode($token);
    }

    private function renderMailTemplate(string $template, array $context): string
    {
        foreach ($context as $key => $value) {
            $template = str_replace('{' . $key . '}', (string) $value, $template);
        }

        return $template;
    }

    private function emailLog(PDO $pdo, int $tenantId, ?int $campaignId, ?int $queueId, ?int $companyId, string $event, string $status, string $email, string $message): void
    {
        $pdo->prepare(
            'INSERT INTO mailing_email_logs
                (tenant_id, campaign_id, queue_id, company_id, event, status, recipient_email_masked, message)
             VALUES
                (:tenant_id, :campaign_id, :queue_id, :company_id, :event, :status, :recipient_email_masked, :message)'
        )->execute([
            'tenant_id' => $tenantId,
            'campaign_id' => $campaignId,
            'queue_id' => $queueId,
            'company_id' => $companyId,
            'event' => $event,
            'status' => $status,
            'recipient_email_masked' => DataMasker::maskEmail($email),
            'message' => mb_substr($message, 0, 255),
        ]);
    }

    /** @return array<string, string> */
    private function senderProfile(int $tenantId): array
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT name, subdominio, COALESCE(logo_report, logo) AS logo
             FROM tenants
             WHERE id = :tenant_id
             LIMIT 1'
        );
        $statement->execute(['tenant_id' => $tenantId]);
        $tenant = $statement->fetch(PDO::FETCH_ASSOC) ?: [];

        return [
            'name' => (string) ($tenant['name'] ?? 'Sindicato'),
            'subdominio' => (string) ($tenant['subdominio'] ?? ''),
            'logo' => (string) ($tenant['logo'] ?? ''),
        ];
    }

    public function wrapForPreview(string $bodyHtml): string
    {
        return $this->wrapEmailHtml($bodyHtml);
    }

    private function wrapEmailHtml(string $bodyHtml): string
    {
        return '<!DOCTYPE html>'
            . '<html lang="pt-BR">'
            . '<head>'
            . '<meta charset="UTF-8">'
            . '<meta name="viewport" content="width=device-width,initial-scale=1.0">'
            . '<style>'
            . 'body{margin:0;padding:0;background-color:#f0f2f5;font-family:Arial,Helvetica,sans-serif;font-size:15px;color:#1a1a1a;}'
            . 'p{margin:0 0 .75em;}'
            . 'a{color:#2563eb;}'
            . 'img{border:0;}'
            . '.ew{padding:32px 16px;}'
            . '.eb{max-width:600px;margin:0 auto;background:#ffffff;border-radius:6px;padding:40px 48px;box-shadow:0 1px 3px rgba(0,0,0,.08);}'
            . '@media(max-width:639px){.eb{padding:28px 20px;}}'
            . '</style>'
            . '</head>'
            . '<body>'
            . '<div class="ew"><div class="eb">'
            . $bodyHtml
            . '</div></div>'
            . '</body></html>';
    }

    private function tenantLogoTag(string $logoPath, string $tenantName, string $baseUrl, bool $html, int $maxH = 80, int $maxW = 240): string
    {
        $logoPath = trim($logoPath);
        if ($logoPath === '' || !$html) {
            return '';
        }

        $src = str_starts_with($logoPath, 'http') ? $logoPath : $baseUrl . '/' . ltrim($logoPath, '/');
        $alt = htmlspecialchars($tenantName, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $safeSrc = htmlspecialchars($src, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        return '<img src="' . $safeSrc . '" alt="' . $alt . '" width="' . $maxW . '" style="max-height:' . $maxH . 'px;max-width:' . $maxW . 'px;height:auto;display:block;">';
    }

    private function tenantPrivacyUrl(string $slug): string
    {
        $slug = strtolower(trim($slug));
        if (!preg_match('/^[a-z0-9](?:[a-z0-9-]{0,78}[a-z0-9])?$/', $slug)) {
            return '';
        }

        $baseUrl = rtrim((string) (getenv('APP_BASE_URL') ?: ''), '/');
        $path = '/privacidade/?tenant=' . rawurlencode($slug);

        return ($baseUrl !== '' ? $baseUrl : '') . $path;
    }

    private function beginTransaction(PDO $pdo): bool
    {
        if ($pdo->inTransaction()) {
            return false;
        }

        $pdo->beginTransaction();

        return true;
    }

    private function commit(PDO $pdo, bool $startedTransaction): void
    {
        if ($startedTransaction && $pdo->inTransaction()) {
            $pdo->commit();
        }
    }

    private function rollBack(PDO $pdo, bool $startedTransaction): void
    {
        if ($startedTransaction && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
    }
}
