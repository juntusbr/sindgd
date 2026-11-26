<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Logger;
use App\Repositories\TenantSecuritySettingsRepository;
use App\Security\DataMasker;
use App\Security\Permissions;
use App\Security\PasswordResetPurpose;
use App\Security\Roles;
use PDO;
use Throwable;

final class CredentialResetService
{
    private const INVITATION_TTL_MINUTES = 60 * 24 * 7;
    private const ADMIN_RESET_TTL_MINUTES = 30;
    private const ACTOR_LIMIT = 10;
    private const ACTOR_WINDOW_SECONDS = 900;
    private const TARGET_LIMIT = 3;
    private const TARGET_WINDOW_SECONDS = 1800;

    /** @var callable(string, string, string, int, bool): void */
    private $invitationSender;

    public function __construct(?PDO $pdo = null, ?callable $invitationSender = null)
    {
        $this->pdo = $pdo ?? Database::getInstance()->getConnection();
        $this->invitationSender = $invitationSender ?? static function (
            string $email,
            string $name,
            string $link,
            int $ttlMinutes,
            bool $isPending
        ): void {
            $mailer = new AuthMailerService();
            if ($isPending) {
                $mailer->sendUserInvitation($email, $name, $link, $ttlMinutes);
            } else {
                $mailer->sendAdministrativeResetInvitation($email, $name, $link, $ttlMinutes);
            }
        };
    }

    private PDO $pdo;

    /**
     * @param array<string, mixed> $sessionActor
     * @return array{user: array{id: int, name: string}, invitation_expires_at: string, already_pending: bool, invitation: bool}
     */
    public function requestTenantReset(
        array $sessionActor,
        int $tenantId,
        int $targetUserId,
        bool $isImpersonating,
        array $recentAuthentication,
        bool $confirmed
    ): array {
        return $this->requestReset(
            $sessionActor,
            $tenantId,
            $targetUserId,
            $isImpersonating,
            'support',
            $recentAuthentication,
            $confirmed
        );
    }

    /**
     * @param array<string, mixed> $sessionActor
     * @return array{user: array{id: int, name: string}, invitation_expires_at: string, already_pending: bool, invitation: bool}
     */
    public function requestPanelReset(
        array $sessionActor,
        int $effectiveTenantId,
        int $targetUserId,
        bool $isImpersonating,
        array $recentAuthentication,
        bool $confirmed
    ): array {
        return $this->requestReset(
            $sessionActor,
            $effectiveTenantId,
            $targetUserId,
            $isImpersonating,
            'tenant_panel',
            $recentAuthentication,
            $confirmed
        );
    }

    /**
     * @param array<string, mixed> $sessionActor
     * @return array{user: array{id: int, name: string}, invitation_expires_at: string, already_pending: bool, invitation: bool}
     */
    public function requestGlobalReset(
        array $sessionActor,
        int $targetUserId,
        bool $isImpersonating,
        array $recentAuthentication,
        bool $confirmed
    ): array {
        return $this->requestReset(
            $sessionActor,
            null,
            $targetUserId,
            $isImpersonating,
            'global',
            $recentAuthentication,
            $confirmed
        );
    }

