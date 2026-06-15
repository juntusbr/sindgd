<?php

declare(strict_types=1);

namespace App\Banking;

use App\Core\Database;
use App\Core\Logger;
use App\Security\CredentialService;
use App\Security\DataMasker;
use DateTime;
use Throwable;

/**
 * Persiste cada chamada à API bancária em bank_api_logs (DB) e em
 * storage/logs/banking_week_{W}_{Y}.log (arquivo separado do log principal).
 * CPF/CNPJ são mascarados antes de inserir via CredentialService::maskSensitive().
 */
final class ApiLogger
{
    private CredentialService $credService;

    public function __construct()
    {
        $this->credService = new CredentialService();
    }

    /**
     * @param array<string, mixed>|null $request  Payload enviado ao banco (será mascarado)
     * @param array<string, mixed>|null $response Resposta recebida do banco (será mascarada)
     */
    public function log(
        int $tenantId,
        int $bankAccountId,
        string $provider,
        string $operation,
        ?int $boletoId,
        ?array $request,
        ?array $response,
        ?int $httpStatus,
        ?int $durationMs,
        bool $success,
        ?string $errorMessage = null
    ): void {
        $reqJson = $request !== null
            ? json_encode($this->credService->maskSensitive($request))
            : null;

        $resJson = $response !== null
            ? json_encode($this->credService->maskSensitive($response))
            : null;

        $safeErrorMessage = $errorMessage !== null ? $this->maskErrorMessage($errorMessage) : null;

        try {
            Database::getInstance()->getConnection()->prepare(
                'INSERT INTO bank_api_logs
                    (tenant_id, bank_account_id, provider, operation, boleto_id,
                     request_payload, response_payload, http_status, duration_ms, success, error_message)
                 VALUES
                    (:tenant_id, :bank_account_id, :provider, :operation, :boleto_id,
                     :request, :response, :http_status, :duration_ms, :success, :error)'
            )->execute([
                'tenant_id'       => $tenantId,
                'bank_account_id' => $bankAccountId,
                'provider'        => $provider,
                'operation'       => $operation,
                'boleto_id'       => $boletoId,
                'request'         => ($reqJson !== false) ? $reqJson : null,
                'response'        => ($resJson !== false) ? $resJson : null,
                'http_status'     => $httpStatus,
                'duration_ms'     => $durationMs,
                'success'         => $success ? 1 : 0,
                'error'           => $safeErrorMessage !== null ? substr($safeErrorMessage, 0, 65535) : null,
            ]);
        } catch (Throwable $e) {
            Logger::write('ApiLogger: falha ao gravar log de API', 'ERROR', [
                'tenant_id' => $tenantId,
                'operation' => $operation,
                'error'     => $e->getMessage(),
            ]);
        }

        $this->writeFile($tenantId, $bankAccountId, $provider, $operation, $httpStatus, $durationMs, $success, $safeErrorMessage);
    }

    private function maskErrorMessage(string $message): string
    {
        return DataMasker::maskText($message);
    }

    private function writeFile(
        int $tenantId,
        int $bankAccountId,
        string $provider,
        string $operation,
        ?int $httpStatus,
        ?int $durationMs,
        bool $success,
        ?string $errorMessage
    ): void {
        try {
            $now     = new DateTime();
            $logDir  = defined('BASE_PATH') ? BASE_PATH . '/storage/logs' : sys_get_temp_dir();
            $logFile = sprintf('%s/banking_week_%s_%s.log', $logDir, $now->format('W'), $now->format('Y'));

            if (!is_dir($logDir)) {
                return;
            }
            if (!is_file($logFile)) {
                @touch($logFile);
                @chmod($logFile, 0664);
            }
            if (!is_writable($logFile) && !is_writable($logDir)) {
                return;
            }

            $status = $success ? 'OK' : 'FAIL';
            $http   = $httpStatus !== null ? " HTTP={$httpStatus}" : '';
            $ms     = $durationMs !== null ? " {$durationMs}ms" : '';
            $err    = $errorMessage !== null ? ' ERR=' . str_replace(["\r", "\n"], ' ', $errorMessage) : '';
            $line   = sprintf(
                "[%s] [%s] tenant=%d account=%d %s::%s%s%s%s\n",
                $now->format('Y-m-d H:i:s'),
                $status,
                $tenantId,
                $bankAccountId,
                $provider,
                $operation,
                $http,
                $ms,
                $err
            );

            file_put_contents($logFile, $line, FILE_APPEND | LOCK_EX);
        } catch (Throwable) {
            // log de arquivo é best-effort; nunca propaga exceção
        }
    }
}
