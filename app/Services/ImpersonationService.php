<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Logger;
use App\Security\DataMasker;
use App\Security\Permissions;
use App\Security\Roles;
use PDO;
use Throwable;

final class ImpersonationService
{
    public const TTL_SECONDS = 3600;

    /** @var null|callable(string, int, ?int, ?int, array<string, mixed>): void */
    private $auditWriter;

    /** @var null|callable(array<string, mixed>): void */
    private $emergencyAuditWriter;

    /**
     * @param null|callable(string, int, ?int, ?int, array<string, mixed>): void $auditWriter
     * @param null|callable(array<string, mixed>): void $emergencyAuditWriter
     */
    public function __construct(
        private ?PDO $pdo = null,
        ?callable $auditWriter = null,
        ?callable $emergencyAuditWriter = null
    ) {
        $this->pdo ??= Database::getInstance()->getConnection();
        $this->auditWriter = $auditWriter;
        $this->emergencyAuditWriter = $emergencyAuditWriter;
    }

    /**
     * @param array<string, mixed> $sessionActor
     * @return array{
     *   actor: array<string, mixed>, tenant: array<string, mixed>, permissions: list<string>,
     *   correlation_id: string, transition_nonce: string, started_at: int, expires_at: int,
     *   purpose: string, ticket: string
     * }
     */
    public function begin(
        array $sessionActor,
        int $tenantId,
        bool $alreadyImpersonating,
        array $recentAuthentication,
        string $purpose,
        string $ticket
    ): array {
        $actorId = (int) ($sessionActor['id'] ?? 0);
        $correlationId = bin2hex(random_bytes(16));
        $transitionNonce = bin2hex(random_bytes(16));
        $startedAt = time();
        $expiresAt = $startedAt + self::TTL_SECONDS;
        $actor = null;

        try {
            $this->pdo->beginTransaction();
            $actor = $this->lockedActor($actorId);
            $permissions = $this->effectivePermissions($actorId, (string) $actor['role']);

            if (!in_array(Permissions::SHZ_TENANTS_IMPERSONATE, $permissions, true)) {
                throw new ImpersonationException(
                    'Sem autorização atual para iniciar modo suporte.',
                    403,
                    'impersonation_permission_missing'
                );
            }

            [$purpose, $ticket] = $this->validatedSupportReason($purpose, $ticket);

            if (!RecentAuthenticationService::isRecent($actor, $recentAuthentication, $startedAt)) {
                throw new ImpersonationException(
                    'Confirme sua senha e o segundo fator para iniciar este acesso de suporte.',
                    428,
                    'recent_authentication_required'
                );
            }

            if ($alreadyImpersonating) {
                throw new ImpersonationException(
                    'Encerre o modo suporte atual antes de iniciar outro.',
                    409,
                    'impersonation_already_active'
                );
            }

            if ($tenantId <= 0) {
                throw new ImpersonationException('Tenant inválido para suporte.', 422, 'invalid_tenant_id');
            }

            $tenant = $this->lockedActiveTenant($tenantId);
            $this->audit(
                'IMPERSONATE_START',
                $actorId,
                $tenantId,
                $tenantId,
                [
                    'result' => 'started',
                    'reason' => 'support_context_authorized',
                    'correlation_id' => $correlationId,
                    'transition_reference' => $this->transitionReference($transitionNonce),
                    'actor_role' => (string) $actor['role'],
                    'actor_credential_version' => (int) $actor['credential_version'],
                    'real_actor_id' => $actorId,
                    'effective_tenant_id' => $tenantId,
                    'target_scope' => 'tenant',
                    'started_at' => gmdate(DATE_ATOM, $startedAt),
                    'expires_at' => gmdate(DATE_ATOM, $expiresAt),
                    'support_permissions' => 'full_tenant_support_product_pending',
                    'purpose' => $purpose,
                    'ticket' => $ticket,
                    'authentication_recent' => gmdate(
                        DATE_ATOM,
                        (int) ($recentAuthentication['verified_at'] ?? $startedAt)
                    ),
                    'approver' => 'product_pending',
                ]
            );
            $this->pdo->commit();

            return [
                'actor' => $actor,
                'tenant' => $tenant,
                'permissions' => $permissions,
                'correlation_id' => $correlationId,
                'transition_nonce' => $transitionNonce,
                'started_at' => $startedAt,
                'expires_at' => $expiresAt,
                'purpose' => $purpose,
                'ticket' => $ticket,
            ];
        } catch (ImpersonationException $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            $this->tryAuditDenied(
                $actorId,
                $tenantId,
                $correlationId,
                $exception,
                is_array($actor) ? (string) ($actor['role'] ?? '') : '',
                $purpose,
                $ticket,
                $recentAuthentication
            );
            throw $exception;
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            Logger::write('Impersonation authorization failed', 'ERROR', [
                'actor_id' => $actorId,
                'requested_tenant_id' => $tenantId,
                'correlation_id' => $correlationId,
                'error_class' => $exception::class,
            ]);
            $normalized = new ImpersonationException(
                'Não foi possível iniciar modo suporte.',
                500,
                'impersonation_start_failed'
            );
            $this->tryAuditDenied(
                $actorId,
                $tenantId,
                $correlationId,
                $normalized,
                '',
                $purpose,
                $ticket,
                $recentAuthentication
            );
            throw $normalized;
        }
    }

