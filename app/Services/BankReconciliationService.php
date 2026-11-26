<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Logger;
use PDO;
use Throwable;

final class BankReconciliationService
{
    /** @return array<string, mixed> */
    public function run(int $tenantId, int $bankAccountId, string $dateFrom, string $dateTo, int $userId): array
    {
        $pdo = Database::getInstance()->getConnection();
        $account = $this->fetchAccount($tenantId, $bankAccountId);

        if ($account === null) {
            throw new \InvalidArgumentException('Conta bancária não encontrada para conciliação.');
        }

        $entries = $this->fetchEntries($tenantId, $bankAccountId, $dateFrom, $dateTo);
        $pdo->beginTransaction();

        try {
            $pdo->prepare(
                'INSERT INTO bank_reconciliation_runs
                    (tenant_id, bank_account_id, provider, date_from, date_to, status, total_entries, created_by)
                 VALUES
                    (:tenant_id, :bank_account_id, :provider, :date_from, :date_to, "completed", :total_entries, :created_by)'
            )->execute([
                'tenant_id' => $tenantId,
                'bank_account_id' => $bankAccountId,
                'provider' => (string) ($account['provider'] ?? 'statement'),
                'date_from' => $dateFrom,
                'date_to' => $dateTo,
                'total_entries' => count($entries),
                'created_by' => $userId > 0 ? $userId : null,
            ]);
            $runId = (int) $pdo->lastInsertId();
            $counts = [
                'matched' => 0,
                'possible_match' => 0,
                'unmatched' => 0,
                'fee' => 0,
                'refund' => 0,
                'direct_deposit' => 0,
                'ignored' => 0,
            ];

            $insert = $pdo->prepare(
                'INSERT INTO bank_reconciliation_items
                    (tenant_id, reconciliation_run_id, bank_statement_entry_id, boleto_id, status, match_score, match_reason, action, resolved_by, resolved_at)
                 VALUES
                    (:tenant_id, :run_id, :entry_id, :boleto_id, :status, :match_score, :match_reason, :action, :resolved_by, :resolved_at)'
            );

            foreach ($entries as $entry) {
                $analysis = $this->analyzeEntry($tenantId, $bankAccountId, $entry);
                if ($analysis['status'] === 'matched' && !empty($analysis['boleto_id'])) {
                    $this->applyPayment($tenantId, (int) $analysis['boleto_id'], (float) $entry['amount'], (string) ($entry['posted_at'] ?: $entry['movement_at'] ?: date('Y-m-d')));
                    $analysis['action'] = 'auto_payment';
                }

                $insert->execute([
                    'tenant_id' => $tenantId,
                    'run_id' => $runId,
                    'entry_id' => (int) $entry['id'],
                    'boleto_id' => !empty($analysis['boleto_id']) ? (int) $analysis['boleto_id'] : null,
                    'status' => $analysis['status'],
                    'match_score' => $analysis['score'],
                    'match_reason' => $analysis['reason'],
                    'action' => $analysis['action'] ?? null,
                    'resolved_by' => $analysis['status'] === 'matched' ? ($userId > 0 ? $userId : null) : null,
                    'resolved_at' => $analysis['status'] === 'matched' ? date('Y-m-d H:i:s') : null,
                ]);
                $counts[$analysis['status']]++;
            }

            $pdo->prepare(
                'UPDATE bank_reconciliation_runs
                 SET matched_count = :matched, possible_count = :possible, unmatched_count = :unmatched,
                     fee_count = :fee, refund_count = :refund, direct_count = :direct
                 WHERE id = :id AND tenant_id = :tenant_id'
            )->execute([
                'matched' => $counts['matched'],
                'possible' => $counts['possible_match'],
                'unmatched' => $counts['unmatched'],
                'fee' => $counts['fee'],
                'refund' => $counts['refund'],
                'direct' => $counts['direct_deposit'],
                'id' => $runId,
                'tenant_id' => $tenantId,
            ]);

            $pdo->commit();
            Logger::write('Conciliação bancária executada', 'INFO', ['tenant_id' => $tenantId, 'run_id' => $runId] + $counts);

            return $this->fetchRun($tenantId, $runId);
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }
    }