    /**
     * @param array<string, mixed> $sessionActor
     * @return array{user: array{id: int, name: string}, invitation_expires_at: string, already_pending: bool, invitation: bool}
     */
    private function requestReset(
        array $sessionActor,
        ?int $tenantId,
        int $targetUserId,
        bool $isImpersonating,
        string $requestContext,
        array $recentAuthentication,
        bool $confirmed
    ): array {
        $actorId = (int) ($sessionActor['id'] ?? 0);
        $correlationId = bin2hex(random_bytes(16));
        $role = '';
        $authenticationRecent = null;
        $requiresRecentAuthentication = in_array($requestContext, ['support', 'tenant_panel', 'global'], true);
        $stepUp = $requiresRecentAuthentication ? 'password_and_two_factor' : 'product_pending';

        try {
            $this->pdo->beginTransaction();
            $actor = $this->revalidatedActor($actorId);
            $role = (string) $actor['role'];
            $authenticationRecent = isset($recentAuthentication['verified_at'])
                ? gmdate(DATE_ATOM, (int) $recentAuthentication['verified_at'])
                : null;
            $permissions = $this->effectivePermissions($actorId, $role);
            $this->authorizeRequestContext(
                $actor,
                $permissions,
                $tenantId,
                $isImpersonating,
                $requestContext
            );

            if ($requiresRecentAuthentication) {
                if (!$confirmed) {
                    throw new CredentialResetException(
                        'Confirme explicitamente o envio antes de continuar.',
                        422,
                        'reset_confirmation_required'
                    );
                }

                if (!RecentAuthenticationService::isRecent($actor, $recentAuthentication)) {
                    throw new CredentialResetException(
                        'Confirme sua senha e o segundo fator para redefinir esta credencial.',
                        428,
                        'recent_authentication_required'
                    );
                }
            }

            if (in_array($requestContext, ['tenant_panel', 'global'], true) && $actorId === $targetUserId) {
                throw new CredentialResetException(
                    'Para alterar sua própria senha, use Meu perfil.',
                    422,
                    'administrative_self_reset_forbidden'
                );
            }

            $target = $requestContext === 'global'
                ? $this->lockedGlobalUser($targetUserId)
                : $this->lockedTenantUser((int) $tenantId, $targetUserId);

            $isPending = ($target['credential_activated_at'] ?? null) === null;

            $isPeerAdminSindicatoTarget = $requestContext === 'tenant_panel'
                && (string) ($target['role'] ?? '') === Roles::ADMIN_SINDICATO
                && !in_array(Permissions::USERS_CREATE_ADMIN_SINDICATO, $permissions, true);

            $isPeerPendingInvitationResend = $isPeerAdminSindicatoTarget && $isPending;

            if ($isPeerAdminSindicatoTarget && !$isPeerPendingInvitationResend) {
                throw new CredentialResetException(
                    'Usuário não encontrado no contexto autorizado.',
                    404,
                    'target_not_found'
                );
            }

            $eventPrefix = $requestContext === 'global'
                ? 'GLOBAL_CREDENTIAL_RESET_'
                : 'TENANT_CREDENTIAL_RESET_';
            $this->audit(
                $eventPrefix . 'REQUESTED',
                $actorId,
                $tenantId,
                $targetUserId > 0 ? $targetUserId : null,
                [
                    'target_role' => (string) ($target['role'] ?? ''),
                    'target_status' => (int) ($target['status'] ?? 0),
                    'tenant_status' => $target['tenant_status'] ?? null,
                    'target_scope' => $requestContext === 'global' ? 'global' : 'tenant',
                    'effective_tenant_id' => $tenantId,
                    'result' => 'requested',
                    'reason' => 'request_received',
                    'peer_admin_pending_resend' => $isPeerPendingInvitationResend,
                    'reset_kind' => $isPending ? 'invitation_resend' : 'password_reset',
                    'correlation_id' => $correlationId,
                    'step_up' => $stepUp,
                    'authentication_recent' => $authenticationRecent,
                    'approver' => 'product_pending',
                    'request_context' => $requestContext,
                ]
            );

            $this->consumeRateLimit($actorId, $tenantId, $targetUserId, $requestContext);

            $pending = $isPending ? null : $this->currentAdministrativeReset($targetUserId);
            if ($pending !== null) {
                $this->audit(
                    $eventPrefix . 'IDEMPOTENT',
                    $actorId,
                    $tenantId,
                    $targetUserId,
                    [
                        'correlation_id' => $correlationId,
                        'invitation_expires_at' => (string) $pending['expires_at'],
                        'request_context' => $requestContext,
                        'effective_tenant_id' => $tenantId,
                        'result' => 'idempotent',
                        'reason' => 'valid_administrative_reset_exists',
                        'step_up' => $stepUp,
                        'authentication_recent' => $authenticationRecent,
                    ]
                );
                $this->pdo->commit();

                return $this->result($target, (string) $pending['expires_at'], true, $isPending);
            }

            $this->pdo->exec('SAVEPOINT credential_reset_change');

            $unusablePassword = password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT);
            if ($requestContext === 'global') {
                $update = $this->pdo->prepare(
                    'UPDATE users
                     SET password = :password,
                         credential_version = credential_version + 1
                     WHERE id = :id AND tenant_id IS NULL AND role = :role'
                );
                $update->execute([
                    'password' => $unusablePassword,
                    'id' => $targetUserId,
                    'role' => Roles::SUPER_ADMIN,
                ]);
            } else {
                $update = $this->pdo->prepare(
                    'UPDATE users
                     SET password = :password,
                         credential_version = credential_version + 1
                     WHERE id = :id AND tenant_id = :tenant_id'
                );
                $update->execute([
                    'password' => $unusablePassword,
                    'id' => $targetUserId,
                    'tenant_id' => $tenantId,
                ]);
            }

            if ($update->rowCount() !== 1) {
                throw new CredentialResetException(
                    'Usuário não encontrado no contexto autorizado.',
                    404,
                    'target_not_found'
                );
            }

            $this->pdo->prepare('DELETE FROM user_password_reset_tokens WHERE user_id = :user_id')
                ->execute(['user_id' => $targetUserId]);
            $this->pdo->prepare('DELETE FROM user_2fa_codes WHERE user_id = :user_id')
                ->execute(['user_id' => $targetUserId]);

            $ttlMinutes = $isPending
                ? ($requestContext === 'global'
                    ? self::INVITATION_TTL_MINUTES
                    : (new TenantSecuritySettingsRepository())->invitationTtlMinutes((int) $tenantId))
                : self::ADMIN_RESET_TTL_MINUTES;
            $purpose = $isPending
                ? $this->invitationPurposeFor($target, $requestContext)
                : PasswordResetPurpose::ADMINISTRATIVE_RESET;

            $plainToken = bin2hex(random_bytes(32));
            $insertToken = $this->pdo->prepare(
                "INSERT INTO user_password_reset_tokens
                    (user_id, token_hash, purpose, issued_by, expires_at)
                 VALUES
                    (:user_id, :token_hash, :purpose, :issued_by, DATE_ADD(NOW(), INTERVAL :ttl_minutes MINUTE))"
            );
            $insertToken->execute([
                'user_id' => $targetUserId,
                'token_hash' => hash('sha256', $plainToken),
                'purpose' => $purpose,
                'issued_by' => $actorId,
                'ttl_minutes' => $ttlMinutes,
            ]);

            try {
                ($this->invitationSender)(
                    (string) $target['email'],
                    (string) $target['name'],
                    $this->invitationLink($plainToken),
                    $ttlMinutes,
                    $isPending
                );
            } catch (Throwable) {
                $this->pdo->exec('ROLLBACK TO SAVEPOINT credential_reset_change');
                $failure = new CredentialResetException(
                    'Não foi possível entregar o convite. A credencial anterior foi preservada.',
                    503,
                    'invitation_delivery_failed'
                );
                $this->auditDenied(
                    $actorId,
                    $tenantId,
                    $targetUserId,
                    $role,
                    $failure,
                    $correlationId,
                    $requestContext,
                    $stepUp,
                    $authenticationRecent
                );
                $this->pdo->commit();
                throw $failure;
            }

            $expiresAt = date('Y-m-d H:i:s', time() + ($ttlMinutes * 60));
            $this->audit(
                $eventPrefix . 'INVITATION_ISSUED',
                $actorId,
                $tenantId,
                $targetUserId,
                [
                    'target_role' => (string) $target['role'],
                    'target_email' => (string) $target['email'],
                    'credential_version_incremented' => true,
                    'sessions_revoked' => true,
                    'recovery_tokens_revoked' => true,
                    'two_factor_challenges_revoked' => true,
                    'invitation_ttl_minutes' => $ttlMinutes,
                    'purpose' => $purpose,
                    'peer_admin_pending_resend' => $isPeerPendingInvitationResend,
                    'reset_kind' => $isPending ? 'invitation_resend' : 'password_reset',
                    'correlation_id' => $correlationId,
                    'step_up' => $stepUp,
                    'authentication_recent' => $authenticationRecent,
                    'approver' => 'product_pending',
                    'request_context' => $requestContext,
                    'effective_tenant_id' => $tenantId,
                    'result' => 'invitation_issued',
                    'reason' => 'credential_reset_requested',
                ]
            );
            $this->pdo->commit();

            return $this->result($target, $expiresAt, false, $isPending);
        } catch (CredentialResetException $exception) {
            if ($this->pdo->inTransaction()) {
                $this->auditDenied(
                    $actorId,
                    $tenantId,
                    $targetUserId,
                    $role,
                    $exception,
                    $correlationId,
                    $requestContext,
                    $stepUp,
                    $authenticationRecent
                );
                $this->pdo->commit();
            }
            throw $exception;
        } catch (Throwable) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }

            $failure = new CredentialResetException(
                'Não foi possível iniciar a redefinição de credencial.',
                500,
                'unexpected_failure'
            );
            $this->auditDenied(
                $actorId,
                $tenantId,
                $targetUserId,
                $role,
                $failure,
                $correlationId,
                $requestContext,
                $stepUp,
                $authenticationRecent
            );
            throw $failure;
        }
    }

    /** @return array<string, mixed> */
    private function revalidatedActor(int $actorId): array
    {
        $statement = $this->pdo->prepare(
            'SELECT id, tenant_id, role, status, credential_version
             FROM users WHERE id = :id LIMIT 1 FOR UPDATE'
        );
        $statement->execute(['id' => $actorId]);
        $actor = $statement->fetch(PDO::FETCH_ASSOC);

        if (!$actor || (int) ($actor['status'] ?? 0) !== 1) {
            throw new CredentialResetException('Sessão sem autorização atual.', 403, 'actor_inactive');
        }

        return $actor;
    }

    /** @param array<string, mixed> $actor @param list<string> $permissions */
    private function authorizeRequestContext(
        array $actor,
        array $permissions,
        ?int $tenantId,
        bool $isImpersonating,
        string $requestContext
    ): void {
        $role = (string) ($actor['role'] ?? '');

        if ($requestContext === 'global') {
            if ($isImpersonating) {
                throw new CredentialResetException(
                    'Encerre o modo suporte antes de redefinir uma credencial global.',
                    403,
                    'global_context_impersonated'
                );
            }

            if ($role !== Roles::SUPER_ADMIN || $actor['tenant_id'] !== null) {
                throw new CredentialResetException(
                    'Apenas uma identidade global ativa pode redefinir esta credencial.',
                    403,
                    'actor_role_not_allowed'
                );
            }

            if (!in_array(Permissions::USERS_RESET_PASSWORD, $permissions, true)) {
                throw new CredentialResetException(
                    'Sem permissão atual para redefinir credenciais globais.',
                    403,
                    'missing_global_reset_permission'
                );
            }

            return;
        }

        if ($requestContext === 'support') {
            if ($isImpersonating) {
                throw new CredentialResetException(
                    'Encerre o modo suporte antes de redefinir credenciais por esta rota.',
                    403,
                    'support_context_impersonated'
                );
            }

            if ($role !== Roles::SUPER_ADMIN) {
                throw new CredentialResetException(
                    'Apenas suporte SHZ pode redefinir credenciais por esta rota.',
                    403,
                    'actor_role_not_allowed'
                );
            }

            if (!in_array(Permissions::SHZ_USERS_RESET_PASSWORD, $permissions, true)) {
                throw new CredentialResetException(
                    'Sem permissão de suporte para redefinir credenciais.',
                    403,
                    'missing_support_reset_permission'
                );
            }

            return;
        }

        if ($requestContext !== 'tenant_panel') {
            throw new CredentialResetException('Contexto de redefinição inválido.', 403, 'invalid_reset_context');
        }

        $tenantRole = in_array($role, [Roles::ADMIN_SINDICATO, Roles::OPERADOR_SINDICATO], true);
        $supportInTenant = $role === Roles::SUPER_ADMIN && $isImpersonating;

        if (!$tenantRole && !$supportInTenant) {
            throw new CredentialResetException(
                'Sessão sem acesso ao contexto do sindicato.',
                403,
                'actor_role_not_allowed'
            );
        }

        if ($tenantRole && ($isImpersonating || (int) ($actor['tenant_id'] ?? 0) !== $tenantId)) {
            throw new CredentialResetException(
                'Sessão sem acesso ao contexto do sindicato.',
                403,
                'tenant_context_mismatch'
            );
        }

        if (!in_array(Permissions::USERS_RESET_PASSWORD, $permissions, true)) {
            throw new CredentialResetException(
                'Sem permissão atual para redefinir credenciais.',
                403,
                'missing_tenant_reset_permission'
            );
        }

        $tenant = $this->pdo->prepare(
            'SELECT id, status FROM tenants WHERE id = :id LIMIT 1 FOR UPDATE'
        );
        $tenant->execute(['id' => $tenantId]);
        $tenantRow = $tenant->fetch(PDO::FETCH_ASSOC);

        if (!$tenantRow || (int) ($tenantRow['status'] ?? 0) !== 1) {
            throw new CredentialResetException(
                'Sindicato indisponível para esta operação.',
                403,
                'tenant_inactive'
            );
        }
    }

    /** @return list<string> */
    private function effectivePermissions(int $actorId, string $role): array
    {
        $statement = $this->pdo->prepare(
            'SELECT permissions.slug
             FROM role_permissions
             INNER JOIN permissions ON permissions.id = role_permissions.permission_id
             WHERE role_permissions.role = :role'
        );
        $statement->execute(['role' => $role]);
        $permissions = array_map('strval', $statement->fetchAll(PDO::FETCH_COLUMN) ?: []);

        $overrides = $this->pdo->prepare(
            'SELECT permissions.slug, user_permission_overrides.is_allowed
             FROM user_permission_overrides
             INNER JOIN permissions ON permissions.id = user_permission_overrides.permission_id
             WHERE user_permission_overrides.user_id = :user_id'
        );
        $overrides->execute(['user_id' => $actorId]);

        foreach ($overrides->fetchAll(PDO::FETCH_ASSOC) ?: [] as $override) {
            $slug = (string) ($override['slug'] ?? '');
            if ((int) ($override['is_allowed'] ?? 0) === 1) {
                $permissions[] = $slug;
            } else {
                $permissions = array_values(array_filter(
                    $permissions,
                    static fn (string $permission): bool => $permission !== $slug
                ));
            }
        }

        return array_values(array_unique($permissions));
    }

    /** @return array<string, mixed> */
    private function lockedTenantUser(int $tenantId, int $targetUserId): array
    {
        $statement = $this->pdo->prepare(
            'SELECT users.id, users.tenant_id, users.name, users.email, users.role, users.status,
                    users.credential_version, users.credential_activated_at,
                    tenants.status AS tenant_status
             FROM users
             INNER JOIN tenants ON tenants.id = users.tenant_id
             WHERE users.id = :id
               AND users.tenant_id = :tenant_id
               AND users.role <> :super_admin
             LIMIT 1
             FOR UPDATE'
        );
        $statement->execute([
            'id' => $targetUserId,
            'tenant_id' => $tenantId,
            'super_admin' => Roles::SUPER_ADMIN,
        ]);
        $target = $statement->fetch(PDO::FETCH_ASSOC);

        if (!$target) {
            throw new CredentialResetException(
                'Usuário não encontrado no contexto autorizado.',
                404,
                'target_not_found'
            );
        }

        return $target;
    }

    /** @return array<string, mixed> */
    private function lockedGlobalUser(int $targetUserId): array
    {
        $statement = $this->pdo->prepare(
            'SELECT id, tenant_id, name, email, role, status, credential_version,
                    credential_activated_at,
                    NULL AS tenant_status
             FROM users
             WHERE id = :id
               AND tenant_id IS NULL
               AND role = :role
             LIMIT 1
             FOR UPDATE'
        );
        $statement->execute([
            'id' => $targetUserId,
            'role' => Roles::SUPER_ADMIN,
        ]);
        $target = $statement->fetch(PDO::FETCH_ASSOC);

        if (!$target) {
            throw new CredentialResetException(
                'Usuário de plataforma não encontrado.',
                404,
                'target_not_found'
            );
        }

        return $target;
    }

    /** @return array<string, mixed>|null */
    private function currentAdministrativeReset(int $targetUserId): ?array
    {
        $statement = $this->pdo->prepare(
            "SELECT expires_at
             FROM user_password_reset_tokens
             WHERE user_id = :user_id
               AND purpose = :purpose
               AND used_at IS NULL
               AND expires_at > NOW()
             LIMIT 1
             FOR UPDATE"
        );
        $statement->execute([
            'user_id' => $targetUserId,
            'purpose' => PasswordResetPurpose::ADMINISTRATIVE_RESET,
        ]);
        $pending = $statement->fetch(PDO::FETCH_ASSOC);

        return $pending ?: null;
    }

    /** @param array<string, mixed> $target */
    private function invitationPurposeFor(array $target, string $requestContext): string
    {
        if ($requestContext === 'global') {
            return PasswordResetPurpose::SUPER_ADMIN_INVITATION;
        }

        if (
            (string) ($target['role'] ?? '') === Roles::ADMIN_SINDICATO
            && (int) ($target['status'] ?? 0) === 0
        ) {
            return PasswordResetPurpose::TENANT_ADMIN_INVITATION;
        }

        return PasswordResetPurpose::USER_INVITATION;
    }

    private function consumeRateLimit(
        int $actorId,
        ?int $tenantId,
        int $targetUserId,
        string $requestContext
    ): void
    {
        $actorBucket = $requestContext === 'global'
            ? "credential_reset:actor:{$actorId}:global"
            : "credential_reset:actor:{$actorId}:tenant:{$tenantId}";
        $actorAction = $requestContext === 'global'
            ? 'global_credential_reset_actor'
            : 'credential_reset_actor';
        $this->consumeBucket(
            hash('sha256', $actorBucket),
            $actorAction,
            $actorId,
            $tenantId,
            self::ACTOR_LIMIT,
            self::ACTOR_WINDOW_SECONDS
        );
        $this->consumeBucket(
            hash('sha256', "credential_reset:target:{$targetUserId}"),
            'credential_reset_target',
            $actorId,
            $tenantId,
            self::TARGET_LIMIT,
            self::TARGET_WINDOW_SECONDS
        );
    }

    private function consumeBucket(
        string $bucketHash,
        string $action,
        int $actorId,
        ?int $tenantId,
        int $limit,
        int $windowSeconds
    ): void {
        $statement = $this->pdo->prepare(
            'INSERT INTO security_rate_limits
                (bucket_hash, action, actor_id, tenant_id, window_started_at, attempts)
             VALUES
                (:bucket_hash, :action, :actor_id, :tenant_id, NOW(), 1)
             ON DUPLICATE KEY UPDATE
                attempts = IF(
                    window_started_at <= DATE_SUB(NOW(), INTERVAL :window_attempts SECOND),
                    1,
                    attempts + 1
                ),
                window_started_at = IF(
                    window_started_at <= DATE_SUB(NOW(), INTERVAL :window_started SECOND),
                    NOW(),
                    window_started_at
                ),
                updated_at = NOW()'
        );
        $statement->execute([
            'bucket_hash' => $bucketHash,
            'action' => $action,
            'actor_id' => $actorId,
            'tenant_id' => $tenantId,
            'window_attempts' => $windowSeconds,
            'window_started' => $windowSeconds,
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

        if ((int) ($bucket['attempts'] ?? 0) > $limit) {
            throw new CredentialResetException(
                'Muitas solicitações de redefinição. Aguarde antes de tentar novamente.',
                429,
                'rate_limit_exceeded',
                (int) ($bucket['retry_after'] ?? $windowSeconds)
            );
        }
    }

    private function invitationLink(string $plainToken): string
    {
        $baseUrl = rtrim((string) getenv('APP_BASE_URL'), '/');
        if ($baseUrl === '' || filter_var($baseUrl, FILTER_VALIDATE_URL) === false) {
            throw new CredentialResetException(
                'Não foi possível montar o convite seguro.',
                503,
                'invalid_application_origin'
            );
        }

        if (strtolower((string) parse_url($baseUrl, PHP_URL_SCHEME)) !== 'https') {
            throw new CredentialResetException(
                'Não foi possível montar o convite seguro.',
                503,
                'invalid_application_origin'
            );
        }

        return $baseUrl . '/senha/redefinir/?token=' . rawurlencode($plainToken);
    }

    /** @param array<string, mixed> $target */
    private function result(array $target, string $expiresAt, bool $alreadyPending, bool $isPending): array
    {
        return [
            'user' => [
                'id' => (int) $target['id'],
                'name' => (string) $target['name'],
            ],
            'invitation_expires_at' => date(DATE_ATOM, strtotime($expiresAt) ?: time()),
            'already_pending' => $alreadyPending,
            'invitation' => $isPending,
        ];
    }

    private function auditDenied(
        int $actorId,
        ?int $tenantId,
        int $targetUserId,
        string $actorRole,
        CredentialResetException $exception,
        string $correlationId,
        string $requestContext,
        string $stepUp,
        ?string $authenticationRecent
    ): void {
        if ($actorId <= 0) {
            return;
        }

        $action = $requestContext === 'global'
            ? 'GLOBAL_CREDENTIAL_RESET_DENIED'
            : 'TENANT_CREDENTIAL_RESET_DENIED';

        $values = [
            'actor_role' => $actorRole,
            'requested_tenant_id' => $tenantId,
            'requested_target_id' => $targetUserId,
            'reason' => $exception->reasonCode(),
            'status' => $exception->statusCode(),
            'correlation_id' => $correlationId,
            'step_up' => $stepUp,
            'authentication_recent' => $authenticationRecent,
            'approver' => 'product_pending',
            'request_context' => $requestContext,
            'effective_tenant_id' => $tenantId,
            'result' => 'denied',
        ];

        try {
            $this->audit(
                $action,
                $actorId,
                $tenantId !== null && $tenantId > 0 ? $tenantId : null,
                $targetUserId > 0 ? $targetUserId : null,
                $values
            );
        } catch (Throwable $primaryAuditFailure) {
            try {
                $this->audit(
                    $action,
                    $actorId,
                    null,
                    null,
                    $values
                );
            } catch (Throwable $fallbackAuditFailure) {
                Logger::write('Credential reset security audit unavailable', 'ERROR', [
                    'actor_id' => $actorId,
                    'target_user_id' => $targetUserId,
                    'request_context' => $requestContext,
                    'correlation_id' => $correlationId,
                    'primary_error_class' => $primaryAuditFailure::class,
                    'fallback_error_class' => $fallbackAuditFailure::class,
                ]);
            }
        }
    }

    /** @param array<string, mixed> $values */
    private function audit(
        string $action,
        int $actorId,
        ?int $tenantId,
        ?int $targetUserId,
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
            'user_id' => $actorId,
            'action' => $action,
            'entity_type' => 'users',
            'entity_id' => $targetUserId,
            'new_values' => json_encode(
                DataMasker::maskArray($values, true),
                JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
            ) ?: null,
        ]);
    }
}
