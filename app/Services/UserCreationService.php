<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Repositories\TenantSecuritySettingsRepository;
use App\Security\DataMasker;
use App\Security\Permissions;
use App\Security\PasswordResetPurpose;
use App\Security\Roles;
use PDO;
use PDOException;
use RuntimeException;
use Throwable;

final class UserCreationService
{
    private const INVITATION_TTL_MINUTES = 60 * 24 * 7;
    private const ACTOR_LIMIT = 10;
    private const TENANT_LIMIT = 30;
    private const RATE_WINDOW_SECONDS = 600;
    private const GLOBAL_ACTOR_LIMIT = 5;
    private const GLOBAL_LIMIT = 15;
    private const GLOBAL_RATE_WINDOW_SECONDS = 1800;

    /** @var callable(string, string, string, int): void */
    private $invitationSender;

    public function __construct(?PDO $pdo = null, ?callable $invitationSender = null)
    {
        $this->pdo = $pdo ?? Database::getInstance()->getConnection();
        $this->invitationSender = $invitationSender ?? static function (
            string $email,
            string $name,
            string $link,
            int $ttlMinutes
        ): void {
            (new AuthMailerService())->sendUserInvitation($email, $name, $link, $ttlMinutes);
        };
    }

    private PDO $pdo;

    /**
     * @param array<string, mixed> $sessionActor
     * @return array{user: array<string, mixed>, invitation_expires_at: string}
     */
    public function createTenantUser(
        array $sessionActor,
        int $tenantId,
        string $name,
        string $email,
        string $role,
        bool $isImpersonating,
        ?int $effectiveTenantId
    ): array {
        $actorId = (int) ($sessionActor['id'] ?? 0);
        $createdUserId = null;
        $token = null;
        $ttlMinutes = (new TenantSecuritySettingsRepository())->invitationTtlMinutes($tenantId);
        $expiresAt = time() + ($ttlMinutes * 60);
        $correlationId = bin2hex(random_bytes(16));

        try {
            $this->pdo->beginTransaction();
            $actor = $this->revalidatedActor($actorId);
            $tenant = $this->lockedActiveTenant($tenantId);
            $permissions = $this->effectivePermissions($actor);

            $this->assertTenantScope($actor, $tenantId, $isImpersonating, $effectiveTenantId);
            $this->assertPermission($permissions, Permissions::USERS_CREATE, 'missing_users_create');

            $name = $this->normalizeName($name);
            $email = $this->normalizeEmail($email);

            if (!in_array($role, [Roles::ADMIN_SINDICATO, Roles::OPERADOR_SINDICATO], true)) {
                throw new UserCreationException(
                    'Perfil inválido para usuário do sindicato.',
                    422,
                    'invalid_role'
                );
            }

            if ($role === Roles::ADMIN_SINDICATO) {
                $this->assertPermission(
                    $permissions,
                    Permissions::USERS_CREATE_ADMIN_SINDICATO,
                    'missing_admin_create'
                );
            }

            $this->audit(
                'TENANT_USER_CREATE_REQUESTED',
                $actorId,
                $tenantId,
                null,
                [
                    'role' => $role,
                    'email' => $email,
                    'result' => 'requested',
                    'correlation_id' => $correlationId,
                ],
                $isImpersonating
            );

            $this->consumeRateLimit($actorId, $tenantId);
            $canBypassLimit = in_array(Permissions::USERS_LIMIT_BYPASS, $permissions, true);
            $limitsDefaulted = $this->assertLicenseAvailable($tenantId, $canBypassLimit);

            if ($limitsDefaulted) {
                $this->audit(
                    'TENANT_LIMITS_DEFAULTED_UNLIMITED',
                    $actorId,
                    $tenantId,
                    null,
                    [
                        'reason' => 'missing_tenant_limits',
                        'max_users' => 'unlimited',
                        'max_companies' => 'unlimited',
                        'correlation_id' => $correlationId,
                    ],
                    $isImpersonating
                );
            }

            if ($canBypassLimit) {
                $this->audit(
                    'TENANT_USER_LICENSE_BYPASS_USED',
                    $actorId,
                    $tenantId,
                    null,
                    [
                        'role' => $role,
                        'reason' => 'permission_users_limit_bypass',
                        'correlation_id' => $correlationId,
                    ],
                    $isImpersonating
                );
            }

            $this->assertGlobalEmailAvailable($email);

            $unusablePassword = bin2hex(random_bytes(32));
            $statement = $this->pdo->prepare(
                'INSERT INTO users (tenant_id, name, email, password, role, status, credential_activated_at)
                 VALUES (:tenant_id, :name, :email, :password, :role, 1, NULL)'
            );
            $statement->execute([
                'tenant_id' => $tenantId,
                'name' => $name,
                'email' => $email,
                'password' => password_hash($unusablePassword, PASSWORD_DEFAULT),
                'role' => $role,
            ]);
            $createdUserId = (int) $this->pdo->lastInsertId();

            $token = bin2hex(random_bytes(32));
            $tokenStatement = $this->pdo->prepare(
                "INSERT INTO user_password_reset_tokens
                    (user_id, token_hash, purpose, issued_by, expires_at)
                 VALUES
                    (:user_id, :token_hash, :purpose, :issued_by, DATE_ADD(NOW(), INTERVAL :ttl_minutes MINUTE))"
            );
            $tokenStatement->bindValue(':user_id', $createdUserId, PDO::PARAM_INT);
            $tokenStatement->bindValue(':token_hash', hash('sha256', $token));
            $tokenStatement->bindValue(':purpose', PasswordResetPurpose::USER_INVITATION);
            $tokenStatement->bindValue(':issued_by', $actorId, PDO::PARAM_INT);
            $tokenStatement->bindValue(':ttl_minutes', $ttlMinutes, PDO::PARAM_INT);
            $tokenStatement->execute();

            $this->audit(
                'TENANT_USER_CREATED',
                $actorId,
                $tenantId,
                $createdUserId,
                [
                    'tenant_id' => $tenantId,
                    'name' => $name,
                    'email' => $email,
                    'role' => $role,
                    'status' => 1,
                    'invitation' => 'issued',
                    'tenant_name' => (string) ($tenant['name'] ?? ''),
                    'correlation_id' => $correlationId,
                ],
                $isImpersonating
            );

            $this->pdo->commit();
        } catch (UserCreationException $exception) {
            if ($this->pdo->inTransaction()) {
                $this->auditDenied($actorId, $tenantId, $role, $email, $exception, $isImpersonating, $correlationId);
                $this->pdo->commit();
            } else {
                $this->auditDenied($actorId, $tenantId, $role, $email, $exception, $isImpersonating, $correlationId);
            }
            throw $exception;
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }

            $normalized = $this->normalizeException($exception);
            $this->auditDenied($actorId, $tenantId, $role, $email, $normalized, $isImpersonating, $correlationId);
            throw $normalized;
        }