    /** @return array<int, array<string, mixed>> */
    public function candidates(int $tenantId, int $itemId): array
    {
        $item = $this->fetchItemWithEntry($tenantId, $itemId);
        if ($item === null) {
            return [];
        }

        return $this->candidateBoletos($tenantId, (int) $item['bank_account_id'], $item, false);
    }

    /** @return array<string, mixed> */
    public function resolve(int $tenantId, int $itemId, string $action, ?int $boletoId, string $reason, int $userId): array
    {
        $pdo = Database::getInstance()->getConnection();
        $item = $this->fetchItemWithEntry($tenantId, $itemId);

        if ($item === null) {
            throw new \InvalidArgumentException('Item de conciliação não encontrado.');
        }

        if (!in_array((string) $item['status'], ['possible_match', 'unmatched', 'direct_deposit', 'fee', 'refund'], true)) {
            throw new \InvalidArgumentException('Item já resolvido ou não permite nova resolução.');
        }

        if ($reason === '') {
            throw new \InvalidArgumentException('Justificativa é obrigatória.');
        }

        $newStatus = match ($action) {
            'apply_payment' => 'matched',
            'ignore' => 'ignored',
            'mark_fee' => 'fee',
            'mark_direct_deposit' => 'direct_deposit',
            'mark_refund' => 'refund',
            default => throw new \InvalidArgumentException('Ação de conciliação inválida.'),
        };

        $pdo->beginTransaction();
        try {
            if ($action === 'apply_payment') {
                if ($boletoId === null || !$this->boletoBelongsToAccount($tenantId, $boletoId, (int) $item['bank_account_id'])) {
                    throw new \InvalidArgumentException('Boleto inválido para esta conta.');
                }
                $this->applyPayment($tenantId, $boletoId, (float) $item['amount'], (string) ($item['posted_at'] ?: $item['movement_at'] ?: date('Y-m-d')));
            }

            $pdo->prepare(
                'UPDATE bank_reconciliation_items
                 SET boleto_id = :boleto_id, status = :status, action = :action,
                     resolution_reason = :reason, resolved_by = :user_id, resolved_at = NOW()
                 WHERE id = :id AND tenant_id = :tenant_id'
            )->execute([
                'boleto_id' => $action === 'apply_payment' ? $boletoId : ($item['boleto_id'] ?: null),
                'status' => $newStatus,
                'action' => $action,
                'reason' => $reason,
                'user_id' => $userId > 0 ? $userId : null,
                'id' => $itemId,
                'tenant_id' => $tenantId,
            ]);

            $pdo->commit();
            return $this->fetchItemWithEntry($tenantId, $itemId) ?? [];
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }
    }

    /** @return array<string, mixed> */
    private function analyzeEntry(int $tenantId, int $bankAccountId, array $entry): array
    {
        $description = mb_strtolower((string) (($entry['description'] ?? '') . ' ' . ($entry['document_number'] ?? '') . ' ' . ($entry['complement'] ?? '') . ' ' . ($entry['transaction_id'] ?? '')));
        $direction = (string) ($entry['direction'] ?? 'unknown');

        if ($direction === 'debit' && preg_match('/\b(tarifa|taxa|cesta|iof)\b/u', $description) === 1) {
            return ['status' => 'fee', 'score' => 100, 'reason' => 'Débito identificado como tarifa/taxa bancária.'];
        }
        if ($direction === 'debit' && preg_match('/\b(estorno|devolu[cç][aã]o|devolucao)\b/u', $description) === 1) {
            return ['status' => 'refund', 'score' => 100, 'reason' => 'Débito identificado como estorno/devolução.'];
        }
        if ($direction !== 'credit') {
            return ['status' => 'unmatched', 'score' => 0, 'reason' => 'Lançamento não é crédito conciliável com boleto.'];
        }

        $strong = $this->strongMatch($tenantId, $bankAccountId, $entry, $description);
        if ($strong !== null) {
            return ['status' => 'matched', 'score' => $strong['score'], 'reason' => $strong['reason'], 'boleto_id' => (int) $strong['id']];
        }

        $candidates = $this->candidateBoletos($tenantId, $bankAccountId, $entry, true);
        if ($candidates !== []) {
            return ['status' => 'possible_match', 'score' => (int) $candidates[0]['score'], 'reason' => 'Valor/data compatíveis, sem identificador bancário forte.', 'boleto_id' => (int) $candidates[0]['id']];
        }

        return ['status' => 'direct_deposit', 'score' => 0, 'reason' => 'Crédito sem boleto correspondente; tratar como depósito direto ou divergência.'];
    }

