<?php

declare(strict_types=1);

namespace App\Services;

use App\Banking\BankingApiException;
use App\Banking\ProviderFactory;
use App\Core\Database;
use App\Core\Logger;
use PDO;
use Throwable;

final class BoletoApiRegistrationJobService
{
    /**
     * @param array<string, mixed> $type
     * @param array<string, mixed> $payload
     * @param list<array<string, mixed>> $generated
     * @param list<array<string, mixed>> $invalidCompanies
     * @return array<string, mixed>
     */
    public function createJob(
        int $tenantId,
        ?int $userId,
        int $batchId,
        array $type,
        int $exerciseYear,
        string $dueDate,
        int $accountantId,
        array $payload,
        array $generated,
        array $invalidCompanies = []
    ): array {
        $pdo = Database::getInstance()->getConnection();
        $totalAmount = 0.0;
        foreach ($generated as $item) {
            $totalAmount += (float) ($item['amount_original'] ?? 0);
        }

        $pdo->beginTransaction();
        try {
            $insertJob = $pdo->prepare(
                'INSERT INTO boleto_generation_jobs
                    (tenant_id, user_id, billing_batch_id, contribution_type_id, bank_account_id,
                     exercise_year, due_date, accountant_id, registration_mode, provider, status,
                     total_candidates, total_valid, total_invalid, total_generated, total_amount,
                     payload, invalid_companies)
                 VALUES
                    (:tenant_id, :user_id, :billing_batch_id, :contribution_type_id, :bank_account_id,
                     :exercise_year, :due_date, :accountant_id, "api", :provider, "pending",
                     :total_candidates, :total_valid, :total_invalid, :total_generated, :total_amount,
                     :payload, :invalid_companies)'
            );
            $insertJob->execute([
                'tenant_id' => $tenantId,
                'user_id' => $userId,
                'billing_batch_id' => $batchId,
                'contribution_type_id' => (int) $type['id'],
                'bank_account_id' => (int) $type['bank_account_id'],
                'exercise_year' => $exerciseYear,
                'due_date' => $dueDate,
                'accountant_id' => $accountantId > 0 ? $accountantId : null,
                'provider' => BankingEligibilityService::PROVIDER_SICOOB_API,
                'total_candidates' => count($generated) + count($invalidCompanies),
                'total_valid' => count($generated),
                'total_invalid' => count($invalidCompanies),
                'total_generated' => count($generated),
                'total_amount' => round($totalAmount, 2),
                'payload' => json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'invalid_companies' => json_encode($invalidCompanies, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            ]);
            $jobId = (int) $pdo->lastInsertId();

            $insertItem = $pdo->prepare(
                'INSERT INTO boleto_generation_job_items
                    (tenant_id, job_id, company_id, boleto_id, status, amount, due_date)
                 VALUES
                    (:tenant_id, :job_id, :company_id, :boleto_id, "pending", :amount, :due_date)'
            );
            foreach ($generated as $item) {
                $insertItem->execute([
                    'tenant_id' => $tenantId,
                    'job_id' => $jobId,
                    'company_id' => (int) ($item['company_id'] ?? 0),
                    'boleto_id' => (int) ($item['id'] ?? 0),
                    'amount' => (float) ($item['amount_original'] ?? 0),
                    'due_date' => (string) ($item['due_date'] ?? $dueDate),
                ]);
            }

            $pdo->commit();
        } catch (Throwable $exception) {
            $pdo->rollBack();
            throw $exception;
        }

        $this->spawnWorker($jobId);

        return $this->status($tenantId, $jobId) ?? ['id' => $jobId, 'status' => 'pending'];
    }

    /** @return array<string, mixed>|null */
    public function status(int $tenantId, int $jobId): ?array
    {
        $this->reconcileJobItems($tenantId, $jobId);

        $pdo = Database::getInstance()->getConnection();
        $jobStmt = $pdo->prepare(
            'SELECT *
             FROM boleto_generation_jobs
             WHERE id = :id AND tenant_id = :tenant_id
             LIMIT 1'
        );
        $jobStmt->execute(['id' => $jobId, 'tenant_id' => $tenantId]);
        $job = $jobStmt->fetch(PDO::FETCH_ASSOC);
        if ($job === false) {
            return null;
        }

        $countsStmt = $pdo->prepare(
            'SELECT status, COUNT(*) AS total
             FROM boleto_generation_job_items
             WHERE job_id = :job_id AND tenant_id = :tenant_id
             GROUP BY status'
        );
        $countsStmt->execute(['job_id' => $jobId, 'tenant_id' => $tenantId]);
        $counts = [];
        foreach ($countsStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $counts[(string) $row['status']] = (int) $row['total'];
        }

        $errorsStmt = $pdo->prepare(
            'SELECT boleto_generation_job_items.boleto_id, boleto_generation_job_items.company_id,
                    boleto_generation_job_items.error_message, boleto_generation_job_items.retryable,
                    companies.razao_social, companies.cnpj
             FROM boleto_generation_job_items
             LEFT JOIN companies ON companies.id = boleto_generation_job_items.company_id
                AND companies.tenant_id = boleto_generation_job_items.tenant_id
             WHERE boleto_generation_job_items.job_id = :job_id
                AND boleto_generation_job_items.tenant_id = :tenant_id
                AND boleto_generation_job_items.status = "error"
             ORDER BY boleto_generation_job_items.updated_at DESC
             LIMIT 20'
        );
        $errorsStmt->execute(['job_id' => $jobId, 'tenant_id' => $tenantId]);

        $total = (int) ($job['total_generated'] ?? 0);
        $registered = (int) ($counts['registered'] ?? 0);
        $errors = (int) ($counts['error'] ?? 0);
        $pending = (int) ($counts['pending'] ?? 0);
        $processing = (int) ($counts['processing'] ?? 0);
        $finished = $total > 0 && ($registered + $errors + (int) ($counts['skipped'] ?? 0)) >= $total;

        if ($finished && !in_array((string) $job['status'], ['completed', 'failed', 'cancelled'], true)) {
            $this->finishJob($tenantId, $jobId);
            $job['status'] = 'completed';
            $job['finished_at'] = date('Y-m-d H:i:s');
        }

        return [
            'id' => (int) $job['id'],
            'status' => (string) $job['status'],
            'total' => $total,
            'registered' => $registered,
            'errors' => $errors,
            'pending' => $pending,
            'processing' => $processing,
            'generated' => (int) ($job['total_generated'] ?? 0),
            'invalid' => (int) ($job['total_invalid'] ?? 0),
            'created_at' => (string) ($job['created_at'] ?? ''),
            'started_at' => (string) ($job['started_at'] ?? ''),
            'finished_at' => (string) ($job['finished_at'] ?? ''),
            'error_items' => $errorsStmt->fetchAll(PDO::FETCH_ASSOC),
        ];
    }

    /** @return array<string, mixed> */
    public function process(int $tenantId, int $jobId, int $limit = 10): array
    {
        $pdo = Database::getInstance()->getConnection();
        $job = $this->fetchJob($tenantId, $jobId);
        if ($job === null) {
            return ['success' => false, 'message' => 'Tarefa de geração não encontrada.'];
        }

        $this->reconcileJobItems($tenantId, $jobId);

        if (in_array((string) $job['status'], ['completed', 'failed', 'cancelled'], true)) {
            return ['success' => true, 'job' => $this->status($tenantId, $jobId)];
        }

        $pdo->prepare(
            'UPDATE boleto_generation_jobs
             SET status = "processing", started_at = COALESCE(started_at, NOW())
             WHERE id = :id AND tenant_id = :tenant_id AND status IN ("pending", "processing")'
        )->execute(['id' => $jobId, 'tenant_id' => $tenantId]);

        $items = $this->pendingItems($tenantId, $jobId, max(1, min(50, $limit)));
        if ($items === []) {
            $this->reconcileJobItems($tenantId, $jobId);
            $status = $this->status($tenantId, $jobId);
            return ['success' => true, 'job' => $status];
        }

        $account = $this->fetchBankAccount((int) $job['bank_account_id'], $tenantId);
        if ($account === null) {
            $this->failAllPending($tenantId, $jobId, 'Conta bancária ativa não encontrada.');
            return ['success' => true, 'job' => $this->status($tenantId, $jobId)];
        }

        $provider = ProviderFactory::for($account);
        if (!$provider->supportsApiRegistration()) {
            $this->failAllPending($tenantId, $jobId, 'A conta bancária não possui registro por API.');
            return ['success' => true, 'job' => $this->status($tenantId, $jobId)];
        }

        $chargeRules = $this->fetchChargeRules((int) $job['contribution_type_id'], $tenantId);
        foreach ($items as $item) {
            $this->processItem($tenantId, $jobId, $account, $provider, $chargeRules, $item);
        }

        return ['success' => true, 'job' => $this->status($tenantId, $jobId)];
    }

    private function spawnWorker(int $jobId): void
    {
        if (!defined('BASE_PATH')) {
            return;
        }

        $script = BASE_PATH . '/tasks/process_boleto_generation_job.php';
        if (!is_file($script) || !function_exists('exec')) {
            return;
        }

        $cmd = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($script) . ' ' . (int) $jobId . ' > /dev/null 2>&1 &';
        @exec($cmd);
    }

    /** @return array<string, mixed>|null */
    private function fetchJob(int $tenantId, int $jobId): ?array
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT *
             FROM boleto_generation_jobs
             WHERE id = :id AND tenant_id = :tenant_id
             LIMIT 1'
        );
        $statement->execute(['id' => $jobId, 'tenant_id' => $tenantId]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);

