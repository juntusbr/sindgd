<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Logger;
use App\Security\DataMasker;
use DateTimeImmutable;
use PDOStatement;
use Throwable;

final class BoletoEmailSendService
{
    private const TENANT_AUDIT_BCC_EMAIL = 'ellen@shz.com.br';

    private const DEFAULT_SUBJECT = 'Boleto de Contribuição — Vcto {vencimento}';

    private const DEFAULT_BUTTON_LABEL = 'Visualizar / Imprimir Boleto';

    /**
     * Escolhe assunto, intro, botão e assinatura.
     * Um boleto usa o texto do próprio contribution_type_id.
     * Um pacote (vários boletos no mesmo e-mail) usa o texto do tipo só quando todos compartilham o mesmo tipo; senão, o padrão.
     *
     * @param array<string, mixed> $emailSettings
     * @param array<int, array<string, mixed>> $boletos
     * @return array{default_subject:string, intro_text:string, button_label:string, signature_text:string}
     */
    public function resolveEmailTemplate(array $emailSettings, array $boletos, bool $package = false): array
    {
        $fallback = $this->defaultEmailTemplate($emailSettings);
        if ($boletos === []) {
            return $fallback;
        }

        if ($package) {
            $typeIds = [];
            foreach ($boletos as $boleto) {
                $typeIds[(int) ($boleto['contribution_type_id'] ?? 0)] = true;
            }
            if (count($typeIds) !== 1) {
                return $fallback;
            }

            return $this->typeEmailTemplate($emailSettings, (int) array_key_first($typeIds)) ?? $fallback;
        }

        $typeId = (int) ($boletos[0]['contribution_type_id'] ?? 0);

        return $this->typeEmailTemplate($emailSettings, $typeId) ?? $fallback;
    }

    /**
     * Assunto e mensagem não vazios substituem o template.
     * forceMessage aplica a mensagem mesmo vazia (override explícito para intro em branco).
     *
     * @param array<string, mixed> $emailSettings
     * @param array<int, array<string, mixed>> $boletos
     * @return array{subject:string, intro_text:string, button_label:string, signature_text:string}
     */
    public function resolveOutgoingCopy(
        array $emailSettings,
        array $boletos,
        string $subject,
        string $message,
        bool $forceMessage = false,
        bool $package = false
    ): array {
        $template = $this->resolveEmailTemplate($emailSettings, $boletos, $package);
        $subject = trim($subject);
        $message = trim($message);

        return [
            'subject' => $subject !== '' ? $subject : $template['default_subject'],
            'intro_text' => ($forceMessage || $message !== '') ? $message : $template['intro_text'],
            'button_label' => $template['button_label'],
            'signature_text' => $template['signature_text'],
        ];
    }

    /**
     * @param array<string, mixed> $emailSettings
     * @return array{default_subject:string, intro_text:string, button_label:string, signature_text:string}
     */
    private function defaultEmailTemplate(array $emailSettings): array
    {
        $subject = trim((string) ($emailSettings['default_subject'] ?? ''));
        $button = trim((string) ($emailSettings['button_label'] ?? ''));

        return [
            'default_subject' => $subject !== '' ? $subject : self::DEFAULT_SUBJECT,
            'intro_text' => (string) ($emailSettings['intro_text'] ?? ''),
            'button_label' => $button !== '' ? $button : self::DEFAULT_BUTTON_LABEL,
            'signature_text' => (string) ($emailSettings['signature_text'] ?? ''),
        ];
    }

    /**
     * @param array<string, mixed> $emailSettings
     * @return array{default_subject:string, intro_text:string, button_label:string, signature_text:string}|null
     */
    private function typeEmailTemplate(array $emailSettings, int $contributionTypeId): ?array
    {
        if ($contributionTypeId <= 0) {
            return null;
        }

        $map = $emailSettings['type_templates'] ?? null;
        if (!is_array($map)) {
            return null;
        }

        $row = $map[$contributionTypeId] ?? $map[(string) $contributionTypeId] ?? null;
        if (!is_array($row)) {
            return null;
        }

        $subject = trim((string) ($row['default_subject'] ?? ''));
        if ($subject === '') {
            return null;
        }

        $button = trim((string) ($row['button_label'] ?? ''));

        return [
            'default_subject' => $subject,
            'intro_text' => (string) ($row['intro_text'] ?? ''),
            'button_label' => $button !== '' ? $button : self::DEFAULT_BUTTON_LABEL,
            'signature_text' => (string) ($row['signature_text'] ?? ''),
        ];
    }

