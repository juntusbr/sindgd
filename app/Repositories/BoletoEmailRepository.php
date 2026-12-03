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
     * @param array{status:string, exercise_year:int, contribution_type_id:int, company_id:int, accountant_id:int} $filters
     * @return array<int, array<string, mixed>>
     */
    public function batchCandidates(int $tenantId, array $filters, int $limit): array
    {
        $limit = max(1, min(2000, $limit));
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

        $sql .= ' ORDER BY boletos.id ASC LIMIT :limit';
        $statement = Database::getInstance()->getConnection()->prepare($sql);
        foreach ($params as $key => $value) {
            $statement->bindValue(':' . $key, $value);
        }
        $statement->bindValue(':limit', $limit, PDO::PARAM_INT);
        $statement->execute();

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function history(int $tenantId, int $boletoId = 0, int $limit = 100): array
    {
        $limit = max(1, min(500, $limit));
        $where = 'bel.tenant_id = :tenant_id';
        $params = ['tenant_id' => $tenantId];

        if ($boletoId > 0) {
            $where .= ' AND bel.boleto_id = :boleto_id';
            $params['boleto_id'] = $boletoId;
        }

        $statement = Database::getInstance()->getConnection()->prepare(
            "SELECT bel.id, bel.boleto_id, bel.recipient_email_masked, bel.recipient_name,
                    bel.subject, bel.status, bel.error_message, bel.message_id, bel.created_at,
                    boletos.protocol, companies.razao_social
             FROM boleto_email_logs bel
             INNER JOIN boletos ON boletos.id = bel.boleto_id
                AND boletos.tenant_id = bel.tenant_id
             INNER JOIN companies ON companies.id = boletos.company_id
                AND companies.tenant_id = boletos.tenant_id
             WHERE {$where}
             ORDER BY bel.created_at DESC
             LIMIT :limit"
        );

        foreach ($params as $key => $value) {
            $statement->bindValue(':' . $key, $value);
        }
        $statement->bindValue(':limit', $limit, PDO::PARAM_INT);
        $statement->execute();

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }
}
