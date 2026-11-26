<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Logger;
use App\Security\Roles;
use PDO;
use RuntimeException;
use Throwable;

final class LoginAuthenticationService
{
    private const COMBINATION_LIMIT = 8;
    private const COMBINATION_WINDOW_SECONDS = 900;
    private const IP_LIMIT = 30;
    private const IP_WINDOW_SECONDS = 600;
    private const GLOBAL_LIMIT = 500;
    private const GLOBAL_WINDOW_SECONDS = 600;
    private const DUMMY_PASSWORD_HASH = '$2y$12$s1f2Z2.To4uILPcjMnPhX.DJa87LK2Gnr0qLLY3kvHYn/u3Ch20wm';

    /** @var callable(string, string, string): void */
    private $codeSender;

    /** @var callable(int): void */
    private $sleeper;

    private string $rateHashKey;

    public function __construct(
        private ?PDO $pdo = null,
        private ?TwoFactorCodeService $codeService = null,
        ?callable $codeSender = null,
        ?callable $sleeper = null,
        ?string $rateHashKey = null
    ) {
        $this->pdo ??= Database::getInstance()->getConnection();
        $this->codeService ??= new TwoFactorCodeService();
        $this->codeSender = $codeSender ?? static function (string $email, string $name, string $code): void {
            (new AuthMailerService())->send2faCode($email, $name, $code);
        };
        $this->sleeper = $sleeper ?? static function (int $microseconds): void {
            usleep($microseconds);
        };
        $this->rateHashKey = $rateHashKey ?? (string) getenv('APP_ENCRYPTION_KEY');
        if (strlen($this->rateHashKey) < 32 || str_starts_with($this->rateHashKey, 'troque-por-')) {
            throw new RuntimeException('APP_ENCRYPTION_KEY inválida para os buckets de login.');
        }
    }

    /**
     * @return array{
     *   status_code: int,
     *   retry_after: int|null,
     *   result: string,
     *   reason: string,
     *   correlation_id: string,
     *   user: array<string, mixed>|null,
     *   delivery_failed: bool
     * }
     */
    public function authenticate(string $email, string $password, string $clientIp): array
    {
        $correlationId = bin2hex(random_bytes(16));
        $subjectHash = $this->stableHash('login-subject', $email);
        $ipHash = $this->stableHash('login-ip', $clientIp);
        $reservation = $this->reserveAttempt($email, $clientIp);

        if ($reservation['limited']) {
            $reason = (string) $reservation['reason'];
            $this->tryAudit($correlationId, $subjectHash, $ipHash, 'rate_limited', $reason, null, [
                'retry_after' => $reservation['retry_after'],
                'attempt' => $reservation['combination_count'],
            ]);
            $this->applyProgressiveDelay($reservation['combination_count']);

            return [
                'status_code' => 429,
                'retry_after' => $reservation['retry_after'],
                'result' => 'rate_limited',
                'reason' => $reason,
                'correlation_id' => $correlationId,
                'user' => null,
                'delivery_failed' => false,
            ];
        }

        $user = $this->findUserByEmail($email);
        $eligible = $this->isEligible($user);
        $verificationHash = $eligible ? (string) $user['password'] : self::DUMMY_PASSWORD_HASH;
        $passwordMatches = password_verify($password, $verificationHash);

        if (!$eligible || !$passwordMatches) {
            $this->tryAudit(
                $correlationId,
                $subjectHash,
                $ipHash,
                'denied',
                'invalid_credentials_or_ineligible',
                null,
                ['attempt' => $reservation['combination_count']]
            );
            $this->applyProgressiveDelay($reservation['combination_count']);

            return [
                'status_code' => 401,
                'retry_after' => null,
                'result' => 'denied',
                'reason' => 'invalid_credentials_or_ineligible',
                'correlation_id' => $correlationId,
                'user' => null,
                'delivery_failed' => false,
            ];
        }

        $this->releaseSuccessfulAttempt($reservation['event_ids']);

        $userId = (int) $user['id'];
        $code = $this->codeService->generate();
        $codeDigest = $this->codeService->digest($code);

        $this->pdo->beginTransaction();
        try {
            $this->pdo->prepare('DELETE FROM user_2fa_codes WHERE user_id = :user_id')
                ->execute(['user_id' => $userId]);
            $insert = $this->pdo->prepare(
                'INSERT INTO user_2fa_codes (user_id, code_hash, expires_at)
                 VALUES (:user_id, :code_hash, DATE_ADD(NOW(), INTERVAL 10 MINUTE))'
            );
            $insert->execute(['user_id' => $userId, 'code_hash' => $codeDigest]);
            $this->pdo->commit();
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $exception;
        }

        $deliveryFailed = false;
        try {
            ($this->codeSender)((string) $user['email'], (string) $user['name'], $code);
        } catch (Throwable $exception) {
            $deliveryFailed = true;
            Logger::write('2FA code email failed', 'ERROR', [
                'user_id' => $userId,
                'error_class' => $exception::class,
                'correlation_id' => $correlationId,
            ]);
        }

        $this->tryAudit(
            $correlationId,
            $subjectHash,
            $ipHash,
            'challenge_issued',
            $deliveryFailed ? 'delivery_failed' : 'first_factor_accepted',
            $userId,
            []
        );

        unset($user['password']);

        return [
            'status_code' => 200,
            'retry_after' => null,
            'result' => 'challenge_issued',
            'reason' => $deliveryFailed ? 'delivery_failed' : 'first_factor_accepted',
            'correlation_id' => $correlationId,
            'user' => $user,
            'delivery_failed' => $deliveryFailed,
        ];
    }