        try {
            ($this->invitationSender)($email, $name, $this->invitationLink((string) $token), $ttlMinutes);
        } catch (Throwable $exception) {
            $this->compensateFailedInvitation(
                (int) $createdUserId,
                $actorId,
                $tenantId,
                $email,
                $isImpersonating,
                $correlationId
            );
            throw new UserCreationException(
                'Não foi possível entregar o convite. Nenhuma conta foi criada.',
                503,
                'invitation_delivery_failed'
            );
        }

        return [
            'user' => [
                'id' => (int) $createdUserId,
                'tenant_id' => $tenantId,
                'name' => $name,
                'email' => $email,
                'role' => $role,
                'status' => 1,
            ],
            'invitation_expires_at' => date(
                DATE_ATOM,
                $expiresAt
            ),
        ];
    }

    /**
     * @param array<string, mixed> $sessionActor
     * @return array{user: array<string, mixed>, invitation_expires_at: string}
     */
    public function createGlobalUser(
        array $sessionActor,
        string $name,
        string $email,
        bool $isImpersonating,
        array $recentAuthentication,
        bool $confirmed
    ): array {
        $actorId = (int) ($sessionActor['id'] ?? 0);
        $createdUserId = null;
        $token = null;
        $expiresAt = time() + (self::INVITATION_TTL_MINUTES * 60);
        $correlationId = bin2hex(random_bytes(16));
        $authenticationRecent = null;

        try {
            $this->pdo->beginTransaction();
            $actor = $this->revalidatedActor($actorId);

            if ((string) ($actor['role'] ?? '') !== Roles::SUPER_ADMIN) {
                throw new UserCreationException(
                    'Sessão sem autorização atual para criar usuário global.',
                    403,
                    'actor_role_not_allowed'
                );
            }

            if ($isImpersonating) {
                throw new UserCreationException(
                    'Encerre o modo suporte antes de criar um usuário global.',
                    403,
                    'global_context_impersonated'
                );
            }

            $permissions = $this->effectivePermissions($actor);
            $this->assertPermission($permissions, Permissions::USERS_CREATE, 'missing_users_create');
            $this->assertPermission(
                $permissions,
                Permissions::USERS_CREATE_SUPER_ADMIN,
                'missing_super_admin_create'
            );

            $name = $this->normalizeName($name);
            $email = $this->normalizeEmail($email);
            $authenticationRecent = isset($recentAuthentication['verified_at'])
                ? gmdate(DATE_ATOM, (int) $recentAuthentication['verified_at'])
                : null;

            if (!$confirmed) {
                throw new UserCreationException(
                    'Confirme explicitamente a criação do usuário global.',
                    422,
                    'global_creation_confirmation_required'
                );
            }

            if (!RecentAuthenticationService::isRecent($actor, $recentAuthentication)) {
                throw new UserCreationException(
                    'Confirme sua senha e o segundo fator para criar um usuário global.',
                    428,
                    'recent_authentication_required'
                );
            }

            $this->audit(
                'SUPER_ADMIN_CREATE_REQUESTED',
                $actorId,
                null,
                null,
                [
                    'target_scope' => 'global',
                    'target_role' => Roles::SUPER_ADMIN,
                    'target_email' => $email,
                    'result' => 'requested',
                    'correlation_id' => $correlationId,
                    'step_up' => 'password_and_two_factor',
                    'authentication_recent' => $authenticationRecent,
                    'approver' => 'roadmap_pending',
                ],
                false
            );

            $this->consumeGlobalRateLimit($actorId);

            $this->assertGlobalEmailAvailable($email);

            $unusablePassword = bin2hex(random_bytes(32));
            $statement = $this->pdo->prepare(
                'INSERT INTO users (tenant_id, name, email, password, role, status, credential_activated_at)
                 VALUES (NULL, :name, :email, :password, :role, 0, NULL)'
            );
            $statement->execute([
                'name' => $name,
                'email' => $email,
                'password' => password_hash($unusablePassword, PASSWORD_DEFAULT),
                'role' => Roles::SUPER_ADMIN,
            ]);
            $createdUserId = (int) $this->pdo->lastInsertId();

            $token = bin2hex(random_bytes(32));
            $tokenStatement = $this->pdo->prepare(
                "INSERT INTO user_password_reset_tokens
                    (user_id, token_hash, purpose, issued_by, expires_at)
                 VALUES
                    (:user_id, :token_hash, :purpose, :issued_by, DATE_ADD(NOW(), INTERVAL :ttl_minutes MINUTE))"
            );
            $tokenStatement->execute([
                'user_id' => $createdUserId,
                'token_hash' => hash('sha256', $token),
                'purpose' => PasswordResetPurpose::SUPER_ADMIN_INVITATION,
                'issued_by' => $actorId,
                'ttl_minutes' => self::INVITATION_TTL_MINUTES,
            ]);

            $this->audit(
                'SUPER_ADMIN_CREATED',
                $actorId,
                null,
                $createdUserId,
                [
                    'target_scope' => 'global',
                    'target_role' => Roles::SUPER_ADMIN,
                    'target_email' => $email,
                    'status' => 0,
                    'invitation' => 'pending_delivery',
                    'result' => 'created_pending_activation',
                    'correlation_id' => $correlationId,
                    'step_up' => 'password_and_two_factor',
                    'authentication_recent' => $authenticationRecent,
                    'approver' => 'roadmap_pending',
                ],
                false
            );

            $this->pdo->commit();
        } catch (UserCreationException $exception) {
            if ($this->pdo->inTransaction()) {
                $this->auditGlobalDenied(
                    $actorId,
                    $email,
                    $exception,
                    $correlationId,
                    $authenticationRecent
                );
                $this->pdo->commit();
            } else {
                $this->auditGlobalDenied(
                    $actorId,
                    $email,
                    $exception,
                    $correlationId,
                    $authenticationRecent
                );
            }
            throw $exception;
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }

            $normalized = $this->normalizeException($exception);
            $this->auditGlobalDenied(
                $actorId,
                $email,
                $normalized,
                $correlationId,
                $authenticationRecent
            );
            throw $normalized;
        }

        try {
            ($this->invitationSender)($email, $name, $this->invitationLink((string) $token), self::INVITATION_TTL_MINUTES);
            $this->audit(
                'SUPER_ADMIN_INVITATION_DELIVERED',
                $actorId,
                null,
                (int) $createdUserId,
                [
                    'target_scope' => 'global',
                    'target_email' => $email,
                    'result' => 'delivered',
                    'correlation_id' => $correlationId,
                ],
                false
            );
        } catch (Throwable) {
            $this->compensateFailedGlobalInvitation(
                (int) $createdUserId,
                $actorId,
                $email,
                $correlationId
            );
            throw new UserCreationException(
                'Não foi possível entregar o convite. Nenhuma conta foi criada.',
                503,
                'invitation_delivery_failed'
            );
        }

        return [
            'user' => [
                'id' => (int) $createdUserId,
                'tenant_id' => null,
                'name' => $name,
                'email' => $email,
                'role' => Roles::SUPER_ADMIN,
                'status' => 0,
            ],
            'invitation_expires_at' => date(DATE_ATOM, $expiresAt),
        ];
    }

    public function normalizeName(string $name): string
    {
        $name = trim(preg_replace('/\s+/u', ' ', $name) ?? $name);

        if (
            $name === ''
            || mb_strlen($name) > 150
            || strlen($name) > 150
            || preg_match('/[\x00-\x1F\x7F<>]/u', $name)
        ) {
            throw new UserCreationException(
                'Nome deve ter até 150 caracteres e não pode conter controles ou marcação HTML.',
                422,
                'invalid_name'
            );
        }

        return $name;
    }

    public function normalizeEmail(string $email): string
    {
        $email = mb_strtolower(trim($email));

        if (
            $email === ''
            || strlen($email) > 180
            || preg_match('/[\x00-\x1F\x7F]/', $email)
            || filter_var($email, FILTER_VALIDATE_EMAIL) === false
        ) {
            throw new UserCreationException(
                'Informe um e-mail válido com até 180 caracteres.',
                422,
                'invalid_email'
            );
        }

        return $email;
    }

    /** @return array<string, mixed> */
    private function revalidatedActor(int $actorId): array
    {
        if ($actorId <= 0) {
            throw new UserCreationException('Sessão inválida.', 401, 'invalid_actor');
        }

        $statement = $this->pdo->prepare(
            'SELECT users.id, users.tenant_id, users.role, users.status, users.credential_version,
                    tenants.status AS tenant_status
             FROM users
             LEFT JOIN tenants ON tenants.id = users.tenant_id
             WHERE users.id = :id
             LIMIT 1
             FOR UPDATE'
        );
        $statement->execute(['id' => $actorId]);
        $actor = $statement->fetch(PDO::FETCH_ASSOC);

        if (!$actor || (int) ($actor['status'] ?? 0) !== 1) {
            throw new UserCreationException('Sessão sem autorização atual.', 403, 'actor_inactive');
        }

        $role = (string) ($actor['role'] ?? '');
        if (!in_array($role, [Roles::SUPER_ADMIN, Roles::ADMIN_SINDICATO, Roles::OPERADOR_SINDICATO], true)) {
            throw new UserCreationException('Sessão sem autorização atual.', 403, 'actor_role_invalid');
        }

        if ($role !== Roles::SUPER_ADMIN && (int) ($actor['tenant_status'] ?? 0) !== 1) {
            throw new UserCreationException('Sindicato indisponível para esta operação.', 403, 'actor_tenant_inactive');
        }

        return $actor;
    }

    /** @return array<string, mixed> */
    private function lockedActiveTenant(int $tenantId): array
    {
        $statement = $this->pdo->prepare(
            'SELECT id, name, status
             FROM tenants
             WHERE id = :id
             LIMIT 1
             FOR UPDATE'
        );
        $statement->execute(['id' => $tenantId]);
        $tenant = $statement->fetch(PDO::FETCH_ASSOC);

        if (!$tenant || (int) ($tenant['status'] ?? 0) !== 1) {
            throw new UserCreationException('Sindicato não encontrado ou inativo.', 404, 'tenant_inactive');
        }

        return $tenant;
    }

    /** @param array<string, mixed> $actor */
    private function assertTenantScope(
        array $actor,
        int $tenantId,
        bool $isImpersonating,
        ?int $effectiveTenantId
    ): void {
        $role = (string) ($actor['role'] ?? '');

        if ($role === Roles::SUPER_ADMIN) {
            if ($isImpersonating && $tenantId !== (int) $effectiveTenantId) {
                throw new UserCreationException(
                    'No modo suporte, a operação deve permanecer no sindicato selecionado.',
                    403,
                    'impersonation_tenant_mismatch'
                );
            }
            return;
        }

        if ((int) ($actor['tenant_id'] ?? 0) !== $tenantId) {
            throw new UserCreationException(
                'Sem permissão para criar usuários neste sindicato.',
                403,
                'tenant_scope_mismatch'
            );
        }
    }

    /** @param array<string, mixed> $actor @return list<string> */
    private function effectivePermissions(array $actor): array
    {
        $statement = $this->pdo->prepare(
            'SELECT permissions.slug
             FROM role_permissions
             INNER JOIN permissions ON permissions.id = role_permissions.permission_id
             WHERE role_permissions.role = :role'
        );
        $statement->execute(['role' => (string) ($actor['role'] ?? '')]);
        $permissions = array_values(array_unique(array_map(
            'strval',
            $statement->fetchAll(PDO::FETCH_COLUMN) ?: []
        )));

        $overrideStatement = $this->pdo->prepare(
            'SELECT permissions.slug, user_permission_overrides.is_allowed
             FROM user_permission_overrides
             INNER JOIN permissions ON permissions.id = user_permission_overrides.permission_id
             WHERE user_permission_overrides.user_id = :user_id'
        );
        $overrideStatement->execute(['user_id' => (int) $actor['id']]);

        foreach ($overrideStatement->fetchAll(PDO::FETCH_ASSOC) ?: [] as $override) {
            $slug = (string) ($override['slug'] ?? '');
            if ($slug === '') {
                continue;
            }

            if ((int) ($override['is_allowed'] ?? 0) === 1) {
                $permissions[] = $slug;
                continue;
            }

            $permissions = array_values(array_filter(
                $permissions,
                static fn (string $permission): bool => $permission !== $slug
            ));
        }

        return array_values(array_unique($permissions));
    }

    /** @param list<string> $permissions */
    private function assertPermission(array $permissions, string $required, string $reason): void
    {
        if (!in_array($required, $permissions, true)) {
            throw new UserCreationException('Sem permissão para criar este usuário.', 403, $reason);
        }
    }

    private function assertLicenseAvailable(int $tenantId, bool $canBypass): bool
    {
        $limitStatement = $this->pdo->prepare(
            'SELECT max_users
             FROM tenant_limits
             WHERE tenant_id = :tenant_id
             LIMIT 1
             FOR UPDATE'
        );
        $limitStatement->execute(['tenant_id' => $tenantId]);
        $limit = $limitStatement->fetch(PDO::FETCH_ASSOC);
        $limitsDefaulted = false;

        if (!is_array($limit)) {
            $insertLimits = $this->pdo->prepare(
                'INSERT INTO tenant_limits
                    (tenant_id, max_users, max_companies, subscription_expires_at)
                 VALUES
                    (:tenant_id, NULL, NULL, NULL)
                 ON DUPLICATE KEY UPDATE tenant_id = VALUES(tenant_id)'
            );
            $insertLimits->execute(['tenant_id' => $tenantId]);
            $limitsDefaulted = $insertLimits->rowCount() === 1;

            $limitStatement->execute(['tenant_id' => $tenantId]);
            $limit = $limitStatement->fetch(PDO::FETCH_ASSOC);
            if (!is_array($limit)) {
                throw new RuntimeException('Não foi possível materializar os limites do tenant.');
            }
        }

        $maxUsers = $limit['max_users'];

        if ($canBypass || $maxUsers === null) {
            return $limitsDefaulted;
        }

        $countStatement = $this->pdo->prepare(
            'SELECT COUNT(*)
             FROM users
             WHERE tenant_id = :tenant_id
               AND status = 1
               AND role <> :super_admin'
        );
        $countStatement->execute([
            'tenant_id' => $tenantId,
            'super_admin' => Roles::SUPER_ADMIN,
        ]);

        if ((int) $countStatement->fetchColumn() >= (int) $maxUsers) {
            throw new UserCreationException(
                'Limite de usuários atingido para o plano.',
                403,
                'license_limit_reached'
            );
        }

        return $limitsDefaulted;
    }

    private function consumeRateLimit(int $actorId, int $tenantId): void
    {
        $this->consumeBucket(
            hash('sha256', "tenant_user_create:actor:{$actorId}:tenant:{$tenantId}"),
            'tenant_user_create_actor',
            $actorId,
            $tenantId,
            self::ACTOR_LIMIT
        );
        $this->consumeBucket(
            hash('sha256', "tenant_user_create:tenant:{$tenantId}"),
            'tenant_user_create_tenant',
            null,
            $tenantId,
            self::TENANT_LIMIT
        );
    }

    private function consumeGlobalRateLimit(int $actorId): void
    {
        $this->consumeBucket(
            hash('sha256', "super_admin_create:actor:{$actorId}"),
            'super_admin_create_actor',
            $actorId,
            null,
            self::GLOBAL_ACTOR_LIMIT,
            self::GLOBAL_RATE_WINDOW_SECONDS
        );
        $this->consumeBucket(
            hash('sha256', 'super_admin_create:global'),
            'super_admin_create_global',
            null,
            null,
            self::GLOBAL_LIMIT,
            self::GLOBAL_RATE_WINDOW_SECONDS
        );
    }

    private function consumeBucket(
        string $bucketHash,
        string $action,
        ?int $actorId,
        ?int $tenantId,
        int $limit,
        int $windowSeconds = self::RATE_WINDOW_SECONDS
    ): void {
        $statement = $this->pdo->prepare(
            'INSERT INTO security_rate_limits
                (bucket_hash, action, actor_id, tenant_id, window_started_at, attempts)
             VALUES
                (:bucket_hash, :action, :actor_id, :tenant_id, NOW(), 1)
             ON DUPLICATE KEY UPDATE
                attempts = IF(
                    window_started_at <= DATE_SUB(NOW(), INTERVAL :window_seconds_attempts SECOND),
                    1,
                    attempts + 1
                ),
                window_started_at = IF(
                    window_started_at <= DATE_SUB(NOW(), INTERVAL :window_seconds_started SECOND),
                    NOW(),
                    window_started_at
                ),
                updated_at = NOW()'
        );
        $statement->bindValue(':bucket_hash', $bucketHash);
        $statement->bindValue(':action', $action);
        $statement->bindValue(':actor_id', $actorId, $actorId === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
        $statement->bindValue(':tenant_id', $tenantId, $tenantId === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
        $statement->bindValue(':window_seconds_attempts', $windowSeconds, PDO::PARAM_INT);
        $statement->bindValue(':window_seconds_started', $windowSeconds, PDO::PARAM_INT);
        $statement->execute();

        $read = $this->pdo->prepare(
            'SELECT attempts,
                    GREATEST(1, :window_seconds - TIMESTAMPDIFF(SECOND, window_started_at, NOW())) AS retry_after
             FROM security_rate_limits
             WHERE bucket_hash = :bucket_hash
             FOR UPDATE'
        );
        $read->bindValue(':window_seconds', $windowSeconds, PDO::PARAM_INT);
        $read->bindValue(':bucket_hash', $bucketHash);
        $read->execute();
        $bucket = $read->fetch(PDO::FETCH_ASSOC) ?: [];

        if ((int) ($bucket['attempts'] ?? 0) > $limit) {
            throw new UserCreationException(
                'Muitas tentativas de criação. Aguarde antes de tentar novamente.',
                429,
                'rate_limit_exceeded',
                (int) ($bucket['retry_after'] ?? $windowSeconds)
            );
        }
    }

    private function assertGlobalEmailAvailable(string $email): void
    {
        $statement = $this->pdo->prepare(
            'SELECT id
             FROM users
             WHERE email = :email
             LIMIT 1
             FOR UPDATE'
        );
        $statement->execute(['email' => $email]);

        if ($statement->fetchColumn() !== false) {
            throw new UserCreationException(
                'Não foi possível criar usuário com os dados informados.',
                422,
                'identity_conflict'
            );
        }
    }

    private function invitationLink(string $token): string
    {
        $baseUrl = rtrim((string) getenv('APP_BASE_URL'), '/');
        if ($baseUrl === '' || filter_var($baseUrl, FILTER_VALIDATE_URL) === false) {
            throw new RuntimeException('APP_BASE_URL inválida para envio do convite.');
        }

        $scheme = strtolower((string) parse_url($baseUrl, PHP_URL_SCHEME));
        if ($scheme !== 'https') {
            throw new RuntimeException('APP_BASE_URL deve usar HTTPS para envio do convite.');
        }

        return $baseUrl . '/senha/redefinir/?token=' . rawurlencode($token);
    }

    private function compensateFailedInvitation(
        int $userId,
        int $actorId,
        int $tenantId,
        string $email,
        bool $isImpersonating,
        string $correlationId
    ): void {
        try {
            $this->pdo->beginTransaction();
            $delete = $this->pdo->prepare('DELETE FROM users WHERE id = :id');
            $delete->execute(['id' => $userId]);
            $this->audit(
                'TENANT_USER_CREATE_FAILED',
                $actorId,
                $tenantId,
                $userId,
                [
                    'email' => $email,
                    'reason' => 'invitation_delivery_failed',
                    'compensated' => $delete->rowCount() === 1,
                    'correlation_id' => $correlationId,
                ],
                $isImpersonating
            );
            $this->pdo->commit();
        } catch (Throwable) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
        }
    }

    private function compensateFailedGlobalInvitation(
        int $userId,
        int $actorId,
        string $email,
        string $correlationId
    ): void {
        try {
            $this->pdo->beginTransaction();
            $delete = $this->pdo->prepare('DELETE FROM users WHERE id = :id');
            $delete->execute(['id' => $userId]);
            $this->audit(
                'SUPER_ADMIN_CREATE_FAILED',
                $actorId,
                null,
                $userId,
                [
                    'target_scope' => 'global',
                    'target_email' => $email,
                    'reason' => 'invitation_delivery_failed',
                    'compensated' => $delete->rowCount() === 1,
                    'correlation_id' => $correlationId,
                ],
                false
            );
            $this->pdo->commit();
        } catch (Throwable) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
        }
    }

    private function normalizeException(Throwable $exception): UserCreationException
    {
        if ($exception instanceof UserCreationException) {
            return $exception;
        }

        if ($exception instanceof PDOException && (string) $exception->getCode() === '23000') {
            return new UserCreationException(
                'Não foi possível criar usuário com os dados informados.',
                422,
                'identity_conflict'
            );
        }

        return new UserCreationException(
            'Não foi possível criar o usuário.',
            500,
            'unexpected_failure'
        );
    }

    private function auditDenied(
        int $actorId,
        int $tenantId,
        string $role,
        string $email,
        UserCreationException $exception,
        bool $isImpersonating,
        string $correlationId
    ): void {
        if ($actorId <= 0) {
            return;
        }

        try {
            $this->audit(
                'TENANT_USER_CREATE_DENIED',
                $actorId,
                $tenantId > 0 ? $tenantId : null,
                null,
                [
                    'role' => $role,
                    'email' => $email,
                    'reason' => $exception->reasonCode(),
                    'status' => $exception->statusCode(),
                    'correlation_id' => $correlationId,
                ],
                $isImpersonating
            );
        } catch (Throwable) {
            if ($tenantId <= 0) {
                return;
            }

            try {
                $this->audit(
                    'TENANT_USER_CREATE_DENIED',
                    $actorId,
                    null,
                    null,
                    [
                        'requested_tenant_id' => $tenantId,
                        'role' => $role,
                        'email' => $email,
                        'reason' => $exception->reasonCode(),
                        'status' => $exception->statusCode(),
                        'correlation_id' => $correlationId,
                    ],
                    $isImpersonating
                );
            } catch (Throwable) {
                // A recusa HTTP não deve ser convertida em sucesso por falha de telemetria.
            }
        }
    }

    private function auditGlobalDenied(
        int $actorId,
        string $email,
        UserCreationException $exception,
        string $correlationId,
        ?string $authenticationRecent
    ): void {
        if ($actorId <= 0) {
            return;
        }

        try {
            $this->audit(
                'SUPER_ADMIN_CREATE_DENIED',
                $actorId,
                null,
                null,
                [
                    'target_scope' => 'global',
                    'target_role' => Roles::SUPER_ADMIN,
                    'target_email' => $email,
                    'result' => 'denied',
                    'reason' => $exception->reasonCode(),
                    'status' => $exception->statusCode(),
                    'correlation_id' => $correlationId,
                    'step_up' => 'password_and_two_factor',
                    'authentication_recent' => $authenticationRecent,
                    'approver' => 'roadmap_pending',
                ],
                false
            );
        } catch (Throwable) {
            // A recusa HTTP não deve depender da disponibilidade da telemetria.
        }
    }

    /** @param array<string, mixed> $values */
    private function audit(
        string $action,
        int $actorId,
        ?int $tenantId,
        ?int $entityId,
        array $values,
        bool $isImpersonating
    ): void {
        $statement = $this->pdo->prepare(
            'INSERT INTO audit_logs
                (tenant_id, user_id, impersonated_by, action, entity_type, entity_id, old_values, new_values)
             VALUES
                (:tenant_id, :user_id, :impersonated_by, :action, :entity_type, :entity_id, NULL, :new_values)'
        );
        $statement->execute([
            'tenant_id' => $tenantId,
            'user_id' => $actorId,
            'impersonated_by' => $isImpersonating ? $actorId : null,
            'action' => $action,
            'entity_type' => 'users',
            'entity_id' => $entityId,
            'new_values' => json_encode(
                DataMasker::maskArray($values, true),
                JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
            ) ?: null,
        ]);
    }
}
