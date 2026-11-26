<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Logger;
use App\Security\CredentialService;
use App\Security\DataMasker;
use App\Security\PasswordResetPurpose;
use App\Security\Roles;
use PDO;
use RuntimeException;
use Throwable;

final class PasswordResetCompletionService
{
    public function __construct(
        private ?PDO $pdo = null,
        private ?PasswordPolicyService $passwordPolicy = null,
        private ?CredentialService $credentialService = null
    ) {
        $this->pdo ??= Database::getInstance()->getConnection();
        $this->passwordPolicy ??= new PasswordPolicyService();
        $this->credentialService ??= new CredentialService();
    }

    /**
     * notification_queue_id is internal and must be removed before serializing.
     *
     * @return array{redirect: string, invitation_activated: bool, notification_queue_id: int, activated_user_id: int|null, credential_version: int}
     */
    public function complete(
        string $plainToken,
        string $password,
        string $confirmation,
        string $clientIp = '0.0.0.0'
    ): array {
        $correlationId = bin2hex(random_bytes(16));
        $normalizedIp = filter_var($clientIp, FILTER_VALIDATE_IP) !== false ? $clientIp : '0.0.0.0';
        $ipHash = $this->stableHash('password-reset-ip', $normalizedIp);
        $challengeReference = $this->stableHash(
            'password-reset-challenge',
            mb_substr($plainToken, 0, 1024)
        );
        $subjectHash = $challengeReference;
        $auditUserId = null;
        $purpose = null;

        try {
            if (preg_match('/^[a-f0-9]{64}$/', $plainToken) !== 1) {
                throw new PasswordResetCompletionException('Token inválido.', 422, 'invalid_token_format');
            }

            if (!hash_equals($password, $confirmation)) {
                throw new PasswordResetCompletionException('As senhas não coincidem.', 422, 'password_mismatch');
            }

            $this->pdo->beginTransaction();
            $statement = $this->pdo->prepare(
                'SELECT tokens.id AS token_id, tokens.user_id, tokens.purpose, tokens.issued_by,
                        users.tenant_id, users.name, users.email, users.password AS current_password,
                        users.role, users.status, users.credential_version, users.credential_activated_at,
                        tenants.status AS tenant_status
                 FROM user_password_reset_tokens AS tokens
                 INNER JOIN users ON users.id = tokens.user_id
                 LEFT JOIN tenants ON tenants.id = users.tenant_id
                 WHERE tokens.token_hash = :token_hash
                   AND tokens.expires_at > NOW()
                   AND tokens.used_at IS NULL
                 LIMIT 1
                 FOR UPDATE'
            );
            $statement->execute(['token_hash' => hash('sha256', $plainToken)]);
            $row = $statement->fetch(PDO::FETCH_ASSOC);

            if (!$row) {
                throw new PasswordResetCompletionException(
                    'Link inválido ou expirado.',
                    422,
                    'token_invalid_or_expired'
                );
            }

            $auditUserId = (int) $row['user_id'];
            $purpose = (string) ($row['purpose'] ?? '');
            $subjectHash = $this->stableHash(
                'password-reset-subject',
                mb_strtolower((string) ($row['email'] ?? ''))
            );
            $isInvitation = PasswordResetPurpose::isInvitation($purpose);
            $enablesInactiveInvitation = in_array($purpose, [
                PasswordResetPurpose::SUPER_ADMIN_INVITATION,
                PasswordResetPurpose::TENANT_ADMIN_INVITATION,
            ], true);
            $this->assertEligible($row, $purpose);

            // O consumo ocorre antes das escritas de credencial e permanece na
            // mesma transação: qualquer falha posterior restaura o token.
            $consume = $this->pdo->prepare(
                'UPDATE user_password_reset_tokens
                 SET used_at = NOW()
                 WHERE id = :token_id AND used_at IS NULL'
            );
            $consume->execute(['token_id' => (int) $row['token_id']]);
            if ($consume->rowCount() !== 1) {
                throw new PasswordResetCompletionException(
                    'Link inválido ou expirado.',
                    422,
                    'token_already_consumed'
                );
            }

            $userId = (int) $row['user_id'];
            $history = $this->pdo->prepare(
                'SELECT password_hash
                 FROM user_password_history
                 WHERE user_id = :user_id
                 ORDER BY created_at DESC, id DESC
                 LIMIT 20'
            );
            $history->execute(['user_id' => $userId]);
            $recentHashes = array_map('strval', $history->fetchAll(PDO::FETCH_COLUMN) ?: []);

            $this->passwordPolicy->assertAcceptable(
                $password,
                (string) ($row['current_password'] ?? ''),
                $recentHashes
            );

            $passwordHash = password_hash($password, PASSWORD_DEFAULT);
            if (!is_string($passwordHash) || $passwordHash === '') {
                throw new PasswordResetCompletionException(
                    'Não foi possível proteger a nova senha.',
                    500,
                    'password_hash_failed'
                );
            }

            $updateUser = $this->pdo->prepare(
                'UPDATE users
                 SET password = :password,
                     status = CASE WHEN :activate = 1 THEN 1 ELSE status END,
                     credential_activated_at = CASE
                         WHEN :activate_credential = 1 THEN COALESCE(credential_activated_at, NOW())
                         ELSE credential_activated_at
                     END,
                     credential_version = credential_version + 1
                 WHERE id = :user_id'
            );
            $updateUser->execute([
                'password' => $passwordHash,
                'activate' => $enablesInactiveInvitation ? 1 : 0,
                'activate_credential' => $isInvitation ? 1 : 0,
                'user_id' => $userId,
            ]);

            if ($updateUser->rowCount() !== 1) {
                throw new PasswordResetCompletionException(
                    'Link inválido ou expirado.',
                    422,
                    'target_not_found'
                );
            }

            $this->pdo->prepare('DELETE FROM user_2fa_codes WHERE user_id = :user_id')
                ->execute(['user_id' => $userId]);

            $insertHistory = $this->pdo->prepare(
                'INSERT INTO user_password_history (user_id, password_hash)
                 VALUES (:user_id, :password_hash)'
            );
            $insertHistory->execute([
                'user_id' => $userId,
                'password_hash' => $passwordHash,
            ]);
            $this->trimHistory($userId, $this->passwordPolicy->historyLimit());

            $notificationQueueId = $this->queuePasswordChangedNotification(
                $row,
                $correlationId,
                $subjectHash,
                (int) $row['token_id']
            );

            $action = match ($purpose) {
                PasswordResetPurpose::USER_INVITATION => 'USER_INVITATION_ACCEPTED',
                PasswordResetPurpose::SUPER_ADMIN_INVITATION => 'SUPER_ADMIN_INVITATION_ACCEPTED',
                PasswordResetPurpose::TENANT_ADMIN_INVITATION => 'TENANT_ADMIN_INVITATION_ACCEPTED',
                default => 'PASSWORD_RESET_COMPLETED',
            };
            $this->audit($action, $userId, $row, [
                'result' => 'completed',
                'purpose' => $purpose,
                'account_activated' => $isInvitation,
                'credential_version_incremented' => true,
                'two_factor_challenges_revoked' => true,
                'correlation_id' => $correlationId,
                'challenge_reference' => $challengeReference,
                'client_ip_hash' => $ipHash,
                'notification_queue_id' => $notificationQueueId,
            ]);
            $this->auditAnonymous(
                $correlationId,
                $subjectHash,
                $ipHash,
                'completed',
                'password_changed',
                $userId,
                $notificationQueueId,
                [
                    'challenge_reference' => $challengeReference,
                    'purpose' => $purpose,
                    'account_activated' => $isInvitation,
                ]
            );

            $this->pdo->commit();

            return [
                'redirect' => '/login/',
                'invitation_activated' => $isInvitation,
                'notification_queue_id' => $notificationQueueId,
                'activated_user_id' => $isInvitation ? $userId : null,
                'credential_version' => (int) ($row['credential_version'] ?? 0) + 1,
            ];
        } catch (PasswordPolicyException $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            $normalized = new PasswordResetCompletionException(
                $exception->getMessage(),
                $exception->statusCode(),
                $exception->reasonCode()
            );
            $this->tryAuditFailure(
                $correlationId,
                $subjectHash,
                $ipHash,
                $normalized->reasonCode(),
                $auditUserId,
                $challengeReference,
                $purpose
            );
            throw $normalized;
        } catch (PasswordResetCompletionException $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            $this->tryAuditFailure(
                $correlationId,
                $subjectHash,
                $ipHash,
                $exception->reasonCode(),
                $auditUserId,
                $challengeReference,
                $purpose
            );
            throw $exception;
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            Logger::write('Password reset completion failed', 'ERROR', [
                'correlation_id' => $correlationId,
                'subject_hash' => $subjectHash,
                'client_ip_hash' => $ipHash,
                'error_class' => $exception::class,
            ]);
            $this->tryAuditFailure(
                $correlationId,
                $subjectHash,
                $ipHash,
                'unexpected_failure',
                $auditUserId,
                $challengeReference,
                $purpose
            );
            throw new PasswordResetCompletionException(
                'Não foi possível redefinir a senha.',
                500,
                'unexpected_failure'
            );
        }
    }

