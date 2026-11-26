<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Logger;
use App\Security\DataMasker;
use App\Security\Roles;
use PDO;
use Throwable;

final class TwoFactorVerificationService
{
    private const CHALLENGE_LIMIT = 5;
    private const USER_LIMIT = 10;
    private const USER_WINDOW_SECONDS = 900;
    private const IP_LIMIT = 30;
    private const IP_WINDOW_SECONDS = 600;
    private const GLOBAL_LIMIT = 500;
    private const GLOBAL_WINDOW_SECONDS = 600;

    public function __construct(
        private ?PDO $pdo = null,
        private ?TwoFactorCodeService $codeService = null
    ) {
        $this->pdo ??= Database::getInstance()->getConnection();
        $this->codeService ??= new TwoFactorCodeService();
    }

    /** @return array<string, mixed> */
    public function verify(
        int $userId,
        int $pendingCredentialVersion,
        string $code,
        string $clientIp
    ): array {
        $correlationId = bin2hex(random_bytes(16));
        $normalizedIp = filter_var($clientIp, FILTER_VALIDATE_IP) !== false ? $clientIp : '0.0.0.0';
        $ipHash = hash('sha256', $normalizedIp);

        try {
            $this->pdo->beginTransaction();
            $row = $this->lockedChallengeAndIdentity($userId);

            if (!$row) {
                $this->pdo->rollBack();
                throw new TwoFactorVerificationException(
                    'Não foi possível concluir a autenticação. Faça login novamente.',
                    401,
                    'identity_or_challenge_unavailable',
                    true
                );
            }

            $tenantId = $row['tenant_id'] === null ? null : (int) $row['tenant_id'];
            $challengeId = (int) ($row['challenge_id'] ?? 0);
            try {
                $this->consumeSharedLimits($userId, $tenantId, $challengeId, $ipHash);
            } catch (TwoFactorVerificationException $failure) {
                $this->audit('TWO_FACTOR_RATE_LIMITED', $userId, $tenantId, $challengeId, [
                    'result' => 'rate_limited',
                    'reason' => $failure->reasonCode(),
                    'attempt_count' => (int) ($row['attempt_count'] ?? 0),
                    'retry_after' => $failure->retryAfter(),
                    'correlation_id' => $correlationId,
                    'client_ip_hash' => $ipHash,
                ]);
                $this->pdo->commit();
                $this->securityLog('Two-factor verification rate limited', $userId, $challengeId, $failure, $correlationId, $ipHash);
                throw $failure;
            }

            $eligibilityReason = $this->eligibilityFailure($row, $pendingCredentialVersion);
            if ($eligibilityReason !== null) {
                $this->invalidateChallenge($challengeId);
                $failure = new TwoFactorVerificationException(
                    'Não foi possível concluir a autenticação. Faça login novamente.',
                    401,
                    $eligibilityReason,
                    true
                );
                $this->audit('TWO_FACTOR_ELIGIBILITY_DENIED', $userId, $tenantId, $challengeId, [
                    'result' => 'denied',
                    'reason' => $eligibilityReason,
                    'attempt_count' => (int) ($row['attempt_count'] ?? 0),
                    'correlation_id' => $correlationId,
                    'client_ip_hash' => $ipHash,
                ]);
                $this->pdo->commit();
                $this->securityLog('Two-factor eligibility denied', $userId, $challengeId, $failure, $correlationId, $ipHash);
                throw $failure;
            }

            if ($challengeId <= 0 || !$this->challengeAvailable($row)) {
                $failure = new TwoFactorVerificationException(
                    'Não foi possível concluir a autenticação. Faça login novamente.',
                    401,
                    'challenge_unavailable',
                    true
                );
                $this->audit('TWO_FACTOR_ATTEMPT_DENIED', $userId, $tenantId, $challengeId, [
                    'result' => 'denied',
                    'reason' => $failure->reasonCode(),
                    'attempt_count' => (int) ($row['attempt_count'] ?? 0),
                    'correlation_id' => $correlationId,
                    'client_ip_hash' => $ipHash,
                ]);
                $this->pdo->commit();
                $this->securityLog('Two-factor attempt denied', $userId, $challengeId, $failure, $correlationId, $ipHash);
                throw $failure;
            }

            if ((int) ($row['attempt_is_blocked'] ?? 0) === 1) {
                $retryAfter = max(1, (int) ($row['attempt_retry_after'] ?? 1));
                $failure = new TwoFactorVerificationException(
                    'Aguarde antes de tentar outro código.',
                    429,
                    'progressive_delay',
                    false,
                    $retryAfter
                );
                $this->audit('TWO_FACTOR_ATTEMPT_DENIED', $userId, $tenantId, $challengeId, [
                    'result' => 'delayed',
                    'reason' => $failure->reasonCode(),
                    'attempt_count' => (int) ($row['attempt_count'] ?? 0),
                    'retry_after' => $retryAfter,
                    'correlation_id' => $correlationId,
                    'client_ip_hash' => $ipHash,
                ]);
                $this->pdo->commit();
                $this->securityLog('Two-factor attempt delayed', $userId, $challengeId, $failure, $correlationId, $ipHash);
                throw $failure;
            }

            $validFormat = preg_match('/^\d{6}$/', $code) === 1;
            $matches = $validFormat && $this->codeService->matches($code, (string) $row['code_hash']);

            if (!$matches) {
                $failure = $this->registerInvalidAttempt(
                    $row,
                    $tenantId,
                    $correlationId,
                    $ipHash,
                    $validFormat ? 'invalid_code' : 'invalid_code_format'
                );
                $this->pdo->commit();
                $this->securityLog('Two-factor attempt denied', $userId, $challengeId, $failure, $correlationId, $ipHash);
                throw $failure;
            }

            $consume = $this->pdo->prepare(
                'UPDATE user_2fa_codes
                 SET used_at = NOW()
                 WHERE id = :id
                   AND user_id = :user_id
                   AND code_hash = :code_hash
                   AND expires_at > NOW()
                   AND used_at IS NULL
                   AND attempt_count < :attempt_limit'
            );
            $consume->execute([
                'id' => $challengeId,
                'user_id' => $userId,
                'code_hash' => (string) $row['code_hash'],
                'attempt_limit' => self::CHALLENGE_LIMIT,
            ]);

            if ($consume->rowCount() !== 1) {
                $failure = new TwoFactorVerificationException(
                    'Não foi possível concluir a autenticação. Faça login novamente.',
                    401,
                    'challenge_already_consumed',
                    true
                );
                $this->audit('TWO_FACTOR_ATTEMPT_DENIED', $userId, $tenantId, $challengeId, [
                    'result' => 'denied',
                    'reason' => $failure->reasonCode(),
                    'attempt_count' => (int) ($row['attempt_count'] ?? 0),
                    'correlation_id' => $correlationId,
                    'client_ip_hash' => $ipHash,
                ]);
                $this->pdo->commit();
                $this->securityLog('Two-factor replay denied', $userId, $challengeId, $failure, $correlationId, $ipHash);
                throw $failure;
            }

            $this->audit('TWO_FACTOR_VERIFIED', $userId, $tenantId, $challengeId, [
                'result' => 'verified',
                'reason' => 'valid_code_consumed',
                'attempt_count' => (int) ($row['attempt_count'] ?? 0),
                'correlation_id' => $correlationId,
                'client_ip_hash' => $ipHash,
            ]);
            $this->pdo->commit();

            Logger::write('Two-factor verification succeeded', 'INFO', [
                'user_id' => $userId,
                'challenge_id' => $challengeId,
                'correlation_id' => $correlationId,
                'client_ip_hash' => $ipHash,
            ]);

            unset(
                $row['challenge_id'],
                $row['code_hash'],
                $row['expires_at'],
                $row['used_at'],
                $row['attempt_count'],
                $row['attempt_blocked_until'],
                $row['challenge_not_expired'],
                $row['attempt_is_blocked'],
                $row['attempt_retry_after']
            );

            return $row;
        } catch (TwoFactorVerificationException $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $exception;
        } catch (Throwable) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw new TwoFactorVerificationException(
                'Não foi possível verificar o código.',
                500,
                'unexpected_failure'
            );
        }
    }

    /** @return array<string, mixed>|false */
    private function lockedChallengeAndIdentity(int $userId): array|false
    {
        $statement = $this->pdo->prepare(
            'SELECT users.id, users.tenant_id, users.name, users.email, users.role, users.status,
                    users.credential_version, users.credential_activated_at,
                    tenants.name AS tenant_name, tenants.status AS tenant_status, tenants.features,
                    challenges.id AS challenge_id, challenges.code_hash, challenges.expires_at,
                    challenges.used_at, challenges.attempt_count, challenges.attempt_blocked_until,
                    challenges.expires_at > NOW() AS challenge_not_expired,
                    challenges.attempt_blocked_until > NOW() AS attempt_is_blocked,
                    GREATEST(1, TIMESTAMPDIFF(SECOND, NOW(), challenges.attempt_blocked_until)) AS attempt_retry_after
             FROM users
             LEFT JOIN tenants ON tenants.id = users.tenant_id
             LEFT JOIN user_2fa_codes AS challenges ON challenges.user_id = users.id
             WHERE users.id = :id
             LIMIT 1
             FOR UPDATE'
        );
        $statement->execute(['id' => $userId]);

        return $statement->fetch(PDO::FETCH_ASSOC);
    }

    /** @param array<string, mixed> $row */
    private function eligibilityFailure(array $row, int $pendingCredentialVersion): ?string
    {
        if ((int) ($row['status'] ?? 0) !== 1) {
            return 'user_inactive';
        }

        if (($row['credential_activated_at'] ?? null) === null) {
            return 'credential_not_activated';
        }

        $role = (string) ($row['role'] ?? '');
        if (!in_array($role, Roles::ALL, true)) {
            return 'role_not_allowed';
        }

        if ((int) ($row['credential_version'] ?? 0) !== $pendingCredentialVersion) {
            return 'credential_version_changed';
        }

        if ($role === Roles::SUPER_ADMIN) {
            return $row['tenant_id'] === null ? null : 'global_identity_has_tenant';
        }

        if ((int) ($row['tenant_id'] ?? 0) <= 0 || (int) ($row['tenant_status'] ?? 0) !== 1) {
            return 'tenant_inactive_or_missing';
        }

        return null;
    }

    /** @param array<string, mixed> $row */
    private function challengeAvailable(array $row): bool
    {
        return (int) ($row['challenge_id'] ?? 0) > 0
            && empty($row['used_at'])
            && (int) ($row['challenge_not_expired'] ?? 0) === 1
            && (int) ($row['attempt_count'] ?? 0) < self::CHALLENGE_LIMIT;
    }

    /** @param array<string, mixed> $row */
    private function registerInvalidAttempt(
        array $row,
        ?int $tenantId,
        string $correlationId,
        string $ipHash,
        string $reason
    ): TwoFactorVerificationException {
        $challengeId = (int) $row['challenge_id'];
        $userId = (int) $row['id'];
        $attemptCount = (int) ($row['attempt_count'] ?? 0) + 1;
        $blocked = $attemptCount >= self::CHALLENGE_LIMIT;
        $delaySeconds = $blocked ? 0 : min(8, 2 ** max(0, $attemptCount - 1));
        $blockedExpression = $blocked
            ? 'NULL'
            : "DATE_ADD(NOW(), INTERVAL {$delaySeconds} SECOND)";
        $usedExpression = $blocked ? 'NOW()' : 'used_at';

        $update = $this->pdo->prepare(
            "UPDATE user_2fa_codes
             SET attempt_count = :attempt_count,
                 attempt_blocked_until = {$blockedExpression},
                 used_at = {$usedExpression}
             WHERE id = :id AND used_at IS NULL"
        );
        $update->execute(['attempt_count' => $attemptCount, 'id' => $challengeId]);

        $action = $blocked ? 'TWO_FACTOR_CHALLENGE_BLOCKED' : 'TWO_FACTOR_ATTEMPT_DENIED';
        $finalReason = $blocked ? 'challenge_attempt_limit' : $reason;
        $this->audit($action, $userId, $tenantId, $challengeId, [
            'result' => $blocked ? 'blocked' : 'denied',
            'reason' => $finalReason,
            'attempt_count' => $attemptCount,
            'challenge_invalidated' => $blocked,
            'retry_after' => $blocked ? null : $delaySeconds,
            'correlation_id' => $correlationId,
            'client_ip_hash' => $ipHash,
        ]);

        return new TwoFactorVerificationException(
            $blocked
                ? 'Muitas tentativas. Faça login novamente.'
                : 'Código incorreto ou expirado.',
            $blocked ? 401 : 422,
            $finalReason,
            $blocked,
            $blocked ? null : $delaySeconds
        );
    }

    private function invalidateChallenge(int $challengeId): void
    {
        if ($challengeId <= 0) {
            return;
        }

        $this->pdo->prepare(
            'UPDATE user_2fa_codes
             SET used_at = COALESCE(used_at, NOW()), attempt_blocked_until = NULL
             WHERE id = :id'
        )->execute(['id' => $challengeId]);
    }

    private function consumeSharedLimits(int $userId, ?int $tenantId, int $challengeId, string $ipHash): void
    {
        $this->consumeBucket(
            hash('sha256', "two_factor_verify:user:{$userId}"),
            'two_factor_verify_user',
            $userId,
            $tenantId,
            self::USER_LIMIT,
            self::USER_WINDOW_SECONDS,
            $challengeId
        );
        $this->consumeBucket(
            hash('sha256', "two_factor_verify:ip:{$ipHash}"),
            'two_factor_verify_ip',
            null,
            null,
            self::IP_LIMIT,
            self::IP_WINDOW_SECONDS,
            $challengeId
        );
        $this->consumeBucket(
            hash('sha256', 'two_factor_verify:global'),
            'two_factor_verify_global',
            null,
            null,
            self::GLOBAL_LIMIT,
            self::GLOBAL_WINDOW_SECONDS,
            $challengeId
        );
    }

    private function consumeBucket(
        string $bucketHash,
        string $action,
        ?int $actorId,
        ?int $tenantId,
        int $limit,
        int $windowSeconds,
        int $challengeId
    ): void {
        $statement = $this->pdo->prepare(
            'INSERT INTO security_rate_limits
                (bucket_hash, action, actor_id, tenant_id, window_started_at, attempts)
             VALUES
                (:bucket_hash, :action, :actor_id, :tenant_id, NOW(), 1)
             ON DUPLICATE KEY UPDATE
                attempts = IF(window_started_at <= DATE_SUB(NOW(), INTERVAL :attempt_window SECOND), 1, attempts + 1),
                window_started_at = IF(window_started_at <= DATE_SUB(NOW(), INTERVAL :started_window SECOND), NOW(), window_started_at),
                updated_at = NOW()'
        );
        $statement->execute([
            'bucket_hash' => $bucketHash,
            'action' => $action,
            'actor_id' => $actorId,
            'tenant_id' => $tenantId,
            'attempt_window' => $windowSeconds,
            'started_window' => $windowSeconds,
        ]);

        $read = $this->pdo->prepare(
            'SELECT attempts,
                    GREATEST(1, :window_seconds - TIMESTAMPDIFF(SECOND, window_started_at, NOW())) AS retry_after
             FROM security_rate_limits
             WHERE bucket_hash = :bucket_hash
             FOR UPDATE'
        );
        $read->execute(['window_seconds' => $windowSeconds, 'bucket_hash' => $bucketHash]);
        $bucket = $read->fetch(PDO::FETCH_ASSOC) ?: [];

        if ((int) ($bucket['attempts'] ?? 0) <= $limit) {
            return;
        }

        throw new TwoFactorVerificationException(
            'Muitas tentativas. Aguarde antes de tentar novamente.',
            429,
            $action . '_rate_limit',
            false,
            (int) ($bucket['retry_after'] ?? $windowSeconds)
        );
    }

    /** @param array<string, mixed> $values */
    private function audit(
        string $action,
        int $userId,
        ?int $tenantId,
        int $challengeId,
        array $values
    ): void {
        $statement = $this->pdo->prepare(
            'INSERT INTO audit_logs
                (tenant_id, user_id, impersonated_by, action, entity_type, entity_id, old_values, new_values)
             VALUES
                (:tenant_id, :user_id, NULL, :action, :entity_type, :entity_id, NULL, :new_values)'
        );
        $statement->execute([
            'tenant_id' => $tenantId,
            'user_id' => $userId,
            'action' => $action,
            'entity_type' => 'user_2fa_codes',
            'entity_id' => $challengeId > 0 ? $challengeId : null,
            'new_values' => json_encode(
                DataMasker::maskArray($values, true),
                JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
            ) ?: null,
        ]);
    }

    private function securityLog(
        string $message,
        int $userId,
        int $challengeId,
        TwoFactorVerificationException $failure,
        string $correlationId,
        string $ipHash
    ): void {
        Logger::write($message, 'WARN', [
            'user_id' => $userId,
            'challenge_id' => $challengeId,
            'reason' => $failure->reasonCode(),
            'status' => $failure->statusCode(),
            'correlation_id' => $correlationId,
            'client_ip_hash' => $ipHash,
        ]);
    }
}
