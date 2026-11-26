<?php

declare(strict_types=1);

namespace App\Services;

use App\Banking\BankingApiException;
use App\Banking\ProviderFactory;
use App\Core\Database;
use App\Core\Logger;
use PDO;
use Throwable;

final class BoletoBankRegistrationService
{
    /**
     * @param array<int, array<string, mixed>> $generated
     * @return array{
     *     generated:array<int, array<string, mixed>>,
     *     api_registered:int,
     *     api_attempted:int,
     *     api_errors:array<int, array<string, mixed>>
     * }
     */
    public function registerGeneratedBoletos(
        int $tenantId,
        int $bankAccountId,
        int $contributionTypeId,
        array $generated
    ): array {
        $apiRegistered = 0;
        $apiAttempted = 0;
        $apiErrors = [];

        try {
            $bankAccount = $this->fetchBankAccount($bankAccountId, $tenantId);

            if ($bankAccount !== null) {
                $provider = ProviderFactory::for($bankAccount);

                if ($provider->supportsApiRegistration()) {
                    $chargeRules = $this->fetchChargeRules($contributionTypeId, $tenantId);
                    $nextBoletoNumber = (int) $bankAccount['next_boleto_number'];
                    $pdo = Database::getInstance()->getConnection();
                    $updateBoleto = $pdo->prepare(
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
                    );

                    foreach ($generated as $index => &$genBoleto) {
                        $nossoNumero = $this->newNossoNumero($nextBoletoNumber + $index);
                        $genBoleto['nosso_numero'] = $nossoNumero;
                        $apiAttempted++;

                        try {
                            $result = $provider->registerBoleto($bankAccount, $genBoleto + $chargeRules);
                            $updateBoleto->execute([
                                'nosso_numero' => $result['nosso_numero'] ?: $nossoNumero,
                                'linha_digitavel' => $result['linha_digitavel'] ?? '',
                                'codigo_barras' => $result['codigo_barras'] ?? '',
                                'pix_txid' => $result['pix_txid'] ?? null,
                                'pix_qr_code' => $result['pix_qr_code'] ?? null,
                                'pix_copy_paste' => $result['pix_copy_paste'] ?? null,
                                'pix_location_id' => $result['pix_location_id'] ?? null,
                                'pix_status' => $result['pix_status'] ?? 'none',
                                'id' => (int) $genBoleto['id'],
                                'tenant_id' => $tenantId,
                            ]);
                            if (!empty($result['pix_error'])) {
                                $apiErrors[] = [
                                    'boleto_id' => (int) $genBoleto['id'],
                                    'http_status' => null,
                                    'retryable' => false,
                                    'message' => (string) ($result['pix_error']['message'] ?? 'Boleto registrado, mas o Pix não foi gerado.'),
                                    'bank_error' => $result['pix_error']['bank_error'] ?? null,
                                ];
                            }
                            $apiRegistered++;
                        } catch (BankingApiException $apiEx) {
                            $apiErrors[] = [
                                'boleto_id' => (int) $genBoleto['id'],
                                'http_status' => $apiEx->getHttpStatus(),
                                'retryable' => $apiEx->isRetryable(),
                                'message' => $apiEx->getMessage(),
                                'bank_error' => $apiEx->toUserPayload(),
                            ];
                            Logger::write('Falha ao registrar boleto via API bancária', 'ERROR', [
                                'tenant_id' => $tenantId,
                                'boleto_id' => (int) $genBoleto['id'],
                                'nosso_numero' => $nossoNumero,
                                'http_status' => $apiEx->getHttpStatus(),
                                'retryable' => $apiEx->isRetryable(),
                                'category' => $apiEx->getCategory(),
                                'bank_code' => $apiEx->getBankCode(),
                                'error' => $apiEx->getTechnicalMessage(),
                            ]);
                            if ($apiEx->isRetryable()) {
                                $this->enqueueApiRetry($tenantId, (int) $genBoleto['id'], (int) $bankAccount['id'], 'register');
                            }
                        } catch (Throwable $apiEx) {
                            $apiErrors[] = [
                                'boleto_id' => (int) $genBoleto['id'],
                                'http_status' => null,
                                'retryable' => false,
                                'message' => $apiEx->getMessage(),
                            ];
                            Logger::write('Falha ao registrar boleto via API bancária', 'ERROR', [
                                'tenant_id' => $tenantId,
                                'boleto_id' => (int) $genBoleto['id'],
                                'nosso_numero' => $nossoNumero,
                                'error' => $apiEx->getMessage(),
                            ]);
                        }
                    }
                    unset($genBoleto);

                    if ($apiAttempted > 0) {
                        $pdo->prepare(
                            'UPDATE bank_accounts
                             SET next_boleto_number = next_boleto_number + :items
                             WHERE id = :id AND tenant_id = :tenant_id'
                        )->execute([
                            'items' => $apiAttempted,
                            'id' => (int) $bankAccount['id'],
                            'tenant_id' => $tenantId,
                        ]);
                    }
                }
            }
        } catch (Throwable $apiSetupEx) {
            $apiErrors[] = [
                'boleto_id' => null,
                'http_status' => null,
                'retryable' => false,
                'message' => $apiSetupEx->getMessage(),
            ];
            Logger::write('Erro ao inicializar provider API pós-geração', 'ERROR', [
                'tenant_id' => $tenantId,
                'error' => $apiSetupEx->getMessage(),
            ]);
        }

        return [
            'generated' => $generated,
            'api_registered' => $apiRegistered,
            'api_attempted' => $apiAttempted,
            'api_errors' => $apiErrors,
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function fetchBankAccount(int $id, int $tenantId): ?array
    {
        if ($id <= 0) {
            return null;
        }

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

    /**
     * @return array{fine_percent:float, monthly_interest_percent:float}
     */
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

    private function enqueueApiRetry(int $tenantId, int $boletoId, int $bankAccountId, string $operation): void
    {
        $nextAttempt = date('Y-m-d H:i:s', time() + 300);
        try {
            Database::getInstance()->getConnection()->prepare(
                'INSERT INTO api_retry_queue (tenant_id, boleto_id, bank_account_id, operation, next_attempt_at)
                 VALUES (:tenant_id, :boleto_id, :bank_account_id, :operation, :next_attempt_at)'
            )->execute([
                'tenant_id' => $tenantId,
                'boleto_id' => $boletoId,
                'bank_account_id' => $bankAccountId,
                'operation' => $operation,
                'next_attempt_at' => $nextAttempt,
            ]);
        } catch (Throwable $exception) {
            Logger::write('Falha ao enfileirar retry de API', 'ERROR', [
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
