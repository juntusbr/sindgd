<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use PDO;

final class BoletoListRepository
{
    /**
     * @param array{status:string, overdue?:bool, exercise_year:int, contribution_type_id:int, company_id:int, accountant_id:int, billing_batch_id:int, created_date:string, bank_febraban?:string, include_caixa?:bool} $filters
     * @return array{rows: array<int, array<string, mixed>>, pagination: array{page:int, per_page:int, total:int, total_pages:int}}
     */
    public function paginatedList(int $tenantId, array $filters, int $page, int $perPage): array
    {
        $offset = ($page - 1) * $perPage;
        [$fromSql, $params] = $this->listBaseSql($tenantId, $filters);

        $pdo = Database::getInstance()->getConnection();
        $countStatement = $pdo->prepare('SELECT COUNT(*)' . $fromSql);
        $countStatement->execute($params);
        $total = (int) $countStatement->fetchColumn();

        $sql = 'SELECT boletos.id, boletos.protocol, boletos.nosso_numero,
                    boletos.contribution_type_id, boletos.exercise_year,
                    boletos.due_date, boletos.amount_original, boletos.amount_paid,
                    boletos.sitcs_net_credit_amount, boletos.sitcs_distribution_amount,
                    boletos.bank_fee, boletos.bank_fee_breakdown,
                    boletos.fine_amount, boletos.interest_amount, boletos.total_due_amount,
                    boletos.days_late, boletos.charges_calculated_at,
                    boletos.paid_at, boletos.payment_source, boletos.payment_notes,
                    boletos.voided_at, boletos.voided_by, boletos.void_reason,
                    boletos.voided_original_status,
                    boletos.billing_batch_id,
                    boletos.bank_registration_method, boletos.bank_account_id,
                    CASE
                        WHEN boletos.bank_registration_method = "api" THEN 1
                        WHEN COALESCE(boletos.bank_registration_method, "") = ""
                         AND COALESCE(boletos.nosso_numero, "") <> ""
                         AND EXISTS (
                             SELECT 1
                               FROM bank_api_credentials bac
                              WHERE bac.bank_account_id = boletos.bank_account_id
                                AND bac.provider IN ("sicoob_api", "bb_api", "caixa_sigcb")
                                AND bac.status IN ("configured", "testing", "active", "error")
                              LIMIT 1
                         ) THEN 1
                        ELSE 0
                    END AS is_api_registered,
                    boletos.pix_txid, boletos.pix_qr_code, boletos.pix_copy_paste,
                    boletos.pix_location_id, boletos.pix_status, boletos.pix_paid_at,
                    boletos.pix_end_to_end_id,
                    boletos.status, boletos.created_at,
                    companies.razao_social, companies.cnpj, companies.email_1, companies.email_2, companies.email_3,
                    COALESCE(
                        (SELECT ac.email FROM accountant_contacts ac
                         WHERE ac.accountant_id = companies.id_contador
                           AND ac.tenant_id = companies.tenant_id
                           AND ac.status = 1
                         ORDER BY ac.is_primary DESC, ac.id ASC LIMIT 1),
                        accountants.email
                    ) AS accountant_email,
                    accountants.email AS accountant_general_email,
                    (SELECT GROUP_CONCAT(ac.email ORDER BY ac.is_primary DESC, ac.id ASC SEPARATOR ",")
                     FROM accountant_contacts ac
                     WHERE ac.accountant_id = companies.id_contador
                       AND ac.tenant_id = companies.tenant_id
                       AND ac.status = 1
                       AND ac.email IS NOT NULL
                       AND ac.email <> "") AS accountant_contact_emails,
                    contribution_types.description AS contribution_type_description,
                    contribution_types.is_required_for_certificate,
                    contribution_rates.version AS rate_version,
                    contribution_rates.range_start AS rate_range_start,
                    contribution_rates.range_end AS rate_range_end,
                    contribution_rates.aliquot AS rate_aliquot,
                    bank_accounts.number AS bank_account_number,
                    bank_accounts.digit AS bank_account_digit,
                    bank_accounts.purpose AS bank_account_purpose,
                    bank_branches.code AS branch_code,
                    banks.code_febraban AS bank_code_febraban,
                    banks.name AS bank_name
                ' . $fromSql . '
                ORDER BY boletos.id DESC
                LIMIT :limit OFFSET :offset';
        $statement = $pdo->prepare($sql);
        foreach ($params as $key => $value) {
            $statement->bindValue(':' . $key, $value);
        }
        $statement->bindValue(':limit', $perPage, PDO::PARAM_INT);
        $statement->bindValue(':offset', $offset, PDO::PARAM_INT);
        $statement->execute();

        $rows = $statement->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as &$row) {
            $breakdown = json_decode((string) ($row['bank_fee_breakdown'] ?? ''), true);
            $row['bank_fee_breakdown'] = is_array($breakdown) ? $breakdown : null;
        }
        unset($row);

