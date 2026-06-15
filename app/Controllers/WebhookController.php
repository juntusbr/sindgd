<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Core\Logger;
use App\Security\CredentialService;
use OpenApi\Attributes as OA;
use PDO;
use Throwable;

final class WebhookController extends Controller
{
    /**
     * POST /webhook/sicoob/{tenant_id}
     *
     * Sicoob sends payment notifications as JSON POST requests.
     * Validated via HMAC-SHA256 in the X-Sicoob-Hmac-SHA256 header.
     *
     * @param array<string, mixed> $params Route params from Router (tenant_id)
     */
    #[OA\Post(
        path: '/webhook/sicoob/{tenant_id}',
        operationId: 'webhookSicoob',
        summary: 'Receber notificacao de pagamento do Sicoob (HMAC-SHA256)',
        tags: ['Webhooks'],
        parameters: [
            new OA\Parameter(name: 'tenant_id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(type: 'object')
        ),
        responses: [
            new OA\Response(response: 200, description: 'Evento processado.'),
            new OA\Response(response: 400, description: 'Requisicao invalida.'),
            new OA\Response(response: 401, description: 'Assinatura HMAC invalida.'),
        ]
    )]
    public function sicoob(array $params): void
    {
        $tenantId = (int) ($params['tenant_id'] ?? 0);

        if ($tenantId <= 0) {
            http_response_code(400);
            return;
        }

        $rawBody = (string) file_get_contents('php://input');
        $signature = $_SERVER['HTTP_X_SICOOB_HMAC_SHA256'] ?? '';

        if (!$this->validateHmac($tenantId, $rawBody, $signature)) {
            Logger::write('Webhook Sicoob: assinatura inválida ou segredo não configurado', 'WARN', [
                'tenant_id' => $tenantId,
            ]);
            http_response_code(401);
            return;
        }

        $payload = json_decode($rawBody, true);

        if (!is_array($payload)) {
            http_response_code(400);
            return;
        }

        // Sicoob may send Pix webhook as {"pix":[...]} or boleto events as array/single event.
        $isPixPayload = isset($payload['pix']) && is_array($payload['pix']);
        $events = $isPixPayload ? $payload['pix'] : (isset($payload[0]) ? $payload : [$payload]);

        foreach ($events as $event) {
            if (!is_array($event)) {
                continue;
            }

            try {
                $isPixPayload ? $this->processPixPaymentEvent($tenantId, 'sicoob', $event) : $this->processPaymentEvent($tenantId, $event);
            } catch (Throwable $e) {
                Logger::write('Webhook Sicoob: erro ao processar evento', 'ERROR', [
                    'tenant_id'    => $tenantId,
                    'nosso_numero' => $event['nossoNumero'] ?? '',
                    'error'        => $e->getMessage(),
                ]);
            }
        }

        http_response_code(200);
        header('Content-Type: application/json');
        echo json_encode(['ok' => true]);
    }

    #[OA\Post(
        path: '/webhook/bb/{tenant_id}',
        operationId: 'webhookBb',
        summary: 'Receber notificacao de pagamento do Banco do Brasil (HMAC-SHA256)',
        tags: ['Webhooks'],
        parameters: [
            new OA\Parameter(name: 'tenant_id', in: 'path', required: true, schema: new OA\Schema(type: 'integer')),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(type: 'object')
        ),
        responses: [
            new OA\Response(response: 200, description: 'Evento processado.'),
            new OA\Response(response: 400, description: 'Requisicao invalida.'),
            new OA\Response(response: 401, description: 'Assinatura HMAC invalida.'),
        ]
    )]
    /**
     * POST /webhook/bb/{tenant_id}
     *
     * BB envia notificações de pagamento como JSON POST.
     * Validado via HMAC-SHA256 no header X-BB-HMAC.
     *
     * @param array<string, mixed> $params
     */
    public function bb(array $params): void
    {
        $tenantId = (int) ($params['tenant_id'] ?? 0);

        if ($tenantId <= 0) {
            http_response_code(400);
            return;
        }

        $rawBody  = (string) file_get_contents('php://input');
        $signature = $_SERVER['HTTP_X_BB_HMAC'] ?? '';

        if (!$this->validateHmac($tenantId, $rawBody, $signature)) {
            Logger::write('Webhook BB: assinatura inválida ou segredo não configurado', 'WARN', [
                'tenant_id' => $tenantId,
            ]);
            http_response_code(401);
            return;
        }

        $payload = json_decode($rawBody, true);

        if (!is_array($payload)) {
            http_response_code(400);
            return;
        }

        $isPixPayload = isset($payload['pix']) && is_array($payload['pix']);
        $events = $isPixPayload ? $payload['pix'] : (isset($payload[0]) ? $payload : [$payload]);

        foreach ($events as $event) {
            if (!is_array($event)) {
                continue;
            }

            try {
                $isPixPayload ? $this->processPixPaymentEvent($tenantId, 'bb', $event) : $this->processBBPaymentEvent($tenantId, $event);
            } catch (Throwable $e) {
                Logger::write('Webhook BB: erro ao processar evento', 'ERROR', [
                    'tenant_id'    => $tenantId,
                    'nosso_numero' => $event['numeroBoletoBB'] ?? '',
                    'error'        => $e->getMessage(),
                ]);
            }
        }

        http_response_code(200);
        header('Content-Type: application/json');
        echo json_encode(['ok' => true]);
    }

    private function validateHmac(int $tenantId, string $body, string $signature): bool
    {
        if ($signature === '') {
            return false;
        }

        $secrets = $this->fetchWebhookSecrets($tenantId);

        if ($secrets === []) {
            return false;
        }

        foreach ($secrets as $secret) {
            $expected = base64_encode(hash_hmac('sha256', $body, $secret, true));
            if (hash_equals($expected, $signature)) {
                return true;
            }
        }

        return false;
    }

    /** @return list<string> Plaintext webhook secrets for active API credentials of this tenant */
    private function fetchWebhookSecrets(int $tenantId): array
    {
        $stmt = Database::getInstance()->getConnection()->prepare(
            'SELECT bac.webhook_secret_enc
             FROM bank_api_credentials bac
             INNER JOIN bank_accounts ba ON ba.id = bac.bank_account_id
             WHERE ba.tenant_id = :tenant_id
                AND bac.webhook_secret_enc IS NOT NULL
                AND bac.status IN ("configured", "testing", "active")'
        );
        $stmt->execute(['tenant_id' => $tenantId]);
        $rows = $stmt->fetchAll(PDO::FETCH_COLUMN);

        if ($rows === []) {
            return [];
        }

        $credService = new CredentialService();
        $secrets = [];

        foreach ($rows as $enc) {
            if ((string) $enc === '') {
                continue;
            }

            try {
                $secrets[] = $credService->decrypt((string) $enc);
            } catch (Throwable) {
                // malformed ciphertext — skip
            }
        }

        return $secrets;
    }

    /** @param array<string, mixed> $event */
    private function processPaymentEvent(int $tenantId, array $event): void
    {
        // Sicoob codigoSituacao: 4 = Liquidado
        $nossoNumero    = ltrim((string) ($event['nossoNumero'] ?? ''), '0');
        $codigoSituacao = (string) ($event['codigoSituacao'] ?? '');
        $valorPago      = round((float) ($event['valorPago'] ?? 0), 2);
        $dataCredito    = (string) ($event['dataCredito'] ?? '');

        if ($nossoNumero === '') {
            return;
        }

        $nossoStored = str_pad($nossoNumero, 10, '0', STR_PAD_LEFT);

        $queueId = $this->enqueue('sicoob', $nossoStored, $tenantId, (string) json_encode($event));

        if ($queueId === null) {
            Logger::write('Webhook Sicoob: evento duplicado ignorado (idempotente)', 'INFO', [
                'tenant_id'    => $tenantId,
                'nosso_numero' => $nossoStored,
            ]);
            return;
        }

        if ($codigoSituacao !== '4' || $valorPago <= 0.0) {
            $this->markQueueIgnored($queueId);
            Logger::write('Webhook Sicoob: evento ignorado', 'INFO', [
                'tenant_id'       => $tenantId,
                'nosso_numero'    => $nossoStored,
                'codigo_situacao' => $codigoSituacao,
            ]);
            return;
        }

        $paidAt = $dataCredito !== '' ? $dataCredito : date('Y-m-d');

        try {
            $this->applyBoletoPayment($tenantId, $nossoStored, $valorPago, $paidAt, 'Sicoob');
            $this->markQueueProcessed($queueId);
        } catch (Throwable $e) {
            $this->markQueueFailed($queueId, $e->getMessage());
            throw $e;
        }
    }

    /** @param array<string, mixed> $event */
    private function processBBPaymentEvent(int $tenantId, array $event): void
    {
        // BB codigoSituacaoBoleto: 6 = Liquidado normalmente
        $nossoNumero    = (string) ($event['numeroBoletoBB'] ?? '');
        $codigoSituacao = (int) ($event['codigoSituacaoBoleto'] ?? 0);
        $valorPago      = round((float) ($event['valorPago'] ?? 0), 2);
        $dataMovimento  = (string) ($event['dataMovimento'] ?? '');

        if ($nossoNumero === '') {
            return;
        }

        $queueId = $this->enqueue('bb', $nossoNumero, $tenantId, (string) json_encode($event));

        if ($queueId === null) {
            Logger::write('Webhook BB: evento duplicado ignorado (idempotente)', 'INFO', [
                'tenant_id'    => $tenantId,
                'nosso_numero' => $nossoNumero,
            ]);
            return;
        }

        if ($codigoSituacao !== 6 || $valorPago <= 0.0) {
            $this->markQueueIgnored($queueId);
            Logger::write('Webhook BB: evento ignorado', 'INFO', [
                'tenant_id'       => $tenantId,
                'nosso_numero'    => $nossoNumero,
                'codigo_situacao' => $codigoSituacao,
            ]);
            return;
        }

        // BB pode enviar data como DD.MM.YYYY — normalizar para YYYY-MM-DD
        $paidAt = $this->normalizeDateBB($dataMovimento);

        try {
            $this->applyBoletoPayment($tenantId, $nossoNumero, $valorPago, $paidAt, 'BB');
            $this->markQueueProcessed($queueId);
        } catch (Throwable $e) {
            $this->markQueueFailed($queueId, $e->getMessage());
            throw $e;
        }
    }

    /** @param array<string, mixed> $event */
    private function processPixPaymentEvent(int $tenantId, string $provider, array $event): void
    {
        $txid = trim((string) ($event['txid'] ?? $event['txId'] ?? ''));
        $endToEndId = trim((string) ($event['endToEndId'] ?? $event['endToEndID'] ?? $event['e2eid'] ?? ''));
        $nossoNumero = trim((string) ($event['nossoNumero'] ?? $event['numeroBoletoBB'] ?? ''));
        $value = $event['valor'] ?? $event['valorPago'] ?? 0;
        $valorPago = round((float) str_replace(',', '.', (string) $value), 2);
        $paidAt = $this->normalizePixDate((string) ($event['horario'] ?? $event['dataCredito'] ?? $event['dataMovimento'] ?? ''));
        $externalId = $endToEndId !== '' ? $endToEndId : ($txid !== '' ? $txid : $nossoNumero);

        if ($externalId === '') {
            return;
        }

        $queueId = $this->enqueue($provider . '_pix', $externalId, $tenantId, (string) json_encode($event));
        if ($queueId === null) {
            Logger::write('Webhook Pix: evento duplicado ignorado (idempotente)', 'INFO', [
                'tenant_id' => $tenantId,
                'provider' => $provider,
                'txid' => $txid,
                'end_to_end_id' => $endToEndId,
            ]);
            return;
        }

        if ($valorPago <= 0.0) {
            $this->markQueueIgnored($queueId);
            return;
        }

        try {
            if ($txid !== '') {
                try {
                    $this->applyPixPayment($tenantId, $txid, $valorPago, $paidAt, $endToEndId, strtoupper($provider));
                } catch (\RuntimeException $e) {
                    if ($nossoNumero === '') {
                        throw $e;
                    }
                    $this->applyBoletoPayment($tenantId, $nossoNumero, $valorPago, $paidAt, strtoupper($provider) . ' Pix');
                }
            } elseif ($nossoNumero !== '') {
                $this->applyBoletoPayment($tenantId, $nossoNumero, $valorPago, $paidAt, strtoupper($provider) . ' Pix');
            }
            $this->markQueueProcessed($queueId);
        } catch (Throwable $e) {
            $this->markQueueFailed($queueId, $e->getMessage());
            throw $e;
        }
    }

    /**
     * Insere evento na fila. Retorna o ID da linha inserida, ou null se o evento já existe
     * (UNIQUE provider + bank_transaction_id — idempotência de nível de banco).
     */
    private function enqueue(string $provider, string $bankTransactionId, int $tenantId, string $rawPayload): ?int
    {
        $stmt = Database::getInstance()->getConnection()->prepare(
            'INSERT IGNORE INTO webhook_queue (provider, bank_transaction_id, tenant_id, raw_payload)
             VALUES (:provider, :txn_id, :tenant_id, :payload)'
        );
        $stmt->execute([
            'provider'   => $provider,
            'txn_id'     => $bankTransactionId,
            'tenant_id'  => $tenantId,
            'payload'    => $rawPayload,
        ]);

        if ($stmt->rowCount() === 0) {
            return null;
        }

        return (int) Database::getInstance()->getConnection()->lastInsertId();
    }

    private function markQueueProcessed(int $queueId): void
    {
        Database::getInstance()->getConnection()->prepare(
            'UPDATE webhook_queue SET status = "processed", processed_at = NOW() WHERE id = :id'
        )->execute(['id' => $queueId]);
    }

    private function markQueueFailed(int $queueId, string $error): void
    {
        Database::getInstance()->getConnection()->prepare(
            'UPDATE webhook_queue SET status = "failed", error_message = :error WHERE id = :id'
        )->execute(['id' => $queueId, 'error' => substr($error, 0, 65535)]);
    }

    private function markQueueIgnored(int $queueId): void
    {
        Database::getInstance()->getConnection()->prepare(
            'UPDATE webhook_queue SET status = "ignored" WHERE id = :id'
        )->execute(['id' => $queueId]);
    }

    /**
     * Aplica um pagamento recebido via webhook ao boleto correspondente.
     * Transação com FOR UPDATE para evitar dupla aplicação.
     */
    private function applyBoletoPayment(int $tenantId, string $nossoNumero, float $valorPago, string $paidAt, string $providerLabel): void
    {
        $pdo = Database::getInstance()->getConnection();

        $pdo->beginTransaction();

        try {
            $stmt = $pdo->prepare(
                'SELECT id, amount_original, status
                 FROM boletos
                 WHERE tenant_id = :tenant_id AND nosso_numero = :nosso_numero
                 LIMIT 1 FOR UPDATE'
            );
            $stmt->execute(['tenant_id' => $tenantId, 'nosso_numero' => $nossoNumero]);
            $boleto = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($boleto === false) {
                $pdo->rollBack();
                Logger::write("Webhook {$providerLabel}: boleto não localizado", 'WARN', [
                    'tenant_id'    => $tenantId,
                    'nosso_numero' => $nossoNumero,
                ]);
                throw new \RuntimeException('Boleto não localizado para o nosso_numero informado.');
            }

            $currentStatus = (string) $boleto['status'];

            if (!in_array($currentStatus, ['open', 'partial'], true)) {
                $pdo->rollBack();
                Logger::write("Webhook {$providerLabel}: boleto já liquidado ou cancelado (idempotente)", 'INFO', [
                    'tenant_id' => $tenantId,
                    'boleto_id' => (int) $boleto['id'],
                    'status'    => $currentStatus,
                ]);
                return;
            }

            $amountOriginal = round((float) $boleto['amount_original'], 2);
            $newStatus      = $valorPago >= $amountOriginal ? 'paid' : 'partial';

            $pdo->prepare(
                'UPDATE boletos
                 SET amount_paid = :amount_paid, paid_at = :paid_at,
                     status = :status, payment_source = "bank_api"
                 WHERE id = :id AND tenant_id = :tenant_id AND status IN ("open", "partial")'
            )->execute([
                'amount_paid' => $valorPago,
                'paid_at'     => $paidAt,
                'status'      => $newStatus,
                'id'          => (int) $boleto['id'],
                'tenant_id'   => $tenantId,
            ]);

            $pdo->commit();

            Logger::write("Webhook {$providerLabel}: pagamento aplicado", 'INFO', [
                'tenant_id'    => $tenantId,
                'boleto_id'    => (int) $boleto['id'],
                'nosso_numero' => $nossoNumero,
                'valor_pago'   => $valorPago,
                'status'       => $newStatus,
            ]);
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    private function applyPixPayment(int $tenantId, string $txid, float $valorPago, string $paidAt, string $endToEndId, string $providerLabel): void
    {
        $pdo = Database::getInstance()->getConnection();
        $pdo->beginTransaction();

        try {
            $stmt = $pdo->prepare(
                'SELECT id, amount_original, status
                 FROM boletos
                 WHERE tenant_id = :tenant_id AND pix_txid = :txid
                 LIMIT 1 FOR UPDATE'
            );
            $stmt->execute(['tenant_id' => $tenantId, 'txid' => $txid]);
            $boleto = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($boleto === false) {
                $pdo->rollBack();
                Logger::write("Webhook {$providerLabel}: Pix sem boleto localizado", 'WARN', [
                    'tenant_id' => $tenantId,
                    'pix_txid' => $txid,
                ]);
                throw new \RuntimeException('Boleto não localizado para o txid informado.');
            }

            $currentStatus = (string) $boleto['status'];
            if (!in_array($currentStatus, ['open', 'partial'], true)) {
                $pdo->rollBack();
                return;
            }

            $amountOriginal = round((float) $boleto['amount_original'], 2);
            $newStatus = $valorPago >= $amountOriginal ? 'paid' : 'partial';

            $pdo->prepare(
                'UPDATE boletos
                 SET amount_paid = :amount_paid, paid_at = :paid_at,
                     status = :status, payment_source = "bank_api",
                     pix_status = :pix_status, pix_paid_at = :pix_paid_at,
                     pix_end_to_end_id = :pix_end_to_end_id
                 WHERE id = :id AND tenant_id = :tenant_id AND status IN ("open", "partial")'
            )->execute([
                'amount_paid' => $valorPago,
                'paid_at' => $paidAt,
                'status' => $newStatus,
                'pix_status' => $newStatus === 'paid' ? 'paid' : 'active',
                'pix_paid_at' => $paidAt,
                'pix_end_to_end_id' => $endToEndId !== '' ? $endToEndId : null,
                'id' => (int) $boleto['id'],
                'tenant_id' => $tenantId,
            ]);

            $pdo->commit();
            Logger::write("Webhook {$providerLabel}: pagamento Pix aplicado", 'INFO', [
                'tenant_id' => $tenantId,
                'boleto_id' => (int) $boleto['id'],
                'pix_txid' => $txid,
                'valor_pago' => $valorPago,
                'status' => $newStatus,
            ]);
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /** Normaliza DD.MM.YYYY ou YYYY-MM-DD para YYYY-MM-DD */
    private function normalizeDateBB(string $date): string
    {
        if ($date === '') {
            return date('Y-m-d');
        }

        // DD.MM.YYYY
        if (preg_match('/^(\d{2})\.(\d{2})\.(\d{4})$/', $date, $m)) {
            return "{$m[3]}-{$m[2]}-{$m[1]}";
        }

        return $date;
    }

    private function normalizePixDate(string $date): string
    {
        if ($date === '') {
            return date('Y-m-d H:i:s');
        }

        $timestamp = strtotime($date);
        return $timestamp !== false ? date('Y-m-d H:i:s', $timestamp) : $this->normalizeDateBB($date);
    }
}