    /**
     * @param array<string, mixed> $boleto
     * @param array<int, string> $toEmails
     * @param array<string, mixed> $smtp
     * @param array<string, mixed> $emailSettings
     * @return array{
     *     sent:int,
     *     failed:int,
     *     last_error:?string,
     *     smtp_error?:array<string, mixed>
     * }
     */
    public function sendSingle(
        int $tenantId,
        int $userId,
        array $boleto,
        array $toEmails,
        string $toName,
        string $subject,
        string $message,
        array $smtp,
        array $emailSettings,
        string $baseUrl,
        string $publicToken
    ): array {
        $boletoId = (int) ($boleto['id'] ?? 0);
        $secondCopyUrl = $this->secondCopyUrl($baseUrl, $publicToken);
        $sindicato = trim((string) ($smtp['from_name'] ?? ''));
        $vars = $this->buildEmailVars($boleto, $toName, $secondCopyUrl, $sindicato);
        $copy = $this->resolveOutgoingCopy($emailSettings, [$boleto], $subject, $message);
        $subjectRendered = $this->renderEmailVars($copy['subject'], $vars);
        $introText = $this->renderEmailVars($copy['intro_text'], $vars);
        $buttonLabel = $this->renderEmailVars($copy['button_label'], $vars);
        $signatureText = $this->renderEmailVars($copy['signature_text'], $vars);
        $html = $this->buildEmailHtml($vars, $introText, $buttonLabel, $signatureText);
        $insert = $this->prepareLogInsert();
        $sent = 0;
        $failed = 0;
        $lastError = null;

        foreach ($toEmails as $email) {
            $result = $this->sendOne(
                $tenantId,
                $userId,
                $boletoId,
                $email,
                $toName ?: $email,
                $subjectRendered,
                $html,
                $smtp,
                $insert,
                'Falha ao enviar boleto por e-mail',
                $toName
            );

            if ($result['status'] === 'sent') {
                $sent++;
            } else {
                $failed++;
                $lastError = $result['error_message'];
            }
        }

        return [
            'sent' => $sent,
            'failed' => $failed,
            'last_error' => $lastError,
        ];
    }

    /**
     * @param array<int, array<string, mixed>> $boletos
     * @param array<string, mixed> $emailSettings
     * @param array<string, mixed> $smtp
     * @return array{sent:int,failed:int,skipped:int,emails_sent:int,last_error:?string}
     */
    public function sendBatch(
        int $tenantId,
        int $userId,
        array $boletos,
        array $emailSettings,
        array $smtp,
        string $subject,
        string $message,
        string $baseUrl,
        bool $consolidateByAccountant,
        bool $sendGroupedPdf = false,
        bool $forceMessage = false
    ): array {
        $sendGroupedPdfActive = $sendGroupedPdf
            && ($emailSettings['email_recipient'] ?? 'company') === 'accountant';

        if ($sendGroupedPdfActive) {
            return $this->sendGroupedAccountantBatch(
                $tenantId,
                $userId,
                $boletos,
                $emailSettings,
                $smtp,
                $subject,
                $message,
                $baseUrl,
                $forceMessage
            );
        }

        if ($consolidateByAccountant) {
            return $this->sendConsolidatedBatch(
                $tenantId,
                $userId,
                $boletos,
                $emailSettings,
                $smtp,
                $subject,
                $message,
                $baseUrl,
                $forceMessage
            );
        }

        $recipientService = new BoletoEmailRecipientService();
        $insert = $this->prepareLogInsert();
        $sindicato = trim((string) ($smtp['from_name'] ?? ''));
        $sent = 0;
        $failed = 0;
        $skipped = 0;
        $emailsSent = 0;
        $lastError = null;

        foreach ($boletos as $boleto) {
            $recipients = $recipientService->recipients($boleto, $emailSettings);
            if ($recipients === []) {
                $skipped++;
                continue;
            }

            $toName = (string) ($boleto['razao_social'] ?? '');
            $boletoId = (int) $boleto['id'];
            $token = (new BoletoPublicTokenService())->getOrCreate($tenantId, $boletoId);
            $secondCopyUrl = $this->secondCopyUrl($baseUrl, $token);
            $vars = $this->buildEmailVars($boleto, $toName, $secondCopyUrl, $sindicato);
            $copy = $this->resolveOutgoingCopy($emailSettings, [$boleto], $subject, $message, $forceMessage);
            $introText = $this->renderEmailVars($copy['intro_text'], $vars);
            $buttonLabel = $this->renderEmailVars($copy['button_label'], $vars);
            $signatureText = $this->renderEmailVars($copy['signature_text'], $vars);
            $subjectRendered = $this->renderEmailVars($copy['subject'], $vars);
            $html = $this->buildEmailHtml($vars, $introText, $buttonLabel, $signatureText);

            foreach ($recipients as $recipient) {
                $toEmail = (string) $recipient['email'];
                $result = $this->sendOne(
                    $tenantId,
                    $userId,
                    $boletoId,
                    $toEmail,
                    $toName ?: $toEmail,
                    $subjectRendered,
                    $html,
                    $smtp,
                    $insert,
                    'Falha ao enviar boleto por e-mail (lote)',
                    $toName
                );

                if ($result['status'] === 'sent') {
                    $sent++;
                    $emailsSent++;
                } else {
                    $failed++;
                    $lastError = $result['error_message'];
                }
            }
        }

        return [
            'sent' => $sent,
            'failed' => $failed,
            'skipped' => $skipped,
            'emails_sent' => $emailsSent,
            'last_error' => $lastError,
        ];
    }

