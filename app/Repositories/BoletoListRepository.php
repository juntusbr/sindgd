<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use App\Services\CaixaSitcsBarcodeService;
use PDO;

final class BoletoListRepository
{
    private const SIGCB_DV_SCAN_LIMIT = 5000;

    /**
     * @param array{status:string, overdue?:bool, exercise_year:int, contribution_type_id:int, company_id:int, accountant_id:int, city_id:int, billing_batch_id:int, created_date:string, bank_febraban?:string, include_caixa?:bool, barcode_dv_geral?:string} $filters
     * @return array{rows: array<int, array<string, mixed>>, pagination: array{page:int, per_page:int, total:int, total_pages:int}, meta?: array<string, mixed>}
     */
    public function paginatedList(int $tenantId, array $filters, int $page, int $perPage): array
    {
        $filters = $this->normalizeListFilters($filters);
        $dvFilter = (string) ($filters['barcode_dv_geral'] ?? '');
        if (preg_match('/^[0-9]$/', $dvFilter) === 1) {
            return $this->paginatedListBySigcbDvGeral($tenantId, $filters, $page, $perPage, $dvFilter);
        }

        $offset = ($page - 1) * $perPage;
        [$fromSql, $params] = $this->listBaseSql($tenantId, $filters);

        $pdo = Database::getInstance()->getConnection();
        $countStatement = $pdo->prepare('SELECT COUNT(*)' . $fromSql);
        $countStatement->execute($params);
        $total = (int) $countStatement->fetchColumn();

        $sql = 'SELECT boletos.id, boletos.protocol, boletos.nosso_numero,
                    boletos.contribution_type_id, boletos.exercise_year,
                    boletos.due_date, boletos.installment_number, boletos.installment_count,
                    boletos.amount_original, boletos.amount_paid,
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
                    companies.razao_social, companies.cnpj, companies.capital_social,
                    companies.email_1, companies.email_2, companies.email_3,
                    COALESCE(
                        (SELECT ac.email FROM accountant_contacts ac
                         WHERE ac.accountant_id = companies.id_contador
                           AND ac.tenant_id = companies.tenant_id
                           AND ac.status = 1
                         ORDER BY ac.is_primary DESC, ac.id ASC LIMIT 1),
                        accountants.email
                    ) AS accountant_email,
                    accountants.name AS accountant_name,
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
                    banks.name AS bank_name,
                    CASE
                        WHEN LENGTH(TRIM(boletos.codigo_barras)) >= 5 THEN SUBSTRING(boletos.codigo_barras, 5, 1)
                        ELSE NULL
                    END AS sigcb_dv_geral,
                    (SELECT rf.batch_number
                       FROM cnab_remittance_items ri
                      INNER JOIN cnab_remittance_files rf
                              ON rf.id = ri.remittance_file_id
                             AND rf.tenant_id = ri.tenant_id
                      WHERE ri.boleto_id = boletos.id
                        AND ri.tenant_id = boletos.tenant_id
                        AND boletos.bank_registration_method = "caixa_sitcs"
                        AND (boletos.nosso_numero IS NULL OR boletos.nosso_numero = "")
                      ORDER BY rf.id DESC
                      LIMIT 1) AS sitcs_pending_remittance_batch,
                    (SELECT rf.created_at
                       FROM cnab_remittance_items ri
                      INNER JOIN cnab_remittance_files rf
                              ON rf.id = ri.remittance_file_id
                             AND rf.tenant_id = ri.tenant_id
                      WHERE ri.boleto_id = boletos.id
                        AND ri.tenant_id = boletos.tenant_id
                        AND boletos.bank_registration_method = "caixa_sitcs"
                        AND (boletos.nosso_numero IS NULL OR boletos.nosso_numero = "")
                      ORDER BY rf.id DESC
                      LIMIT 1) AS sitcs_pending_remittance_at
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
     * @param array{status:string, overdue?:bool, exercise_year:int, contribution_type_id:int, company_id:int, accountant_id:int, city_id:int, billing_batch_id:int, created_date:string, bank_febraban?:string, include_caixa?:bool} $filters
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

        if (($filters['city_id'] ?? 0) > 0) {
            $fromSql .= ' AND companies.city_id = :city_id';
            $params['city_id'] = (int) $filters['city_id'];
        }

        if (($filters['billing_batch_id'] ?? 0) > 0) {
            $fromSql .= ' AND boletos.billing_batch_id = :billing_batch_id';
            $params['billing_batch_id'] = $filters['billing_batch_id'];
        }

        if (($filters['created_date'] ?? '') !== '') {
            $fromSql .= ' AND DATE(boletos.created_at) = :created_date';
            $params['created_date'] = $filters['created_date'];
        }

        $dvFilter = (string) ($filters['barcode_dv_geral'] ?? '');
        if ($dvFilter === 'none') {
            $fromSql .= ' AND (
                boletos.codigo_barras IS NULL
                OR TRIM(boletos.codigo_barras) = ""
                OR LENGTH(TRIM(boletos.codigo_barras)) < 5
            )';
        }

