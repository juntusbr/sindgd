<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use PDO;

final class BoletoEmailRepository
{
    /**
     * @return array{
     *     default_subject:string,
     *     intro_text:?string,
     *     button_label:string,
     *     signature_text:?string,
     *     email_recipient:string,
     *     company_email_policy:string,
     *     accountant_email_policy:string,
     *     include_company_copy:int,
     *     send_grouped_pdf:int
     * }
     */
    public function settings(int $tenantId): array
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT default_subject, intro_text, button_label, signature_text, email_recipient,
                    company_email_policy, accountant_email_policy, include_company_copy, send_grouped_pdf
             FROM tenant_boleto_email_settings
             WHERE tenant_id = :tenant_id
             LIMIT 1'
        );
        $statement->execute(['tenant_id' => $tenantId]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);

        if ($row !== false) {
            return $row;
        }

        return [
            'default_subject' => 'Boleto de Contribuição — Vcto {vencimento}',
            'intro_text' => null,
            'button_label' => 'Visualizar / Imprimir Boleto',
            'signature_text' => null,
            'email_recipient' => 'company',
            'company_email_policy' => 'email_1',
            'accountant_email_policy' => 'primary',
            'include_company_copy' => 0,
            'send_grouped_pdf' => 0,
        ];
    }

    /**
     * @param array<string, mixed> $values
     */
    public function saveSettings(int $tenantId, array $values): void
    {
        Database::getInstance()->getConnection()->prepare(
            'INSERT INTO tenant_boleto_email_settings
                (tenant_id, default_subject, intro_text, button_label, signature_text, email_recipient,
                 company_email_policy, accountant_email_policy, include_company_copy, send_grouped_pdf, updated_by)
             VALUES
                (:tenant_id, :default_subject, :intro_text, :button_label, :signature_text, :email_recipient,
                 :company_email_policy, :accountant_email_policy, :include_company_copy, :send_grouped_pdf, :updated_by)
             ON DUPLICATE KEY UPDATE
                default_subject = VALUES(default_subject),
                intro_text = VALUES(intro_text),
                button_label = VALUES(button_label),
                signature_text = VALUES(signature_text),
                email_recipient = VALUES(email_recipient),
                company_email_policy = VALUES(company_email_policy),
                accountant_email_policy = VALUES(accountant_email_policy),
                include_company_copy = VALUES(include_company_copy),
                send_grouped_pdf = VALUES(send_grouped_pdf),
                updated_by = VALUES(updated_by)'
        )->execute([
            'tenant_id' => $tenantId,
            'default_subject' => $values['default_subject'],
            'intro_text' => $values['intro_text'],
            'button_label' => $values['button_label'],
            'signature_text' => $values['signature_text'],
            'email_recipient' => $values['email_recipient'],
            'company_email_policy' => $values['company_email_policy'],
            'accountant_email_policy' => $values['accountant_email_policy'],
            'include_company_copy' => $values['include_company_copy'],
            'send_grouped_pdf' => $values['send_grouped_pdf'],
            'updated_by' => $values['updated_by'],
        ]);
    }

    /**
     * @return array<int, string>
     */
    public function variables(): array
    {
        return [
            '{contribuinte}', '{protocolo}', '{vencimento}', '{valor}',
            '{exercicio}', '{cnpj}', '{tipo_contribuicao}', '{sindicato}', '{link_segunda_via}',
        ];
    }

    public function batchLimit(int $tenantId, int $defaultLimit = 300): int
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT boleto_email_batch_limit
             FROM tenant_smtp_settings
             WHERE tenant_id = :tenant_id
             LIMIT 1'
        );
        $statement->execute(['tenant_id' => $tenantId]);
        $limit = (int) ($statement->fetchColumn() ?: $defaultLimit);

        return max(1, min(2000, $limit));
    }

    /**
     * Textos próprios por tipo. A chave é contribution_type_id.
     * Tipos sem linha não entram: o envio cai no template padrão.
     *
     * @return array<int, array{default_subject:string, intro_text:?string, button_label:string, signature_text:?string}>
     */
    public function typeTemplatesById(int $tenantId): array
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT contribution_type_id, default_subject, intro_text, button_label, signature_text
             FROM tenant_boleto_email_type_templates
             WHERE tenant_id = :tenant_id'
        );
        $statement->execute(['tenant_id' => $tenantId]);
        $map = [];
        foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $map[(int) $row['contribution_type_id']] = [
                'default_subject' => (string) $row['default_subject'],
                'intro_text' => $row['intro_text'] !== null ? (string) $row['intro_text'] : null,
                'button_label' => (string) $row['button_label'],
                'signature_text' => $row['signature_text'] !== null ? (string) $row['signature_text'] : null,
            ];
        }

        return $map;
    }

    /**
     * Tipos ativos e, se já houver texto próprio, tipos inativos ainda referenciados.
     *
     * @return array<int, array<string, mixed>>
     */
    public function typeTemplateCatalog(int $tenantId): array
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT contribution_types.id AS contribution_type_id,
                    contribution_types.description,
                    contribution_types.category,
                    contribution_types.status,
                    templates.default_subject,
                    templates.intro_text,
                    templates.button_label,
                    templates.signature_text
             FROM contribution_types
             LEFT JOIN tenant_boleto_email_type_templates templates
                ON templates.tenant_id = contribution_types.tenant_id
               AND templates.contribution_type_id = contribution_types.id
             WHERE contribution_types.tenant_id = :tenant_id
               AND (contribution_types.status = 1 OR templates.contribution_type_id IS NOT NULL)
             ORDER BY contribution_types.status DESC, contribution_types.description ASC, contribution_types.id ASC'
        );
        $statement->execute(['tenant_id' => $tenantId]);
        $rows = [];
        foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $hasTemplate = $row['default_subject'] !== null && trim((string) $row['default_subject']) !== '';
            $rows[] = [
                'contribution_type_id' => (int) $row['contribution_type_id'],
                'description' => (string) $row['description'],
                'category' => $row['category'] !== null ? (string) $row['category'] : null,
                'status' => (int) $row['status'],
                'has_template' => $hasTemplate ? 1 : 0,
                'default_subject' => $hasTemplate ? (string) $row['default_subject'] : null,
                'intro_text' => $hasTemplate && $row['intro_text'] !== null ? (string) $row['intro_text'] : null,
                'button_label' => $hasTemplate ? (string) $row['button_label'] : null,
                'signature_text' => $hasTemplate && $row['signature_text'] !== null ? (string) $row['signature_text'] : null,
            ];
        }

        return $rows;
    }

    public function tenantOwnsContributionType(int $tenantId, int $contributionTypeId): bool
    {
        if ($contributionTypeId <= 0) {
            return false;
        }

        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT 1
             FROM contribution_types
             WHERE id = :id AND tenant_id = :tenant_id
             LIMIT 1'
        );
        $statement->execute([
            'id' => $contributionTypeId,
            'tenant_id' => $tenantId,
        ]);

        return $statement->fetchColumn() !== false;
    }

    /**
     * @param array{default_subject:string, intro_text:?string, button_label:string, signature_text:?string, updated_by:int} $values
     */
    public function saveTypeTemplate(int $tenantId, int $contributionTypeId, array $values): void
    {
        Database::getInstance()->getConnection()->prepare(
            'INSERT INTO tenant_boleto_email_type_templates
                (tenant_id, contribution_type_id, default_subject, intro_text, button_label, signature_text, updated_by)
             VALUES
                (:tenant_id, :contribution_type_id, :default_subject, :intro_text, :button_label, :signature_text, :updated_by)
             ON DUPLICATE KEY UPDATE
                default_subject = VALUES(default_subject),
                intro_text = VALUES(intro_text),
                button_label = VALUES(button_label),
                signature_text = VALUES(signature_text),
                updated_by = VALUES(updated_by)'
        )->execute([
            'tenant_id' => $tenantId,
            'contribution_type_id' => $contributionTypeId,
            'default_subject' => $values['default_subject'],
            'intro_text' => $values['intro_text'],
            'button_label' => $values['button_label'],
            'signature_text' => $values['signature_text'],
            'updated_by' => $values['updated_by'],
        ]);
    }

    public function deleteTypeTemplate(int $tenantId, int $contributionTypeId): void
    {
        Database::getInstance()->getConnection()->prepare(
            'DELETE FROM tenant_boleto_email_type_templates
             WHERE tenant_id = :tenant_id AND contribution_type_id = :contribution_type_id'
        )->execute([
            'tenant_id' => $tenantId,
            'contribution_type_id' => $contributionTypeId,
        ]);
    }

    /**
     * @param array{status:string, exercise_year:int, contribution_type_id:int, company_id:int, accountant_id:int, city_id?:int} $filters
     * @return array<int, array<string, mixed>>
     */
    public function batchCandidates(int $tenantId, array $filters, int $limit): array
    {
        $limit = max(1, min(10000, $limit));
        $sql = "SELECT boletos.id, boletos.protocol, boletos.due_date, boletos.amount_original,
                    boletos.exercise_year, boletos.contribution_type_id,
                    companies.id AS company_id,
                    accountants.id AS accountant_id,
                    accountants.name AS accountant_name,
                    accountants.status AS accountant_status,
                    companies.razao_social, companies.email_1, companies.email_2, companies.email_3, companies.cnpj,
                    accountants.email AS accountant_general_email,
                    (SELECT GROUP_CONCAT(ac.email ORDER BY ac.is_primary DESC, ac.id ASC SEPARATOR ',')
                     FROM accountant_contacts ac
                     WHERE ac.accountant_id = companies.id_contador
                       AND ac.tenant_id = companies.tenant_id
                       AND ac.status = 1
                       AND ac.email IS NOT NULL
                       AND ac.email <> '') AS accountant_contact_emails,
                    contribution_types.description AS contribution_type_description
                FROM boletos
                INNER JOIN companies ON companies.id = boletos.company_id
                    AND companies.tenant_id = boletos.tenant_id
                LEFT JOIN accountants ON accountants.id = companies.id_contador
                    AND accountants.tenant_id = companies.tenant_id
                    AND accountants.deleted_at IS NULL
                LEFT JOIN contribution_types ON contribution_types.id = boletos.contribution_type_id
                    AND contribution_types.tenant_id = boletos.tenant_id
                INNER JOIN bank_accounts ba ON ba.id = boletos.bank_account_id
                    AND ba.tenant_id = boletos.tenant_id
                INNER JOIN bank_branches bb ON bb.id = ba.branch_id
                    AND bb.tenant_id = boletos.tenant_id
                INNER JOIN banks bk ON bk.id = bb.bank_id
                    AND bk.tenant_id = boletos.tenant_id
                WHERE boletos.tenant_id = :tenant_id
                  AND boletos.deleted_at IS NULL
                  AND boletos.status IN ('open', 'partial')";
        $sql .= ' AND companies.deleted_at IS NULL';
        $params = ['tenant_id' => $tenantId];

        $febraban = (string) ($filters['bank_febraban'] ?? '');
        if ($febraban !== '') {
            $sql .= ' AND bk.code_febraban = :febraban_filter';
            $params['febraban_filter'] = $febraban;
        }

        if ($filters['exercise_year'] > 0) {
            $sql .= ' AND boletos.exercise_year = :exercise_year';
            $params['exercise_year'] = $filters['exercise_year'];
        }

        if ($filters['contribution_type_id'] > 0) {
            $sql .= ' AND boletos.contribution_type_id = :contribution_type_id';
            $params['contribution_type_id'] = $filters['contribution_type_id'];
        }

        if ($filters['company_id'] > 0) {
            $sql .= ' AND boletos.company_id = :company_id';
            $params['company_id'] = $filters['company_id'];
        }

        if (($filters['accountant_id'] ?? 0) > 0) {
            $sql .= ' AND companies.id_contador = :accountant_id';
            $params['accountant_id'] = (int) $filters['accountant_id'];
        }

        if (($filters['city_id'] ?? 0) > 0) {
            $sql .= ' AND companies.city_id = :city_id';
            $params['city_id'] = (int) $filters['city_id'];
        }

        $sql .= ' ORDER BY boletos.id ASC LIMIT :limit';
        $statement = Database::getInstance()->getConnection()->prepare($sql);
        foreach ($params as $key => $value) {
            $statement->bindValue(':' . $key, $value);
        }
        $statement->bindValue(':limit', $limit, PDO::PARAM_INT);
        $statement->execute();

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Prefixos de erro SMTP temporários que permitem nova tentativa manual. */
    public const RETRYABLE_ERROR_PREFIXES = [
        'O provedor SMTP recusou ou adiou',
        'O servidor SMTP não respondeu dentro do tempo limite',
        'Falha ao conectar ao servidor SMTP',
    ];

    /**
     * Retorna o log de falha elegível para retry (falhou por erro temporário, há mais de 1h,
     * sem envio posterior do mesmo boleto) ou null.
     *
     * @return array<string, mixed>|null
     */
    public function findRetryableFailure(int $tenantId, int $logId): ?array
    {
        $like = implode(' OR ', array_map(
            static fn (int $i): string => "bel.error_message LIKE :p{$i}",
            array_keys(self::RETRYABLE_ERROR_PREFIXES)
        ));
        $statement = Database::getInstance()->getConnection()->prepare(
            "SELECT bel.id, bel.boleto_id, bel.recipient_name
             FROM boleto_email_logs bel
             WHERE bel.id = :id AND bel.tenant_id = :tenant_id
               AND bel.status = 'failed'
               AND ({$like})
               AND bel.created_at <= DATE_SUB(NOW(), INTERVAL 1 HOUR)
               AND NOT EXISTS (SELECT 1 FROM boleto_email_logs later
                               WHERE later.tenant_id = bel.tenant_id AND later.boleto_id = bel.boleto_id
                                 AND later.id > bel.id)
             LIMIT 1"
        );
        $statement->bindValue(':id', $logId, PDO::PARAM_INT);
        $statement->bindValue(':tenant_id', $tenantId, PDO::PARAM_INT);
        foreach (self::RETRYABLE_ERROR_PREFIXES as $i => $prefix) {
            $statement->bindValue(":p{$i}", $prefix . '%');
        }
        $statement->execute();
        $row = $statement->fetch(PDO::FETCH_ASSOC);

        return $row === false ? null : $row;
    }

    /**
     * Histórico paginado de envios. Filtros vazios devolvem a página pedida, sem teto cego.
     *
     * @param array<string, mixed> $filters
     * @return array{rows: array<int, array<string, mixed>>, total: int, page: int, per_page: int}
     */
    public function history(int $tenantId, array $filters = []): array
    {
        $perPage = (int) ($filters['per_page'] ?? 50);
        if ($perPage < 1) {
            $perPage = 50;
        }
        $perPage = min(100, $perPage);
        $page = max(1, (int) ($filters['page'] ?? 1));

        [$where, $params] = $this->historyConditions($tenantId, $filters);
        $from = "FROM boleto_email_logs bel
             INNER JOIN boletos ON boletos.id = bel.boleto_id
                AND boletos.tenant_id = bel.tenant_id
             INNER JOIN companies ON companies.id = boletos.company_id
                AND companies.tenant_id = boletos.tenant_id
             LEFT JOIN accountants ON accountants.id = companies.id_contador
                AND accountants.tenant_id = companies.tenant_id
                AND accountants.deleted_at IS NULL
             WHERE {$where}";

        $connection = Database::getInstance()->getConnection();
        $count = $connection->prepare("SELECT COUNT(*) {$from}");
        foreach ($params as $key => $value) {
            $count->bindValue(':' . $key, $value);
        }
        $count->execute();
        $total = (int) $count->fetchColumn();
        $totalPages = $total > 0 ? (int) ceil($total / $perPage) : 1;
        if ($page > $totalPages) {
            $page = $totalPages;
        }
        $offset = ($page - 1) * $perPage;

        $statement = $connection->prepare(
            "SELECT bel.id, bel.boleto_id, bel.recipient_email_masked, bel.recipient_name,
                    bel.subject, bel.status, bel.error_message, bel.message_id, bel.created_at,
                    boletos.protocol, companies.razao_social,
                    accountants.name AS accountant_name,
                    (bel.created_at <= DATE_SUB(NOW(), INTERVAL 1 HOUR)) AS retry_ready,
                    EXISTS (SELECT 1 FROM boleto_email_logs later
                            WHERE later.tenant_id = bel.tenant_id AND later.boleto_id = bel.boleto_id
                              AND later.id > bel.id) AS has_later_log
             {$from}
             ORDER BY bel.created_at DESC, bel.id DESC
             LIMIT :limit OFFSET :offset"
        );
        foreach ($params as $key => $value) {
            $statement->bindValue(':' . $key, $value);
        }
        $statement->bindValue(':limit', $perPage, PDO::PARAM_INT);
        $statement->bindValue(':offset', $offset, PDO::PARAM_INT);
        $statement->execute();

        return [
            'rows' => $statement->fetchAll(PDO::FETCH_ASSOC),
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
        ];
    }

    public const HISTORY_PRINT_MAX_ROWS = 5000;

    /**
     * Todas as linhas do histórico para impressão (sem paginação), com teto de segurança.
     *
     * @param array<string, mixed> $filters
     * @return array{rows: array<int, array<string, mixed>>, total: int, truncated: bool}
     */
    public function historyForPrint(int $tenantId, array $filters = []): array
    {
        [$where, $params] = $this->historyConditions($tenantId, $filters);
        $from = "FROM boleto_email_logs bel
             INNER JOIN boletos ON boletos.id = bel.boleto_id
                AND boletos.tenant_id = bel.tenant_id
             INNER JOIN companies ON companies.id = boletos.company_id
                AND companies.tenant_id = boletos.tenant_id
             LEFT JOIN accountants ON accountants.id = companies.id_contador
                AND accountants.tenant_id = companies.tenant_id
                AND accountants.deleted_at IS NULL
             WHERE {$where}";

        $connection = Database::getInstance()->getConnection();
        $count = $connection->prepare("SELECT COUNT(*) {$from}");
        foreach ($params as $key => $value) {
            $count->bindValue(':' . $key, $value);
        }
        $count->execute();
        $total = (int) $count->fetchColumn();
        $limit = self::HISTORY_PRINT_MAX_ROWS;

        $statement = $connection->prepare(
            "SELECT bel.id, bel.boleto_id, bel.recipient_email_masked, bel.recipient_name,
                    bel.subject, bel.status, bel.error_message, bel.message_id, bel.created_at,
                    boletos.protocol, companies.razao_social,
                    accountants.name AS accountant_name
             {$from}
             ORDER BY bel.created_at DESC, bel.id DESC
             LIMIT :limit"
        );
        foreach ($params as $key => $value) {
            $statement->bindValue(':' . $key, $value);
        }
        $statement->bindValue(':limit', $limit, PDO::PARAM_INT);
        $statement->execute();

        return [
            'rows' => $statement->fetchAll(PDO::FETCH_ASSOC),
            'total' => $total,
            'truncated' => $total > $limit,
        ];
    }

    /**
     * @param array<string, mixed> $filters
     * @return array{0: string, 1: array<string, int|string>}
     */
    private function historyConditions(int $tenantId, array $filters): array
    {
        $where = ['bel.tenant_id = :tenant_id'];
        $params = ['tenant_id' => $tenantId];

        $boletoId = (int) ($filters['boleto_id'] ?? 0);
        if ($boletoId > 0) {
            $where[] = 'bel.boleto_id = :boleto_id';
            $params['boleto_id'] = $boletoId;
        }

        $accountantId = (int) ($filters['accountant_id'] ?? 0);
        if ($accountantId > 0) {
            $where[] = 'companies.id_contador = :accountant_id';
            $params['accountant_id'] = $accountantId;
        }

        $companyId = (int) ($filters['company_id'] ?? 0);
        if ($companyId > 0) {
            $where[] = 'boletos.company_id = :company_id';
            $params['company_id'] = $companyId;
        }

        $status = (string) ($filters['status'] ?? '');
        if (in_array($status, ['sent', 'failed'], true)) {
            $where[] = 'bel.status = :status';
            $params['status'] = $status;
            if ($status === 'failed') {
                // Falha já resolvida por um envio posterior bem-sucedido do mesmo boleto não é pendência.
                $where[] = "NOT EXISTS (SELECT 1 FROM boleto_email_logs resolved
                    WHERE resolved.tenant_id = bel.tenant_id AND resolved.boleto_id = bel.boleto_id
                      AND resolved.status = 'sent' AND resolved.id > bel.id)";
            }
        }

        $dateFrom = (string) ($filters['date_from'] ?? '');
        if ($this->isHistoryDate($dateFrom)) {
            $where[] = 'bel.created_at >= :date_from';
            $params['date_from'] = $dateFrom . ' 00:00:00';
        }

        $dateTo = (string) ($filters['date_to'] ?? '');
        if ($this->isHistoryDate($dateTo)) {
            $exclusive = \DateTimeImmutable::createFromFormat('!Y-m-d', $dateTo);
            if ($exclusive instanceof \DateTimeImmutable) {
                $where[] = 'bel.created_at < :date_to_exclusive';
                $params['date_to_exclusive'] = $exclusive->modify('+1 day')->format('Y-m-d') . ' 00:00:00';
            }
        }

        $exerciseYear = (int) ($filters['exercise_year'] ?? 0);
        if ($exerciseYear > 0) {
            $where[] = 'boletos.exercise_year = :exercise_year';
            $params['exercise_year'] = $exerciseYear;
        }

        $contributionTypeId = (int) ($filters['contribution_type_id'] ?? 0);
        if ($contributionTypeId > 0) {
            $where[] = 'boletos.contribution_type_id = :contribution_type_id';
            $params['contribution_type_id'] = $contributionTypeId;
        }

        return [implode(' AND ', $where), $params];
    }

    private function isHistoryDate(string $value): bool
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            return false;
        }

        $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return $parsed instanceof \DateTimeImmutable && $parsed->format('Y-m-d') === $value;
    }
}
