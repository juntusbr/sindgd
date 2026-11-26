<?php

declare(strict_types=1);

namespace App\Services;

use App\Banking\BankProviderRegistry;
use App\Core\Database;
use App\Core\Logger;
use App\Repositories\TenantSecuritySettingsRepository;
use App\Security\CredentialService;
use App\Security\DataMasker;
use App\Security\Permissions;
use App\Security\PasswordResetPurpose;
use App\Security\Roles;
use App\Support\Cnpj;
use PDO;
use PDOException;
use RuntimeException;
use Throwable;

final class TenantProvisioningService
{

    /** @var null|callable(string, int, ?int, string, ?int, array<string, mixed>): void */
    private $auditWriter;

    public function __construct(
        private ?PDO $pdo = null,
        private ?UserCreationService $userCreation = null,
        private ?CredentialService $credentialService = null,
        ?callable $auditWriter = null
    ) {
        $this->pdo ??= Database::getInstance()->getConnection();
        $this->userCreation ??= new UserCreationService($this->pdo);
        $this->credentialService ??= new CredentialService();
        $this->auditWriter = $auditWriter;
    }

    /**
     * @param array<string, mixed> $sessionActor
     * @param list<string> $features
     * @return array{tenant_id: int, admin_user_id: int, invitation_expires_at: string, invitation_queue_id: int}
     */
    public function provision(
        array $sessionActor,
        string $name,
        string $cnpj,
        string $subdomain,
        string $adminName,
        string $adminEmail,
        ?int $maxUsers,
        ?int $maxCompanies,
        array $features,
        bool $isImpersonating,
        array $recentAuthentication,
        bool $confirmed
    ): array {
        $actorId = (int) ($sessionActor['id'] ?? 0);
        $correlationId = bin2hex(random_bytes(16));
        $tenantId = null;
        $authenticationRecent = null;

        try {
            $this->pdo->beginTransaction();
            $actor = $this->lockedActor($actorId, $sessionActor);
            $permissions = $this->effectivePermissions($actorId, (string) $actor['role']);

            if ($isImpersonating) {
                throw new TenantProvisioningException(
                    'Encerre o modo suporte antes de criar um sindicato.',
                    403,
                    'provisioning_context_impersonated'
                );
            }
            if (!in_array(Permissions::SHZ_TENANTS_CREATE, $permissions, true)) {
                throw new TenantProvisioningException(
                    'Sem autorização atual para criar sindicato.',
                    403,
                    'provisioning_permission_missing'
                );
            }

            $authenticationRecent = isset($recentAuthentication['verified_at'])
                ? gmdate(DATE_ATOM, (int) $recentAuthentication['verified_at'])
                : null;

            if (!$confirmed) {
                throw new TenantProvisioningException(
                    'Confirme explicitamente o provisionamento do sindicato.',
                    422,
                    'provisioning_confirmation_required'
                );
            }

            if (!RecentAuthenticationService::isRecent($actor, $recentAuthentication)) {
                throw new TenantProvisioningException(
                    'Confirme sua senha e o segundo fator para criar um sindicato.',
                    428,
                    'recent_authentication_required'
                );
            }

            $name = $this->normalizeTenantName($name);
            $cnpj = Cnpj::normalize($cnpj);
            $subdomain = $this->normalizeSubdomain($subdomain);
            $adminName = $this->normalizeAdminName($adminName);
            $adminEmail = $this->normalizeAdminEmail($adminEmail);
            $this->assertLimits($maxUsers, $maxCompanies);

            if (!Cnpj::validate($cnpj)) {
                throw new TenantProvisioningException('CNPJ do sindicato inválido.', 422, 'invalid_cnpj');
            }

            $this->audit('TENANT_PROVISION_REQUESTED', $actorId, null, 'tenants', null, [
                'result' => 'requested',
                'correlation_id' => $correlationId,
                'tenant_name' => $name,
                'cnpj' => $cnpj,
                'subdomain' => $subdomain,
                'admin_email' => $adminEmail,
                'step_up' => 'password_and_two_factor',
                'authentication_recent' => $authenticationRecent,
                'ticket' => 'not_required_current_policy',
                'approver' => 'roadmap_pending',
                'contract_policy' => 'limits_null_unlimited_no_trial',
            ]);

            $this->assertIdentifiersAvailable($cnpj, $subdomain, $adminEmail);
            $tenantId = $this->insertTenant($name, $cnpj, $subdomain, $features);
            $admin = $this->insertPendingAdmin(
                $tenantId,
                $actorId,
                $adminName,
                $adminEmail,
                $correlationId
            );
            $this->insertTenantDefaults($tenantId, $maxUsers, $maxCompanies);

            $this->audit('TENANT_PROVISION_CREATED', $actorId, $tenantId, 'tenants', $tenantId, [
                'result' => 'created',
                'correlation_id' => $correlationId,
                'status' => 1,
                'features' => $features,
                'max_users' => $maxUsers,
                'max_companies' => $maxCompanies,
                'admin_user_id' => $admin['user_id'],
                'admin_status' => 0,
                'step_up' => 'password_and_two_factor',
                'authentication_recent' => $authenticationRecent,
                'ticket' => 'not_required_current_policy',
                'approver' => 'roadmap_pending',
                'contract_policy' => 'limits_null_unlimited_no_trial',
            ]);
            $this->audit('TENANT_ADMIN_INVITED', $actorId, $tenantId, 'users', $admin['user_id'], [
                'result' => 'invitation_queued',
                'correlation_id' => $correlationId,
                'admin_email' => $adminEmail,
                'role' => Roles::ADMIN_SINDICATO,
                'status' => 0,
                'invitation_expires_at' => gmdate(DATE_ATOM, $admin['expires_at']),
                'queue_id' => $admin['queue_id'],
            ]);

            $this->pdo->commit();

            return [
                'tenant_id' => $tenantId,
                'admin_user_id' => $admin['user_id'],
                'invitation_expires_at' => date(DATE_ATOM, $admin['expires_at']),
                'invitation_queue_id' => $admin['queue_id'],
            ];
        } catch (TenantProvisioningException $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            $this->tryAuditDenied(
                $actorId,
                $tenantId,
                $correlationId,
                $exception,
                $authenticationRecent
            );
            throw $exception;
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            $normalized = $exception instanceof PDOException && (string) $exception->getCode() === '23000'
                ? new TenantProvisioningException(
                    'Não foi possível criar o sindicato com os dados informados.',
                    422,
                    'provisioning_identity_conflict'
                )
                : new TenantProvisioningException(
                    'Não foi possível criar o sindicato.',
                    500,
                    'provisioning_failed'
                );
            Logger::write('Tenant provisioning failed', 'ERROR', [
                'actor_id' => $actorId,
                'correlation_id' => $correlationId,
                'reason' => $normalized->reasonCode(),
                'error_class' => $exception::class,
            ]);
            $this->tryAuditDenied(
                $actorId,
                $tenantId,
                $correlationId,
                $normalized,
                $authenticationRecent
            );
            throw $normalized;
        }
    }