    /**
     * @param array<string, mixed> $sessionUser
     * @param array<string, mixed> $context
     * @return array{valid: bool, invalidate_session: bool, reason: string, actor?: array<string, mixed>, permissions?: list<string>}
     */
    public function validateCurrent(array $sessionUser, array $context): array
    {
        $actorId = (int) ($sessionUser['id'] ?? 0);
        $tenantId = (int) ($context['tenant_id'] ?? 0);
        $nonce = (string) ($context['transition_nonce'] ?? '');
        $startedAt = (int) ($context['started_at'] ?? 0);
        $expiresAt = (int) ($context['expires_at'] ?? 0);

        if (
            $actorId <= 0
            || (int) ($context['real_actor_id'] ?? 0) !== $actorId
            || $tenantId <= 0
            || (int) ($sessionUser['tenant_id'] ?? 0) !== $tenantId
            || preg_match('/^[a-f0-9]{32}$/', $nonce) !== 1
            || $startedAt <= 0
            || $expiresAt !== $startedAt + self::TTL_SECONDS
        ) {
            return ['valid' => false, 'invalidate_session' => false, 'reason' => 'impersonation_context_invalid'];
        }

        $actor = $this->readActor($actorId);
        if (
            $actor === null
            || (int) ($actor['status'] ?? 0) !== 1
            || (string) ($actor['role'] ?? '') !== Roles::SUPER_ADMIN
            || $actor['tenant_id'] !== null
            || (int) ($actor['credential_version'] ?? 0) !== (int) ($context['actor_credential_version'] ?? 0)
        ) {
            return ['valid' => false, 'invalidate_session' => true, 'reason' => 'impersonation_actor_ineligible'];
        }

        $permissions = $this->effectivePermissions($actorId, Roles::SUPER_ADMIN);
        if (!in_array(Permissions::SHZ_TENANTS_IMPERSONATE, $permissions, true)) {
            return [
                'valid' => false,
                'invalidate_session' => false,
                'reason' => 'impersonation_permission_revoked',
                'actor' => $actor,
                'permissions' => $permissions,
            ];
        }

        $tenant = $this->pdo->prepare('SELECT status FROM tenants WHERE id = :id LIMIT 1');
        $tenant->execute(['id' => $tenantId]);
        if ((int) $tenant->fetchColumn() !== 1) {
            return [
                'valid' => false,
                'invalidate_session' => false,
                'reason' => 'impersonation_tenant_inactive',
                'actor' => $actor,
                'permissions' => $permissions,
            ];
        }

        if (time() >= $expiresAt) {
            return [
                'valid' => false,
                'invalidate_session' => false,
                'reason' => 'impersonation_ttl_expired',
                'actor' => $actor,
                'permissions' => $permissions,
            ];
        }

        return [
            'valid' => true,
            'invalidate_session' => false,
            'reason' => 'current',
            'actor' => $actor,
            'permissions' => $permissions,
        ];
    }