    /** @param array<string, mixed> $row */
    private function assertEligible(array $row, string $purpose): void
    {
        $role = (string) ($row['role'] ?? '');
        $tenantId = $row['tenant_id'] === null ? null : (int) $row['tenant_id'];
        $status = (int) ($row['status'] ?? 0);

        $credentialActivated = ($row['credential_activated_at'] ?? null) !== null;
        $isInvitation = PasswordResetPurpose::isInvitation($purpose);

        if (!in_array($purpose, PasswordResetPurpose::ALL, true) || !in_array($role, Roles::ALL, true)) {
            $this->throwIneligible('target_role_or_purpose_invalid');
        }

        if ($purpose === PasswordResetPurpose::SUPER_ADMIN_INVITATION) {
            if ($role !== Roles::SUPER_ADMIN || $tenantId !== null || $status !== 0 || $credentialActivated) {
                $this->throwIneligible('invitation_target_invalid');
            }
            return;
        }

        if ($purpose === PasswordResetPurpose::TENANT_ADMIN_INVITATION) {
            if (
                $role !== Roles::ADMIN_SINDICATO
                || $tenantId === null
                || $tenantId <= 0
                || $status !== 0
                || $credentialActivated
                || (int) ($row['tenant_status'] ?? 0) !== 1
            ) {
                $this->throwIneligible('tenant_admin_invitation_target_invalid');
            }
            return;
        }

        if ($status !== 1 || (!$isInvitation && !$credentialActivated)) {
            $this->throwIneligible('target_inactive');
        }

        if ($isInvitation && $credentialActivated) {
            $this->throwIneligible('invitation_already_accepted');
        }

        if ($role === Roles::SUPER_ADMIN) {
            if ($tenantId !== null || $purpose === PasswordResetPurpose::USER_INVITATION) {
                $this->throwIneligible('global_target_invalid');
            }
            return;
        }

        if ($tenantId === null || $tenantId <= 0 || (int) ($row['tenant_status'] ?? 0) !== 1) {
            $this->throwIneligible('tenant_inactive_or_missing');
        }
    }

