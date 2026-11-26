<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Logger;
use App\Security\CredentialService;
use PDO;
use RuntimeException;
use Throwable;

final class PasswordRecoveryRequestService
{
    private const EMAIL_LIMIT = 3;
    private const EMAIL_WINDOW_SECONDS = 900;
    private const IP_LIMIT = 20;
    private const IP_WINDOW_SECONDS = 900;
    private const GLOBAL_LIMIT = 300;
    private const GLOBAL_WINDOW_SECONDS = 900;

    public function __construct(
        private ?PDO $pdo = null,
        private ?CredentialService $credentialService = null
    ) {
        $this->pdo ??= Database::getInstance()->getConnection();
        $this->credentialService ??= new CredentialService();
    }

    /**
     * O resultado interno nunca deve ser serializado diretamente para o cliente.
     *
     * @return array{status_code: int, retry_after: int|null, result: string, correlation_id: string, queue_id: int|null}
     */
    public function request(string $rawEmail, string $clientIp): array
    {
        $startedAt = hrtime(true);
        $correlationId = bin2hex(random_bytes(16));
        $trimmedEmail = trim($rawEmail);
        $email = mb_strtolower(mb_substr($trimmedEmail, 0, 321));
        $emailForHash = mb_substr($email, 0, 320);
        $validEmail = $trimmedEmail !== ''
            && strlen($trimmedEmail) <= 320
            && filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
        $normalizedIp = filter_var($clientIp, FILTER_VALIDATE_IP) !== false ? $clientIp : '0.0.0.0';
        $subjectHash = $this->stableHash('password-recovery-email', $emailForHash);
        $ipHash = $this->stableHash('password-recovery-ip', $normalizedIp);
        $queueId = null;
        $result = 'not_eligible';
        $reason = $validEmail ? 'identity_not_eligible' : 'invalid_email';
        $emailAttempt = 1;

        try {
            $baseUrl = $this->trustedBaseUrl();
            $plainToken = bin2hex(random_bytes(32));
            $tokenHash = hash('sha256', $plainToken);

            $this->pdo->beginTransaction();
            $emailRate = $this->consumeSlidingLimit(
                $this->stableHash('password-recovery-rate-email', $emailForHash),
                'password_recovery_email',
                self::EMAIL_LIMIT,
                self::EMAIL_WINDOW_SECONDS
            );
            $emailAttempt = $emailRate['count'];
            $ipRate = $this->consumeSlidingLimit(
                $this->stableHash('password-recovery-rate-ip', $normalizedIp),
                'password_recovery_ip',
                self::IP_LIMIT,
                self::IP_WINDOW_SECONDS
            );
            $globalRate = $this->consumeSlidingLimit(
                $this->stableHash('password-recovery-rate-global', 'global'),
                'password_recovery_global',
                self::GLOBAL_LIMIT,
                self::GLOBAL_WINDOW_SECONDS
            );

            $retryAfter = max(
                $ipRate['allowed'] ? 0 : $ipRate['retry_after'],
                $globalRate['allowed'] ? 0 : $globalRate['retry_after']
            );
            if (!$ipRate['allowed'] || !$globalRate['allowed']) {
                $result = 'rate_limited';
                $reason = !$ipRate['allowed'] ? 'ip_rate_limit' : 'global_rate_limit';
                $this->auditAnonymous(
                    $correlationId,
                    $subjectHash,
                    $ipHash,
                    $result,
                    $reason,
                    null,
                    null,
                    ['retry_after' => $retryAfter]
                );
                $this->pdo->commit();
                $this->maybeCleanupExpiredRateData();
                $this->applyEquivalentDelay($startedAt, $emailAttempt);

                return [
                    'status_code' => 429,
                    'retry_after' => $retryAfter,
                    'result' => $result,
                    'correlation_id' => $correlationId,
                    'queue_id' => null,
                ];
            }

            $lookupEmail = $validEmail ? $email : $correlationId . '@invalid.local';
            $statement = $this->pdo->prepare(
                'SELECT id, name, email, status, credential_activated_at
                 FROM users
                 WHERE email = :email
                 LIMIT 1
                 FOR UPDATE'
            );
            $statement->execute(['email' => $lookupEmail]);
            $user = $statement->fetch(PDO::FETCH_ASSOC) ?: null;

            // A dimensão de e-mail não devolve 429: depois do primeiro pedido o
            // token permanece válido, evitando que um terceiro bloqueie a conta.
            if (!$emailRate['allowed']) {
                $result = 'suppressed';
                $reason = 'email_rate_limit';
            } elseif (
                $user !== null
                && (int) $user['status'] === 1
                && ($user['credential_activated_at'] ?? null) !== null
            ) {
                $userId = (int) $user['id'];
                $existing = $this->existingUsableRequest($userId);

                if ($existing !== null) {
                    $queueId = (int) $existing['queue_id'];
                    $result = 'idempotent';
                    $reason = 'usable_request_already_exists';
                } else {
                    $payload = json_encode([
                        'email' => (string) $user['email'],
                        'name' => (string) $user['name'],
                        'token' => $plainToken,
                        'base_url' => $baseUrl,
                    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
                    $encryptedPayload = $this->credentialService->encrypt($payload);

                    // A exclusão só é confirmada se token novo e outbox forem
                    // gravados juntos; qualquer falha restaura o token anterior.
                    // Agnóstico de purpose: user_password_reset_tokens tem
                    // UNIQUE KEY uq_uprt_user(user_id), então qualquer token
                    // pré-existente (ex. administrative_reset emitido por um
                    // admin) precisa ser removido, não só o de password_recovery,
                    // senão o INSERT abaixo colide com a constraint.
                    $this->pdo->prepare(
                        'DELETE FROM user_password_reset_tokens WHERE user_id = :user_id'
                    )->execute(['user_id' => $userId]);
                    $insertToken = $this->pdo->prepare(
                        "INSERT INTO user_password_reset_tokens
                            (user_id, token_hash, purpose, issued_by, expires_at)
                         VALUES
                            (:user_id, :token_hash, 'password_recovery', NULL, DATE_ADD(NOW(), INTERVAL 30 MINUTE))"
                    );
                    $insertToken->execute(['user_id' => $userId, 'token_hash' => $tokenHash]);
                    $tokenId = (int) $this->pdo->lastInsertId();

                    $messageKey = $this->stableHash(
                        'password-recovery-message',
                        $userId . ':' . $tokenHash
                    );
                    $insertQueue = $this->pdo->prepare(
                        "INSERT INTO auth_email_outbox
                            (message_key, kind, user_id, reset_token_id, subject_hash,
                             correlation_id, payload_enc, status, available_at)
                         VALUES
                            (:message_key, 'password_recovery', :user_id, :token_id, :subject_hash,
                             :correlation_id, :payload_enc, 'pending', NOW())"
                    );
                    $insertQueue->execute([
                        'message_key' => $messageKey,
                        'user_id' => $userId,
                        'token_id' => $tokenId,
                        'subject_hash' => $subjectHash,
                        'correlation_id' => $correlationId,
                        'payload_enc' => $encryptedPayload,
                    ]);
                    $queueId = (int) $this->pdo->lastInsertId();
                    $result = 'queued';
                    $reason = 'recovery_email_accepted';
                }
            }

            $this->auditAnonymous(
                $correlationId,
                $subjectHash,
                $ipHash,
                $result,
                $reason,
                $user !== null ? (int) $user['id'] : null,
                $queueId,
                ['email_attempt' => $emailAttempt]
            );
            $this->pdo->commit();
            $this->maybeCleanupExpiredRateData();

            Logger::write('Password recovery request processed', 'INFO', [
                'correlation_id' => $correlationId,
                'subject_hash' => $subjectHash,
                'client_ip_hash' => $ipHash,
                'result' => $result,
                'queue_id' => $queueId,
            ]);
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            $result = 'internal_failure';
            Logger::write('Password recovery request failed', 'ERROR', [
                'correlation_id' => $correlationId,
                'subject_hash' => $subjectHash,
                'client_ip_hash' => $ipHash,
                'error_class' => $exception::class,
            ]);
            $this->tryAuditInternalFailure($correlationId, $subjectHash, $ipHash);
        }

        $this->applyEquivalentDelay($startedAt, $emailAttempt);

        return [
            'status_code' => 200,
            'retry_after' => null,
            'result' => $result,
            'correlation_id' => $correlationId,
            'queue_id' => $queueId,
        ];
    }

    /** @return array{allowed: bool, count: int, retry_after: int} */
    private function consumeSlidingLimit(string $bucketHash, string $action, int $limit, int $windowSeconds): array
    {
        $this->pdo->prepare(
            'INSERT INTO security_rate_limit_locks (bucket_hash, action)
             VALUES (:bucket_hash, :action)
             ON DUPLICATE KEY UPDATE action = VALUES(action), updated_at = NOW()'
        )->execute(['bucket_hash' => $bucketHash, 'action' => $action]);

        $lock = $this->pdo->prepare(
            'SELECT bucket_hash FROM security_rate_limit_locks
             WHERE bucket_hash = :bucket_hash FOR UPDATE'
        );
        $lock->execute(['bucket_hash' => $bucketHash]);

        $delete = $this->pdo->prepare(
            'DELETE FROM security_rate_limit_events
             WHERE bucket_hash = :bucket_hash
               AND created_at <= DATE_SUB(NOW(6), INTERVAL :window_seconds SECOND)'
        );
        $delete->bindValue(':bucket_hash', $bucketHash);
        $delete->bindValue(':window_seconds', $windowSeconds, PDO::PARAM_INT);
        $delete->execute();

        $this->pdo->prepare(
            'INSERT INTO security_rate_limit_events (bucket_hash, action, created_at)
             VALUES (:bucket_hash, :action, NOW(6))'
        )->execute(['bucket_hash' => $bucketHash, 'action' => $action]);

        $read = $this->pdo->prepare(
            'SELECT COUNT(*) AS attempts,
                    COALESCE(
                        GREATEST(1, :window_seconds - TIMESTAMPDIFF(SECOND, MIN(created_at), NOW(6))),
                        :fallback_window
                    ) AS retry_after
             FROM security_rate_limit_events
             WHERE bucket_hash = :bucket_hash'
        );
        $read->bindValue(':window_seconds', $windowSeconds, PDO::PARAM_INT);
        $read->bindValue(':fallback_window', $windowSeconds, PDO::PARAM_INT);
        $read->bindValue(':bucket_hash', $bucketHash);
        $read->execute();
        $row = $read->fetch(PDO::FETCH_ASSOC) ?: [];
        $count = (int) ($row['attempts'] ?? 1);

        return [
            'allowed' => $count <= $limit,
            'count' => $count,
            'retry_after' => (int) ($row['retry_after'] ?? $windowSeconds),
        ];
    }

    /** @return array{queue_id: int}|null */
    private function existingUsableRequest(int $userId): ?array
    {
        $statement = $this->pdo->prepare(
            "SELECT outbox.id AS queue_id
             FROM user_password_reset_tokens AS tokens
             INNER JOIN auth_email_outbox AS outbox ON outbox.reset_token_id = tokens.id
             WHERE tokens.user_id = :user_id
               AND tokens.purpose = 'password_recovery'
               AND tokens.expires_at > NOW()
               AND tokens.used_at IS NULL
               AND outbox.kind = 'password_recovery'
               AND (
                    outbox.status IN ('pending', 'processing', 'sent')
                    OR (outbox.status = 'failed' AND outbox.attempts < 3)
               )
             ORDER BY outbox.id DESC
             LIMIT 1
             FOR UPDATE"
        );
        $statement->execute(['user_id' => $userId]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);

        return $row === false ? null : ['queue_id' => (int) $row['queue_id']];
    }

    /** @param array<string, int|string|null> $metadata */
    private function auditAnonymous(
        string $correlationId,
        string $subjectHash,
        string $ipHash,
        string $result,
        string $reason,
        ?int $userId,
        ?int $queueId,
        array $metadata
    ): void {
        $statement = $this->pdo->prepare(
            "INSERT INTO anonymous_security_events
                (action, correlation_id, subject_hash, client_ip_hash, result, reason,
                 related_user_id, queue_id, metadata)
             VALUES
                ('PASSWORD_RECOVERY_REQUESTED', :correlation_id, :subject_hash, :client_ip_hash,
                 :result, :reason, :user_id, :queue_id, :metadata)"
        );
        $statement->execute([
            'correlation_id' => $correlationId,
            'subject_hash' => $subjectHash,
            'client_ip_hash' => $ipHash,
            'result' => $result,
            'reason' => $reason,
            'user_id' => $userId,
            'queue_id' => $queueId,
            'metadata' => json_encode($metadata, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
        ]);
    }

    private function trustedBaseUrl(): string
    {
        $baseUrl = rtrim((string) getenv('APP_BASE_URL'), '/');
        if ($baseUrl === '' || filter_var($baseUrl, FILTER_VALIDATE_URL) === false) {
            throw new RuntimeException('APP_BASE_URL inválida para recuperação de senha.');
        }

        $parts = parse_url($baseUrl);
        if (
            !is_array($parts)
            || strtolower((string) ($parts['scheme'] ?? '')) !== 'https'
            || empty($parts['host'])
            || isset($parts['user'])
            || isset($parts['pass'])
            || isset($parts['query'])
            || isset($parts['fragment'])
        ) {
            throw new RuntimeException('APP_BASE_URL deve ser uma origem HTTPS sem credenciais, query ou fragmento.');
        }

        $path = (string) ($parts['path'] ?? '');
        if ($path !== '' && $path !== '/') {
            throw new RuntimeException('APP_BASE_URL deve conter somente a origem HTTPS.');
        }

        return $baseUrl;
    }

    private function stableHash(string $context, string $value): string
    {
        $key = (string) getenv('APP_ENCRYPTION_KEY');
        if ($key === '') {
            throw new RuntimeException('APP_ENCRYPTION_KEY não configurada.');
        }

        return hash_hmac('sha256', $context . "\0" . $value, $key);
    }

    private function applyEquivalentDelay(int $startedAt, int $attempt): void
    {
        $targetMilliseconds = 90 + min(150, max(0, $attempt - 1) * 20) + random_int(0, 25);
        $elapsedMicroseconds = (int) ((hrtime(true) - $startedAt) / 1_000);
        $remaining = ($targetMilliseconds * 1_000) - $elapsedMicroseconds;
        if ($remaining > 0) {
            usleep($remaining);
        }
    }

    private function tryAuditInternalFailure(string $correlationId, string $subjectHash, string $ipHash): void
    {
        try {
            $this->pdo->beginTransaction();
            $this->auditAnonymous(
                $correlationId,
                $subjectHash,
                $ipHash,
                'internal_failure',
                'request_processing_failed',
                null,
                null,
                []
            );
            $this->pdo->commit();
        } catch (Throwable) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
        }
    }

    private function maybeCleanupExpiredRateData(): void
    {
        if (random_int(1, 100) !== 1) {
            return;
        }

        try {
            $this->pdo->exec(
                'DELETE FROM security_rate_limit_events
                 WHERE created_at < DATE_SUB(NOW(), INTERVAL 1 HOUR)
                 LIMIT 1000'
            );
            $this->pdo->exec(
                'DELETE FROM security_rate_limit_locks
                 WHERE updated_at < DATE_SUB(NOW(), INTERVAL 1 HOUR)
                   AND NOT EXISTS (
                       SELECT 1 FROM security_rate_limit_events
                       WHERE security_rate_limit_events.bucket_hash = security_rate_limit_locks.bucket_hash
                   )
                 LIMIT 1000'
            );
        } catch (Throwable) {
            // Manutenção oportunista nunca altera o resultado da solicitação.
        }
    }
}
