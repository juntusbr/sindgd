<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Logger;
use App\Core\Session;
use App\Security\DataMasker;
use App\Security\Roles;
use Throwable;

final class AuditService
{
    private static ?self $instance = null;

    private const SENSITIVE_KEYS = [
        'password',
        'new_password',
        'admin_password',
        'senha',
        'token',
        'secret',
    ];

    private function __construct()
    {
    }

    public static function getInstance(): self
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }

        return self::$instance;
    }

    public function log(
        string $action,
        string $entity,
        ?int $id = null,
        array $old = [],
        array $new = [],
        ?int $tenantId = null
    ): void {
        Session::start();

        $sessionUser = $_SESSION['user'] ?? [];
        $userId = (int) ($sessionUser['id'] ?? 0);

        if ($userId <= 0) {
            return;
        }

        $isImpersonating = !empty($_SESSION['is_impersonating'])
            && (string) ($sessionUser['role'] ?? '') === Roles::SUPER_ADMIN;

        $resolvedTenantId = $tenantId ?? ($_SESSION['tenant_id'] ?? ($sessionUser['tenant_id'] ?? null));
        $resolvedTenantId = $resolvedTenantId === null || (int) $resolvedTenantId <= 0
            ? null
            : (int) $resolvedTenantId;

        $action = strtoupper($action);
        $entityId = $id !== null && $id > 0 ? $id : null;

        try {
            $statement = Database::getInstance()->getConnection()->prepare(
                'INSERT INTO audit_logs (tenant_id, user_id, impersonated_by, action, entity_type, entity_id, old_values, new_values)
                 VALUES (:tenant_id, :user_id, :impersonated_by, :action, :entity_type, :entity_id, :old_values, :new_values)'
            );
            $statement->execute([
                'tenant_id' => $resolvedTenantId,
                'user_id' => $userId,
                'impersonated_by' => $isImpersonating ? $userId : null,
                'action' => $action,
                'entity_type' => $entity,
                'entity_id' => $entityId,
                'old_values' => $this->jsonOrNull($this->sanitize($old)),
                'new_values' => $this->jsonOrNull($this->sanitize($new)),
            ]);
        } catch (Throwable $exception) {
            Logger::write('Audit database write failed', 'ERROR', [
                'action' => $action,
                'entity' => $entity,
                'entity_id' => $entityId,
                'tenant_id' => $resolvedTenantId,
                'error' => $exception->getMessage(),
            ]);
            return;
        }

        Logger::write('Audit event', 'INFO', [
            'action' => $action,
            'entity' => $entity,
            'entity_id' => $entityId,
            'tenant_id' => $resolvedTenantId,
            'impersonated_by' => $isImpersonating ? $userId : null,
        ]);
    }

    private function jsonOrNull(array $values): ?string
    {
        if ($values === []) {
            return null;
        }

        return json_encode($values, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: null;
    }

    private function sanitize(array $values): array
    {
        return DataMasker::maskArray($values, true);
    }

    private function __clone()
    {
    }
}
