<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Repositories\BoletoLookupRepository;
use DateTimeImmutable;
use PDO;

final class BoletoSecondCopyDataService
{
    /**
     * @return array<string, mixed>|null
     */
    public function build(int $boletoId, int $tenantId, string $referenceDate): ?array
    {
        $boleto = (new BoletoLookupRepository())->secondCopy($boletoId, $tenantId);
        if ($boleto === null) {
            return null;
        }

        if (!in_array((string) $boleto['status'], ['open', 'partial'], true)) {
            return null;
        }

        $charges = (new CalculationService())->calculateCharges(
            (float) $boleto['amount_original'],
            new DateTimeImmutable((string) $boleto['due_date']),
            new DateTimeImmutable($referenceDate),
            (float) $boleto['fine_percent'],
            (float) $boleto['monthly_interest_percent'],
            $tenantId,
            isset($boleto['city_id']) ? (int) $boleto['city_id'] : null
        );
        $amountPaid = (float) ($boleto['amount_paid'] ?? 0);

        return [
            'boleto' => $boleto,
            'reference_date' => $referenceDate,
            'charges' => $charges,
            'amount_paid' => round($amountPaid, 2),
            'balance_due' => round(max(0.0, (float) $charges['total_amount'] - $amountPaid), 2),
            'is_updated_copy' => (int) $charges['days_late'] > 0,
            'rates_table' => $this->fetchRatesTable(
                $tenantId,
                (int) $boleto['contribution_type_id'],
                (int) $boleto['exercise_year'],
                (int) ($boleto['contribution_rate_id'] ?? 0)
            ),
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function fetchRatesTable(int $tenantId, int $contributionTypeId, int $exerciseYear, int $contributionRateId = 0): array
    {
        $pinnedVersion = $contributionRateId > 0;
        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT contribution_rates.row_description,
                    contribution_rates.range_start,
                    contribution_rates.range_end,
                    contribution_rates.min_amount,
                    contribution_rates.max_amount,
                    contribution_rates.add_amount,
                    contribution_rates.standard_due_date,
                    contribution_rates.version,
                    company_sizes.acronym AS company_size_acronym,
                    company_sizes.name AS company_size_name,
                    company_sizes.display_order AS company_size_display_order
             FROM contribution_rates
             LEFT JOIN company_sizes ON company_sizes.id = contribution_rates.company_size_id
                AND company_sizes.tenant_id = contribution_rates.tenant_id
             WHERE contribution_rates.tenant_id = :tenant_id
                AND contribution_rates.contribution_type_id = :contribution_type_id
                AND contribution_rates.exercise_year = :exercise_year
                AND contribution_rates.version = (' . ($pinnedVersion
                    ? 'SELECT pinned.version
                       FROM contribution_rates pinned
                       WHERE pinned.id = :contribution_rate_id
                          AND pinned.tenant_id = :pinned_tenant_id
                          AND pinned.contribution_type_id = :pinned_type_id
                          AND pinned.exercise_year = :pinned_exercise_year
                       LIMIT 1'
                    : 'SELECT MAX(version)
                       FROM contribution_rates latest
                       WHERE latest.tenant_id = contribution_rates.tenant_id
                          AND latest.contribution_type_id = contribution_rates.contribution_type_id
                          AND latest.exercise_year = contribution_rates.exercise_year
                          AND latest.status = 1') . ')
             ' . ($pinnedVersion ? '' : 'AND contribution_rates.status = 1') . '
             ORDER BY COALESCE(company_sizes.display_order, 500) ASC,
                      COALESCE(company_sizes.acronym, company_sizes.name, contribution_rates.row_description, \'\') ASC,
                      contribution_rates.range_start ASC'
        );
        $params = [
            'tenant_id' => $tenantId,
            'contribution_type_id' => $contributionTypeId,
            'exercise_year' => $exerciseYear,
        ];
        if ($pinnedVersion) {
            $params['contribution_rate_id'] = $contributionRateId;
            $params['pinned_tenant_id'] = $tenantId;
            $params['pinned_type_id'] = $contributionTypeId;
            $params['pinned_exercise_year'] = $exerciseYear;
        }
        $statement->execute($params);

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }
}