    /**
     * @param array<int, array<string, mixed>> $boletos
     * @param array<string, mixed> $emailSettings
     * @param array<string, mixed> $smtp
     * @return array{sent:int,failed:int,skipped:int,emails_sent:int,last_error:?string}
     */
    private function sendConsolidatedBatch(
        int $tenantId,
        int $userId,
        array $boletos,
        array $emailSettings,
        array $smtp,
        string $subject,
        string $message,
        string $baseUrl,
        bool $forceMessage = false
    ): array {
        $recipientService = new BoletoEmailRecipientService();
        $groups = [];
        $skipped = 0;

        foreach ($boletos as $boleto) {
            $recipients = $recipientService->recipients($boleto, $emailSettings);
            if ($recipients === []) {
                $skipped++;
                continue;
            }

            foreach ($recipients as $recipient) {
                $toEmail = (string) $recipient['email'];
                $sourceGroup = (string) ($recipient['source_group'] ?? 'company');
                $key = $sourceGroup === 'accountant'
                    ? 'accountant|' . mb_strtolower($toEmail)
                    : 'single|' . (int) $boleto['id'] . '|' . mb_strtolower($toEmail);

                if (!isset($groups[$key])) {
                    $groups[$key] = [
                        'email' => $toEmail,
                        'source_group' => $sourceGroup,
                        'name' => $sourceGroup === 'accountant'
                            ? (string) (($boleto['accountant_name'] ?? '') ?: 'Escritório')
                            : (string) ($boleto['razao_social'] ?? $toEmail),
                        'boletos' => [],
                    ];
                }
                $groups[$key]['boletos'][] = $boleto;
            }
        }

        $insert = $this->prepareLogInsert();
        $sindicato = trim((string) ($smtp['from_name'] ?? ''));
        $sent = 0;
        $failed = 0;
        $emailsSent = 0;
        $lastError = null;

        foreach ($groups as $group) {
            $items = [];
            foreach ($group['boletos'] as $boleto) {
                $boletoId = (int) $boleto['id'];
                $token = (new BoletoPublicTokenService())->getOrCreate($tenantId, $boletoId);
                $url = $this->secondCopyUrl($baseUrl, $token);
                $vars = $this->buildEmailVars($boleto, (string) ($boleto['razao_social'] ?? ''), $url, $sindicato);
                $items[] = ['boleto' => $boleto, 'vars' => $vars, 'url' => $url];
            }

            if ($items === []) {
                continue;
            }

            $first = $items[0];
            $toName = (string) $group['name'];
            $subjectVars = $first['vars'];
            $subjectVars['contribuinte'] = $toName;
            $packageBoletos = array_map(
                static fn (array $item): array => $item['boleto'],
                $items
            );
            $copy = $this->resolveOutgoingCopy($emailSettings, $packageBoletos, $subject, $message, $forceMessage, true);
            $subjectRendered = $this->renderEmailVars($copy['subject'], $subjectVars);
            $introText = $this->renderEmailVars($copy['intro_text'], $subjectVars);
            $buttonLabel = $this->renderEmailVars($copy['button_label'], $subjectVars);
            $signatureText = $this->renderEmailVars($copy['signature_text'], $subjectVars);

            $html = $group['source_group'] === 'accountant'
                ? $this->buildConsolidatedBoletoEmailHtml($toName, $introText, $buttonLabel, $signatureText, $items)
                : $this->buildEmailHtml($first['vars'], $introText, $buttonLabel, $signatureText);

            try {
                $messageId = (new SmtpMailerService($this->smtpWithAuditBcc($smtp)))->send((string) $group['email'], $toName, $subjectRendered, $html);
                $emailsSent++;
                $sent += count($items);
                $status = 'sent';
                $errorMessage = null;
            } catch (Throwable $e) {
                $status = 'failed';
                $technicalError = $e->getMessage();
                $errorMessage = SmtpMailerService::friendlyError($e);
                $lastError = $errorMessage;
                $failed += count($items);
                $messageId = null;
                Logger::write('Falha ao enviar boleto por e-mail (lote consolidado)', 'ERROR', [
                    'tenant_id' => $tenantId,
                    'boleto_ids' => array_map(static fn (array $item): int => (int) $item['boleto']['id'], $items),
                    'error' => $technicalError,
                    'friendly_error' => $errorMessage,
                ]);
            }

            foreach ($items as $item) {
                $boleto = $item['boleto'];
                $this->insertEmailLog($insert, [
                    'tenant_id' => $tenantId,
                    'boleto_id' => (int) $boleto['id'],
                    'user_id' => $userId,
                    'recipient_email_masked' => DataMasker::maskEmail((string) $group['email']) ?? '',
                    'recipient_name' => mb_substr($toName, 0, 255),
                    'subject' => mb_substr($subjectRendered, 0, 255),
                    'status' => $status,
                    'error_message' => $errorMessage,
                    'message_id' => $messageId,
                ]);
            }
        }

        return [
            'sent' => $sent,
            'failed' => $failed,
            'skipped' => $skipped,
            'emails_sent' => $emailsSent,
            'last_error' => $lastError,
        ];
    }