    /** @param array<string, mixed> $sessionActor @return array<string, mixed> */
    private function lockedActor(int $actorId, array $sessionActor): array
    {
        if ($actorId <= 0) {
            throw new TenantProvisioningException('Sessão inválida.', 401, 'invalid_actor');
        }
        $statement = $this->pdo->prepare(
            'SELECT id, tenant_id, role, status, credential_version
             FROM users WHERE id = :id LIMIT 1 FOR UPDATE'
        );
        $statement->execute(['id' => $actorId]);
        $actor = $statement->fetch(PDO::FETCH_ASSOC);
        $sessionVersion = array_key_exists('credential_version', $sessionActor)
            ? (int) $sessionActor['credential_version']
            : 1;

        if (
            !$actor
            || (int) ($actor['status'] ?? 0) !== 1
            || (string) ($actor['role'] ?? '') !== Roles::SUPER_ADMIN
            || $actor['tenant_id'] !== null
            || (int) ($actor['credential_version'] ?? 0) !== $sessionVersion
        ) {
            throw new TenantProvisioningException(
                'Sessão sem autorização atual para criar sindicato.',
                403,
                'provisioning_actor_ineligible'
            );
        }
        return $actor;
    }

    /** @return list<string> */
    private function effectivePermissions(int $actorId, string $role): array
    {
        $statement = $this->pdo->prepare(
            'SELECT permissions.slug FROM role_permissions
             INNER JOIN permissions ON permissions.id = role_permissions.permission_id
             WHERE role_permissions.role = :role'
        );
        $statement->execute(['role' => $role]);
        $permissions = array_fill_keys(array_map('strval', $statement->fetchAll(PDO::FETCH_COLUMN) ?: []), true);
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
                $permissions[$slug] = true;
            } else {
                unset($permissions[$slug]);
            }
        }
        return array_values(array_keys($permissions));
    }

    private function normalizeTenantName(string $name): string
    {
        try {
            return $this->userCreation->normalizeName($name);
        } catch (UserCreationException) {
            throw new TenantProvisioningException(
                'Nome do sindicato deve ter até 150 caracteres e não pode conter controles ou marcação HTML.',
                422,
                'invalid_tenant_name'
            );
        }
    }

    private function normalizeSubdomain(string $subdomain): string
    {
        $subdomain = mb_strtolower(trim($subdomain));
        if (
            strlen($subdomain) < 3
            || strlen($subdomain) > 63
            || preg_match('/^[a-z0-9](?:[a-z0-9-]*[a-z0-9])?$/', $subdomain) !== 1
        ) {
            throw new TenantProvisioningException(
                'Subdomínio deve ter de 3 a 63 caracteres, usando apenas letras minúsculas, números e hífen interno.',
                422,
                'invalid_subdomain'
            );
        }
        return $subdomain;
    }

    private function normalizeAdminName(string $name): string
    {
        try {
            return $this->userCreation->normalizeName($name);
        } catch (UserCreationException $exception) {
            throw new TenantProvisioningException(
                $exception->getMessage(),
                $exception->statusCode(),
                'invalid_admin_name'
            );
        }
    }

    private function normalizeAdminEmail(string $email): string
    {
        try {
            return $this->userCreation->normalizeEmail($email);
        } catch (UserCreationException $exception) {
            throw new TenantProvisioningException(
                $exception->getMessage(),
                $exception->statusCode(),
                'invalid_admin_email'
            );
        }
    }

    private function assertLimits(?int $maxUsers, ?int $maxCompanies): void
    {
        if (($maxUsers !== null && $maxUsers < 1) || ($maxCompanies !== null && $maxCompanies < 1)) {
            throw new TenantProvisioningException('Limites devem ser positivos.', 422, 'invalid_limits');
        }
    }

    private function assertIdentifiersAvailable(string $cnpj, string $subdomain, string $email): void
    {
        $tenant = $this->pdo->prepare(
            'SELECT id FROM tenants WHERE cnpj = :cnpj OR subdominio = :subdomain LIMIT 1 FOR UPDATE'
        );
        $tenant->execute(['cnpj' => $cnpj, 'subdomain' => $subdomain]);
        $user = $this->pdo->prepare('SELECT id FROM users WHERE email = :email LIMIT 1 FOR UPDATE');
        $user->execute(['email' => $email]);
        if ($tenant->fetchColumn() !== false || $user->fetchColumn() !== false) {
            throw new TenantProvisioningException(
                'Não foi possível criar o sindicato com os dados informados.',
                422,
                'provisioning_identity_conflict'
            );
        }
    }

    /** @param list<string> $features */
    private function insertTenant(string $name, string $cnpj, string $subdomain, array $features): int
    {
        $statement = $this->pdo->prepare(
            'INSERT INTO tenants (uuid, name, cnpj, subdominio, status, features)
             VALUES (:uuid, :name, :cnpj, :subdomain, 1, :features)'
        );
        $statement->execute([
            'uuid' => $this->uuidV4(),
            'name' => $name,
            'cnpj' => $cnpj,
            'subdomain' => $subdomain,
            'features' => json_encode($features, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
        ]);
        return (int) $this->pdo->lastInsertId();
    }

    /** @return array{user_id: int, token_id: int, queue_id: int, expires_at: int} */
    private function insertPendingAdmin(
        int $tenantId,
        int $actorId,
        string $name,
        string $email,
        string $correlationId
    ): array {
        $unusablePassword = password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT);
        if (!is_string($unusablePassword) || $unusablePassword === '') {
            throw new RuntimeException('password_hash_failed');
        }
        $user = $this->pdo->prepare(
            'INSERT INTO users (tenant_id, name, email, password, role, status, credential_activated_at)
             VALUES (:tenant_id, :name, :email, :password, :role, 0, NULL)'
        );
        $user->execute([
            'tenant_id' => $tenantId,
            'name' => $name,
            'email' => $email,
            'password' => $unusablePassword,
            'role' => Roles::ADMIN_SINDICATO,
        ]);
        $userId = (int) $this->pdo->lastInsertId();
        $ttlMinutes = (new TenantSecuritySettingsRepository())->invitationTtlMinutes($tenantId);
        $token = bin2hex(random_bytes(32));
        $tokenHash = hash('sha256', $token);
        $tokenStatement = $this->pdo->prepare(
            "INSERT INTO user_password_reset_tokens
                (user_id, token_hash, purpose, issued_by, expires_at)
             VALUES
                (:user_id, :token_hash, :purpose, :issued_by, DATE_ADD(NOW(), INTERVAL :ttl_minutes MINUTE))"
        );
        $tokenStatement->execute([
            'user_id' => $userId,
            'token_hash' => $tokenHash,
            'purpose' => PasswordResetPurpose::TENANT_ADMIN_INVITATION,
            'issued_by' => $actorId,
            'ttl_minutes' => $ttlMinutes,
        ]);
        $tokenId = (int) $this->pdo->lastInsertId();
        $baseUrl = $this->trustedBaseUrl();
        $payload = json_encode([
            'email' => $email,
            'name' => $name,
            'token' => $token,
            'base_url' => $baseUrl,
            'ttl_minutes' => $ttlMinutes,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $queue = $this->pdo->prepare(
            "INSERT INTO auth_email_outbox
                (message_key, kind, user_id, reset_token_id, subject_hash,
                 correlation_id, payload_enc, status, available_at)
             VALUES
                (:message_key, 'tenant_admin_invitation', :user_id, :token_id, :subject_hash,
                 :correlation_id, :payload_enc, 'pending', NOW())"
        );
        $queue->execute([
            'message_key' => hash('sha256', "tenant-admin-invitation\0{$userId}\0{$tokenHash}"),
            'user_id' => $userId,
            'token_id' => $tokenId,
            'subject_hash' => $this->stableSubjectHash($email),
            'correlation_id' => $correlationId,
            'payload_enc' => $this->credentialService->encrypt($payload),
        ]);
        return [
            'user_id' => $userId,
            'token_id' => $tokenId,
            'queue_id' => (int) $this->pdo->lastInsertId(),
            'expires_at' => time() + ($ttlMinutes * 60),
        ];
    }

    private function insertTenantDefaults(int $tenantId, ?int $maxUsers, ?int $maxCompanies): void
    {
        $limits = $this->pdo->prepare(
            'INSERT INTO tenant_limits (tenant_id, max_users, max_companies, subscription_expires_at)
             VALUES (:tenant_id, :max_users, :max_companies, NULL)'
        );
        $limits->bindValue(':tenant_id', $tenantId, PDO::PARAM_INT);
        $limits->bindValue(':max_users', $maxUsers, $maxUsers === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
        $limits->bindValue(':max_companies', $maxCompanies, $maxCompanies === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
        $limits->execute();

        $regime = $this->pdo->prepare('INSERT INTO regimes (tenant_id, name) VALUES (:tenant_id, :name)');
        foreach (['Simples Nacional', 'Indefinido'] as $name) {
            $regime->execute(['tenant_id' => $tenantId, 'name' => $name]);
        }

        $size = $this->pdo->prepare(
            'INSERT INTO company_sizes (tenant_id, acronym, name, display_order)
             VALUES (:tenant_id, :acronym, :name, :display_order)'
        );
        foreach ([
            ['acronym' => 'MEI', 'name' => 'Microempreendedor Individual', 'display_order' => 10],
            ['acronym' => 'ME', 'name' => 'Microempresa', 'display_order' => 20],
            ['acronym' => 'EPP', 'name' => 'Empresa de Pequeno Porte', 'display_order' => 30],
            ['acronym' => 'DEMAIS', 'name' => 'Demais', 'display_order' => 40],
            ['acronym' => 'INDEF', 'name' => 'Indefinido', 'display_order' => 900],
        ] as $row) {
            $size->execute(['tenant_id' => $tenantId] + $row);
        }

        $bank = $this->pdo->prepare(
            'INSERT INTO banks (tenant_id, code_febraban, name, logo_path)
             VALUES (:tenant_id, :code_febraban, :name, :logo_path)'
        );
        foreach ([
            ['code_febraban' => BankProviderRegistry::FEBRABAN_BB, 'name' => 'Banco do Brasil S.A.'],
            ['code_febraban' => BankProviderRegistry::FEBRABAN_SICOOB, 'name' => 'Banco Cooperativo Sicoob S.A.'],
        ] as $row) {
            $logo = BankProviderRegistry::defaultLogoPath($row['code_febraban']);
            $bank->execute(['tenant_id' => $tenantId, 'logo_path' => $logo !== '' ? $logo : null] + $row);
        }
    }

    private function tryAuditDenied(
        int $actorId,
        ?int $tenantId,
        string $correlationId,
        TenantProvisioningException $exception,
        ?string $authenticationRecent
    ): void {
        if ($actorId <= 0 || !$this->actorExists($actorId)) {
            return;
        }
        try {
            $this->pdo->beginTransaction();
            $this->audit('TENANT_PROVISION_DENIED', $actorId, null, 'tenants', null, [
                'result' => 'denied',
                'reason' => $exception->reasonCode(),
                'status' => $exception->statusCode(),
                'requested_tenant_id' => $tenantId,
                'correlation_id' => $correlationId,
                'step_up' => 'password_and_two_factor',
                'authentication_recent' => $authenticationRecent,
                'ticket' => 'not_required_current_policy',
                'approver' => 'roadmap_pending',
                'contract_policy' => 'limits_null_unlimited_no_trial',
            ]);
            $this->pdo->commit();
        } catch (Throwable $auditFailure) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            Logger::write('Tenant provisioning denial audit failed', 'ERROR', [
                'actor_id' => $actorId,
                'correlation_id' => $correlationId,
                'reason' => $exception->reasonCode(),
                'error_class' => $auditFailure::class,
            ]);
        }
    }

    private function actorExists(int $actorId): bool
    {
        $statement = $this->pdo->prepare('SELECT 1 FROM users WHERE id = :id LIMIT 1');
        $statement->execute(['id' => $actorId]);
        return $statement->fetchColumn() !== false;
    }

    /** @param array<string, mixed> $values */
    private function audit(
        string $action,
        int $actorId,
        ?int $tenantId,
        string $entityType,
        ?int $entityId,
        array $values
    ): void {
        if (is_callable($this->auditWriter)) {
            ($this->auditWriter)($action, $actorId, $tenantId, $entityType, $entityId, $values);
            return;
        }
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
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'new_values' => json_encode(
                DataMasker::maskArray($values, true),
                JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
            ),
        ]);
    }

    private function trustedBaseUrl(): string
    {
        $baseUrl = rtrim((string) getenv('APP_BASE_URL'), '/');
        if (
            $baseUrl === ''
            || filter_var($baseUrl, FILTER_VALIDATE_URL) === false
            || strtolower((string) parse_url($baseUrl, PHP_URL_SCHEME)) !== 'https'
        ) {
            throw new RuntimeException('invalid_app_base_url');
        }
        return $baseUrl;
    }

    private function stableSubjectHash(string $email): string
    {
        $key = (string) getenv('APP_ENCRYPTION_KEY');
        if ($key === '') {
            throw new RuntimeException('missing_encryption_key');
        }
        return hash_hmac('sha256', "tenant-provision-subject\0" . mb_strtolower($email), $key);
    }

    private function uuidV4(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }
}
