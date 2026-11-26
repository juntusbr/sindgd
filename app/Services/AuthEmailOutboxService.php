<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Logger;
use App\Security\CredentialService;
use Closure;
use JsonException;
use PDO;
use Throwable;

final class AuthEmailOutboxService
{
    private Closure $sender;
    private Closure $notificationSender;
    private Closure $invitationSender;

    public function __construct(
        private ?PDO $pdo = null,
        private ?CredentialService $credentialService = null,
        ?callable $sender = null,
        ?callable $notificationSender = null,
        ?callable $invitationSender = null
    ) {
        $this->pdo ??= Database::getInstance()->getConnection();
        $this->credentialService ??= new CredentialService();
        $this->sender = $sender !== null
            ? Closure::fromCallable($sender)
            : static function (string $email, string $name, string $link): void {
                (new AuthMailerService())->sendPasswordReset($email, $name, $link);
            };
        $this->notificationSender = $notificationSender !== null
            ? Closure::fromCallable($notificationSender)
            : static function (string $email, string $name): void {
                (new AuthMailerService())->sendPasswordChangedNotification($email, $name);
            };
        $this->invitationSender = $invitationSender !== null
            ? Closure::fromCallable($invitationSender)
            : static function (string $email, string $name, string $link, int $ttlMinutes): void {
                (new AuthMailerService())->sendUserInvitation($email, $name, $link, $ttlMinutes);
            };
    }

    /** @return array{processed: int, sent: int, failed: int, expired: int} */
    public function process(int $limit = 20): array
    {
        $limit = max(1, min(200, $limit));
        $result = ['processed' => 0, 'sent' => 0, 'failed' => 0, 'expired' => 0];

        for ($index = 0; $index < $limit; $index++) {
            $row = $this->claimOne();
            if ($row === null) {
                break;
            }

            $result['processed']++;
            $outcome = $this->deliver($row);
            $result[$outcome]++;
        }

        return $result;
    }

    /** @return array{processed: int, sent: int, failed: int, expired: int} */
    public function processId(int $queueId): array
    {
        $result = ['processed' => 0, 'sent' => 0, 'failed' => 0, 'expired' => 0];
        if ($queueId <= 0) {
            return $result;
        }

        $row = $this->claimOne($queueId);
        if ($row === null) {
            return $result;
        }

        $result['processed'] = 1;
        $outcome = $this->deliver($row);
        $result[$outcome] = 1;

        return $result;
    }

    /** @return array<string, mixed>|null */
    private function claimOne(?int $queueId = null): ?array
    {
        try {
            $this->pdo->beginTransaction();
            $this->pdo->exec(
                "UPDATE auth_email_outbox
                 SET status = 'failed', payload_enc = NULL, claimed_at = NULL,
                     last_error_code = 'worker_abandoned_final'
                 WHERE status = 'processing'
                   AND attempts >= 3
                   AND claimed_at <= DATE_SUB(NOW(), INTERVAL 10 MINUTE)"
            );
            $idCondition = $queueId !== null ? 'AND id = :queue_id' : '';
            $statement = $this->pdo->prepare(
                "SELECT *
                 FROM auth_email_outbox
                 WHERE kind IN ('password_recovery', 'password_changed_notification', 'tenant_admin_invitation')
                   {$idCondition}
                   AND payload_enc IS NOT NULL
                   AND attempts < 3
                   AND available_at <= NOW()
                   AND (
                        status IN ('pending', 'failed')
                        OR (status = 'processing' AND claimed_at <= DATE_SUB(NOW(), INTERVAL 10 MINUTE))
                   )
                 ORDER BY id ASC
                 LIMIT 1
                 FOR UPDATE SKIP LOCKED"
            );
            $statement->execute($queueId !== null ? ['queue_id' => $queueId] : []);
            $row = $statement->fetch(PDO::FETCH_ASSOC);
            if ($row === false) {
                $this->pdo->commit();
                return null;
            }

            $claim = $this->pdo->prepare(
                "UPDATE auth_email_outbox
                 SET status = 'processing', attempts = attempts + 1, claimed_at = NOW(), last_error_code = NULL
                 WHERE id = :id"
            );
            $claim->execute(['id' => (int) $row['id']]);
            $this->pdo->commit();
            $row['attempts'] = (int) $row['attempts'] + 1;

            return $row;
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $exception;
        }
    }

