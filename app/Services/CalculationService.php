<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Logger;
use DateTimeImmutable;
use DateTimeInterface;
use PDO;

final class CalculationService
{
    /**
     * Resolves the applicable rate and computes the contribution amount for a company.
     *
     * Returns ['rate' => array, 'amount' => float] or null if no rate matches.
     */
    public function calculate(
        int $companyId,
        int $typeId,
        int $exerciseYear,
        PDO $pdo,
        int $tenantId
    ): ?array {
        $type = $this->fetchType($typeId, $tenantId, $pdo);

        if ($type === null) {
            return null;
        }

        $result = $type['calculation_strategy'] === 'fixed_by_size'
            ? $this->calculateFixed($companyId, $typeId, $exerciseYear, $pdo, $tenantId)
            : $this->calculateProgressive($companyId, $typeId, $exerciseYear, $pdo, $tenantId);

        if ($result === null) {
            return null;
        }

        if ((int) $type['include_bank_fee'] === 1) {
            $fee = $this->fetchBoletoFee((int) $type['bank_account_id'], $tenantId, $pdo);
            $result['amount'] = round($result['amount'] + $fee, 2);
            $result['bank_fee'] = $fee;
        } else {
            $result['bank_fee'] = 0.0;
        }

        return $result;
    }

    /**
     * Calculates late-payment charges using official percentages from contribution_types.
     *
     * Percent inputs are human percentages: 10.0 means 10%, 1.0 means 1% a month.
     *
     * @return array{base_amount: float, fine_amount: float, interest_amount: float, total_amount: float, days_late: int}
     */
    public function calculateCharges(
        float $baseAmount,
        DateTimeInterface $dueDate,
        DateTimeInterface $referenceDate,
        float $finePercent,
        float $monthlyInterestPercent,
        int $tenantId,
        ?int $cityId = null,
        ?CalendarService $calendar = null
    ): array {
        $baseAmount = round(max(0.0, $baseAmount), 2);
        $finePercent = max(0.0, $finePercent);
        $monthlyInterestPercent = max(0.0, $monthlyInterestPercent);

        $due = DateTimeImmutable::createFromInterface($dueDate);
        $reference = DateTimeImmutable::createFromInterface($referenceDate);
        $calendar ??= new CalendarService();
        $effectiveDueDate = $calendar->getEffectiveDueDate($due, $cityId, $tenantId);

        $daysLate = 0;

        if ($reference > $effectiveDueDate) {
            $daysLate = (int) $effectiveDueDate->diff($reference)->days;
        }

        $fineAmount = $daysLate > 0 ? round($baseAmount * ($finePercent / 100), 2) : 0.0;
        $interestAmount = $daysLate > 0
            ? round($baseAmount * (($monthlyInterestPercent / 100) / 30) * $daysLate, 2)
            : 0.0;
        $totalAmount = round($baseAmount + $fineAmount + $interestAmount, 2);

        if ($fineAmount > 0.0 || $interestAmount > 0.0) {
            Logger::write('Encargos de mora calculados', 'INFO', [
                'tenant_id' => $tenantId,
                'city_id' => $cityId,
                'base_amount' => $baseAmount,
                'fine_percent' => $finePercent,
                'monthly_interest_percent' => $monthlyInterestPercent,
                'fine_amount' => $fineAmount,
                'interest_amount' => $interestAmount,
                'total_amount' => $totalAmount,
                'days_late' => $daysLate,
                'due_date' => $due->format('Y-m-d'),
                'effective_due_date' => $effectiveDueDate->format('Y-m-d'),
                'reference_date' => $reference->format('Y-m-d'),
            ]);
        }

        return [
            'base_amount' => $baseAmount,
            'fine_amount' => $fineAmount,
            'interest_amount' => $interestAmount,
            'total_amount' => $totalAmount,
            'days_late' => $daysLate,
        ];
    }

    private function calculateProgressive(
        int $companyId,
        int $typeId,
        int $exerciseYear,
        PDO $pdo,
        int $tenantId
    ): ?array {
        $capitalSocial = $this->fetchCapitalSocial($companyId, $tenantId, $pdo);

        if ($capitalSocial === null) {
            return null;
        }

        $rate = $this->rateForCapital($tenantId, $typeId, $exerciseYear, $capitalSocial, $pdo);

        if ($rate === null) {
            return null;
        }

        // aliquot is a decimal fraction in DB (0.002 = 0,20%); see ContributionAliquot.
        $amount = ($capitalSocial * (float) $rate['aliquot']) + (float) $rate['add_amount'];
        $amount = max($amount, (float) $rate['min_amount']);

        if ($rate['max_amount'] !== null) {
            $amount = min($amount, (float) $rate['max_amount']);
        }

        return ['rate' => $rate, 'amount' => round($amount, 2)];
    }

