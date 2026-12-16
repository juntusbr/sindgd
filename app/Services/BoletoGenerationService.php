<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Repositories\BoletoGenerationRepository;
use DateTimeImmutable;
use PDO;
use Throwable;

final class BoletoGenerationService
{
    /**
     * @param array<string, mixed> $type
     * @param array<int, array<string, mixed>> $companies
     * @param list<string> $installmentDueDates Datas pedidas, em ordem. Vazio usa só $dueDate (à vista).
     * @return array{
     *     batch_id:int,
     *     generated:array<int, array<string, mixed>>,
     *     skipped:array<int, array<string, mixed>>,
     *     total:float,
     *     batch_due_date:string
     * }
     */
    public function generateLocalBatch(
        int $tenantId,
        array $type,
        int $contributionTypeId,
        int $exerciseYear,
        string $dueDate,
        array $companies,
        ?int $createdBy,
        array $installmentDueDates = []
    ): array {
        $requestedDates = $this->requestedDueDates($dueDate, $installmentDueDates);
        $installmentCount = count($requestedDates);
        $calendar = new CalendarService();
        $batchCityId = $this->singleCityId($companies);
        $batchDueDate = $this->effectiveDueDate($calendar, $requestedDates[0], $batchCityId, $tenantId);
        $pdo = Database::getInstance()->getConnection();
        $pdo->beginTransaction();
        $generated = [];
        $skipped = [];
        $batchId = 0;
        $total = 0.00;

        try {
            $batchId = $this->createBatch(
                $pdo,
                $tenantId,
                $contributionTypeId,
                $exerciseYear,
                $batchDueDate,
                $createdBy
            );
            $insert = $this->prepareBoletoInsert($pdo);
            $calculator = new CalculationService();
            $repository = new BoletoGenerationRepository();

            foreach ($companies as $company) {
                $result = $calculator->calculate((int) $company['id'], $contributionTypeId, $exerciseYear, $pdo, $tenantId);

                if ($result === null) {
                    $skipped[] = [
                        'company_id' => (int) $company['id'],
                        'reason' => 'Sem tabela de valores ativa para este contribuinte.',
                    ];
                    continue;
                }

                $rate = $result['rate'];
                $amount = (float) $result['amount'];

                if ($repository->hasExistingBoleto($tenantId, (int) $company['id'], $contributionTypeId, $exerciseYear, (int) $rate['id'], (int) $type['bank_account_id'])) {
                    $skipped[] = [
                        'company_id' => (int) $company['id'],
                        'razao_social' => (string) ($company['razao_social'] ?? ''),
                        'cnpj' => (string) ($company['cnpj'] ?? ''),
                        'reason' => 'Boleto já gerado para este tipo, exercício e versão.',
                    ];
                    continue;
                }

                $repository->purgeUnregisteredCancelledBoletos($tenantId, (int) $company['id'], $contributionTypeId, $exerciseYear, (int) $rate['id'], (int) $type['bank_account_id']);

                $amounts = self::splitInstallmentAmounts($amount, $installmentCount);
                $cityId = isset($company['city_id']) ? (int) $company['city_id'] : null;
                foreach ($requestedDates as $index => $requestedDate) {
                    $companyDueDate = $this->effectiveDueDate($calendar, $requestedDate, $cityId, $tenantId);
                    $installmentAmount = $amounts[$index];
                    $installmentNumber = $index + 1;
                    $protocol = $this->newProtocol($tenantId, $exerciseYear);
                    $insert->execute([
                        'tenant_id' => $tenantId,
                        'billing_batch_id' => $batchId,
                        'company_id' => (int) $company['id'],
                        'contribution_type_id' => $contributionTypeId,
                        'contribution_rate_id' => (int) $rate['id'],
                        'bank_account_id' => (int) $type['bank_account_id'],
                        'exercise_year' => $exerciseYear,
                        'installment_number' => $installmentNumber,
                        'installment_count' => $installmentCount,
                        'protocol' => $protocol,
                        'due_date' => $companyDueDate,
                        'amount_original' => $installmentAmount,
                        'total_due_amount' => $installmentAmount,
                    ]);

                    $boletoId = (int) $pdo->lastInsertId();
                    $generated[] = [
                        'id' => $boletoId,
                        'company_id' => (int) $company['id'],
                        'protocol' => $protocol,
                        'amount_original' => $installmentAmount,
                        'due_date' => $companyDueDate,
                        'installment_number' => $installmentNumber,
                        'installment_count' => $installmentCount,
                        'razao_social' => (string) ($company['razao_social'] ?? ''),
                        'cnpj' => (string) ($company['cnpj'] ?? ''),
                        'address' => (string) ($company['address'] ?? ''),
                        'number' => (string) ($company['number'] ?? ''),
                        'district' => (string) ($company['district'] ?? ''),
                        'zip_code' => (string) ($company['zip_code'] ?? ''),
                        'city_name' => (string) ($company['city_name'] ?? ''),
                        'city_uf' => (string) ($company['city_uf'] ?? ''),
                        'email_1' => (string) ($company['email_1'] ?? ''),
                    ];
                    $total += $installmentAmount;
                }
            }

            if ($generated === []) {
                $pdo->rollBack();
                return [
                    'batch_id' => 0,
                    'generated' => [],
                    'skipped' => $skipped,
                    'total' => 0.0,
                    'batch_due_date' => $batchDueDate,
                ];
            }

            $this->updateBatchTotals($pdo, $tenantId, $batchId, count($generated), round($total, 2));
            $pdo->commit();

            return [
                'batch_id' => $batchId,
                'generated' => $generated,
                'skipped' => $skipped,
                'total' => round($total, 2),
                'batch_due_date' => $batchDueDate,
            ];
        } catch (Throwable $exception) {
            $pdo->rollBack();
            throw $exception;
        }
    }

