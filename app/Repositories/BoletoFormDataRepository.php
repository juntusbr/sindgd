<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Banking\BankProviderRegistry;
use App\Core\Database;
use PDO;

final class BoletoFormDataRepository
{
    /**
     * @return array<int, array<string, mixed>>
     */
    public function activeCompanies(int $tenantId): array
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT id, cnpj, razao_social, capital_social, id_contador AS accountant_id, city_id
             FROM companies
             WHERE tenant_id = :tenant_id
                AND status = 1
                AND deleted_at IS NULL
                AND certificate_blocked = 0
                AND capital_social IS NOT NULL
             ORDER BY razao_social ASC'
        );
        $statement->execute(['tenant_id' => $tenantId]);

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function activeAccountants(int $tenantId): array
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT id, name, document, email
             FROM accountants
             WHERE tenant_id = :tenant_id
                AND status = 1
                AND deleted_at IS NULL
             ORDER BY name ASC'
        );
        $statement->execute(['tenant_id' => $tenantId]);

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * @return array<string, array<int, int>>
     */
    public function contributionTypeYears(int $tenantId): array
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT contribution_type_id, exercise_year
             FROM contribution_rates
             WHERE tenant_id = :tenant_id
                AND status = 1
             GROUP BY contribution_type_id, exercise_year
             ORDER BY exercise_year DESC'
        );
        $statement->execute(['tenant_id' => $tenantId]);

        $years = [];
        foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $typeId = (string) (int) $row['contribution_type_id'];
            $years[$typeId] ??= [];
            $years[$typeId][] = (int) $row['exercise_year'];
        }

        return $years;
    }

    /**
     * Vencimento padrão (CCT) por tipo de contribuição e exercício.
     *
     * @return array<string, array<string, string>>
     */
    public function contributionTypeStandardDueDates(int $tenantId): array
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT contribution_type_id, exercise_year, standard_due_date
             FROM contribution_rates
             WHERE tenant_id = :tenant_id
                AND status = 1
                AND standard_due_date IS NOT NULL'
        );
        $statement->execute(['tenant_id' => $tenantId]);

        /** @var array<string, array<string, int>> */
        $frequencyByKey = [];
        foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $typeId = (string) (int) $row['contribution_type_id'];
            $year = (string) (int) $row['exercise_year'];
            $due = (string) ($row['standard_due_date'] ?? '');
            if ($due === '') {
                continue;
            }
            $key = $typeId . '|' . $year;
            $frequencyByKey[$key][$due] = ($frequencyByKey[$key][$due] ?? 0) + 1;
        }

        $dates = [];
        foreach ($frequencyByKey as $key => $frequencies) {
            [$typeId, $year] = explode('|', $key, 2);
            $maxCount = max($frequencies);
            $candidates = array_keys(array_filter(
                $frequencies,
                static fn (int $count): bool => $count === $maxCount
            ));
            sort($candidates);
            $dates[$typeId] ??= [];
            $dates[$typeId][$year] = $candidates[0];
        }

        return $dates;
    }

    /**
     * @return array{boletos:int, guias:int, all:int}
     */
    public function defaultFilterYears(int $tenantId): array
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT
                    MAX(boletos.exercise_year) AS all_year,
                    MAX(CASE WHEN banks.code_febraban = "104" THEN boletos.exercise_year END) AS guias_year,
                    MAX(CASE WHEN banks.code_febraban != "104" THEN boletos.exercise_year END) AS boletos_year
             FROM boletos
             INNER JOIN bank_accounts ON bank_accounts.id = boletos.bank_account_id
                AND bank_accounts.tenant_id = boletos.tenant_id
             INNER JOIN bank_branches ON bank_branches.id = bank_accounts.branch_id
                AND bank_branches.tenant_id = boletos.tenant_id
             INNER JOIN banks ON banks.id = bank_branches.bank_id
                AND banks.tenant_id = boletos.tenant_id
             WHERE boletos.tenant_id = :tenant_id
                AND boletos.deleted_at IS NULL'
        );
        $statement->execute(['tenant_id' => $tenantId]);
        $row = $statement->fetch(PDO::FETCH_ASSOC) ?: [];

        $fallback = (int) ($row['all_year'] ?? 0);
        if ($fallback <= 0) {
            $fallback = (int) date('Y');
        }

        $boletosYear = (int) ($row['boletos_year'] ?? 0);
        $guiasYear = (int) ($row['guias_year'] ?? 0);

        return [
            'boletos' => $boletosYear > 0 ? $boletosYear : $fallback,
            'guias' => $guiasYear > 0 ? $guiasYear : $fallback,
            'all' => $fallback,
        ];
    }

    /**
     * @return array{boletos:array<int, int>, guias:array<int, int>, all:array<int, int>}
     */
    public function filterYears(int $tenantId): array
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT DISTINCT boletos.exercise_year, banks.code_febraban
             FROM boletos
             INNER JOIN bank_accounts ON bank_accounts.id = boletos.bank_account_id
                AND bank_accounts.tenant_id = boletos.tenant_id
             INNER JOIN bank_branches ON bank_branches.id = bank_accounts.branch_id
                AND bank_branches.tenant_id = boletos.tenant_id
             INNER JOIN banks ON banks.id = bank_branches.bank_id
                AND banks.tenant_id = boletos.tenant_id
             WHERE boletos.tenant_id = :tenant_id
                AND boletos.deleted_at IS NULL
             ORDER BY boletos.exercise_year DESC'
        );
        $statement->execute(['tenant_id' => $tenantId]);

        $years = [
            'boletos' => [],
            'guias' => [],
            'all' => [],
        ];

        foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $year = (int) ($row['exercise_year'] ?? 0);
            if ($year <= 0) {
                continue;
            }

            $years['all'][] = $year;
            if ((string) ($row['code_febraban'] ?? '') === '104') {
                $years['guias'][] = $year;
            } else {
                $years['boletos'][] = $year;
            }
        }

        foreach ($years as $key => $values) {
            $years[$key] = array_values(array_unique($values));
        }

        return $years;
    }

    /**
     * Cidades com pelo menos um contribuinte ativo vinculado a algum tipo de contribuição.
     *
     * @return array<int, array{id:int, name:string, uf:string}>
     */
    public function generationCitiesInUse(int $tenantId): array
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT DISTINCT cities.id, cities.name, cities.uf
             FROM companies
             INNER JOIN cities ON cities.id = companies.city_id
                AND cities.tenant_id = companies.tenant_id
             INNER JOIN company_contribution_types cct ON cct.company_id = companies.id
                AND cct.tenant_id = companies.tenant_id
                AND cct.status = 1
             WHERE companies.tenant_id = :tenant_id
                AND companies.status = 1
                AND companies.deleted_at IS NULL
                AND companies.certificate_blocked = 0
                AND companies.city_id IS NOT NULL
             ORDER BY cities.name ASC, cities.uf ASC, cities.id ASC'
        );
        $statement->execute(['tenant_id' => $tenantId]);

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function activeContributionTypes(int $tenantId): array
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT contribution_types.id, contribution_types.description,
                    contribution_types.periodicity, contribution_types.calculation_strategy,
                    contribution_types.is_required_for_certificate, contribution_types.bank_account_id,
                    bank_accounts.number AS bank_account_number,
                    bank_accounts.digit AS bank_account_digit,
                    bank_accounts.agreement_code, bank_accounts.wallet_code,
                    bank_accounts.wallet_variation,
                    bank_accounts.caixa_sitcs_enabled, bank_accounts.caixa_sitcs_entity_type,
                    bank_accounts.caixa_sitcs_union_code_5, bank_accounts.caixa_sitcs_union_digit,
                    bank_accounts.caixa_sitcs_payment_type,
                    bank_branches.code AS branch_code,
                    banks.code_febraban AS bank_code_febraban,
                    banks.name AS bank_name,
                    banks.code_febraban AS cnab_support_code,
                    CASE WHEN bac.id IS NOT NULL AND bac.status IN ("configured","testing","active") THEN 1 ELSE 0 END AS has_api_credentials
             FROM contribution_types
             INNER JOIN bank_accounts ON bank_accounts.id = contribution_types.bank_account_id
                AND bank_accounts.tenant_id = contribution_types.tenant_id
                AND bank_accounts.status = 1
                AND bank_accounts.account_type <> "unused"
             INNER JOIN bank_branches ON bank_branches.id = bank_accounts.branch_id
                AND bank_branches.tenant_id = contribution_types.tenant_id
                AND bank_branches.status = 1
             INNER JOIN banks ON banks.id = bank_branches.bank_id
                AND banks.tenant_id = contribution_types.tenant_id
                AND banks.status = 1
             LEFT JOIN bank_api_credentials bac ON bac.bank_account_id = bank_accounts.id
             WHERE contribution_types.tenant_id = :tenant_id
                AND contribution_types.status = 1
             ORDER BY contribution_types.description ASC'
        );
        $statement->execute(['tenant_id' => $tenantId]);

        return array_map(static function (array $row): array {
            $febraban = BankProviderRegistry::normalizeFebraban((string) ($row['cnab_support_code'] ?? ''));
            $row['cnab_supported'] = BankProviderRegistry::supportsCnab($febraban) ? 1 : 0;
            if ($febraban === BankProviderRegistry::FEBRABAN_CAIXA && (int) ($row['caixa_sitcs_enabled'] ?? 0) !== 1) {
                $row['cnab_supported'] = 0;
            }
            unset($row['cnab_support_code']);

            return $row;
        }, $statement->fetchAll(PDO::FETCH_ASSOC));
    }

    /**
     * Lotes de geração de boletos não-Caixa (gestão) do tenant.
     * @return array<int, array<string, mixed>>
     */
    public function billingBatchesGestao(int $tenantId): array
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT bb.id, bb.exercise_year, bb.due_date, COUNT(boletos.id) AS total_boletos, bb.status,
                    ct.description AS contribution_type_description
             FROM billing_batches bb
             INNER JOIN contribution_types ct ON ct.id = bb.contribution_type_id
                AND ct.tenant_id = bb.tenant_id
             INNER JOIN bank_accounts ba ON ba.id = ct.bank_account_id
                AND ba.tenant_id = bb.tenant_id
             INNER JOIN bank_branches bb2 ON bb2.id = ba.branch_id
                AND bb2.tenant_id = bb.tenant_id
             INNER JOIN banks b ON b.id = bb2.bank_id
                AND b.tenant_id = bb.tenant_id
                AND b.code_febraban != "104"
             INNER JOIN boletos ON boletos.billing_batch_id = bb.id
                AND boletos.tenant_id = bb.tenant_id
                AND boletos.deleted_at IS NULL
             WHERE bb.tenant_id = :tenant_id
             GROUP BY bb.id, bb.exercise_year, bb.due_date, bb.status, ct.description
             ORDER BY bb.id DESC'
        );
        $statement->execute(['tenant_id' => $tenantId]);

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Lotes de geração de guias Caixa (code_febraban = 104) do tenant.
     * @return array<int, array<string, mixed>>
     */
    public function billingBatchesGuias(int $tenantId): array
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT bb.id, bb.exercise_year, bb.due_date, COUNT(boletos.id) AS total_boletos, bb.status,
                    ct.description AS contribution_type_description
             FROM billing_batches bb
             INNER JOIN contribution_types ct ON ct.id = bb.contribution_type_id
                AND ct.tenant_id = bb.tenant_id
             INNER JOIN bank_accounts ba ON ba.id = ct.bank_account_id
                AND ba.tenant_id = bb.tenant_id
             INNER JOIN bank_branches bb2 ON bb2.id = ba.branch_id
                AND bb2.tenant_id = bb.tenant_id
             INNER JOIN banks b ON b.id = bb2.bank_id
                AND b.tenant_id = bb.tenant_id
                AND b.code_febraban = "104"
             INNER JOIN boletos ON boletos.billing_batch_id = bb.id
                AND boletos.tenant_id = bb.tenant_id
                AND boletos.deleted_at IS NULL
             WHERE bb.tenant_id = :tenant_id
             GROUP BY bb.id, bb.exercise_year, bb.due_date, bb.status, ct.description
             ORDER BY bb.id DESC'
        );
        $statement->execute(['tenant_id' => $tenantId]);

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }
}