        return $row !== false ? $row : null;
    }

    /** @return list<array<string, mixed>> */
    private function pendingItems(int $tenantId, int $jobId, int $limit): array
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT boleto_generation_job_items.id AS job_item_id,
                    boleto_generation_job_items.attempts,
                    boletos.id, boletos.company_id, boletos.protocol, boletos.amount_original,
                    boletos.due_date, boletos.installment_number, boletos.installment_count,
                    boletos.bank_account_id, boletos.nosso_numero, boletos.deleted_at,
                    companies.razao_social, companies.cnpj, companies.address, companies.number,
                    companies.district, companies.zip_code,
                    cities.name AS city_name, cities.uf AS city_uf,
                    companies.email_1
             FROM boleto_generation_job_items
             INNER JOIN boletos ON boletos.id = boleto_generation_job_items.boleto_id
                AND boletos.tenant_id = boleto_generation_job_items.tenant_id
             INNER JOIN companies ON companies.id = boletos.company_id
                AND companies.tenant_id = boletos.tenant_id
             LEFT JOIN cities ON cities.id = companies.city_id
                AND cities.tenant_id = companies.tenant_id
             WHERE boleto_generation_job_items.tenant_id = :tenant_id
                AND boleto_generation_job_items.job_id = :job_id
                AND boleto_generation_job_items.status = "pending"
             ORDER BY boleto_generation_job_items.id ASC
             LIMIT :limit'
        );
        $statement->bindValue(':tenant_id', $tenantId, PDO::PARAM_INT);
        $statement->bindValue(':job_id', $jobId, PDO::PARAM_INT);
        $statement->bindValue(':limit', $limit, PDO::PARAM_INT);
        $statement->execute();

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * @param array<string, mixed> $account
     * @param object $provider
     * @param array<string, float> $chargeRules
     * @param array<string, mixed> $item
     */
    private function processItem(int $tenantId, int $jobId, array $account, object $provider, array $chargeRules, array $item): void
    {
        $pdo = Database::getInstance()->getConnection();
        $nossoNumero = '';
        $jobItemId = (int) $item['job_item_id'];
        $boletoId = (int) $item['id'];

        if (($item['deleted_at'] ?? null) !== null && (string) $item['deleted_at'] !== '') {
            $pdo->prepare(
                'UPDATE boleto_generation_job_items
                 SET status = "skipped", error_message = :message
                 WHERE id = :id AND tenant_id = :tenant_id AND status = "pending"'
            )->execute([
                'message' => 'Boleto removido da plataforma antes do registro no banco.',
                'id' => $jobItemId,
                'tenant_id' => $tenantId,
            ]);
            $this->refreshCounters($tenantId, $jobId);
            return;
        }

        try {
            $pdo->beginTransaction();
            $sequenceStmt = $pdo->prepare(
                'SELECT next_boleto_number
                 FROM bank_accounts
                 WHERE id = :id AND tenant_id = :tenant_id
                 FOR UPDATE'
            );
            $sequenceStmt->execute(['id' => (int) $account['id'], 'tenant_id' => $tenantId]);
            $sequence = (int) $sequenceStmt->fetchColumn();
            $nossoNumero = $this->newNossoNumero($sequence);

            $pdo->prepare(
                'UPDATE bank_accounts
                 SET next_boleto_number = next_boleto_number + 1
                 WHERE id = :id AND tenant_id = :tenant_id'
            )->execute(['id' => (int) $account['id'], 'tenant_id' => $tenantId]);

            $pdo->prepare(
                'UPDATE boleto_generation_job_items
                 SET status = "processing", attempts = attempts + 1, nosso_numero = :nosso_numero
                 WHERE id = :id AND tenant_id = :tenant_id AND status = "pending"'
            )->execute(['nosso_numero' => $nossoNumero, 'id' => $jobItemId, 'tenant_id' => $tenantId]);
            $pdo->commit();

            $boletoPayload = $item;
            $boletoPayload['nosso_numero'] = $nossoNumero;
            $result = $provider->registerBoleto($account, $boletoPayload + $chargeRules);
            $this->markRegistered($tenantId, $jobId, $jobItemId, $boletoId, $nossoNumero, $result);
        } catch (BankingApiException $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $this->markError(
                $tenantId,
                $jobId,
                $jobItemId,
                $boletoId,
                $exception->getMessage(),
                $exception->isRetryable(),
                $exception->toUserPayload()
            );
            if ($exception->isRetryable()) {
                $this->enqueueApiRetry($tenantId, $boletoId, (int) $account['id'], 'register', $exception->getMessage());
            }
            Logger::write('Falha ao registrar boleto via tarefa API', 'ERROR', [
                'tenant_id' => $tenantId,
                'job_id' => $jobId,
                'boleto_id' => $boletoId,
                'nosso_numero' => $nossoNumero,
                'http_status' => $exception->getHttpStatus(),
                'retryable' => $exception->isRetryable(),
                'category' => $exception->getCategory(),
                'bank_code' => $exception->getBankCode(),
                'error' => $exception->getTechnicalMessage(),
            ]);
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $this->markError($tenantId, $jobId, $jobItemId, $boletoId, $exception->getMessage(), false, null);
            Logger::write('Erro inesperado no registro assíncrono de boleto', 'ERROR', [
                'tenant_id' => $tenantId,
                'job_id' => $jobId,
                'boleto_id' => $boletoId,
                'error' => $exception->getMessage(),
            ]);
        }
    }

    /** @param array<string, mixed> $result */
    private function markRegistered(int $tenantId, int $jobId, int $jobItemId, int $boletoId, string $fallbackNossoNumero, array $result): void
    {
        $pdo = Database::getInstance()->getConnection();
        $nossoNumero = (string) ($result['nosso_numero'] ?? '') ?: $fallbackNossoNumero;
        $pdo->prepare(
            'UPDATE boletos
             SET nosso_numero = :nosso_numero,
                 bank_registration_method = "api",
                 linha_digitavel = :linha_digitavel,
                 codigo_barras = :codigo_barras,
                 pix_txid = :pix_txid,
                 pix_qr_code = :pix_qr_code,
                 pix_copy_paste = :pix_copy_paste,
                 pix_location_id = :pix_location_id,
                 pix_status = :pix_status
             WHERE id = :id AND tenant_id = :tenant_id AND nosso_numero IS NULL'
        )->execute([
            'nosso_numero' => $nossoNumero,
            'linha_digitavel' => $result['linha_digitavel'] ?? '',
            'codigo_barras' => $result['codigo_barras'] ?? '',
            'pix_txid' => $result['pix_txid'] ?? null,
            'pix_qr_code' => $result['pix_qr_code'] ?? null,
            'pix_copy_paste' => $result['pix_copy_paste'] ?? null,
            'pix_location_id' => $result['pix_location_id'] ?? null,
            'pix_status' => $result['pix_status'] ?? 'none',
            'id' => $boletoId,
            'tenant_id' => $tenantId,
        ]);

        $bankError = null;
        $errorMessage = null;
        $status = 'registered';
        if (!empty($result['pix_error'])) {
            $bankError = $result['pix_error'];
            $errorMessage = (string) ($result['pix_error']['message'] ?? 'Boleto registrado, mas o Pix não foi gerado.');
        }

        $pdo->prepare(
            'UPDATE boleto_generation_job_items
             SET status = :status,
                 nosso_numero = :nosso_numero,
                 error_message = :error_message,
                 bank_error = :bank_error,
                 retryable = 0
             WHERE id = :id AND tenant_id = :tenant_id'
        )->execute([
            'status' => $status,
            'nosso_numero' => $nossoNumero,
            'error_message' => $errorMessage,
            'bank_error' => $bankError !== null ? json_encode($bankError, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null,
            'id' => $jobItemId,
            'tenant_id' => $tenantId,
        ]);

        $this->refreshCounters($tenantId, $jobId);
    }

    /** @param array<string, mixed>|null $bankError */
    private function markError(int $tenantId, int $jobId, int $jobItemId, int $boletoId, string $message, bool $retryable, ?array $bankError): void
    {
        Database::getInstance()->getConnection()->prepare(
            'UPDATE boleto_generation_job_items
             SET status = "error",
                 error_message = :error_message,
                 retryable = :retryable,
                 bank_error = :bank_error
             WHERE id = :id AND tenant_id = :tenant_id'
        )->execute([
            'error_message' => mb_substr($message, 0, 500),
            'retryable' => $retryable ? 1 : 0,
            'bank_error' => $bankError !== null ? json_encode($bankError, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null,
            'id' => $jobItemId,
            'tenant_id' => $tenantId,
        ]);

        $this->refreshCounters($tenantId, $jobId);
    }

    private function refreshCounters(int $tenantId, int $jobId): void
    {
        $pdo = Database::getInstance()->getConnection();
        $statement = $pdo->prepare(
            'SELECT
                SUM(status = "registered") AS registered,
                SUM(status = "error") AS errors,
                SUM(status = "skipped") AS skipped
             FROM boleto_generation_job_items
             WHERE job_id = :job_id AND tenant_id = :tenant_id'
        );
        $statement->execute(['job_id' => $jobId, 'tenant_id' => $tenantId]);
        $row = $statement->fetch(PDO::FETCH_ASSOC) ?: [];

        $pdo->prepare(
            'UPDATE boleto_generation_jobs
             SET total_registered = :registered,
                 total_errors = :errors,
                 total_skipped = :skipped
             WHERE id = :id AND tenant_id = :tenant_id'
        )->execute([
            'registered' => (int) ($row['registered'] ?? 0),
            'errors' => (int) ($row['errors'] ?? 0),
            'skipped' => (int) ($row['skipped'] ?? 0),
            'id' => $jobId,
            'tenant_id' => $tenantId,
        ]);
    }

    private function finishJob(int $tenantId, int $jobId): void
    {
        $this->refreshCounters($tenantId, $jobId);
        Database::getInstance()->getConnection()->prepare(
            'UPDATE boleto_generation_jobs
             SET status = "completed", finished_at = COALESCE(finished_at, NOW())
             WHERE id = :id AND tenant_id = :tenant_id AND status IN ("pending", "processing")'
        )->execute(['id' => $jobId, 'tenant_id' => $tenantId]);
    }

    private function reconcileJobItems(int $tenantId, int $jobId): void
    {
        $pdo = Database::getInstance()->getConnection();

        $pdo->prepare(
            'UPDATE boleto_generation_job_items ji
             INNER JOIN boletos b
                ON b.id = ji.boleto_id
               AND b.tenant_id = ji.tenant_id
             SET ji.status = "registered",
                 ji.nosso_numero = COALESCE(NULLIF(ji.nosso_numero, ""), b.nosso_numero),
                 ji.error_message = NULL,
                 ji.retryable = 0
             WHERE ji.tenant_id = :tenant_id
               AND ji.job_id = :job_id
               AND ji.status IN ("pending", "processing")
               AND b.nosso_numero IS NOT NULL
               AND TRIM(b.nosso_numero) <> ""'
        )->execute(['tenant_id' => $tenantId, 'job_id' => $jobId]);

        $pdo->prepare(
            'UPDATE boleto_generation_job_items
             SET status = "pending"
             WHERE tenant_id = :tenant_id
               AND job_id = :job_id
               AND status = "processing"
               AND updated_at < (NOW() - INTERVAL 3 MINUTE)'
        )->execute(['tenant_id' => $tenantId, 'job_id' => $jobId]);

        $this->refreshCounters($tenantId, $jobId);
    }

    private function failAllPending(int $tenantId, int $jobId, string $message): void
    {
        Database::getInstance()->getConnection()->prepare(
            'UPDATE boleto_generation_job_items
             SET status = "error", error_message = :message, retryable = 0
             WHERE job_id = :job_id AND tenant_id = :tenant_id AND status IN ("pending", "processing")'
        )->execute(['message' => mb_substr($message, 0, 500), 'job_id' => $jobId, 'tenant_id' => $tenantId]);
        $this->finishJob($tenantId, $jobId);
    }

    /** @return array<string, mixed>|null */
    private function fetchBankAccount(int $id, int $tenantId): ?array
    {
        $statement = Database::getInstance()->getConnection()->prepare(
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

    /** @return array{fine_percent:float, monthly_interest_percent:float} */
    private function fetchChargeRules(int $typeId, int $tenantId): array
    {
        $statement = Database::getInstance()->getConnection()->prepare(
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

    private function enqueueApiRetry(int $tenantId, int $boletoId, int $bankAccountId, string $operation, string $message): void
    {
        try {
            Database::getInstance()->getConnection()->prepare(
                'INSERT INTO api_retry_queue (tenant_id, boleto_id, bank_account_id, operation, next_attempt_at, last_error)
                 VALUES (:tenant_id, :boleto_id, :bank_account_id, :operation, :next_attempt_at, :last_error)'
            )->execute([
                'tenant_id' => $tenantId,
                'boleto_id' => $boletoId,
                'bank_account_id' => $bankAccountId,
                'operation' => $operation,
                'next_attempt_at' => date('Y-m-d H:i:s', time() + 300),
                'last_error' => mb_substr($message, 0, 1000),
            ]);
        } catch (Throwable $exception) {
            Logger::write('Falha ao enfileirar retry de tarefa API', 'ERROR', [
                'boleto_id' => $boletoId,
                'error' => $exception->getMessage(),
            ]);
        }
    }

    private function newNossoNumero(int $sequence): string
    {
        return str_pad((string) $sequence, 10, '0', STR_PAD_LEFT);
    }
}