    private function createBatch(
        PDO $pdo,
        int $tenantId,
        int $contributionTypeId,
        int $exerciseYear,
        string $dueDate,
        ?int $createdBy
    ): int {
        $statement = $pdo->prepare(
            'INSERT INTO billing_batches
                (tenant_id, contribution_type_id, exercise_year, due_date, created_by)
             VALUES
                (:tenant_id, :contribution_type_id, :exercise_year, :due_date, :created_by)'
        );
        $statement->execute([
            'tenant_id' => $tenantId,
            'contribution_type_id' => $contributionTypeId,
            'exercise_year' => $exerciseYear,
            'due_date' => $dueDate,
            'created_by' => $createdBy,
        ]);

        return (int) $pdo->lastInsertId();
    }

    private function prepareBoletoInsert(PDO $pdo): \PDOStatement
    {
        return $pdo->prepare(
            'INSERT INTO boletos
                (tenant_id, billing_batch_id, company_id, contribution_type_id,
                 contribution_rate_id, bank_account_id, exercise_year,
                 installment_number, installment_count, protocol,
                 due_date, amount_original, fine_amount, interest_amount, total_due_amount,
                 days_late, status)
             VALUES
                (:tenant_id, :billing_batch_id, :company_id, :contribution_type_id,
                 :contribution_rate_id, :bank_account_id, :exercise_year,
                 :installment_number, :installment_count, :protocol,
                 :due_date, :amount_original, 0.00, 0.00, :total_due_amount, 0, "open")'
        );
    }

    private function updateBatchTotals(PDO $pdo, int $tenantId, int $batchId, int $totalBoletos, float $totalAmount): void
    {
        $pdo->prepare(
            'UPDATE billing_batches
             SET total_boletos = :total_boletos, total_amount = :total_amount
             WHERE id = :id AND tenant_id = :tenant_id'
        )->execute([
            'total_boletos' => $totalBoletos,
            'total_amount' => $totalAmount,
            'id' => $batchId,
            'tenant_id' => $tenantId,
        ]);
    }

    /**
     * Divide o valor da CCT em partes iguais. O centavo restante fica na última parcela.
     *
     * @return list<float>
     */
    public static function splitInstallmentAmounts(float $total, int $count): array
    {
        $count = max(1, min(3, $count));
        $cents = (int) round($total * 100);
        $base = intdiv($cents, $count);
        $amounts = [];
        $allocated = 0;
        for ($index = 1; $index < $count; $index++) {
            $amounts[] = round($base / 100, 2);
            $allocated += $base;
        }
        $amounts[] = round(($cents - $allocated) / 100, 2);

        return $amounts;
    }

    /**
     * @param list<string> $installmentDueDates
     * @return list<string>
     */
    private function requestedDueDates(string $dueDate, array $installmentDueDates): array
    {
        $dates = [];
        foreach ($installmentDueDates as $date) {
            $date = trim((string) $date);
            if ($date !== '') {
                $dates[] = $date;
            }
        }

        if ($dates === []) {
            return [$dueDate];
        }

        return array_slice($dates, 0, 3);
    }

    private function effectiveDueDate(CalendarService $calendar, string $date, ?int $cityId, int $tenantId): string
    {
        return $calendar->getEffectiveDueDate(new DateTimeImmutable($date), $cityId, $tenantId)->format('Y-m-d');
    }

    /**
     * @param array<int, array<string, mixed>> $companies
     */
    private function singleCityId(array $companies): ?int
    {
        $cityIds = array_values(array_unique(array_filter(array_map(
            static fn (array $company): int => (int) ($company['city_id'] ?? 0),
            $companies
        ))));

        return count($cityIds) === 1 ? $cityIds[0] : null;
    }

    private function newProtocol(int $tenantId, int $exerciseYear): string
    {
        return sprintf('BOL-%d-%d-%s', $tenantId, $exerciseYear, strtoupper(bin2hex(random_bytes(4))));
    }
}
