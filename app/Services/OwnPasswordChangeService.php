<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Security\CredentialService;
use App\Security\DataMasker;
use App\Security\Roles;
use Closure;
use PDO;
use Throwable;

final class OwnPasswordChangeService
{
    private const FAILURE_LIMIT = 5;
    private const IP_FAILURE_LIMIT = 10;
    private const FAILURE_WINDOW_SECONDS = 900;
    private const MAX_CURRENT_PASSWORD_BYTES = 1024;

    private Closure $sleeper;

    public function __construct(
        private ?PDO $pdo = null,
        private ?PasswordPolicyService $passwordPolicy = null,
        private ?CredentialService $credentialService = null,
        ?callable $sleeper = null
    ) {
        $this->pdo ??= Database::getInstance()->getConnection();
        $this->passwordPolicy ??= new PasswordPolicyService();
        $this->credentialService ??= new CredentialService();
        $this->sleeper = $sleeper !== null
            ? Closure::fromCallable($sleeper)
            : static fn (int $microseconds): int => usleep($microseconds);
    }

    /**
     * @param array<string, mixed> $sessionActor
     * @return array{credential_version: int, notification_queue_id: int, logout_current: bool}
     */
    public function change(
        array $sessionActor,
        string $sessionId,
        string $clientIp,
        string $currentPassword,
        string $newPassword,
        string $confirmation,
        bool $logoutCurrent,
        bool $isImpersonating
    ): array {
        if ($currentPassword === '' || $newPassword === '' || $confirmation === '') {
            throw new OwnPasswordChangeException('Preencha todos os campos.', 422, 'required_fields_missing');
        }
        if (strlen($currentPassword) > self::MAX_CURRENT_PASSWORD_BYTES) {
            throw new OwnPasswordChangeException('Senha atual inválida.', 422, 'current_password_too_large');
        }
        if (!hash_equals($newPassword, $confirmation)) {
            throw new OwnPasswordChangeException(
                'A confirmação não coincide com a nova senha.',
                422,
                'password_mismatch'
            );
        }

        $actorId = (int) ($sessionActor['id'] ?? 0);
        $correlationId = bin2hex(random_bytes(16));
        $normalizedIp = filter_var($clientIp, FILTER_VALIDATE_IP) !== false ? $clientIp : '0.0.0.0';
        $sessionFingerprint = hash('sha256', $sessionId !== '' ? $sessionId : 'missing-session');
        $ipHash = $this->stableHash('own-password-change-ip', $normalizedIp);

        try {
            $this->pdo->beginTransaction();
            $actor = $this->lockedEligibleActor($sessionActor, $isImpersonating);
            $buckets = $this->rateBuckets($actorId, $sessionFingerprint, $ipHash);
            $blocked = $this->blockedRateState($buckets);
            if ($blocked !== null) {
                $this->audit('OWN_PASSWORD_CHANGE_RATE_LIMITED', $actor, [
                    'result' => 'rate_limited',
                    'reason' => 'current_password_rate_limited',
                    'attempts' => $blocked['attempts'],
                    'retry_after' => $blocked['retry_after'],
                    'session_reference' => $sessionFingerprint,
                    'client_ip_hash' => $ipHash,
                    'correlation_id' => $correlationId,
                ]);
                $this->pdo->commit();
                throw new OwnPasswordChangeException(
                    'Muitas tentativas. Faça login novamente para continuar.',
                    429,
                    'current_password_rate_limited',
                    $blocked['retry_after'],
                    true
                );
            }

            if (!password_verify($currentPassword, (string) $actor['password'])) {
                $failure = $this->consumeFailureBuckets($buckets);
                $limited = $failure['limited'];
                $this->audit(
                    $limited ? 'OWN_PASSWORD_CHANGE_RATE_LIMITED' : 'OWN_PASSWORD_CHANGE_DENIED',
                    $actor,
                    [
                        'result' => $limited ? 'rate_limited' : 'denied',
                        'reason' => 'current_password_invalid',
                        'attempts' => $failure['attempts'],
                        'retry_after' => $limited ? $failure['retry_after'] : null,
                        'session_reference' => $sessionFingerprint,
                        'client_ip_hash' => $ipHash,
                        'correlation_id' => $correlationId,
                    ]
                );
                $this->pdo->commit();
                ($this->sleeper)($failure['delay_microseconds']);

                throw new OwnPasswordChangeException(
                    $limited
                        ? 'Muitas tentativas. Faça login novamente para continuar.'
                        : 'Senha atual incorreta.',
                    $limited ? 429 : 401,
                    $limited ? 'current_password_rate_limited' : 'current_password_invalid',
                    $limited ? $failure['retry_after'] : null,
                    $limited
                );
            }

            $history = $this->recentPasswordHashes($actorId);
            try {
                $this->passwordPolicy->assertAcceptable(
                    $newPassword,
                    (string) $actor['password'],
                    $history
                );
            } catch (PasswordPolicyException $exception) {
                $this->audit('OWN_PASSWORD_CHANGE_DENIED', $actor, [
                    'result' => 'denied',
                    'reason' => $exception->reasonCode(),
                    'session_reference' => $sessionFingerprint,
                    'client_ip_hash' => $ipHash,
                    'correlation_id' => $correlationId,
                ]);
                $this->pdo->commit();
                throw new OwnPasswordChangeException(
                    $exception->getMessage(),
                    $exception->statusCode(),
                    $exception->reasonCode()
                );
            }

            $passwordHash = password_hash($newPassword, PASSWORD_DEFAULT);
            if (!is_string($passwordHash) || $passwordHash === '') {
                throw new OwnPasswordChangeException(
                    'Não foi possível proteger a nova senha.',
                    500,
                    'password_hash_failed'
                );
            }

            $update = $this->pdo->prepare(
                'UPDATE users
                 SET password = :password,
                     credential_version = credential_version + 1
                 WHERE id = :user_id'
            );
            $update->execute(['password' => $passwordHash, 'user_id' => $actorId]);
            if ($update->rowCount() !== 1) {
                throw new OwnPasswordChangeException(
                    'Não foi possível alterar a senha.',
                    500,
                    'password_update_failed'
                );
            }

            $expiredOutbox = $this->pdo->prepare(
                "UPDATE auth_email_outbox
                 SET status = 'expired', payload_enc = NULL, last_error_code = 'credential_changed'
                 WHERE user_id = :user_id
                   AND kind = 'password_recovery'
                   AND status IN ('pending', 'processing')"
            );
            $expiredOutbox->execute(['user_id' => $actorId]);
            $tokens = $this->pdo->prepare('DELETE FROM user_password_reset_tokens WHERE user_id = :user_id');
            $tokens->execute(['user_id' => $actorId]);
            $twoFactor = $this->pdo->prepare('DELETE FROM user_2fa_codes WHERE user_id = :user_id');
            $twoFactor->execute(['user_id' => $actorId]);
            $this->deleteRateBuckets($buckets);

            if (!in_array((string) $actor['password'], $history, true)) {
                $this->insertPasswordHistory($actorId, (string) $actor['password']);
            }
            $this->insertPasswordHistory($actorId, $passwordHash);
            $this->trimHistory($actorId, $this->passwordPolicy->historyLimit());

            $newVersion = (int) $actor['credential_version'] + 1;
            $notificationQueueId = $this->queuePasswordChangedNotification(
                $actor,
                $correlationId,
                $ipHash
            );
            $this->audit('OWN_PASSWORD_CHANGED', $actor, [
                'result' => 'changed',
                'credential_version_before' => (int) $actor['credential_version'],
                'credential_version_after' => $newVersion,
                'reset_tokens_revoked' => $tokens->rowCount(),
                'two_factor_challenges_revoked' => $twoFactor->rowCount(),
                'recovery_messages_expired' => $expiredOutbox->rowCount(),
                'notification_queue_id' => $notificationQueueId,
                'logout_current' => $logoutCurrent,
                'session_reference' => $sessionFingerprint,
                'client_ip_hash' => $ipHash,
                'correlation_id' => $correlationId,
            ]);
            $this->pdo->commit();

            return [
                'credential_version' => $newVersion,
                'notification_queue_id' => $notificationQueueId,
                'logout_current' => $logoutCurrent,
            ];
        } catch (OwnPasswordChangeException $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $exception;
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw new OwnPasswordChangeException(
                'Não foi possível alterar a senha.',
                500,
                'own_password_change_failed'
            );
        }
    }

