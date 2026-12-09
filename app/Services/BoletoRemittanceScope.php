<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;

/**
 * Escopo operacional de remessa CNAB/SITCS: ignora guias legadas (exercício defasado ou import antigo).
 */
final class BoletoRemittanceScope
{
    private const RECENT_CREATION_WINDOW_YEARS = 3;

    /** @var array<int, int> */
    private static array $minYearCache = [];

    public function minExerciseYear(int $tenantId): int
    {
        if (isset(self::$minYearCache[$tenantId])) {
            return self::$minYearCache[$tenantId];
        }

        $pdo = Database::getInstance()->getConnection();

        $latestStmt = $pdo->prepare(
            'SELECT MAX(YEAR(created_at)) FROM boletos
             WHERE tenant_id = :tenant_id AND deleted_at IS NULL'
        );
        $latestStmt->execute(['tenant_id' => $tenantId]);
        $latestCreationYear = (int) $latestStmt->fetchColumn();
        if ($latestCreationYear < 1900 || $latestCreationYear > 9999) {
            self::$minYearCache[$tenantId] = (int) date('Y');

            return self::$minYearCache[$tenantId];
        }

        $recentCreationFloor = max(1900, $latestCreationYear - self::RECENT_CREATION_WINDOW_YEARS);

        $statement = $pdo->prepare(
            'SELECT MIN(b.exercise_year)
             FROM boletos b
             WHERE b.tenant_id = :tenant_id
               AND b.deleted_at IS NULL
               AND b.exercise_year >= YEAR(b.created_at) - 1
               AND YEAR(b.created_at) >= :recent_creation_floor'
        );
        $statement->execute([
            'tenant_id' => $tenantId,
            'recent_creation_floor' => $recentCreationFloor,
        ]);
        $year = (int) $statement->fetchColumn();

        if ($year >= 1900 && $year <= 9999) {
            self::$minYearCache[$tenantId] = $year;

            return $year;
        }

        self::$minYearCache[$tenantId] = $latestCreationYear;

        return $latestCreationYear;
    }
}