    /**
     * @param array<int, array<string, mixed>> $boletos
     * @param array<string, mixed> $emailSettings
     * @param array<string, mixed> $smtp
     * @return array{sent:int,failed:int,skipped:int,emails_sent:int,last_error:?string}
     */
    private function sendGroupedAccountantBatch(
        int $tenantId,
        int $userId,
        array $boletos,
        array $emailSettings,
        array $smtp,
        string $subject,
        string $message,
        string $baseUrl,
        bool $forceMessage = false
    ): array {
        $recipientService = new BoletoEmailRecipientService();
        $planner = new BoletoEmailBundleShipmentPlanner();
        $bundleTokens = new BoletoPublicBundleTokenService();
        $groups = [];
        $skipped = 0;

        foreach ($boletos as $boleto) {
            $recipients = $recipientService->recipients($boleto, $emailSettings);
            if ($recipients === []) {
                $skipped++;
                continue;
            }

            foreach ($recipients as $recipient) {
                $toEmail = (string) $recipient['email'];
                $sourceGroup = (string) ($recipient['source_group'] ?? 'company');
                $key = $sourceGroup === 'accountant'
                    ? 'accountant|' . mb_strtolower($toEmail)
                    : 'single|' . (int) $boleto['id'] . '|' . mb_strtolower($toEmail);

                if (!isset($groups[$key])) {
                    $groups[$key] = [
                        'email' => $toEmail,
                        'source_group' => $sourceGroup,
                        'name' => $sourceGroup === 'accountant'
                            ? (string) (($boleto['accountant_name'] ?? '') ?: 'Escritório')
                            : (string) ($boleto['razao_social'] ?? $toEmail),
                        'boletos' => [],
                    ];
                }
                $groups[$key]['boletos'][] = $boleto;
            }
        }

        $insert = $this->prepareLogInsert();
        $sindicato = trim((string) ($smtp['from_name'] ?? ''));
        $sent = 0;
        $failed = 0;
        $emailsSent = 0;
        $lastError = null;

        foreach ($groups as $group) {
            if ($group['source_group'] !== 'accountant') {
                $result = $this->sendIndividualGroupBoletos(
                    $tenantId,
                    $userId,
                    $group['boletos'],
                    [(string) $group['email']],
                    $emailSettings,
                    $smtp,
                    $subject,
                    $message,
                    $baseUrl,
                    $insert,
                    $sindicato,
                    (string) $group['name'],
                    $forceMessage
                );
                $sent += $result['sent'];
                $failed += $result['failed'];
                $emailsSent += $result['emails_sent'];
                $lastError = $result['last_error'] ?? $lastError;
                continue;
            }

            $boletoIds = array_values(array_unique(array_map(
                static fn (array $row): int => (int) ($row['id'] ?? 0),
                $group['boletos']
            )));
            $boletoIds = array_values(array_filter($boletoIds, static fn (int $id): bool => $id > 0));
            if ($boletoIds === []) {
                continue;
            }

            $shipments = $planner->plan($boletoIds);
            if ($shipments === []) {
                continue;
            }

            $boletosById = [];
            foreach ($group['boletos'] as $boletoRow) {
                $boletosById[(int) ($boletoRow['id'] ?? 0)] = $boletoRow;
            }

            $toName = (string) $group['name'];

            foreach ($shipments as $shipment) {
                $partSuffix = $shipment['total_parts'] > 1
                    ? sprintf(' — %d/%d', $shipment['part'], $shipment['total_parts'])
                    : '';

                $status = 'sent';
                $errorMessage = null;
                $messageId = null;
                $bundleUrl = '';

                try {
                    $bundleToken = $bundleTokens->create($tenantId, $shipment['boleto_ids']);
                    $bundleUrl = $this->bundleUrl($baseUrl, $bundleToken);
                } catch (Throwable $e) {
                    $status = 'failed';
                    $errorMessage = $e->getMessage();
                    $lastError = $errorMessage;
                    Logger::write('Falha ao criar link agrupado de boletos', 'ERROR', [
                        'tenant_id' => $tenantId,
                        'boleto_ids' => $shipment['boleto_ids'],
                        'error' => $e->getMessage(),
                    ]);
                }

                $items = [];
                foreach ($shipment['boleto_ids'] as $bid) {
                    $boletoRow = $boletosById[$bid] ?? null;
                    if ($boletoRow === null) {
                        continue;
                    }
                    $items[] = $boletoRow;
                }

                $sample = $items[0] ?? ['razao_social' => $toName];
                $vars = $this->buildEmailVars($sample, $toName, $bundleUrl, $sindicato);
                $copy = $this->resolveOutgoingCopy($emailSettings, $items, $subject, $message, $forceMessage, true);
                $introText = $this->renderEmailVars($copy['intro_text'], $vars);
                $buttonLabel = $this->renderEmailVars($copy['button_label'], $vars);
                $signatureText = $this->renderEmailVars($copy['signature_text'], $vars);
                $subjectRendered = $this->renderEmailVars($copy['subject'], $vars) . $partSuffix;

                $html = $status === 'sent'
                    ? $this->buildGroupedBundleEmailHtml($toName, $introText, $buttonLabel, $bundleUrl, $items, $partSuffix, $signatureText)
                    : '<p>Não foi possível gerar o link dos boletos.</p>';

                if ($status === 'sent') {
                    try {
                        $messageId = (new SmtpMailerService($this->smtpWithAuditBcc($smtp)))->send(
                            (string) $group['email'],
                            $toName,
                            $subjectRendered,
                            $html
                        );
                        $emailsSent++;
                    } catch (Throwable $e) {
                        $status = 'failed';
                        $errorMessage = SmtpMailerService::friendlyError($e);
                        $lastError = $errorMessage;
                        Logger::write('Falha ao enviar link agrupado por e-mail', 'ERROR', [
                            'tenant_id' => $tenantId,
                            'recipient' => DataMasker::maskEmail((string) $group['email']),
                            'part' => $shipment['part'],
                            'error' => $e->getMessage(),
                        ]);
                    }
                }

                foreach ($shipment['boleto_ids'] as $boletoId) {
                    if ($status === 'sent') {
                        $sent++;
                    } else {
                        $failed++;
                    }
                    $this->insertEmailLog($insert, [
                        'tenant_id' => $tenantId,
                        'boleto_id' => $boletoId,
                        'user_id' => $userId,
                        'recipient_email_masked' => DataMasker::maskEmail((string) $group['email']) ?? '',
                        'recipient_name' => mb_substr($toName, 0, 255),
                        'subject' => mb_substr($subjectRendered, 0, 255),
                        'status' => $status,
                        'error_message' => $errorMessage,
                        'message_id' => $messageId ?? null,
                    ]);
                }
            }
        }

        return [
            'sent' => $sent,
            'failed' => $failed,
            'skipped' => $skipped,
            'emails_sent' => $emailsSent,
            'last_error' => $lastError,
        ];
    }