    /** @param array<string, mixed> $sessionActor @return array<string, mixed> */
    private function lockedEligibleActor(array $sessionActor, bool $isImpersonating): array
    {
        $actorId = (int) ($sessionActor['id'] ?? 0);
        if ($actorId <= 0 || $isImpersonating) {
            throw new OwnPasswordChangeException(
                $isImpersonating
                    ? 'Encerre o modo suporte antes de alterar sua senha.'
                    : 'Sessão inválida.',
                $isImpersonating ? 403 : 401,
                $isImpersonating ? 'impersonated_context_denied' : 'invalid_actor',
                null,
                !$isImpersonating
            );
        }

        $statement = $this->pdo->prepare(
            'SELECT users.id, users.tenant_id, users.name, users.email, users.password,
                    users.role, users.status, users.credential_version,
                    tenants.status AS tenant_status
             FROM users
             LEFT JOIN tenants ON tenants.id = users.tenant_id
             WHERE users.id = :user_id
             LIMIT 1
             FOR UPDATE'
        );
        $statement->execute(['user_id' => $actorId]);
        $actor = $statement->fetch(PDO::FETCH_ASSOC);
        if (!$actor || (int) ($actor['status'] ?? 0) !== 1) {
            throw new OwnPasswordChangeException(
                'Sua sessão não está mais autorizada para esta operação.',
                403,
                'actor_inactive',
                null,
                true
            );
        }

        $role = (string) ($actor['role'] ?? '');
        $tenantId = $actor['tenant_id'] === null ? null : (int) $actor['tenant_id'];
        $sessionTenantId = ($sessionActor['tenant_id'] ?? null) === null
            ? null
            : (int) $sessionActor['tenant_id'];
        $tenantRole = in_array($role, [Roles::ADMIN_SINDICATO, Roles::OPERADOR_SINDICATO], true);
        $eligibleScope = ($role === Roles::SUPER_ADMIN && $tenantId === null && $sessionTenantId === null)
            || ($tenantRole
                && $tenantId !== null
                && $tenantId > 0
                && $sessionTenantId === $tenantId
                && (int) ($actor['tenant_status'] ?? 0) === 1);

        if (
            !$eligibleScope
            || (string) ($sessionActor['role'] ?? '') !== $role
            || (int) ($sessionActor['credential_version'] ?? 0) !== (int) $actor['credential_version']
        ) {
            throw new OwnPasswordChangeException(
                'Sua sessão não está mais autorizada para esta operação.',
                403,
                'actor_context_stale',
                null,
                true
            );
        }

        return $actor;
    }

