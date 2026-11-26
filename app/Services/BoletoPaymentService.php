<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Logger;
use DateTimeImmutable;
use PDO;
use Throwable;

/**
 * Aplica pagamentos de boletos recebidos via webhook ou polling de status bancário.
 * Usa SELECT … FOR UPDATE para evitar dupla liquidação em chamadas concorrentes.
 */
final class BoletoPaymentService
{
    /**
     * Aplica um pagamento ao boleto identificado pelo nosso_numero.
     *
     * @throws \RuntimeException Se o boleto não for localizado.
     * @return 'paid'|'partial'|'skipped' 'skipped' quando o boleto já estava liquidado, cancelado ou removido da plataforma (idempotente).
     */
    public function apply(
        int    $tenantId,
        string $nossoNumero,
        float  $valorPago,
        string $paidAt,
        string $source,
        ?float $bankFee = null,
        ?array $bankFeeBreakdown = null
    ): string {
        $pdo = Database::getInstance()->getConnection();
        $pdo->beginTransaction();

        try {
            $stmt = $pdo->prepare(
                'SELECT boletos.id, boletos.amount_original, boletos.due_date,
                        boletos.contribution_type_id, boletos.status, boletos.deleted_at,
                        companies.city_id
                 FROM boletos
                 INNER JOIN companies ON companies.id = boletos.company_id
                    AND companies.tenant_id = boletos.tenant_id
                 WHERE boletos.tenant_id = :tenant_id AND boletos.nosso_numero = :nosso_numero
                 LIMIT 1 FOR UPDATE'
            );
            $stmt->execute(['tenant_id' => $tenantId, 'nosso_numero' => $nossoNumero]);
            $boleto = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($boleto === false) {
                $pdo->rollBack();
                Logger::write("{$source}: boleto não localizado por nosso_numero", 'WARN', [
                    'tenant_id'    => $tenantId,
                    'nosso_numero' => $nossoNumero,
                ]);
                throw new \RuntimeException("Boleto não localizado para nosso_numero={$nossoNumero} tenant={$tenantId}.");
            }

            $currentStatus = (string) $boleto['status'];
            $removedFromPlatform = ($boleto['deleted_at'] ?? null) !== null && (string) $boleto['deleted_at'] !== '';

            if ($removedFromPlatform || !in_array($currentStatus, ['open', 'partial'], true)) {
                $pdo->rollBack();
                Logger::write(
                    $removedFromPlatform
                        ? "{$source}: boleto removido da plataforma — ignorado"
                        : "{$source}: boleto já liquidado/cancelado — idempotente",
                    'INFO',
                    [
                    'tenant_id' => $tenantId,
                    'boleto_id' => (int) $boleto['id'],
                    'status'    => $currentStatus,
                    'removed_from_platform' => $removedFromPlatform,
                ]);
                return 'skipped';
            }

            $amountOriginal = round((float) $boleto['amount_original'], 2);
            $charges = $this->chargesFromBankPayment($pdo, $tenantId, $boleto, $valorPago, $paidAt);
            $newStatus      = $valorPago >= $amountOriginal ? 'paid' : 'partial';

            $pdo->prepare(
                'UPDATE boletos
                 SET amount_paid    = :amount_paid,
                     paid_at        = :paid_at,
                     status         = :status,
                     payment_source = "bank_api",
                     fine_amount = :fine_amount,
                     interest_amount = :interest_amount,
                     total_due_amount = :total_due_amount,
                     days_late = :days_late,
                     charges_calculated_at = NOW(),
                     bank_fee       = COALESCE(:bank_fee, NULLIF(bank_fee, 0),
                         (SELECT boleto_fee FROM bank_accounts ba
                            WHERE ba.id = boletos.bank_account_id
                              AND ba.tenant_id = boletos.tenant_id
                            LIMIT 1)),
                     bank_fee_breakdown = :bank_fee_breakdown
                 WHERE id = :id AND tenant_id = :tenant_id
                   AND deleted_at IS NULL
                   AND status IN ("open", "partial")'
            )->execute([
                'amount_paid' => $valorPago,
                'paid_at'     => $paidAt,
                'status'      => $newStatus,
                'fine_amount' => $charges['fine_amount'],
                'interest_amount' => $charges['interest_amount'],
                'total_due_amount' => $charges['total_amount'],
                'days_late' => $charges['days_late'],
                'bank_fee' => $bankFee !== null ? round(max(0.0, $bankFee), 2) : null,
                'bank_fee_breakdown' => $bankFeeBreakdown !== null && $bankFeeBreakdown !== []
                    ? json_encode($bankFeeBreakdown, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
                    : null,
                'id'          => (int) $boleto['id'],
                'tenant_id'   => $tenantId,
            ]);

            $pdo->commit();

            Logger::write("{$source}: pagamento aplicado", 'INFO', [
                'tenant_id'    => $tenantId,
                'boleto_id'    => (int) $boleto['id'],
                'nosso_numero' => $nossoNumero,
                'valor_pago'   => $valorPago,
                'status'       => $newStatus,
            ]);

            return $newStatus;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * @param array<string, mixed> $boleto
     * @return array{fine_amount: float, interest_amount: float, total_amount: float, days_late: int}
     */
    public function chargesFromBankPayment(PDO $pdo, int $tenantId, array $boleto, float $valorPago, string $paidAt): array
    {
        $rules = $this->fetchChargeRules($pdo, $tenantId, (int) $boleto['contribution_type_id']);
        $calculated = (new CalculationService())->calculateCharges(
            (float) $boleto['amount_original'],
            new DateTimeImmutable((string) $boleto['due_date']),
            new DateTimeImmutable($paidAt),
            (float) $rules['fine_percent'],
            (float) $rules['monthly_interest_percent'],
            $tenantId,
            isset($boleto['city_id']) ? (int) $boleto['city_id'] : null
        );

        $baseAmount = round((float) $boleto['amount_original'], 2);
        $paidExtra = round(max(0.0, $valorPago - $baseAmount), 2);

        if ($paidExtra <= 0.0) {
            return [
                'fine_amount' => 0.0,
                'interest_amount' => 0.0,
                'total_amount' => $baseAmount,
                'days_late' => (int) $calculated['days_late'],
            ];
        }

        $calculatedExtra = round((float) $calculated['fine_amount'] + (float) $calculated['interest_amount'], 2);
        if (abs($calculatedExtra - $paidExtra) <= 0.01) {
            return [
                'fine_amount' => (float) $calculated['fine_amount'],
                'interest_amount' => (float) $calculated['interest_amount'],
                'total_amount' => round($baseAmount + $paidExtra, 2),
                'days_late' => (int) $calculated['days_late'],
            ];
        }

        return [
            'fine_amount' => 0.0,
            'interest_amount' => $paidExtra,
            'total_amount' => round($baseAmount + $paidExtra, 2),
            'days_late' => (int) $calculated['days_late'],
        ];
    }

    /** @return array{fine_percent: float, monthly_interest_percent: float} */
    private function fetchChargeRules(PDO $pdo, int $tenantId, int $contributionTypeId): array
    {
        $stmt = $pdo->prepare(
            'SELECT fine_percent, monthly_interest_percent
               FROM contribution_types
              WHERE tenant_id = :tenant_id AND id = :id
              LIMIT 1'
        );
        $stmt->execute(['tenant_id' => $tenantId, 'id' => $contributionTypeId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

        return [
            'fine_percent' => (float) ($row['fine_percent'] ?? 0),
            'monthly_interest_percent' => (float) ($row['monthly_interest_percent'] ?? 0),
        ];
    }
}
