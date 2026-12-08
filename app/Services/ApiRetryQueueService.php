<?php

declare(strict_types=1);

namespace App\Services;

use App\Banking\BankingApiException;
use App\Banking\ProviderFactory;
use App\Core\Database;
use App\Core\Logger;
use App\Repositories\BoletoLookupRepository;
use PDO;
use Throwable;

/**
 * Processa api_retry_queue sem sessão, para o cron e para o endpoint do tenant.
 *
 * Escalonamento após falha retentável (índice = attempt_count já incrementado):
 *   $retryDelays = [300, 900, 3600]
 *   delay = $retryDelays[$attemptCount] ?? 3600
 * A primeira execução parte de attempt_count 0, então attemptCount vira 1 e o
 * atraso usado é 900s (15 min). O índice 0 (300s) não é usado aqui: os 5 min
 * iniciais vêm do enqueue (next_attempt_at = now+5min). A segunda falha espera
 * 3600s. Na terceira (attemptCount === max_attempts, padrão 3) o item esgota.
 */
final class ApiRetryQueueService
{
    /** @var list<int> */
    private const RETRY_DELAYS = [300, 900, 3600];

    /**
     * @return array{
     *     processed:int,
     *     retried:int,
     *     exhausted:int,
     *     items:list<array{queue_id:int,boleto_id:int,tenant_id:int,outcome:string,error:?string}>
     * }
     */
    public function process(?int $tenantId = null, int $limit = 50): array
    {
        if ($limit < 1) {
            $limit = 50;
        }

        $pdo = Database::getInstance()->getConnection();
        $processed = 0;
        $retried = 0;
        $exhausted = 0;
        $items = [];

        foreach ($this->pendingItems($pdo, $tenantId, $limit) as $item) {
            $queueId = (int) $item['id'];
            $boletoId = (int) $item['boleto_id'];
            $itemTenantId = (int) $item['tenant_id'];
            $bankAccountId = (int) $item['bank_account_id'];
            $attemptCount = (int) $item['attempt_count'] + 1;
            $maxAttempts = (int) $item['max_attempts'];

            $lock = $pdo->prepare(
                'UPDATE api_retry_queue SET status = "processing" WHERE id = :id AND status = "pending"'
            );
            $lock->execute(['id' => $queueId]);
            if ($lock->rowCount() !== 1) {
                continue;
            }

            try {
                $boleto = (new BoletoLookupRepository())->find($boletoId, $itemTenantId);
                $account = $this->fetchAccount($pdo, $bankAccountId, $itemTenantId);

                if ($boleto === null || $account === null || $this->boletoRemoved($boleto)) {
                    $this->markCompleted($pdo, $queueId);
                    $processed++;
                    $items[] = $this->detail($queueId, $boletoId, $itemTenantId, 'completed', null);
                    continue;
                }

                if (!in_array((string) ($boleto['status'] ?? ''), ['open', 'partial'], true)) {
                    $this->markCompleted($pdo, $queueId);
                    $processed++;
                    $items[] = $this->detail($queueId, $boletoId, $itemTenantId, 'completed', null);
                    continue;
                }

                $provider = ProviderFactory::for($account);
                $chargeRules = $this->fetchChargeRules($pdo, (int) $boleto['contribution_type_id'], $itemTenantId);
                $nossoNumero = $this->newNossoNumero((int) $account['next_boleto_number']);
                $boleto['nosso_numero'] = $nossoNumero;

                $result = $provider->registerBoleto($account, $boleto + $chargeRules);

                $pdo->prepare(
                    'UPDATE boletos
                     SET nosso_numero = :nosso_numero, bank_registration_method = "api",
                         linha_digitavel = :linha_digitavel, codigo_barras = :codigo_barras,
                         pix_txid = :pix_txid, pix_qr_code = :pix_qr_code,
                         pix_copy_paste = :pix_copy_paste, pix_location_id = :pix_location_id,
                         pix_status = :pix_status
                     WHERE id = :id AND tenant_id = :tenant_id AND nosso_numero IS NULL'
                )->execute([
                    'nosso_numero' => ($result['nosso_numero'] ?? '') !== '' ? $result['nosso_numero'] : $nossoNumero,
                    'linha_digitavel' => $result['linha_digitavel'] ?? '',
                    'codigo_barras' => $result['codigo_barras'] ?? '',
                    'pix_txid' => $result['pix_txid'] ?? null,
                    'pix_qr_code' => $result['pix_qr_code'] ?? null,
                    'pix_copy_paste' => $result['pix_copy_paste'] ?? null,
                    'pix_location_id' => $result['pix_location_id'] ?? null,
                    'pix_status' => $result['pix_status'] ?? 'none',
                    'id' => $boletoId,
                    'tenant_id' => $itemTenantId,
                ]);

                $pdo->prepare(
                    'UPDATE bank_accounts SET next_boleto_number = next_boleto_number + 1 WHERE id = :id AND tenant_id = :tenant_id'
                )->execute(['id' => $bankAccountId, 'tenant_id' => $itemTenantId]);

                $pdo->prepare(
                    'UPDATE api_retry_queue SET status = "completed", attempt_count = :count, updated_at = NOW() WHERE id = :id'
                )->execute(['id' => $queueId, 'count' => $attemptCount]);

                $processed++;
                $items[] = $this->detail($queueId, $boletoId, $itemTenantId, 'completed', null);
            } catch (BankingApiException $apiEx) {
                $error = substr($apiEx->getTechnicalMessage(), 0, 65535);
                $outcome = $this->failItem(
                    $pdo,
                    $queueId,
                    $attemptCount,
                    $maxAttempts,
                    $error,
                    $apiEx->isRetryable(),
                    $retried,
                    $exhausted
                );
                Logger::write('Falha ao reprocessar registro de boleto na fila', 'ERROR', [
                    'queue_id' => $queueId,
                    'tenant_id' => $itemTenantId,
                    'boleto_id' => $boletoId,
                    'attempt_count' => $attemptCount,
                    'retryable' => $apiEx->isRetryable(),
                    'outcome' => $outcome,
                    'error' => $error,
                ]);
                $items[] = $this->detail($queueId, $boletoId, $itemTenantId, $outcome, $error);
            } catch (Throwable $exception) {
                $error = substr($exception->getMessage(), 0, 65535);
                $outcome = $this->failItem(
                    $pdo,
                    $queueId,
                    $attemptCount,
                    $maxAttempts,
                    $error,
                    true,
                    $retried,
                    $exhausted
                );
                Logger::write('Erro inesperado ao reprocessar fila de registro de boleto', 'ERROR', [
                    'queue_id' => $queueId,
                    'tenant_id' => $itemTenantId,
                    'boleto_id' => $boletoId,
                    'attempt_count' => $attemptCount,
                    'outcome' => $outcome,
                    'error' => $error,
                ]);
                $items[] = $this->detail($queueId, $boletoId, $itemTenantId, $outcome, $error);
            }
        }

        return [
            'processed' => $processed,
            'retried' => $retried,
            'exhausted' => $exhausted,
            'items' => $items,
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function pendingItems(PDO $pdo, ?int $tenantId, int $limit): array
    {
        $sql = 'SELECT * FROM api_retry_queue
                WHERE status = "pending"
                  AND next_attempt_at <= NOW()';

        if ($tenantId !== null && $tenantId > 0) {
            $sql .= ' AND tenant_id = :tenant_id';
        }

        $sql .= ' ORDER BY next_attempt_at ASC LIMIT :limit';

        $statement = $pdo->prepare($sql);
        if ($tenantId !== null && $tenantId > 0) {
            $statement->bindValue(':tenant_id', $tenantId, PDO::PARAM_INT);
        }
        $statement->bindValue(':limit', $limit, PDO::PARAM_INT);
        $statement->execute();

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function fetchAccount(PDO $pdo, int $id, int $tenantId): ?array
    {
        if ($id <= 0) {
            return null;
        }

        $statement = $pdo->prepare(
            'SELECT bank_accounts.id, bank_accounts.tenant_id,
                    bank_accounts.number AS account_number,
                    bank_accounts.digit AS account_digit,
                    bank_accounts.agreement_code, bank_accounts.sicoob_contract,
                    bank_accounts.wallet_code, bank_accounts.wallet_variation,
                    bank_accounts.next_batch_number,
                    bank_accounts.next_boleto_number, bank_accounts.status,
                    bank_accounts.account_type, bank_accounts.boleto_registration_enabled,
                    bank_accounts.bolepix_enabled, bank_accounts.pix_key, bank_accounts.pix_key_type,
                    bank_accounts.pix_expiration_seconds,
                    bank_accounts.caixa_sitcs_enabled, bank_accounts.caixa_sitcs_entity_type,
                    bank_accounts.caixa_sitcs_union_code_5, bank_accounts.caixa_sitcs_union_digit,
                    bank_accounts.caixa_sitcs_payment_type,
                    bank_accounts.caixa_sitcs_min_amount, bank_accounts.caixa_sitcs_max_amount,
                    bank_branches.code AS branch_code, bank_branches.digit AS branch_digit,
                    banks.code_febraban AS bank_code_febraban, banks.name AS bank_name,
                    tenants.name AS tenant_name, tenants.cnpj AS tenant_document
                FROM bank_accounts
                INNER JOIN bank_branches ON bank_branches.id = bank_accounts.branch_id
                    AND bank_branches.tenant_id = bank_accounts.tenant_id
                INNER JOIN banks ON banks.id = bank_branches.bank_id
                    AND banks.tenant_id = bank_accounts.tenant_id
                INNER JOIN tenants ON tenants.id = bank_accounts.tenant_id
                WHERE bank_accounts.id = :id
                    AND bank_accounts.tenant_id = :tenant_id
                    AND bank_accounts.status = 1
                    AND bank_branches.status = 1
                    AND banks.status = 1
                LIMIT 1'
        );
        $statement->execute(['id' => $id, 'tenant_id' => $tenantId]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);

        return $row !== false ? $row : null;
    }

    /**
     * @return array{fine_percent:float, monthly_interest_percent:float}
     */
    private function fetchChargeRules(PDO $pdo, int $typeId, int $tenantId): array
    {
        $statement = $pdo->prepare(
            'SELECT fine_percent, monthly_interest_percent
             FROM contribution_types
             WHERE id = :id AND tenant_id = :tenant_id
             LIMIT 1'
        );
        $statement->execute(['id' => $typeId, 'tenant_id' => $tenantId]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);

        if ($row === false) {
            return ['fine_percent' => 0.0, 'monthly_interest_percent' => 0.0];
        }

        return [
            'fine_percent' => (float) ($row['fine_percent'] ?? 0),
            'monthly_interest_percent' => (float) ($row['monthly_interest_percent'] ?? 0),
        ];
    }

    /** @param array<string, mixed> $boleto */
    private function boletoRemoved(array $boleto): bool
    {
        $deletedAt = $boleto['deleted_at'] ?? null;

        return $deletedAt !== null && (string) $deletedAt !== '';
    }

    private function newNossoNumero(int $sequence): string
    {
        return str_pad((string) $sequence, 10, '0', STR_PAD_LEFT);
    }

    private function markCompleted(PDO $pdo, int $queueId): void
    {
        $pdo->prepare('UPDATE api_retry_queue SET status = "completed", updated_at = NOW() WHERE id = :id')
            ->execute(['id' => $queueId]);
    }

    private function failItem(
        PDO $pdo,
        int $queueId,
        int $attemptCount,
        int $maxAttempts,
        string $error,
        bool $retryable,
        int &$retried,
        int &$exhausted
    ): string {
        if ($retryable && $attemptCount < $maxAttempts) {
            $delay = self::RETRY_DELAYS[$attemptCount] ?? 3600;
            $next = date('Y-m-d H:i:s', time() + $delay);
            $pdo->prepare(
                'UPDATE api_retry_queue
                 SET status = "pending", attempt_count = :count, next_attempt_at = :next, last_error = :error, updated_at = NOW()
                 WHERE id = :id'
            )->execute([
                'id' => $queueId,
                'count' => $attemptCount,
                'next' => $next,
                'error' => $error,
            ]);
            $retried++;

            return 'retried';
        }

        $pdo->prepare(
            'UPDATE api_retry_queue
             SET status = "exhausted", attempt_count = :count, last_error = :error, updated_at = NOW()
             WHERE id = :id'
        )->execute([
            'id' => $queueId,
            'count' => $attemptCount,
            'error' => $error,
        ]);
        $exhausted++;

        return 'exhausted';
    }

    /**
     * @return array{queue_id:int,boleto_id:int,tenant_id:int,outcome:string,error:?string}
     */
    private function detail(int $queueId, int $boletoId, int $tenantId, string $outcome, ?string $error): array
    {
        return [
            'queue_id' => $queueId,
            'boleto_id' => $boletoId,
            'tenant_id' => $tenantId,
            'outcome' => $outcome,
            'error' => $error,
        ];
    }
}