    /**
     * @param array<int, array<string, mixed>> $boletos
     * @param array<int, string> $emails
     * @param array<string, mixed> $emailSettings
     * @param array<string, mixed> $smtp
     * @return array{sent:int,failed:int,emails_sent:int,last_error:?string}
     */
    private function sendIndividualGroupBoletos(
        int $tenantId,
        int $userId,
        array $boletos,
        array $emails,
        array $emailSettings,
        array $smtp,
        string $subject,
        string $message,
        string $baseUrl,
        PDOStatement $insert,
        string $sindicato,
        string $defaultName,
        bool $forceMessage = false
    ): array {
        $sent = 0;
        $failed = 0;
        $emailsSent = 0;
        $lastError = null;

        foreach ($boletos as $boleto) {
            $toName = (string) ($boleto['razao_social'] ?? $defaultName);
            $boletoId = (int) $boleto['id'];
            $token = (new BoletoPublicTokenService())->getOrCreate($tenantId, $boletoId);
            $secondCopyUrl = $this->secondCopyUrl($baseUrl, $token);
            $vars = $this->buildEmailVars($boleto, $toName, $secondCopyUrl, $sindicato);
            $copy = $this->resolveOutgoingCopy($emailSettings, [$boleto], $subject, $message, $forceMessage);
            $introText = $this->renderEmailVars($copy['intro_text'], $vars);
            $buttonLabel = $this->renderEmailVars($copy['button_label'], $vars);
            $signatureText = $this->renderEmailVars($copy['signature_text'], $vars);
            $subjectRendered = $this->renderEmailVars($copy['subject'], $vars);
            $html = $this->buildEmailHtml($vars, $introText, $buttonLabel, $signatureText);

            foreach ($emails as $email) {
                $result = $this->sendOne(
                    $tenantId,
                    $userId,
                    $boletoId,
                    $email,
                    $toName ?: $email,
                    $subjectRendered,
                    $html,
                    $smtp,
                    $insert,
                    'Falha ao enviar boleto por e-mail (lote agrupado/cópia)',
                    $toName
                );
                if ($result['status'] === 'sent') {
                    $sent++;
                    $emailsSent++;
                } else {
                    $failed++;
                    $lastError = $result['error_message'];
                }
            }
        }

        return [
            'sent' => $sent,
            'failed' => $failed,
            'emails_sent' => $emailsSent,
            'last_error' => $lastError,
        ];
    }