    /**
     * Valida e registra a transição active -> stopped. O snapshot de sessão não
     * participa da restauração: a identidade global retornada é sempre canônica.
     *
     * @param array<string, mixed> $sessionUser
     * @param array<string, mixed> $context
     * @return array{
     *   transitioned: bool, invalidate_session: bool, reason: string,
     *   actor?: array<string, mixed>, permissions?: list<string>
     * }
     */
    public function stop(array $sessionUser, array $context, bool $isImpersonating): array
    {
        if (!$isImpersonating) {
            return [
                'transitioned' => false,
                'invalidate_session' => false,
                'reason' => 'already_stopped',
            ];
        }

        $actorId = (int) ($sessionUser['id'] ?? 0);
        $tenantId = (int) ($context['tenant_id'] ?? 0);
        $correlationId = (string) ($context['correlation_id'] ?? '');
        $nonce = (string) ($context['transition_nonce'] ?? '');
        $startedAt = (int) ($context['started_at'] ?? 0);
        $expiresAt = (int) ($context['expires_at'] ?? 0);
        $stoppedAt = time();

        if (!$this->validStopContext($sessionUser, $context)) {
            return [
                'transitioned' => false,
                'invalidate_session' => true,
                'reason' => 'impersonation_context_invalid',
            ];
        }

        $auditValues = [
            'result' => 'stopped',
            'reason' => 'manual_stop',
            'correlation_id' => $correlationId,
            'transition_reference' => $this->transitionReference($nonce),
            'real_actor_id' => $actorId,
            'effective_tenant_id' => $tenantId,
            'started_at' => gmdate(DATE_ATOM, $startedAt),
            'stopped_at' => gmdate(DATE_ATOM, $stoppedAt),
            'duration_seconds' => max(0, $stoppedAt - $startedAt),
            'expires_at' => $context['expires_at'] ?? null,
            'purpose' => $context['purpose'] ?? 'product_pending',
            'ticket' => $context['ticket'] ?? 'product_pending',
        ];
        $transitionVerified = false;

        try {
            $this->pdo->beginTransaction();
            $actor = $this->lockedActorRecord($actorId);

            if (!$this->matchingStartExists($actorId, $tenantId, $correlationId, $nonce)) {
                $this->pdo->rollBack();
                return [
                    'transitioned' => false,
                    'invalidate_session' => true,
                    'reason' => 'impersonation_transition_unverified',
                ];
            }
            $transitionVerified = true;

            $actorEligible = $actor !== null
                && (int) ($actor['status'] ?? 0) === 1
                && (string) ($actor['role'] ?? '') === Roles::SUPER_ADMIN
                && $actor['tenant_id'] === null
                && (int) ($actor['credential_version'] ?? 0) === (int) ($context['actor_credential_version'] ?? -1);

            if ($this->matchingStopExists($actorId, $tenantId, $correlationId)) {
                $permissions = $actorEligible
                    ? $this->effectivePermissions($actorId, Roles::SUPER_ADMIN)
                    : null;
                $this->pdo->commit();
                return [
                    'transitioned' => false,
                    'invalidate_session' => !$actorEligible,
                    'reason' => 'already_stopped',
                    'actor' => $actorEligible ? $actor : null,
                    'permissions' => $permissions,
                ];
            }

            if (!$actorEligible) {
                $auditValues['reason'] = 'actor_no_longer_eligible';
                $auditValues['session_outcome'] = 'forced_logout';
                $this->audit('IMPERSONATE_STOP', $actorId, $tenantId, $tenantId, $auditValues);
                $this->pdo->commit();
                return [
                    'transitioned' => true,
                    'invalidate_session' => true,
                    'reason' => 'impersonation_actor_ineligible',
                ];
            }

            $permissions = $this->effectivePermissions($actorId, Roles::SUPER_ADMIN);
            $auditValues['session_outcome'] = 'global_restore_authorized';
            $auditValues['actor_credential_version'] = (int) $actor['credential_version'];
            $this->audit('IMPERSONATE_STOP', $actorId, $tenantId, $tenantId, $auditValues);
            $this->pdo->commit();

            return [
                'transitioned' => true,
                'invalidate_session' => false,
                'reason' => 'stopped',
                'actor' => $actor,
                'permissions' => $permissions,
            ];
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }

            $auditValues['result'] = 'stopped_with_forced_logout';
            $auditValues['reason'] = $transitionVerified
                ? 'audit_persistence_failure'
                : 'database_validation_failure';
            $auditValues['session_outcome'] = 'forced_logout';
            $this->writeEmergencyStopAudit($actorId, $tenantId, $auditValues);
            Logger::write('Impersonation stop forced logout', 'ERROR', [
                'actor_id' => $actorId,
                'tenant_id' => $tenantId,
                'correlation_id' => $correlationId,
                'transition_verified' => $transitionVerified,
                'error_class' => $exception::class,
            ]);

            return [
                'transitioned' => $transitionVerified,
                'invalidate_session' => true,
                'reason' => 'impersonation_stop_forced_logout',
            ];
        }
    }

    public function auditAutomaticStop(
        int $actorId,
        int $tenantId,
        string $reason,
        ?string $correlationId
    ): void {
        if ($actorId <= 0) {
            return;
        }

        try {
            $this->audit(
                'IMPERSONATE_AUTO_STOP',
                $actorId,
                $tenantId > 0 ? $tenantId : null,
                $tenantId > 0 ? $tenantId : null,
                [
                    'result' => 'stopped',
                    'reason' => $reason,
                    'correlation_id' => $correlationId,
                    'effective_tenant_id' => $tenantId > 0 ? $tenantId : null,
                ]
            );
        } catch (Throwable $exception) {
            Logger::write('Impersonation automatic stop audit failed', 'ERROR', [
                'actor_id' => $actorId,
                'tenant_id' => $tenantId,
                'reason' => $reason,
                'error_class' => $exception::class,
            ]);
        }
    }

    /** @return array<string, mixed> */
    private function lockedActor(int $actorId): array
    {
        $statement = $this->pdo->prepare(
            'SELECT id, tenant_id, name, email, role, status, credential_version
             FROM users WHERE id = :id LIMIT 1 FOR UPDATE'
        );
        $statement->execute(['id' => $actorId]);
        $actor = $statement->fetch(PDO::FETCH_ASSOC);

        if (
            !$actor
            || (int) ($actor['status'] ?? 0) !== 1
            || (string) ($actor['role'] ?? '') !== Roles::SUPER_ADMIN
            || $actor['tenant_id'] !== null
        ) {
            throw new ImpersonationException(
                'Sessão sem autorização atual para modo suporte.',
                403,
                'impersonation_actor_ineligible'
            );
        }

        return $actor;
    }

    /** @return array<string, mixed>|null */
    private function readActor(int $actorId): ?array
    {
        $statement = $this->pdo->prepare(
            'SELECT id, tenant_id, name, email, role, status, credential_version
             FROM users WHERE id = :id LIMIT 1'
        );
        $statement->execute(['id' => $actorId]);
        $actor = $statement->fetch(PDO::FETCH_ASSOC);
        return $actor === false ? null : $actor;
    }

    /** @return array<string, mixed>|null */
    private function lockedActorRecord(int $actorId): ?array
    {
        $statement = $this->pdo->prepare(
            'SELECT id, tenant_id, name, email, role, status, credential_version
             FROM users WHERE id = :id LIMIT 1 FOR UPDATE'
        );
        $statement->execute(['id' => $actorId]);
        $actor = $statement->fetch(PDO::FETCH_ASSOC);
        return $actor === false ? null : $actor;
    }

    /** @param array<string, mixed> $sessionUser @param array<string, mixed> $context */
    private function validStopContext(array $sessionUser, array $context): bool
    {
        $actorId = (int) ($sessionUser['id'] ?? 0);
        $tenantId = (int) ($context['tenant_id'] ?? 0);
        $startedAt = (int) ($context['started_at'] ?? 0);
        $expiresAt = (int) ($context['expires_at'] ?? 0);

        return $actorId > 0
            && (int) ($context['real_actor_id'] ?? 0) === $actorId
            && $tenantId > 0
            && (int) ($sessionUser['tenant_id'] ?? 0) === $tenantId
            && (string) ($sessionUser['role'] ?? '') === Roles::SUPER_ADMIN
            && preg_match('/^[a-f0-9]{32}$/', (string) ($context['correlation_id'] ?? '')) === 1
            && preg_match('/^[a-f0-9]{32}$/', (string) ($context['transition_nonce'] ?? '')) === 1
            && $startedAt > 0
            && $startedAt <= time()
            && $expiresAt === $startedAt + self::TTL_SECONDS;
    }

    private function matchingStartExists(
        int $actorId,
        int $tenantId,
        string $correlationId,
        string $nonce
    ): bool {
        $statement = $this->pdo->prepare(
            "SELECT new_values FROM audit_logs
             WHERE user_id = :actor_id
               AND impersonated_by = :impersonated_by
               AND tenant_id = :tenant_id
               AND entity_id = :entity_id
               AND action = 'IMPERSONATE_START'
             ORDER BY id DESC LIMIT 20"
        );
        $statement->execute([
            'actor_id' => $actorId,
            'impersonated_by' => $actorId,
            'tenant_id' => $tenantId,
            'entity_id' => $tenantId,
        ]);
        $expectedReference = $this->transitionReference($nonce);

        foreach ($statement->fetchAll(PDO::FETCH_COLUMN) ?: [] as $encoded) {
            $values = json_decode((string) $encoded, true);
            if (
                is_array($values)
                && hash_equals($correlationId, (string) ($values['correlation_id'] ?? ''))
                && hash_equals($expectedReference, (string) ($values['transition_reference'] ?? ''))
            ) {
                return true;
            }
        }

        return false;
    }

    private function matchingStopExists(int $actorId, int $tenantId, string $correlationId): bool
    {
        $statement = $this->pdo->prepare(
            "SELECT new_values FROM audit_logs
             WHERE user_id = :actor_id
               AND impersonated_by = :impersonated_by
               AND tenant_id = :tenant_id
               AND entity_id = :entity_id
               AND action = 'IMPERSONATE_STOP'
             ORDER BY id DESC LIMIT 20"
        );
        $statement->execute([
            'actor_id' => $actorId,
            'impersonated_by' => $actorId,
            'tenant_id' => $tenantId,
            'entity_id' => $tenantId,
        ]);

        foreach ($statement->fetchAll(PDO::FETCH_COLUMN) ?: [] as $encoded) {
            $values = json_decode((string) $encoded, true);
            if (is_array($values) && hash_equals($correlationId, (string) ($values['correlation_id'] ?? ''))) {
                return true;
            }
        }

        return false;
    }

    /** @param array<string, mixed> $values */
    private function writeEmergencyStopAudit(int $actorId, int $tenantId, array $values): void
    {
        $event = [
            'recorded_at' => gmdate(DATE_ATOM),
            'action' => 'IMPERSONATE_STOP_EMERGENCY',
            'actor_id' => $actorId,
            'tenant_id' => $tenantId,
            'values' => DataMasker::maskArray($values, true),
        ];

        try {
            if (is_callable($this->emergencyAuditWriter)) {
                ($this->emergencyAuditWriter)($event);
                return;
            }

            $path = dirname(__DIR__, 2) . '/storage/logs/security_audit_emergency.jsonl';
            $encoded = json_encode($event, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
            if (file_put_contents($path, $encoded . PHP_EOL, FILE_APPEND | LOCK_EX) === false) {
                throw new \RuntimeException('emergency_audit_write_failed');
            }
            @chmod($path, 0600);
        } catch (Throwable $bufferFailure) {
            Logger::write('Impersonation emergency audit buffer failed', 'CRITICAL', [
                'actor_id' => $actorId,
                'tenant_id' => $tenantId,
                'correlation_id' => (string) ($values['correlation_id'] ?? ''),
                'error_class' => $bufferFailure::class,
            ]);
        }
    }

    /** @return array<string, mixed> */
    private function lockedActiveTenant(int $tenantId): array
    {
        $statement = $this->pdo->prepare(
            'SELECT id, name, status, features
             FROM tenants WHERE id = :id LIMIT 1 FOR UPDATE'
        );
        $statement->execute(['id' => $tenantId]);
        $tenant = $statement->fetch(PDO::FETCH_ASSOC);
        if (!$tenant || (int) ($tenant['status'] ?? 0) !== 1) {
            throw new ImpersonationException(
                'Tenant não encontrado ou inativo.',
                404,
                'impersonation_tenant_ineligible'
            );
        }
        return $tenant;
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

    private function tryAuditDenied(
        int $actorId,
        int $tenantId,
        string $correlationId,
        ImpersonationException $exception,
        string $actorRole,
        string $purpose,
        string $ticket,
        array $recentAuthentication
    ): void {
        if ($actorId <= 0 || $this->readActor($actorId) === null) {
            return;
        }

        try {
            $this->pdo->beginTransaction();
            $this->audit(
                'IMPERSONATE_DENIED',
                $actorId,
                null,
                $tenantId > 0 ? $tenantId : null,
                [
                    'result' => 'denied',
                    'reason' => $exception->reasonCode(),
                    'status' => $exception->statusCode(),
                    'correlation_id' => $correlationId,
                    'actor_role' => $actorRole,
                    'requested_tenant_id' => $tenantId > 0 ? $tenantId : null,
                    'purpose' => $purpose === '' ? null : $purpose,
                    'ticket' => $ticket === '' ? null : $ticket,
                    'authentication_recent' => isset($recentAuthentication['verified_at'])
                        ? gmdate(DATE_ATOM, (int) $recentAuthentication['verified_at'])
                        : null,
                    'approver' => 'product_pending',
                ]
            );
            $this->pdo->commit();
        } catch (Throwable $auditFailure) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            Logger::write('Impersonation denial audit failed', 'ERROR', [
                'actor_id' => $actorId,
                'requested_tenant_id' => $tenantId,
                'correlation_id' => $correlationId,
                'reason' => $exception->reasonCode(),
                'error_class' => $auditFailure::class,
            ]);
        }
    }

    /** @param array<string, mixed> $values */
    private function audit(
        string $action,
        int $actorId,
        ?int $tenantId,
        ?int $entityId,
        array $values
    ): void {
        if (is_callable($this->auditWriter)) {
            ($this->auditWriter)($action, $actorId, $tenantId, $entityId, $values);
            return;
        }

        $statement = $this->pdo->prepare(
            'INSERT INTO audit_logs
                (tenant_id, user_id, impersonated_by, action, entity_type, entity_id, old_values, new_values)
             VALUES
                (:tenant_id, :user_id, :impersonated_by, :action, :entity_type, :entity_id, NULL, :new_values)'
        );
        $statement->execute([
            'tenant_id' => $tenantId,
            'user_id' => $actorId,
            'impersonated_by' => $actorId,
            'action' => $action,
            'entity_type' => 'tenants',
            'entity_id' => $entityId,
            'new_values' => json_encode(
                DataMasker::maskArray($values, true),
                JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
            ) ?: null,
        ]);
    }

    private function transitionReference(string $nonce): string
    {
        return hash('sha256', "impersonation-transition\0" . $nonce);
    }

    /** @return array{0: string, 1: string} */
    private function validatedSupportReason(string $purpose, string $ticket): array
    {
        $purpose = trim($purpose);
        $ticket = trim($ticket);

        if (
            mb_strlen($purpose) < 10
            || mb_strlen($purpose) > 500
            || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', $purpose) === 1
        ) {
            throw new ImpersonationException(
                'Descreva a finalidade do suporte em pelo menos 10 caracteres.',
                422,
                'invalid_support_purpose'
            );
        }

        if (
            mb_strlen($ticket) < 3
            || mb_strlen($ticket) > 64
            || preg_match('/[\x00-\x1F\x7F]/u', $ticket) === 1
        ) {
            throw new ImpersonationException(
                'Informe um chamado válido, entre 3 e 64 caracteres.',
                422,
                'invalid_support_ticket'
            );
        }

        return [$purpose, $ticket];
    }
}