        return [
            'rows' => $rows,
            'pagination' => [
                'page' => $page,
                'per_page' => $perPage,
                'total' => $total,
                'total_pages' => max(1, (int) ceil($total / $perPage)),
            ],
        ];
    }

    /**
     * @param array{status:string, overdue?:bool, exercise_year:int, contribution_type_id:int, company_id:int, accountant_id:int, billing_batch_id:int, created_date:string, bank_febraban?:string, include_caixa?:bool} $filters
     * @return array{0:string, 1:array<string, int|string>}
     */
    private function listBaseSql(int $tenantId, array $filters): array
    {
        $fromSql = ' FROM boletos
                INNER JOIN companies ON companies.id = boletos.company_id
                    AND companies.tenant_id = boletos.tenant_id
                LEFT JOIN accountants ON accountants.id = companies.id_contador
                    AND accountants.tenant_id = companies.tenant_id
                    AND accountants.deleted_at IS NULL
                INNER JOIN contribution_types ON contribution_types.id = boletos.contribution_type_id
                    AND contribution_types.tenant_id = boletos.tenant_id
                LEFT JOIN contribution_rates ON contribution_rates.id = boletos.contribution_rate_id
                    AND contribution_rates.tenant_id = boletos.tenant_id
                INNER JOIN bank_accounts ON bank_accounts.id = boletos.bank_account_id
                    AND bank_accounts.tenant_id = boletos.tenant_id
                INNER JOIN bank_branches ON bank_branches.id = bank_accounts.branch_id
                    AND bank_branches.tenant_id = boletos.tenant_id
                INNER JOIN banks ON banks.id = bank_branches.bank_id
                    AND banks.tenant_id = boletos.tenant_id
                WHERE boletos.tenant_id = :tenant_id
                    AND boletos.deleted_at IS NULL';
        $params = ['tenant_id' => $tenantId];

        $febraban = (string) ($filters['bank_febraban'] ?? '');
        if ($febraban !== '') {
            $fromSql .= ' AND banks.code_febraban = :febraban_filter';
            $params['febraban_filter'] = $febraban;
        } elseif (($filters['include_caixa'] ?? false) !== true) {
            $fromSql .= ' AND banks.code_febraban != :febraban_caixa';
            $params['febraban_caixa'] = '104';
        }

        if ($filters['status'] !== '') {
            $fromSql .= ' AND boletos.status = :status';
            $params['status'] = $filters['status'];
        }

        if ($filters['overdue'] ?? false) {
            $fromSql .= ' AND boletos.due_date < CURDATE()';
        }

        if ($filters['exercise_year'] > 0) {
            $fromSql .= ' AND boletos.exercise_year = :exercise_year';
            $params['exercise_year'] = $filters['exercise_year'];
        }

        if ($filters['contribution_type_id'] > 0) {
            $fromSql .= ' AND boletos.contribution_type_id = :contribution_type_id';
            $params['contribution_type_id'] = $filters['contribution_type_id'];
        }

        if ($filters['company_id'] > 0) {
            $fromSql .= ' AND boletos.company_id = :company_id';
            $params['company_id'] = $filters['company_id'];
        }

        if ($filters['accountant_id'] > 0) {
            $fromSql .= ' AND companies.id_contador = :accountant_id';
            $params['accountant_id'] = $filters['accountant_id'];
        }

        if (($filters['billing_batch_id'] ?? 0) > 0) {
            $fromSql .= ' AND boletos.billing_batch_id = :billing_batch_id';
            $params['billing_batch_id'] = $filters['billing_batch_id'];
        }

        if (($filters['created_date'] ?? '') !== '') {
            $fromSql .= ' AND DATE(boletos.created_at) = :created_date';
            $params['created_date'] = $filters['created_date'];
        }

        return [$fromSql, $params];
    }
}