    /** @return array<string, mixed>|null */
    private function strongMatch(int $tenantId, int $bankAccountId, array $entry, string $haystack): ?array
    {
        foreach (['pix_end_to_end_id', 'pix_txid', 'nosso_numero', 'protocol'] as $field) {
            $stmt = Database::getInstance()->getConnection()->prepare(
                "SELECT id, {$field}
                 FROM boletos
                 WHERE tenant_id = :tenant_id AND bank_account_id = :bank_account_id
                   AND {$field} IS NOT NULL AND {$field} <> ''
                   AND deleted_at IS NULL
                   AND status IN ('open', 'partial')
                 LIMIT 500"
            );
            $stmt->execute(['tenant_id' => $tenantId, 'bank_account_id' => $bankAccountId]);
            while (($row = $stmt->fetch(PDO::FETCH_ASSOC)) !== false) {
                $needle = mb_strtolower((string) $row[$field]);
                if ($needle !== '' && str_contains($haystack, $needle)) {
                    return ['id' => (int) $row['id'], 'score' => 100, 'reason' => "Identificador forte encontrado: {$field}."];
                }
            }
        }

        return null;
    }

    /** @return array<int, array<string, mixed>> */
    private function candidateBoletos(int $tenantId, int $bankAccountId, array $entry, bool $limitOne): array
    {
        $amount = round((float) ($entry['amount'] ?? 0), 2);
        $date = (string) ($entry['posted_at'] ?: $entry['movement_at'] ?: date('Y-m-d'));
        $stmt = Database::getInstance()->getConnection()->prepare(
            'SELECT id, protocol, nosso_numero, due_date, amount_original, amount_paid, status,
                    GREATEST(COALESCE(total_due_amount, amount_original), amount_original) AS expected_amount
             FROM boletos
             WHERE tenant_id = :tenant_id
               AND bank_account_id = :bank_account_id
               AND deleted_at IS NULL
               AND status IN ("open", "partial")
               AND ABS(GREATEST(COALESCE(total_due_amount, amount_original), amount_original) - COALESCE(amount_paid, 0) - :amount) <= 1.00
               AND due_date BETWEEN DATE_SUB(:posted_at_from, INTERVAL 90 DAY) AND DATE_ADD(:posted_at_to, INTERVAL 15 DAY)
             ORDER BY ABS(DATEDIFF(due_date, :posted_at_order)) ASC, id DESC
             LIMIT ' . ($limitOne ? '1' : '20')
        );
        $stmt->execute([
            'tenant_id' => $tenantId,
            'bank_account_id' => $bankAccountId,
            'amount' => $amount,
            'posted_at_from' => $date,
            'posted_at_to' => $date,
            'posted_at_order' => $date,
        ]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($rows as &$row) {
            $row['score'] = 70;
            $row['reason'] = 'Valor e data próximos.';
        }

        return $rows;
    }

    private function applyPayment(int $tenantId, int $boletoId, float $amount, string $paidAt): void
    {
        $stmt = Database::getInstance()->getConnection()->prepare(
            'SELECT id, amount_original, amount_paid, total_due_amount, status, deleted_at
             FROM boletos
             WHERE id = :id AND tenant_id = :tenant_id
             LIMIT 1 FOR UPDATE'
        );
        $stmt->execute(['id' => $boletoId, 'tenant_id' => $tenantId]);
        $boleto = $stmt->fetch(PDO::FETCH_ASSOC);

        $removedFromPlatform = $boleto !== false
            && ($boleto['deleted_at'] ?? null) !== null
            && (string) $boleto['deleted_at'] !== '';
        if ($boleto === false || $removedFromPlatform || !in_array((string) $boleto['status'], ['open', 'partial'], true)) {
            throw new \InvalidArgumentException('Boleto não permite baixa por conciliação.');
        }

        $paid = round((float) ($boleto['amount_paid'] ?? 0) + $amount, 2);
        $expected = round(max((float) ($boleto['total_due_amount'] ?? 0), (float) $boleto['amount_original']), 2);
        $status = $paid + 0.01 >= $expected ? 'paid' : 'partial';

        Database::getInstance()->getConnection()->prepare(
            'UPDATE boletos
             SET amount_paid = :amount_paid, paid_at = :paid_at, status = :status,
                 bank_fee = COALESCE(NULLIF(boletos.bank_fee, 0), (SELECT boleto_fee FROM bank_accounts ba WHERE ba.id = boletos.bank_account_id AND ba.tenant_id = boletos.tenant_id LIMIT 1)),
                 payment_source = "bank_reconciliation",
                 payment_notes = "Baixa aplicada por conciliação automática de extrato"
             WHERE id = :id AND tenant_id = :tenant_id AND deleted_at IS NULL'
        )->execute([
            'amount_paid' => $paid,
            'paid_at' => $paidAt,
            'status' => $status,
            'id' => $boletoId,
            'tenant_id' => $tenantId,
        ]);
    }

    /** @return array<string, mixed>|null */
    private function fetchAccount(int $tenantId, int $bankAccountId): ?array
    {
        $stmt = Database::getInstance()->getConnection()->prepare(
            'SELECT ba.id, bac.provider
             FROM bank_accounts ba
             LEFT JOIN bank_api_credentials bac ON bac.bank_account_id = ba.id
             WHERE ba.id = :id AND ba.tenant_id = :tenant_id LIMIT 1'
        );
        $stmt->execute(['id' => $bankAccountId, 'tenant_id' => $tenantId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row !== false ? $row : null;
    }

    /** @return array<int, array<string, mixed>> */
    private function fetchEntries(int $tenantId, int $bankAccountId, string $dateFrom, string $dateTo): array
    {
        $stmt = Database::getInstance()->getConnection()->prepare(
            'SELECT *
             FROM bank_statement_entries
             WHERE tenant_id = :tenant_id
               AND bank_account_id = :bank_account_id
               AND COALESCE(posted_at, movement_at) BETWEEN :date_from AND :date_to
             ORDER BY COALESCE(posted_at, movement_at) ASC, id ASC'
        );
        $stmt->execute(['tenant_id' => $tenantId, 'bank_account_id' => $bankAccountId, 'date_from' => $dateFrom, 'date_to' => $dateTo]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /** @return array<string, mixed> */
    private function fetchRun(int $tenantId, int $runId): array
    {
        $stmt = Database::getInstance()->getConnection()->prepare(
            'SELECT * FROM bank_reconciliation_runs WHERE tenant_id = :tenant_id AND id = :id LIMIT 1'
        );
        $stmt->execute(['tenant_id' => $tenantId, 'id' => $runId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row !== false ? $row : [];
    }

    /** @return array<string, mixed>|null */
    private function fetchItemWithEntry(int $tenantId, int $itemId): ?array
    {
        $stmt = Database::getInstance()->getConnection()->prepare(
            'SELECT bri.*, bse.bank_account_id, bse.transaction_id, bse.posted_at, bse.movement_at,
                    bse.description, bse.document_number, bse.direction, bse.amount, bse.complement
             FROM bank_reconciliation_items bri
             INNER JOIN bank_statement_entries bse ON bse.id = bri.bank_statement_entry_id
                AND bse.tenant_id = bri.tenant_id
             WHERE bri.id = :id AND bri.tenant_id = :tenant_id
             LIMIT 1'
        );
        $stmt->execute(['id' => $itemId, 'tenant_id' => $tenantId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row !== false ? $row : null;
    }

    private function boletoBelongsToAccount(int $tenantId, int $boletoId, int $bankAccountId): bool
    {
        $stmt = Database::getInstance()->getConnection()->prepare(
            'SELECT COUNT(*) FROM boletos
             WHERE id = :id AND tenant_id = :tenant_id AND bank_account_id = :bank_account_id
               AND deleted_at IS NULL
               AND status IN ("open", "partial")'
        );
        $stmt->execute(['id' => $boletoId, 'tenant_id' => $tenantId, 'bank_account_id' => $bankAccountId]);

        return (int) $stmt->fetchColumn() > 0;
    }
}
