<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use PDO;

final class TenantSecuritySettingsRepository
{
    private const MIN_TTL_MINUTES = 1440;
    private const MAX_TTL_MINUTES = 43200;

    public function invitationTtlMinutes(int $tenantId, int $defaultMinutes = 10080): int
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT invitation_ttl_minutes
             FROM tenant_security_settings
             WHERE tenant_id = :tenant_id
             LIMIT 1'
        );
        $statement->execute(['tenant_id' => $tenantId]);
        $minutes = (int) ($statement->fetchColumn() ?: $defaultMinutes);

        return max(self::MIN_TTL_MINUTES, min(self::MAX_TTL_MINUTES, $minutes));
    }

    public function save(int $tenantId, int $ttlMinutes, int $updatedBy): void
    {
        $ttlMinutes = max(self::MIN_TTL_MINUTES, min(self::MAX_TTL_MINUTES, $ttlMinutes));

        $statement = Database::getInstance()->getConnection()->prepare(
            'INSERT INTO tenant_security_settings (tenant_id, invitation_ttl_minutes, updated_by)
             VALUES (:tenant_id, :invitation_ttl_minutes, :updated_by)
             ON DUPLICATE KEY UPDATE
                invitation_ttl_minutes = VALUES(invitation_ttl_minutes),
                updated_by = VALUES(updated_by)'
        );
        $statement->execute([
            'tenant_id' => $tenantId,
            'invitation_ttl_minutes' => $ttlMinutes,
            'updated_by' => $updatedBy,
        ]);
    }
}