        return [$fromSql, $params];
    }

    /**
     * @param array<string, mixed> $filters
     * @return array{rows: array<int, array<string, mixed>>, pagination: array{page:int, per_page:int, total:int, total_pages:int}, meta: array<string, mixed>}
     */
    private function paginatedListBySigcbDvGeral(int $tenantId, array $filters, int $page, int $perPage, string $dvFilter): array
    {
        $filtersForSql = $filters;
        $filtersForSql['barcode_dv_geral'] = '';
        [$fromSql, $params] = $this->listBaseSql($tenantId, $filtersForSql);

        $pdo = Database::getInstance()->getConnection();
        $sql = 'SELECT boletos.id, boletos.protocol, boletos.nosso_numero,
                    boletos.codigo_barras,
                    boletos.contribution_type_id, boletos.exercise_year,
                    boletos.due_date, boletos.installment_number, boletos.installment_count,
                    boletos.amount_original, boletos.amount_paid,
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
                    companies.razao_social, companies.cnpj, companies.capital_social,
                    companies.email_1, companies.email_2, companies.email_3,
                    COALESCE(
                        (SELECT ac.email FROM accountant_contacts ac
                         WHERE ac.accountant_id = companies.id_contador
                           AND ac.tenant_id = companies.tenant_id
                           AND ac.status = 1
                         ORDER BY ac.is_primary DESC, ac.id ASC LIMIT 1),
                        accountants.email
                    ) AS accountant_email,
                    accountants.name AS accountant_name,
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
                    bank_accounts.agreement_code AS bank_agreement_code,
                    bank_accounts.purpose AS bank_account_purpose,
                    bank_branches.code AS branch_code,
                    banks.code_febraban AS bank_code_febraban,
                    banks.name AS bank_name,
                    (SELECT rf.batch_number
                       FROM cnab_remittance_items ri
                      INNER JOIN cnab_remittance_files rf
                              ON rf.id = ri.remittance_file_id
                             AND rf.tenant_id = ri.tenant_id
                      WHERE ri.boleto_id = boletos.id
                        AND ri.tenant_id = boletos.tenant_id
                        AND boletos.bank_registration_method = "caixa_sitcs"
                        AND (boletos.nosso_numero IS NULL OR boletos.nosso_numero = "")
                      ORDER BY rf.id DESC
                      LIMIT 1) AS sitcs_pending_remittance_batch,
                    (SELECT rf.created_at
                       FROM cnab_remittance_items ri
                      INNER JOIN cnab_remittance_files rf
                              ON rf.id = ri.remittance_file_id
                             AND rf.tenant_id = ri.tenant_id
                      WHERE ri.boleto_id = boletos.id
                        AND ri.tenant_id = boletos.tenant_id
                        AND boletos.bank_registration_method = "caixa_sitcs"
                        AND (boletos.nosso_numero IS NULL OR boletos.nosso_numero = "")
                      ORDER BY rf.id DESC
                      LIMIT 1) AS sitcs_pending_remittance_at
                ' . $fromSql . '
                ORDER BY boletos.id DESC
                LIMIT ' . self::SIGCB_DV_SCAN_LIMIT;

        $statement = $pdo->prepare($sql);
        $statement->execute($params);
        $scanned = $statement->fetchAll(PDO::FETCH_ASSOC);

        $matched = [];
        foreach ($scanned as $row) {
            $dv = $this->sigcbDvGeralForRow($row);
            if ($dv !== $dvFilter) {
                continue;
            }
            unset($row['bank_agreement_code'], $row['codigo_barras']);
            $row['sigcb_dv_geral'] = $dv;
            $breakdown = json_decode((string) ($row['bank_fee_breakdown'] ?? ''), true);
            $row['bank_fee_breakdown'] = is_array($breakdown) ? $breakdown : null;
            $matched[] = $row;
        }

        $total = count($matched);
        $offset = ($page - 1) * $perPage;
        $rows = array_slice($matched, $offset, $perPage);

        return [
            'rows' => $rows,
            'pagination' => [
                'page' => $page,
                'per_page' => $perPage,
                'total' => $total,
                'total_pages' => max(1, (int) ceil($total / $perPage)),
            ],
            'meta' => [
                'sigcb_dv_scan_capped' => count($scanned) >= self::SIGCB_DV_SCAN_LIMIT,
                'sigcb_dv_scanned' => count($scanned),
            ],
        ];
    }

    /**
     * 4º campo da linha digitável SIGCB (DV geral do código de barras, posição 5).
     *
     * @param array<string, mixed> $row
     */
    private function sigcbDvGeralForRow(array $row): ?string
    {
        $barcode = preg_replace('/\D/', '', trim((string) ($row['codigo_barras'] ?? ''))) ?? '';
        if (strlen($barcode) >= 5) {
            return $barcode[4];
        }

        $nossoNumero = trim((string) ($row['nosso_numero'] ?? ''));
        if ($nossoNumero === '' || preg_match('/^0+$/', $nossoNumero) === 1) {
            return null;
        }

        $febraban = preg_replace('/\D/', '', (string) ($row['bank_code_febraban'] ?? '')) ?? '';
        if ($febraban !== '104') {
            return null;
        }

        $calculated = (new CaixaSitcsBarcodeService())->calculate(
            (string) ($row['bank_agreement_code'] ?? ''),
            $nossoNumero,
            (string) ($row['due_date'] ?? ''),
            (float) ($row['amount_original'] ?? 0)
        );
        $barcode = $calculated['codigo_barras'] ?? '';

        return strlen($barcode) >= 5 ? $barcode[4] : null;
    }

    /**
     * @param array<string, mixed> $filters
     * @return array{0:string, 1:array<string, int|string>}
     */
    public function filterFromSql(int $tenantId, array $filters): array
    {
        return $this->listBaseSql($tenantId, $this->normalizeListFilters($filters));
    }

    /**
     * Status ou vencida, sozinhos, não delimitam a exclusão das guias.
     *
     * @param array<string, mixed> $filters
     */
    public function sitcsGuiasDeleteScopeValid(array $filters): bool
    {
        return (int) ($filters['exercise_year'] ?? 0) > 0
            || (int) ($filters['contribution_type_id'] ?? 0) > 0
            || (int) ($filters['billing_batch_id'] ?? 0) > 0
            || (int) ($filters['accountant_id'] ?? 0) > 0
            || (int) ($filters['company_id'] ?? 0) > 0;
    }

    /**
     * Mesmo WHERE da listagem, restrito a guias Caixa SITCS que não são patronais.
     *
     * @param array<string, mixed> $filters
     * @return array{0:string, 1:array<string, int|string>}
     */
    public function sitcsGuiasDeleteFromSql(int $tenantId, array $filters): array
    {
        $filters['bank_febraban'] = '104';
        $filters['include_caixa'] = false;
        [$fromSql, $params] = $this->listBaseSql($tenantId, $this->normalizeListFilters($filters));
        $fromSql .= ' AND bank_accounts.caixa_sitcs_enabled = 1'
            . ' AND (boletos.bank_registration_method IS NULL OR boletos.bank_registration_method = "caixa_sitcs")'
            . ' AND (contribution_types.category IS NULL OR contribution_types.category <> "patronal")';

        return [$fromSql, $params];
    }

    /**
     * @param array<string, mixed> $filters
     * @return array<int, array<string, mixed>>
     */
    public function sitcsGuiasDeleteRows(PDO $pdo, int $tenantId, array $filters, bool $forUpdate): array
    {
        [$fromSql, $params] = $this->sitcsGuiasDeleteFromSql($tenantId, $filters);
        $sql = 'SELECT boletos.id, boletos.company_id, boletos.billing_batch_id,
                    boletos.status, boletos.amount_paid, boletos.payment_source,
                    boletos.nosso_numero, boletos.bank_registration_method,
                    companies.razao_social, contribution_types.category'
            . $fromSql
            . ' ORDER BY boletos.id ASC';
        if ($forUpdate) {
            $sql .= ' FOR UPDATE';
        }

        $statement = $pdo->prepare($sql);
        $statement->execute($params);

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * @param array<int, int> $boletoIds
     * @return array<int, int>
     */
    public function relatedBoletoIds(PDO $pdo, string $table, string $column, int $tenantId, array $boletoIds): array
    {
        $allowed = [
            'cnab_return_items' => ['boleto_id', 'resolved_boleto_id'],
            'cnab_instruction_items' => ['boleto_id'],
            'bank_reconciliation_items' => ['boleto_id'],
            'api_retry_queue' => ['boleto_id'],
            'bank_api_logs' => ['boleto_id'],
        ];
        if (!isset($allowed[$table]) || !in_array($column, $allowed[$table], true)) {
            throw new \InvalidArgumentException('Vínculo de bloqueio inválido.');
        }

        $found = [];
        foreach ($this->idChunks($boletoIds) as $chunk) {
            [$holders, $params] = $this->idParams($chunk);
            $sql = 'SELECT DISTINCT ' . $column . ' AS boleto_id FROM ' . $table
                . ' WHERE tenant_id = :tenant_id AND ' . $column . ' IN (' . implode(', ', $holders) . ')';
            $statement = $pdo->prepare($sql);
            $statement->execute($params + ['tenant_id' => $tenantId]);
            foreach ($statement->fetchAll(PDO::FETCH_COLUMN) as $id) {
                $id = (int) $id;
                if ($id > 0) {
                    $found[$id] = $id;
                }
            }
        }

        return array_values($found);
    }

    /**
     * @param array<int, int> $boletoIds
     * @return array<int, array<string, mixed>>
     */
    public function remittanceLinksForBoletos(PDO $pdo, int $tenantId, array $boletoIds): array
    {
        return $this->fetchByIds(
            $pdo,
            'SELECT remittance_file_id, boleto_id FROM cnab_remittance_items WHERE tenant_id = :tenant_id AND boleto_id IN (',
            $tenantId,
            $boletoIds
        );
    }

    /**
     * @param array<int, int> $fileIds
     * @return array<int, array<string, mixed>>
     */
    public function remittanceLinksForFiles(PDO $pdo, int $tenantId, array $fileIds): array
    {
        return $this->fetchByIds(
            $pdo,
            'SELECT remittance_file_id, boleto_id FROM cnab_remittance_items WHERE tenant_id = :tenant_id AND remittance_file_id IN (',
            $tenantId,
            $fileIds
        );
    }

    /**
     * @param array<int, int> $fileIds
     * @return array<int, array<string, mixed>>
     */
    public function remittanceFilesByIds(PDO $pdo, int $tenantId, array $fileIds): array
    {
        return $this->fetchByIds(
            $pdo,
            'SELECT id, filename, storage_path FROM cnab_remittance_files WHERE tenant_id = :tenant_id AND id IN (',
            $tenantId,
            $fileIds
        );
    }

    /**
     * @param array<int, int> $ids
     */
    public function lockSitcsRemittanceRows(PDO $pdo, string $table, int $tenantId, array $ids): void
    {
        $column = match ($table) {
            'cnab_remittance_files' => 'id',
            'cnab_remittance_items' => 'remittance_file_id',
            default => throw new \InvalidArgumentException('Tabela de remessa não permitida.'),
        };

        foreach ($this->idChunks($ids) as $chunk) {
            [$holders, $params] = $this->idParams($chunk);
            $sql = 'SELECT id FROM ' . $table
                . ' WHERE tenant_id = :tenant_id AND ' . $column . ' IN (' . implode(', ', $holders) . ')'
                . ' ORDER BY id FOR UPDATE';
            $statement = $pdo->prepare($sql);
            $statement->execute($params + ['tenant_id' => $tenantId]);
            $statement->fetchAll(PDO::FETCH_COLUMN);
        }
    }

    /**
     * @param array<int, int> $ids
     */
    public function deleteRowsForSitcsGuias(PDO $pdo, string $table, int $tenantId, array $ids): int
    {
        $columns = [
            'cnab_remittance_items' => 'boleto_id',
            'boleto_public_tokens' => 'boleto_id',
            'boletos' => 'id',
        ];
        if (!isset($columns[$table])) {
            throw new \InvalidArgumentException('Tabela não permitida para exclusão de guias.');
        }

        $column = $columns[$table];
        $deleted = 0;
        foreach ($this->idChunks($ids) as $chunk) {
            [$holders, $params] = $this->idParams($chunk);
            $statement = $pdo->prepare(
                'DELETE FROM ' . $table
                . ' WHERE tenant_id = :tenant_id AND ' . $column . ' IN (' . implode(', ', $holders) . ')'
            );
            $statement->execute($params + ['tenant_id' => $tenantId]);
            $deleted += $statement->rowCount();
        }

        return $deleted;
    }

    public function remittanceFileItemCount(PDO $pdo, int $tenantId, int $fileId): int
    {
        $statement = $pdo->prepare(
            'SELECT COUNT(*) FROM cnab_remittance_items WHERE tenant_id = :tenant_id AND remittance_file_id = :id'
        );
        $statement->execute(['tenant_id' => $tenantId, 'id' => $fileId]);

        return (int) $statement->fetchColumn();
    }

    public function deleteRemittanceFile(PDO $pdo, int $tenantId, int $fileId): int
    {
        $statement = $pdo->prepare(
            'DELETE FROM cnab_remittance_files WHERE id = :id AND tenant_id = :tenant_id'
        );
        $statement->execute(['id' => $fileId, 'tenant_id' => $tenantId]);

        return $statement->rowCount();
    }

    public function recalculateBillingBatchTotals(PDO $pdo, int $tenantId, int $batchId): bool
    {
        $exists = $pdo->prepare(
            'SELECT id FROM billing_batches WHERE id = :id AND tenant_id = :tenant_id'
        );
        $exists->execute(['id' => $batchId, 'tenant_id' => $tenantId]);
        if ($exists->fetchColumn() === false) {
            return false;
        }

        $update = $pdo->prepare(
            'UPDATE billing_batches
             SET total_boletos = (
                    SELECT COUNT(*) FROM boletos
                    WHERE boletos.billing_batch_id = billing_batches.id
                      AND boletos.tenant_id = billing_batches.tenant_id
                ),
                total_amount = (
                    SELECT COALESCE(SUM(boletos.amount_original), 0) FROM boletos
                    WHERE boletos.billing_batch_id = billing_batches.id
                      AND boletos.tenant_id = billing_batches.tenant_id
                )
             WHERE billing_batches.id = :id
               AND billing_batches.tenant_id = :tenant_id'
        );
        $update->execute(['id' => $batchId, 'tenant_id' => $tenantId]);

        return true;
    }

    /**
     * @param array<string, mixed> $filters
     * @return array{status:string, overdue:bool, exercise_year:int, contribution_type_id:int, company_id:int, accountant_id:int, city_id:int, billing_batch_id:int, created_date:string, bank_febraban:string, include_caixa:bool, barcode_dv_geral:string}
     */
    private function normalizeListFilters(array $filters): array
    {
        $dvRaw = (string) ($filters['barcode_dv_geral'] ?? '');
        $barcodeDvGeral = '';
        if ($dvRaw === 'none') {
            $barcodeDvGeral = 'none';
        } elseif (preg_match('/^[0-9]$/', $dvRaw) === 1) {
            $barcodeDvGeral = $dvRaw;
        }

        return [
            'status' => (string) ($filters['status'] ?? ''),
            'overdue' => ($filters['overdue'] ?? false) === true,
            'exercise_year' => (int) ($filters['exercise_year'] ?? 0),
            'contribution_type_id' => (int) ($filters['contribution_type_id'] ?? 0),
            'company_id' => (int) ($filters['company_id'] ?? 0),
            'accountant_id' => (int) ($filters['accountant_id'] ?? 0),
            'city_id' => (int) ($filters['city_id'] ?? 0),
            'billing_batch_id' => (int) ($filters['billing_batch_id'] ?? 0),
            'created_date' => (string) ($filters['created_date'] ?? ''),
            'bank_febraban' => (string) ($filters['bank_febraban'] ?? ''),
            'include_caixa' => ($filters['include_caixa'] ?? false) === true,
            'barcode_dv_geral' => $barcodeDvGeral,
        ];
    }

    /**
     * @param array<int, int> $ids
     * @return array<int, array<int, int>>
     */
    private function idChunks(array $ids): array
    {
        $ids = array_values(array_unique(array_filter(
            array_map(static fn (mixed $id): int => (int) $id, $ids),
            static fn (int $id): bool => $id > 0
        )));

        return $ids === [] ? [] : array_chunk($ids, 400);
    }

    /**
     * @param array<int, int> $ids
     * @return array{0:array<int, string>, 1:array<string, int>}
     */
    private function idParams(array $ids): array
    {
        $holders = [];
        $params = [];
        foreach (array_values($ids) as $index => $id) {
            $key = 'gid' . $index;
            $holders[] = ':' . $key;
            $params[$key] = $id;
        }

        return [$holders, $params];
    }

    /**
     * @param array<int, int> $ids
     * @return array<int, array<string, mixed>>
     */
    private function fetchByIds(PDO $pdo, string $sqlPrefix, int $tenantId, array $ids): array
    {
        $rows = [];
        foreach ($this->idChunks($ids) as $chunk) {
            [$holders, $params] = $this->idParams($chunk);
            $statement = $pdo->prepare($sqlPrefix . implode(', ', $holders) . ')');
            $statement->execute($params + ['tenant_id' => $tenantId]);
            foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $rows[] = $row;
            }
        }

        return $rows;
    }
}