    /** @return list<array{hash: string, action: string, limit: int}> */
    private function rateBuckets(int $actorId, string $sessionFingerprint, string $ipHash): array
    {
        return [
            [
                'hash' => hash('sha256', "own_password_change:user:{$actorId}"),
                'action' => 'own_password_change_user',
                'limit' => self::FAILURE_LIMIT,
            ],
            [
                'hash' => hash('sha256', "own_password_change:session:{$sessionFingerprint}"),
                'action' => 'own_password_change_session',
                'limit' => self::FAILURE_LIMIT,
            ],
            [
                'hash' => hash('sha256', "own_password_change:ip:{$ipHash}"),
                'action' => 'own_password_change_ip',
                'limit' => self::IP_FAILURE_LIMIT,
            ],
        ];
    }

    /**
     * @param list<array{hash: string, action: string, limit: int}> $buckets
     * @return null|array{attempts: int, retry_after: int}
     */
    private function blockedRateState(array $buckets): ?array
    {
        $blocked = null;
        foreach ($buckets as $bucket) {
            $state = $this->readRateState($bucket['hash']);
            if ($state['active'] && $state['attempts'] >= $bucket['limit']) {
                $blocked = [
                    'attempts' => max((int) ($blocked['attempts'] ?? 0), $state['attempts']),
                    'retry_after' => max((int) ($blocked['retry_after'] ?? 1), $state['retry_after']),
                ];
            }
        }
        return $blocked;
    }

