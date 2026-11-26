<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Logger;
use App\Security\DataMasker;
use App\Security\Roles;
use PDO;
use Throwable;

final class TwoFactorResendService
{
    private const FLOW_TTL_SECONDS = 1800;
    private const CHALLENGE_TTL_MINUTES = 10;
    private const COOLDOWN_SECONDS = 60;
    private const USER_LIMIT = 3;
    private const USER_WINDOW_SECONDS = 900;
    private const IP_LIMIT = 15;
    private const IP_WINDOW_SECONDS = 900;
    private const GLOBAL_LIMIT = 500;
    private const GLOBAL_WINDOW_SECONDS = 600;

    /** @var callable(string, string, string): string */
    private $codeSender;

    public function __construct(
        private ?PDO $pdo = null,
        private ?TwoFactorCodeService $codeService = null,
        ?callable $codeSender = null
    ) {
        $this->pdo ??= Database::getInstance()->getConnection();
        $this->codeService ??= new TwoFactorCodeService();
        $this->codeSender = $codeSender ?? static function (string $email, string $name, string $code): string {
            return (new AuthMailerService())->send2faCode($email, $name, $code);
        };
    }

    /** @return array{cooldown_seconds: int, challenge_expires_in_seconds: int} */
    public function resend(
        int $userId,
        int $pendingCredentialVersion,
        string $clientIp,
        ?int $sessionFlowExpiresAt = null
    ): array {
        $correlationId = bin2hex(random_bytes(16));
        $normalizedIp = filter_var($clientIp, FILTER_VALIDATE_IP) !== false ? $clientIp : '0.0.0.0';
        $ipHash = hash('sha256', $normalizedIp);
        $challengeId = 0;

        try {
            $this->pdo->beginTransaction();
            $row = $this->lockedChallengeAndIdentity($userId);
            $challengeId = (int) ($row['challenge_id'] ?? 0);
            $tenantId = isset($row['tenant_id']) ? (int) $row['tenant_id'] : null;

            if (!$row) {
                $this->pdo->rollBack();
                $failure = new TwoFactorResendException(
                    'Não foi possível reenviar o código. Faça login novamente.',
                    401,
                    'identity_or_challenge_unavailable',
                    true
                );
                $this->securityLog('Two-factor resend identity unavailable', $userId, 0, $failure, $correlationId, $ipHash);
                throw $failure;
            }

            $eligibilityReason = $this->eligibilityFailure($row, $pendingCredentialVersion);
            if ($eligibilityReason !== null) {
                $this->invalidateChallenge($challengeId);
                $failure = new TwoFactorResendException(
                    'Não foi possível reenviar o código. Faça login novamente.',
                    401,
                    $eligibilityReason,
                    true
                );
                $this->audit('TWO_FACTOR_RESEND_ELIGIBILITY_DENIED', $userId, $tenantId, $challengeId, [
                    'result' => 'denied',
                    'reason' => $eligibilityReason,
                    'challenge_invalidated' => true,
                    'correlation_id' => $correlationId,
                    'client_ip_hash' => $ipHash,
                ]);
                $this->pdo->commit();
                $this->securityLog('Two-factor resend eligibility denied', $userId, $challengeId, $failure, $correlationId, $ipHash);
                throw $failure;
            }

            if (
                (int) ($row['flow_active'] ?? 0) !== 1
                || ($sessionFlowExpiresAt !== null && $sessionFlowExpiresAt < time())
            ) {
                $this->invalidateChallenge($challengeId);
                $failure = new TwoFactorResendException(
                    'O fluxo de autenticação expirou. Faça login novamente.',
                    401,
                    'preauthentication_flow_expired',
                    true
                );
                $this->audit('TWO_FACTOR_RESEND_ELIGIBILITY_DENIED', $userId, $tenantId, $challengeId, [
                    'result' => 'denied',
                    'reason' => $failure->reasonCode(),
                    'challenge_invalidated' => true,
                    'flow_ttl_seconds' => self::FLOW_TTL_SECONDS,
                    'session_flow_expired' => $sessionFlowExpiresAt !== null && $sessionFlowExpiresAt < time(),
                    'correlation_id' => $correlationId,
                    'client_ip_hash' => $ipHash,
                ]);
                $this->pdo->commit();
                $this->securityLog('Two-factor resend flow expired', $userId, $challengeId, $failure, $correlationId, $ipHash);
                throw $failure;
            }

            $cooldownHash = hash('sha256', "two_factor_resend:cooldown:{$userId}");
            $userBucketHash = hash('sha256', "two_factor_resend:user:{$userId}");
            $ipBucketHash = hash('sha256', "two_factor_resend:ip:{$ipHash}");
            $globalBucketHash = hash('sha256', 'two_factor_resend:global');

            try {
                $this->consumeBucket(
                    $cooldownHash,
                    'two_factor_resend_cooldown',
                    $userId,
                    $tenantId,
                    1,
                    self::COOLDOWN_SECONDS
                );
                $userReservation = $this->consumeBucket(
                    $userBucketHash,
                    'two_factor_resend_user',
                    $userId,
                    $tenantId,
                    self::USER_LIMIT,
                    self::USER_WINDOW_SECONDS
                );
                $this->consumeBucket(
                    $ipBucketHash,
                    'two_factor_resend_ip',
                    null,
                    null,
                    self::IP_LIMIT,
                    self::IP_WINDOW_SECONDS
                );
                $this->consumeBucket(
                    $globalBucketHash,
                    'two_factor_resend_global',
                    null,
                    null,
                    self::GLOBAL_LIMIT,
                    self::GLOBAL_WINDOW_SECONDS
                );
            } catch (TwoFactorResendException $failure) {
                $this->audit('TWO_FACTOR_RESEND_RATE_LIMITED', $userId, $tenantId, $challengeId, [
                    'result' => 'rate_limited',
                    'reason' => $failure->reasonCode(),
                    'attempt_count' => $failure->attemptCount(),
                    'retry_after' => $failure->retryAfter(),
                    'correlation_id' => $correlationId,
                    'client_ip_hash' => $ipHash,
                ]);
                $this->pdo->commit();
                $this->applyProgressiveDelay($failure->attemptCount());
                $this->securityLog('Two-factor resend rate limited', $userId, $challengeId, $failure, $correlationId, $ipHash);
                throw $failure;
            }

            $this->pdo->exec('SAVEPOINT two_factor_resend_delivery');
            $code = $this->codeService->generate();
            $this->pdo->prepare('DELETE FROM user_2fa_codes WHERE id = :id AND user_id = :user_id')
                ->execute(['id' => $challengeId, 'user_id' => $userId]);
            $insert = $this->pdo->prepare(
                'INSERT INTO user_2fa_codes
                    (user_id, code_hash, expires_at, flow_started_at)
                 VALUES
                    (:user_id, :code_hash, DATE_ADD(NOW(), INTERVAL :ttl_minutes MINUTE), :flow_started_at)'
            );
            $insert->execute([
                'user_id' => $userId,
                'code_hash' => $this->codeService->digest($code),
                'ttl_minutes' => self::CHALLENGE_TTL_MINUTES,
                'flow_started_at' => (string) $row['flow_started_at'],
            ]);
            $newChallengeId = (int) $this->pdo->lastInsertId();

            try {
                $messageId = ($this->codeSender)((string) $row['email'], (string) $row['name'], $code);
            } catch (Throwable $exception) {
                $this->pdo->exec('ROLLBACK TO SAVEPOINT two_factor_resend_delivery');
                $this->refundBucket($cooldownHash);
                $this->refundBucket($userBucketHash);
                $this->audit('TWO_FACTOR_RESEND_DELIVERY_FAILED', $userId, $tenantId, $challengeId, [
                    'result' => 'delivery_failed',
                    'reason' => 'smtp_delivery_failed',
                    'previous_challenge_preserved' => true,
                    'user_quota_refunded' => true,
                    'infrastructure_attempt_counted' => true,
                    'correlation_id' => $correlationId,
                    'client_ip_hash' => $ipHash,
                    'error_class' => $exception::class,
                ]);
                $this->pdo->commit();
                Logger::write('Two-factor resend delivery failed', 'ERROR', [
                    'user_id' => $userId,
                    'challenge_id' => $challengeId,
                    'correlation_id' => $correlationId,
                    'client_ip_hash' => $ipHash,
                    'error_class' => $exception::class,
                ]);
                throw new TwoFactorResendException(
                    'Não foi possível reenviar o código. O código anterior continua válido até o prazo original.',
                    503,
                    'delivery_failed'
                );
            }

            $this->audit('TWO_FACTOR_RESEND_SUCCEEDED', $userId, $tenantId, $newChallengeId, [
                'result' => 'resent',
                'reason' => 'new_challenge_delivered',
                'previous_challenge_id' => $challengeId,
                'attempt_count' => (int) ($userReservation['attempts'] ?? 0),
                'cooldown_seconds' => self::COOLDOWN_SECONDS,
                'challenge_expires_in_seconds' => self::CHALLENGE_TTL_MINUTES * 60,
                'flow_started_at_preserved' => true,
                'message_reference' => hash('sha256', $messageId),
                'correlation_id' => $correlationId,
                'client_ip_hash' => $ipHash,
            ]);
            $this->pdo->commit();

            Logger::write('Two-factor code resent', 'INFO', [
                'user_id' => $userId,
                'challenge_id' => $newChallengeId,
                'correlation_id' => $correlationId,
                'client_ip_hash' => $ipHash,
            ]);

            return [
                'cooldown_seconds' => self::COOLDOWN_SECONDS,
                'challenge_expires_in_seconds' => self::CHALLENGE_TTL_MINUTES * 60,
            ];
        } catch (TwoFactorResendException $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $exception;
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            Logger::write('Two-factor resend failed unexpectedly', 'ERROR', [
                'user_id' => $userId,
                'challenge_id' => $challengeId,
                'correlation_id' => $correlationId,
                'client_ip_hash' => $ipHash,
                'error_class' => $exception::class,
            ]);
            throw new TwoFactorResendException(
                'Não foi possível reenviar o código.',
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
                    tenants.status AS tenant_status,
                    challenges.id AS challenge_id, challenges.used_at, challenges.flow_started_at,
                    challenges.flow_started_at > DATE_SUB(NOW(), INTERVAL 30 MINUTE) AS flow_active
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

    /** @param array<string, mixed>|false $row */
    private function eligibilityFailure(array|false $row, int $pendingCredentialVersion): ?string
    {
        if (!$row || (int) ($row['challenge_id'] ?? 0) <= 0 || !empty($row['used_at'])) {
            return 'identity_or_challenge_unavailable';
        }
        if ((int) ($row['status'] ?? 0) !== 1) {
            return 'user_inactive';
        }
        if (($row['credential_activated_at'] ?? null) === null) {
            return 'credential_not_activated';
        }
        if ((int) ($row['credential_version'] ?? 0) !== $pendingCredentialVersion) {
            return 'credential_version_changed';
        }

        $role = (string) ($row['role'] ?? '');
        if (!in_array($role, Roles::ALL, true)) {
            return 'role_not_allowed';
        }
        if ($role === Roles::SUPER_ADMIN) {
            return $row['tenant_id'] === null ? null : 'global_identity_has_tenant';
        }

        return (int) ($row['tenant_id'] ?? 0) > 0 && (int) ($row['tenant_status'] ?? 0) === 1
            ? null
            : 'tenant_inactive_or_missing';
    }

    /** @return array{attempts: int, retry_after: int} */
    private function consumeBucket(
        string $bucketHash,
        string $action,
        ?int $actorId,
        ?int $tenantId,
        int $limit,
        int $windowSeconds
    ): array {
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
        $attempts = (int) ($bucket['attempts'] ?? 0);
        $retryAfter = (int) ($bucket['retry_after'] ?? $windowSeconds);

        if ($attempts > $limit) {
            throw new TwoFactorResendException(
                'Aguarde antes de solicitar outro código.',
                429,
                $action . '_rate_limit',
                false,
                $retryAfter,
                $attempts
            );
        }

        return ['attempts' => $attempts, 'retry_after' => $retryAfter];
    }

    private function refundBucket(string $bucketHash): void
    {
        $this->pdo->prepare(
            'UPDATE security_rate_limits
             SET attempts = GREATEST(0, attempts - 1), updated_at = NOW()
             WHERE bucket_hash = :bucket_hash'
        )->execute(['bucket_hash' => $bucketHash]);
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

    /** @param array<string, mixed> $values */
    private function audit(string $action, int $userId, ?int $tenantId, int $challengeId, array $values): void
    {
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

    private function applyProgressiveDelay(int $attemptCount): void
    {
        $delayMs = min(1200, 100 * (2 ** min(3, max(0, $attemptCount - 2))));
        usleep($delayMs * 1000);
    }

    private function securityLog(
        string $message,
        int $userId,
        int $challengeId,
        TwoFactorResendException $failure,
        string $correlationId,
        string $ipHash
    ): void {
        Logger::write($message, 'WARN', [
            'user_id' => $userId,
            'challenge_id' => $challengeId,
            'reason' => $failure->reasonCode(),
            'status' => $failure->statusCode(),
            'retry_after' => $failure->retryAfter(),
            'correlation_id' => $correlationId,
            'client_ip_hash' => $ipHash,
        ]);
    }
}
