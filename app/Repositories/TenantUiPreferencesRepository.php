<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use PDO;

final class TenantUiPreferencesRepository
{
    /** @return array<string, int> */
    public function settings(int $tenantId): array
    {
        $stmt = Database::getInstance()->getConnection()->prepare(
            'SELECT reports_show_indicators, regime_normal_auto_select
             FROM tenant_ui_preferences
             WHERE tenant_id = :tenant_id
             LIMIT 1'
        );
        $stmt->execute(['tenant_id' => $tenantId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

        return [
            'reports_show_indicators'   => (int) ($row['reports_show_indicators']   ?? 1),
            'regime_normal_auto_select' => (int) ($row['regime_normal_auto_select'] ?? 0),
        ];
    }

    public function save(int $tenantId, bool $reportsShowIndicators, bool $regimeNormalAutoSelect): void
    {
        Database::getInstance()->getConnection()->prepare(
            'INSERT INTO tenant_ui_preferences (tenant_id, reports_show_indicators, regime_normal_auto_select)
             VALUES (:tenant_id, :reports_show_indicators, :regime_normal_auto_select)
             ON DUPLICATE KEY UPDATE
                reports_show_indicators   = VALUES(reports_show_indicators),
                regime_normal_auto_select = VALUES(regime_normal_auto_select),
                updated_at = CURRENT_TIMESTAMP'
        )->execute([
            'tenant_id'                 => $tenantId,
            'reports_show_indicators'   => $reportsShowIndicators ? 1 : 0,
            'regime_normal_auto_select' => $regimeNormalAutoSelect ? 1 : 0,
        ]);
    }
}