    /**
     * @param list<array{hash: string, action: string, limit: int}> $buckets
     * @return array{limited: bool, attempts: int, retry_after: int, delay_microseconds: int}
     */
    private function consumeFailureBuckets(array $buckets): array
    {
        $limited = false;
        $attempts = 0;
        $retryAfter = 1;
        foreach ($buckets as $bucket) {
            $statement = $this->pdo->prepare(
                'INSERT INTO security_rate_limits
                    (bucket_hash, action, actor_id, tenant_id, window_started_at, attempts)
                 VALUES
                    (:bucket_hash, :action, NULL, NULL, NOW(), 1)
                 ON DUPLICATE KEY UPDATE
                    attempts = IF(
                        window_started_at <= DATE_SUB(NOW(), INTERVAL :attempt_window SECOND),
                        1,
                        attempts + 1
                    ),
                    window_started_at = IF(
                        window_started_at <= DATE_SUB(NOW(), INTERVAL :start_window SECOND),
                        NOW(),
                        window_started_at
                    ),
                    action = VALUES(action),
                    updated_at = NOW()'
            );
            $statement->execute([
                'bucket_hash' => $bucket['hash'],
                'action' => $bucket['action'],
                'attempt_window' => self::FAILURE_WINDOW_SECONDS,
                'start_window' => self::FAILURE_WINDOW_SECONDS,
            ]);
            $state = $this->readRateState($bucket['hash']);
            $attempts = max($attempts, $state['attempts']);
            $retryAfter = max($retryAfter, $state['retry_after']);
            $limited = $limited || $state['attempts'] >= $bucket['limit'];
        }

        $exponent = max(0, min(4, $attempts - 1));
        return [
            'limited' => $limited,
            'attempts' => $attempts,
            'retry_after' => $retryAfter,
            'delay_microseconds' => min(1_200_000, 100_000 * (2 ** $exponent)),
        ];
    }

    /** @return array{active: bool, attempts: int, retry_after: int} */
    private function readRateState(string $bucketHash): array
    {
        $statement = $this->pdo->prepare(
            'SELECT attempts,
                    window_started_at > DATE_SUB(NOW(), INTERVAL :active_window SECOND) AS active,
                    GREATEST(1, :retry_window - TIMESTAMPDIFF(SECOND, window_started_at, NOW())) AS retry_after
             FROM security_rate_limits
             WHERE bucket_hash = :bucket_hash
             LIMIT 1
             FOR UPDATE'
        );
        $statement->execute([
            'active_window' => self::FAILURE_WINDOW_SECONDS,
            'retry_window' => self::FAILURE_WINDOW_SECONDS,
            'bucket_hash' => $bucketHash,
        ]);
        $row = $statement->fetch(PDO::FETCH_ASSOC) ?: [];
        return [
            'active' => (int) ($row['active'] ?? 0) === 1,
            'attempts' => (int) ($row['attempts'] ?? 0),
            'retry_after' => max(1, (int) ($row['retry_after'] ?? self::FAILURE_WINDOW_SECONDS)),
        ];
    }

    /** @param list<array{hash: string, action: string, limit: int}> $buckets */
    private function deleteRateBuckets(array $buckets): void
    {
        $statement = $this->pdo->prepare('DELETE FROM security_rate_limits WHERE bucket_hash = :bucket_hash');
        foreach ($buckets as $bucket) {
            $statement->execute(['bucket_hash' => $bucket['hash']]);
        }
    }