    private function calculateFixed(
        int $companyId,
        int $typeId,
        int $exerciseYear,
        PDO $pdo,
        int $tenantId
    ): ?array {
        $companySizeId = $this->fetchCompanySizeId($companyId, $tenantId, $pdo);

        if ($companySizeId === null) {
            return null;
        }

        $rate = $this->rateForSize($tenantId, $typeId, $exerciseYear, $companySizeId, $pdo);

        if ($rate === null) {
            return null;
        }

        return ['rate' => $rate, 'amount' => round((float) $rate['add_amount'], 2)];
    }

    private function fetchBoletoFee(int $bankAccountId, int $tenantId, PDO $pdo): float
    {
        $statement = $pdo->prepare(
            'SELECT boleto_fee FROM bank_accounts WHERE id = :id AND tenant_id = :tenant_id LIMIT 1'
        );
        $statement->execute(['id' => $bankAccountId, 'tenant_id' => $tenantId]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);

        return $row !== false ? (float) $row['boleto_fee'] : 0.0;
    }

    private function fetchType(int $typeId, int $tenantId, PDO $pdo): ?array
    {
        $statement = $pdo->prepare(
            'SELECT id, calculation_strategy, include_bank_fee, bank_account_id
             FROM contribution_types
             WHERE id = :id AND tenant_id = :tenant_id AND status = 1
             LIMIT 1'
        );
        $statement->execute(['id' => $typeId, 'tenant_id' => $tenantId]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);

        return $row !== false ? $row : null;
    }

    private function fetchCapitalSocial(int $companyId, int $tenantId, PDO $pdo): ?float
    {
        $statement = $pdo->prepare(
            'SELECT capital_social FROM companies WHERE id = :id AND tenant_id = :tenant_id LIMIT 1'
        );
        $statement->execute(['id' => $companyId, 'tenant_id' => $tenantId]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);

        if ($row === false || $row['capital_social'] === null) {
            return null;
        }

        return (float) $row['capital_social'];
    }

    private function fetchCompanySizeId(int $companyId, int $tenantId, PDO $pdo): ?int
    {
        $statement = $pdo->prepare(
            'SELECT company_size_id FROM companies WHERE id = :id AND tenant_id = :tenant_id LIMIT 1'
        );
        $statement->execute(['id' => $companyId, 'tenant_id' => $tenantId]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);

        if ($row === false || $row['company_size_id'] === null) {
            return null;
        }

        return (int) $row['company_size_id'];
    }

    private function rateForCapital(
        int $tenantId,
        int $typeId,
        int $exerciseYear,
        float $capitalSocial,
        PDO $pdo
    ): ?array {
        $statement = $pdo->prepare(
            'SELECT *
             FROM contribution_rates
             WHERE tenant_id = :tenant_id
                AND contribution_type_id = :contribution_type_id
                AND exercise_year = :exercise_year
                AND company_size_id IS NULL
                AND status = 1
                AND range_start <= :capital
                AND COALESCE(range_end, 999999999999.99) >= :capital2
             ORDER BY version DESC, range_start DESC
             LIMIT 1'
        );
        $statement->execute([
            'tenant_id' => $tenantId,
            'contribution_type_id' => $typeId,
            'exercise_year' => $exerciseYear,
            'capital' => $capitalSocial,
            'capital2' => $capitalSocial,
        ]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);

        return $row !== false ? $row : null;
    }

    private function rateForSize(
        int $tenantId,
        int $typeId,
        int $exerciseYear,
        int $companySizeId,
        PDO $pdo
    ): ?array {
        $statement = $pdo->prepare(
            'SELECT *
             FROM contribution_rates
             WHERE tenant_id = :tenant_id
                AND contribution_type_id = :contribution_type_id
                AND exercise_year = :exercise_year
                AND company_size_id = :company_size_id
                AND status = 1
             ORDER BY version DESC
             LIMIT 1'
        );
        $statement->execute([
            'tenant_id' => $tenantId,
            'contribution_type_id' => $typeId,
            'exercise_year' => $exerciseYear,
            'company_size_id' => $companySizeId,
        ]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);

        return $row !== false ? $row : null;
    }
}