    /**
     * @return array{
     *   limited: bool,
     *   reason: string,
     *   retry_after: int,
     *   combination_count: int,
     *   event_ids: list<int>
     * }
     */
    private function reserveAttempt(string $email, string $clientIp): array
    {
        $this->pdo->beginTransaction();
        try {
            $combination = $this->consumeSlidingLimit(
                $this->stableHash('login-rate-combination', $email . "\0" . $clientIp),
                'login_combination',
                self::COMBINATION_LIMIT,
                self::COMBINATION_WINDOW_SECONDS
            );
            $ip = $this->consumeSlidingLimit(
                $this->stableHash('login-rate-ip', $clientIp),
                'login_ip',
                self::IP_LIMIT,
                self::IP_WINDOW_SECONDS
            );
            $global = $this->consumeSlidingLimit(
                $this->stableHash('login-rate-global', 'global'),
                'login_global',
                self::GLOBAL_LIMIT,
                self::GLOBAL_WINDOW_SECONDS
            );
            $this->pdo->commit();
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $exception;
        }

        $retryAfter = max(
            $combination['allowed'] ? 0 : $combination['retry_after'],
            $ip['allowed'] ? 0 : $ip['retry_after'],
            $global['allowed'] ? 0 : $global['retry_after']
        );
        $reason = !$combination['allowed']
            ? 'combination_rate_limit'
            : (!$ip['allowed'] ? 'ip_rate_limit' : (!$global['allowed'] ? 'global_rate_limit' : 'allowed'));

        return [
            'limited' => $retryAfter > 0,
            'reason' => $reason,
            'retry_after' => max(1, $retryAfter),
            'combination_count' => $combination['count'],
            'event_ids' => [$combination['event_id'], $ip['event_id'], $global['event_id']],
        ];
    }

    /** @return array{allowed: bool, count: int, retry_after: int, event_id: int} */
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

        $insert = $this->pdo->prepare(
            'INSERT INTO security_rate_limit_events (bucket_hash, action, created_at)
             VALUES (:bucket_hash, :action, NOW(6))'
        );
        $insert->execute(['bucket_hash' => $bucketHash, 'action' => $action]);
        $eventId = (int) $this->pdo->lastInsertId();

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
            'event_id' => $eventId,
        ];
    }

    /** @param list<int> $eventIds */
    private function releaseSuccessfulAttempt(array $eventIds): void
    {
        if ($eventIds === []) {
            return;
        }

        $placeholders = implode(',', array_fill(0, count($eventIds), '?'));
        $statement = $this->pdo->prepare("DELETE FROM security_rate_limit_events WHERE id IN ({$placeholders})");
        $statement->execute($eventIds);
    }

    /** @return array<string, mixed>|false */
    private function findUserByEmail(string $email): array|false
    {
        $statement = $this->pdo->prepare(
            'SELECT users.id, users.tenant_id, users.name, users.email, users.password, users.role, users.status,
                    users.credential_version, users.credential_activated_at,
                    tenants.name AS tenant_name, tenants.status AS tenant_status, tenants.features
             FROM users
             LEFT JOIN tenants ON tenants.id = users.tenant_id
             WHERE users.email = :email
             LIMIT 1'
        );
        $statement->execute(['email' => $email]);

        return $statement->fetch(PDO::FETCH_ASSOC);
    }

    /** @param array<string, mixed>|false $user */
    private function isEligible(array|false $user): bool
    {
        if (
            $user === false
            || (int) ($user['status'] ?? 0) !== 1
            || ($user['credential_activated_at'] ?? null) === null
        ) {
            return false;
        }

        $role = (string) ($user['role'] ?? '');
        if (!in_array($role, Roles::ALL, true)) {
            return false;
        }

        if ($role === Roles::SUPER_ADMIN) {
            return $user['tenant_id'] === null;
        }

        return (int) ($user['tenant_id'] ?? 0) > 0 && (int) ($user['tenant_status'] ?? 0) === 1;
    }

    private function applyProgressiveDelay(int $attempt): void
    {
        $milliseconds = match (true) {
            $attempt <= 1 => 100,
            $attempt === 2 => 200,
            $attempt === 3 => 400,
            $attempt === 4 => 800,
            default => 1200,
        };
        ($this->sleeper)(($milliseconds + random_int(0, 50)) * 1000);
    }

    /** @param array<string, int|string|bool|null> $metadata */
    private function tryAudit(
        string $correlationId,
        string $subjectHash,
        string $ipHash,
        string $result,
        string $reason,
        ?int $userId,
        array $metadata
    ): void {
        try {
            $statement = $this->pdo->prepare(
                "INSERT INTO anonymous_security_events
                    (action, correlation_id, subject_hash, client_ip_hash, result, reason,
                     related_user_id, queue_id, metadata)
                 VALUES
                    ('LOGIN_FIRST_FACTOR', :correlation_id, :subject_hash, :client_ip_hash,
                     :result, :reason, :user_id, NULL, :metadata)"
            );
            $statement->execute([
                'correlation_id' => $correlationId,
                'subject_hash' => $subjectHash,
                'client_ip_hash' => $ipHash,
                'result' => $result,
                'reason' => $reason,
                'user_id' => $userId,
                'metadata' => json_encode($metadata, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
            ]);
        } catch (Throwable) {
            // A trilha anônima é complementar; falha de auditoria não revela
            // a existência da identidade nem muda a resposta de autenticação.
        }
    }

    private function stableHash(string $context, string $value): string
    {
        return hash_hmac('sha256', $context . "\0" . $value, $this->rateHashKey);
    }
}