    /** @return list<string> */
    private function recentPasswordHashes(int $userId): array
    {
        $statement = $this->pdo->prepare(
            'SELECT password_hash
             FROM user_password_history
             WHERE user_id = :user_id
             ORDER BY created_at DESC, id DESC
             LIMIT 20'
        );
        $statement->execute(['user_id' => $userId]);
        return array_map('strval', $statement->fetchAll(PDO::FETCH_COLUMN) ?: []);
    }

    private function insertPasswordHistory(int $userId, string $hash): void
    {
        $this->pdo->prepare(
            'INSERT INTO user_password_history (user_id, password_hash) VALUES (:user_id, :password_hash)'
        )->execute(['user_id' => $userId, 'password_hash' => $hash]);
    }

    private function trimHistory(int $userId, int $limit): void
    {
        $statement = $this->pdo->prepare(
            'DELETE FROM user_password_history
             WHERE user_id = :user_id
               AND id NOT IN (
                   SELECT id FROM (
                       SELECT id FROM user_password_history
                       WHERE user_id = :history_user_id
                       ORDER BY created_at DESC, id DESC
                       LIMIT :history_limit
                   ) AS retained_password_history
               )'
        );
        $statement->bindValue(':user_id', $userId, PDO::PARAM_INT);
        $statement->bindValue(':history_user_id', $userId, PDO::PARAM_INT);
        $statement->bindValue(':history_limit', $limit, PDO::PARAM_INT);
        $statement->execute();
    }

    /** @param array<string, mixed> $actor */
    private function queuePasswordChangedNotification(array $actor, string $correlationId, string $ipHash): int
    {
        $payload = json_encode([
            'email' => (string) $actor['email'],
            'name' => (string) $actor['name'],
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $statement = $this->pdo->prepare(
            "INSERT INTO auth_email_outbox
                (message_key, kind, user_id, reset_token_id, subject_hash,
                 correlation_id, payload_enc, status, available_at)
             VALUES
                (:message_key, 'password_changed_notification', :user_id, NULL, :subject_hash,
                 :correlation_id, :payload_enc, 'pending', NOW())"
        );
        $statement->execute([
            'message_key' => $this->stableHash(
                'own-password-change-notification',
                (int) $actor['id'] . ':' . $correlationId
            ),
            'user_id' => (int) $actor['id'],
            'subject_hash' => $this->stableHash(
                'own-password-change-subject',
                mb_strtolower((string) $actor['email'])
            ),
            'correlation_id' => $correlationId,
            'payload_enc' => $this->credentialService->encrypt($payload),
        ]);
        return (int) $this->pdo->lastInsertId();
    }

    /** @param array<string, mixed> $actor @param array<string, mixed> $values */
    private function audit(string $action, array $actor, array $values): void
    {
        $statement = $this->pdo->prepare(
            'INSERT INTO audit_logs
                (tenant_id, user_id, impersonated_by, action, entity_type, entity_id, old_values, new_values)
             VALUES
                (:tenant_id, :user_id, NULL, :action, :entity_type, :entity_id, NULL, :new_values)'
        );
        $statement->execute([
            'tenant_id' => $actor['tenant_id'] === null ? null : (int) $actor['tenant_id'],
            'user_id' => (int) $actor['id'],
            'action' => $action,
            'entity_type' => 'users',
            'entity_id' => (int) $actor['id'],
            'new_values' => json_encode(
                DataMasker::maskArray($values, true),
                JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
            ),
        ]);
    }

    private function stableHash(string $context, string $value): string
    {
        $key = (string) getenv('APP_ENCRYPTION_KEY');
        if ($key === '') {
            throw new OwnPasswordChangeException(
                'Não foi possível alterar a senha.',
                500,
                'missing_encryption_key'
            );
        }
        return hash_hmac('sha256', $context . "\0" . $value, $key);
    }
}