    /**
     * @param array<int, array<string, mixed>> $boletos
     */
    private function buildGroupedBundleEmailHtml(
        string $toName,
        string $introText,
        string $buttonLabel,
        string $bundleUrl,
        array $boletos,
        string $partSuffix,
        string $signatureText = ''
    ): string {
        $e = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $introHtml = $introText !== '' ? '<p>' . nl2br($e($introText)) . '</p>' : '';
        $signatureHtml = $signatureText !== '' ? '<p>' . nl2br($e($signatureText)) . '</p>' : '';
        $rows = '';

        foreach ($boletos as $boleto) {
            $amount = number_format((float) ($boleto['amount_original'] ?? 0), 2, ',', '.');
            $due = (string) ($boleto['due_date'] ?? '');
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $due) === 1) {
                $due = implode('/', array_reverse(explode('-', $due)));
            }
            $rows .= '<tr>'
                . '<td style="padding:6px 8px;border:1px solid #ddd">' . $e((string) ($boleto['razao_social'] ?? '')) . '</td>'
                . '<td style="padding:6px 8px;border:1px solid #ddd">' . $e((string) ($boleto['protocol'] ?? '')) . '</td>'
                . '<td style="padding:6px 8px;border:1px solid #ddd">' . $e($due) . '</td>'
                . '<td style="padding:6px 8px;border:1px solid #ddd;text-align:right">R$ ' . $e($amount) . '</td>'
                . '</tr>';
        }

        $partNote = $partSuffix !== ''
            ? '<p style="color:#555;font-size:13px">Este e-mail corresponde à parte <strong>' . $e(ltrim($partSuffix, ' —')) . '</strong> do lote (até 100 boletos por link).</p>'
            : '';

        return '<!doctype html><html><head><meta charset="utf-8"></head>'
            . '<body style="font-family:Arial,sans-serif;color:#333;max-width:860px;margin:0 auto;padding:24px">'
            . '<p>Prezado(a) <strong>' . $e($toName) . '</strong>,</p>'
            . $introHtml
            . '<p>Segue um <strong>link único</strong> com as segundas vias de todos os boletos abaixo. Abra no navegador e use <strong>Imprimir</strong> para gerar PDF localmente, se desejar.</p>'
            . $partNote
            . '<p style="margin:20px 0"><a href="' . $e($bundleUrl) . '" style="display:inline-block;padding:12px 22px;background:#F97316;color:#fff;text-decoration:none;border-radius:4px;font-weight:bold">'
            . $e($buttonLabel !== '' ? $buttonLabel : 'Visualizar e imprimir boletos')
            . '</a></p>'
            . '<table style="border-collapse:collapse;width:100%;margin:16px 0;font-size:13px">'
            . '<thead><tr>'
            . '<th style="padding:6px 8px;border:1px solid #ddd;text-align:left">Contribuinte</th>'
            . '<th style="padding:6px 8px;border:1px solid #ddd;text-align:left">Protocolo</th>'
            . '<th style="padding:6px 8px;border:1px solid #ddd;text-align:left">Vencimento</th>'
            . '<th style="padding:6px 8px;border:1px solid #ddd;text-align:right">Valor</th>'
            . '</tr></thead><tbody>' . $rows . '</tbody></table>'
            . $signatureHtml
            . '<p style="color:#888;font-size:12px">O link é válido por 60 dias. As segundas vias são geradas com encargos atualizados na data de acesso.</p>'
            . '</body></html>';
    }

    /**
     * @return array{status:string,error_message:?string}
     */
    private function sendOne(
        int $tenantId,
        int $userId,
        int $boletoId,
        string $toEmail,
        string $toName,
        string $subject,
        string $html,
        array $smtp,
        PDOStatement $insert,
        string $logMessage,
        ?string $logRecipientName = null
    ): array {
        $status = 'sent';
        $errorMessage = null;
        $messageId = null;

        try {
            $messageId = (new SmtpMailerService($this->smtpWithAuditBcc($smtp)))->send($toEmail, $toName, $subject, $html);
        } catch (Throwable $e) {
            $status = 'failed';
            $technicalError = $e->getMessage();
            $errorMessage = SmtpMailerService::friendlyError($e);
            Logger::write($logMessage, 'ERROR', [
                'boleto_id' => $boletoId,
                'tenant_id' => $tenantId,
                'error' => $technicalError,
                'friendly_error' => $errorMessage,
            ]);
        }

        $this->insertEmailLog($insert, [
            'tenant_id' => $tenantId,
            'boleto_id' => $boletoId,
            'user_id' => $userId,
            'recipient_email_masked' => DataMasker::maskEmail($toEmail) ?? '',
            'recipient_name' => mb_substr($logRecipientName ?? $toName, 0, 255),
            'subject' => mb_substr($subject, 0, 255),
            'status' => $status,
            'error_message' => $errorMessage,
            'message_id' => $messageId,
        ]);

        return [
            'status' => $status,
            'error_message' => $errorMessage,
        ];
    }

    private function prepareLogInsert(): PDOStatement
    {
        return Database::getInstance()->getConnection()->prepare(
            'INSERT INTO boleto_email_logs
                (tenant_id, boleto_id, user_id, recipient_email_masked, recipient_name, subject, status, error_message, message_id)
             VALUES
                (:tenant_id, :boleto_id, :user_id, :recipient_email_masked, :recipient_name, :subject, :status, :error_message, :message_id)'
        );
    }

    /**
     * @param array<string, mixed> $smtp
     * @return array<string, mixed>
     */
    private function smtpWithAuditBcc(array $smtp): array
    {
        $smtp['audit_bcc_email'] = self::TENANT_AUDIT_BCC_EMAIL;

        return $smtp;
    }

    /** @param array<string, mixed> $params */
    private function insertEmailLog(PDOStatement $statement, array $params): void
    {
        $statement->execute($params);
    }

    private function secondCopyUrl(string $baseUrl, string $token): string
    {
        return rtrim($baseUrl, '/') . '/boleto/?token=' . $token;
    }

    private function bundleUrl(string $baseUrl, string $token): string
    {
        return rtrim($baseUrl, '/') . '/boleto/pacote/?token=' . $token;
    }

    /** @param array<string, string> $vars */
    private function renderEmailVars(string $text, array $vars): string
    {
        $keys = array_map(static fn (string $key): string => '{' . $key . '}', array_keys($vars));

        return str_replace($keys, array_values($vars), $text);
    }

    /**
     * @param array<string, mixed> $boleto
     * @return array<string, string>
     */
    private function buildEmailVars(array $boleto, string $toName, string $secondCopyUrl, string $sindicato): array
    {
        $dueDateFormatted = '';
        if (!empty($boleto['due_date'])) {
            $dt = DateTimeImmutable::createFromFormat('Y-m-d', (string) $boleto['due_date']);
            $dueDateFormatted = $dt !== false ? $dt->format('d/m/Y') : (string) $boleto['due_date'];
        }
        $amountFormatted = number_format((float) ($boleto['amount_original'] ?? 0), 2, ',', '.');

        return [
            'contribuinte' => $toName ?: (string) ($boleto['razao_social'] ?? ''),
            'cnpj' => (string) ($boleto['cnpj'] ?? ''),
            'protocolo' => (string) ($boleto['protocol'] ?? ''),
            'vencimento' => $dueDateFormatted,
            'valor' => 'R$ ' . $amountFormatted,
            'exercicio' => (string) ($boleto['exercise_year'] ?? ''),
            'tipo_contribuicao' => (string) ($boleto['contribution_type_description'] ?? ''),
            'sindicato' => $sindicato,
            'link_segunda_via' => $secondCopyUrl,
        ];
    }

    /**
     * @param array<string, string> $vars
     */
    private function buildEmailHtml(array $vars, string $introText, string $buttonLabel, string $signatureText): string
    {
        $e = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $introHtml = $introText !== '' ? '<p>' . nl2br($e($introText)) . '</p>' : '';
        $signatureHtml = $signatureText !== '' ? '<p>' . nl2br($e($signatureText)) . '</p>' : '';

        return '<!doctype html><html><head><meta charset="utf-8"></head>'
            . '<body style="font-family:Arial,sans-serif;color:#333;max-width:600px;margin:0 auto;padding:24px">'
            . '<p>Prezado(a) <strong>' . $e($vars['contribuinte']) . '</strong>,</p>'
            . $introHtml
            . '<table style="border-collapse:collapse;width:100%;margin:16px 0">'
            . '<tr><td style="padding:6px 8px;border:1px solid #ddd;font-weight:bold">Protocolo</td>'
            . '<td style="padding:6px 8px;border:1px solid #ddd">' . $e($vars['protocolo']) . '</td></tr>'
            . '<tr><td style="padding:6px 8px;border:1px solid #ddd;font-weight:bold">Vencimento</td>'
            . '<td style="padding:6px 8px;border:1px solid #ddd">' . $e($vars['vencimento']) . '</td></tr>'
            . '<tr><td style="padding:6px 8px;border:1px solid #ddd;font-weight:bold">Valor</td>'
            . '<td style="padding:6px 8px;border:1px solid #ddd">' . $e($vars['valor']) . '</td></tr>'
            . '</table>'
            . '<p><a href="' . $e($vars['link_segunda_via']) . '" style="display:inline-block;padding:10px 20px;background:#F97316;color:#fff;text-decoration:none;border-radius:4px">'
            . $e($buttonLabel)
            . '</a></p>'
            . $signatureHtml
            . '<p style="color:#888;font-size:12px">Este link é válido para impressão da segunda via com encargos atualizados na data de acesso.</p>'
            . '</body></html>';
    }

    /** @param array<int, array{boleto:array<string,mixed>,vars:array<string,string>,url:string}> $items */
    private function buildConsolidatedBoletoEmailHtml(
        string $toName,
        string $introText,
        string $buttonLabel,
        string $signatureText,
        array $items
    ): string {
        $e = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $introHtml = $introText !== '' ? '<p>' . nl2br($e($introText)) . '</p>' : '';
        $signatureHtml = $signatureText !== '' ? '<p>' . nl2br($e($signatureText)) . '</p>' : '';
        $rows = '';

        foreach ($items as $item) {
            $vars = $item['vars'];
            $rows .= '<tr>'
                . '<td style="padding:6px 8px;border:1px solid #ddd">' . $e((string) ($vars['contribuinte'] ?? '')) . '</td>'
                . '<td style="padding:6px 8px;border:1px solid #ddd">' . $e((string) ($vars['cnpj'] ?? '')) . '</td>'
                . '<td style="padding:6px 8px;border:1px solid #ddd">' . $e((string) ($vars['protocolo'] ?? '')) . '</td>'
                . '<td style="padding:6px 8px;border:1px solid #ddd">' . $e((string) ($vars['vencimento'] ?? '')) . '</td>'
                . '<td style="padding:6px 8px;border:1px solid #ddd">' . $e((string) ($vars['valor'] ?? '')) . '</td>'
                . '<td style="padding:6px 8px;border:1px solid #ddd"><a href="' . $e((string) $item['url']) . '">' . $e($buttonLabel) . '</a></td>'
                . '</tr>';
        }

        return '<!doctype html><html><head><meta charset="utf-8"></head>'
            . '<body style="font-family:Arial,sans-serif;color:#333;max-width:860px;margin:0 auto;padding:24px">'
            . '<p>Prezado(a) <strong>' . $e($toName) . '</strong>,</p>'
            . $introHtml
            . '<p>Segue a relação de boletos disponíveis para os contribuintes vinculados a este escritório.</p>'
            . '<table style="border-collapse:collapse;width:100%;margin:16px 0;font-size:13px">'
            . '<thead><tr>'
            . '<th style="padding:6px 8px;border:1px solid #ddd;text-align:left">Contribuinte</th>'
            . '<th style="padding:6px 8px;border:1px solid #ddd;text-align:left">CNPJ</th>'
            . '<th style="padding:6px 8px;border:1px solid #ddd;text-align:left">Protocolo</th>'
            . '<th style="padding:6px 8px;border:1px solid #ddd;text-align:left">Vencimento</th>'
            . '<th style="padding:6px 8px;border:1px solid #ddd;text-align:left">Valor</th>'
            . '<th style="padding:6px 8px;border:1px solid #ddd;text-align:left">Segunda via</th>'
            . '</tr></thead><tbody>' . $rows . '</tbody></table>'
            . $signatureHtml
            . '<p style="color:#888;font-size:12px">Cada link é individual e válido para impressão da segunda via com encargos atualizados na data de acesso.</p>'
            . '</body></html>';
    }
}