    /** @param array<string, mixed> $row */
    private function deliver(array $row): string
    {
        $queueId = (int) $row['id'];

        try {
            $payload = $this->decodePayload((string) $row['payload_enc']);
            $kind = (string) ($row['kind'] ?? '');

            if ($kind === 'password_recovery') {
                $token = (string) ($payload['token'] ?? '');
                if (
                    preg_match('/^[a-f0-9]{64}$/', $token) !== 1
                    || !$this->tokenIsUsable($row, $token, 'password_recovery')
                ) {
                    $this->pdo->prepare(
                        "UPDATE auth_email_outbox
                         SET status = 'expired', payload_enc = NULL, last_error_code = 'token_unavailable'
                         WHERE id = :id"
                    )->execute(['id' => $queueId]);
                    return 'expired';
                }

                $baseUrl = rtrim((string) ($payload['base_url'] ?? ''), '/');
                if (!$this->isTrustedStoredOrigin($baseUrl)) {
                    throw new JsonException('invalid_stored_origin');
                }
                $link = $baseUrl . '/senha/redefinir/?token=' . rawurlencode($token);
                ($this->sender)((string) $payload['email'], (string) $payload['name'], $link);
            } elseif ($kind === 'tenant_admin_invitation') {
                $token = (string) ($payload['token'] ?? '');
                if (
                    preg_match('/^[a-f0-9]{64}$/', $token) !== 1
                    || !$this->tenantAdminInvitationIsUsable($row, $token)
                ) {
                    $this->pdo->prepare(
                        "UPDATE auth_email_outbox
                         SET status = 'expired', payload_enc = NULL, last_error_code = 'token_unavailable'
                         WHERE id = :id"
                    )->execute(['id' => $queueId]);
                    return 'expired';
                }

                $baseUrl = rtrim((string) ($payload['base_url'] ?? ''), '/');
                if (!$this->isTrustedStoredOrigin($baseUrl)) {
                    throw new JsonException('invalid_stored_origin');
                }
                $link = $baseUrl . '/senha/redefinir/?token=' . rawurlencode($token);
                $ttlMinutes = (int) ($payload['ttl_minutes'] ?? 10080);
                ($this->invitationSender)((string) $payload['email'], (string) $payload['name'], $link, $ttlMinutes);
            } elseif ($kind === 'password_changed_notification') {
                ($this->notificationSender)((string) $payload['email'], (string) $payload['name']);
            } else {
                throw new JsonException('unsupported_auth_email_kind');
            }

            $this->pdo->prepare(
                "UPDATE auth_email_outbox
                 SET status = 'sent', sent_at = NOW(), payload_enc = NULL,
                     claimed_at = NULL, last_error_code = NULL
                 WHERE id = :id"
            )->execute(['id' => $queueId]);
            Logger::write('Authentication email sent', 'INFO', [
                'queue_id' => $queueId,
                'correlation_id' => (string) $row['correlation_id'],
                'subject_hash' => (string) $row['subject_hash'],
                'kind' => $kind,
            ]);

            return 'sent';
        } catch (Throwable $exception) {
            $attempts = (int) $row['attempts'];
            $final = $attempts >= 3;
            $delayMinutes = min(30, 2 ** max(0, $attempts - 1));
            $statement = $this->pdo->prepare(
                "UPDATE auth_email_outbox
                 SET status = 'failed', claimed_at = NULL,
                     available_at = DATE_ADD(NOW(), INTERVAL :delay_minutes MINUTE),
                     last_error_code = :error_code,
                     payload_enc = CASE WHEN :final = 1 THEN NULL ELSE payload_enc END
                 WHERE id = :id"
            );
            $statement->bindValue(':delay_minutes', $delayMinutes, PDO::PARAM_INT);
            $statement->bindValue(':error_code', $final ? 'delivery_failed_final' : 'delivery_failed_retry');
            $statement->bindValue(':final', $final ? 1 : 0, PDO::PARAM_INT);
            $statement->bindValue(':id', $queueId, PDO::PARAM_INT);
            $statement->execute();
            Logger::write('Authentication email delivery failed', 'WARN', [
                'queue_id' => $queueId,
                'correlation_id' => (string) $row['correlation_id'],
                'error_class' => $exception::class,
                'final' => $final,
            ]);

            return 'failed';
        }
    }

    /** @return array<string, mixed> */
    private function decodePayload(string $encrypted): array
    {
        $decoded = json_decode(
            $this->credentialService->decrypt($encrypted),
            true,
            8,
            JSON_THROW_ON_ERROR
        );

        if (!is_array($decoded) || !isset($decoded['email'], $decoded['name'])) {
            throw new JsonException('invalid_outbox_payload');
        }

        return $decoded;
    }

    /** @param array<string, mixed> $row */
    private function tokenIsUsable(array $row, string $plainToken, string $purpose): bool
    {
        $statement = $this->pdo->prepare(
            "SELECT 1
             FROM user_password_reset_tokens
             WHERE id = :token_id
               AND user_id = :user_id
               AND purpose = :purpose
               AND token_hash = :token_hash
               AND expires_at > NOW()
               AND used_at IS NULL
             LIMIT 1"
        );
        $statement->execute([
            'token_id' => (int) $row['reset_token_id'],
            'user_id' => (int) $row['user_id'],
            'token_hash' => hash('sha256', $plainToken),
            'purpose' => $purpose,
        ]);

        return $statement->fetchColumn() !== false;
    }

    /** @param array<string, mixed> $row */
    private function tenantAdminInvitationIsUsable(array $row, string $plainToken): bool
    {
        $statement = $this->pdo->prepare(
            "SELECT 1
             FROM user_password_reset_tokens AS tokens
             INNER JOIN users ON users.id = tokens.user_id
             INNER JOIN tenants ON tenants.id = users.tenant_id
             WHERE tokens.id = :token_id
               AND tokens.user_id = :user_id
               AND tokens.purpose = 'tenant_admin_invitation'
               AND tokens.token_hash = :token_hash
               AND tokens.expires_at > NOW()
               AND tokens.used_at IS NULL
               AND users.role = 'admin_sindicato'
               AND users.status = 0
               AND tenants.status = 1
             LIMIT 1"
        );
        $statement->execute([
            'token_id' => (int) $row['reset_token_id'],
            'user_id' => (int) $row['user_id'],
            'token_hash' => hash('sha256', $plainToken),
        ]);

        return $statement->fetchColumn() !== false;
    }

    private function isTrustedStoredOrigin(string $baseUrl): bool
    {
        $configured = rtrim((string) getenv('APP_BASE_URL'), '/');

        return $baseUrl !== ''
            && hash_equals($configured, $baseUrl)
            && filter_var($baseUrl, FILTER_VALIDATE_URL) !== false
            && strtolower((string) parse_url($baseUrl, PHP_URL_SCHEME)) === 'https';
    }
}