    private function throwIneligible(string $reason): never
    {
        throw new PasswordResetCompletionException('Link inválido ou expirado.', 422, $reason);
    }

    /** @param array<string, mixed> $row */
    private function queuePasswordChangedNotification(
        array $row,
        string $correlationId,
        string $subjectHash,
        int $tokenId
    ): int {
        $payload = json_encode([
            'email' => (string) ($row['email'] ?? ''),
            'name' => (string) ($row['name'] ?? ''),
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $encryptedPayload = $this->credentialService->encrypt($payload);
        $messageKey = $this->stableHash(
            'password-changed-notification',
            (int) $row['user_id'] . ':' . $tokenId
        );
        $statement = $this->pdo->prepare(
            "INSERT INTO auth_email_outbox
                (message_key, kind, user_id, reset_token_id, subject_hash,
                 correlation_id, payload_enc, status, available_at)
             VALUES
                (:message_key, 'password_changed_notification', :user_id, NULL, :subject_hash,
                 :correlation_id, :payload_enc, 'pending', NOW())"
        );
        $statement->execute([
            'message_key' => $messageKey,
            'user_id' => (int) $row['user_id'],
            'subject_hash' => $subjectHash,
            'correlation_id' => $correlationId,
            'payload_enc' => $encryptedPayload,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    private function trimHistory(int $userId, int $limit): void
    {
        $statement = $this->pdo->prepare(
            'DELETE FROM user_password_history
             WHERE user_id = :user_id
               AND id NOT IN (
                   SELECT id FROM (
                       SELECT id
                       FROM user_password_history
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

    /** @param array<string, mixed> $tokenRow @param array<string, mixed> $values */
    private function audit(string $action, int $userId, array $tokenRow, array $values): void
    {
        $statement = $this->pdo->prepare(
            'INSERT INTO audit_logs
                (tenant_id, user_id, impersonated_by, action, entity_type, entity_id, old_values, new_values)
             VALUES
                (:tenant_id, :user_id, NULL, :action, :entity_type, :entity_id, NULL, :new_values)'
        );
        $statement->execute([
            'tenant_id' => $tokenRow['tenant_id'] === null ? null : (int) $tokenRow['tenant_id'],
            'user_id' => $userId,
            'action' => $action,
            'entity_type' => 'users',
            'entity_id' => $userId,
            'new_values' => json_encode(DataMasker::maskArray(array_merge($values, [
                'actor_type' => 'token_holder',
                'target_scope' => $tokenRow['tenant_id'] === null ? 'global' : 'tenant',
                'target_email' => (string) ($tokenRow['email'] ?? ''),
                'issued_by' => $tokenRow['issued_by'] === null ? null : (int) $tokenRow['issued_by'],
            ]), true), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: null,
        ]);
    }

    /** @param array<string, bool|int|string|null> $metadata */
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
                ('PASSWORD_RESET_COMPLETION', :correlation_id, :subject_hash, :client_ip_hash,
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

    private function tryAuditFailure(
        string $correlationId,
        string $subjectHash,
        string $ipHash,
        string $reason,
        ?int $userId,
        string $challengeReference,
        ?string $purpose
    ): void {
        try {
            $this->pdo->beginTransaction();
            $this->auditAnonymous(
                $correlationId,
                $subjectHash,
                $ipHash,
                $reason === 'unexpected_failure' ? 'internal_failure' : 'denied',
                $reason,
                $userId,
                null,
                [
                    'challenge_reference' => $challengeReference,
                    'purpose' => $purpose,
                ]
            );
            $this->pdo->commit();
        } catch (Throwable) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
        }
    }

    private function stableHash(string $context, string $value): string
    {
        $key = (string) getenv('APP_ENCRYPTION_KEY');
        if ($key === '') {
            throw new RuntimeException('APP_ENCRYPTION_KEY não configurada.');
        }

        return hash_hmac('sha256', $context . "\0" . $value, $key);
    }
}
