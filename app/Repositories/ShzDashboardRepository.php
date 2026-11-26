<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use PDO;

final class ShzDashboardRepository
{
    /**
     * @return array<string, int>
     */
    public function cards(): array
    {
        return [
            'sindicatos_ativos' => $this->count('tenants', 'status = 1'),
            'usuarios_ativos' => $this->count('users', 'status = 1'),
            'modulos_ativos' => $this->countActiveFeatures(),
            'sindicatos_suspensos' => $this->count('tenants', 'status = 0'),
        ];
    }

    /**
     * @return array<int, int>
     */
    public function growthSeriesValues(): array
    {
        $values = [];
        $connection = Database::getInstance()->getConnection();

        for ($i = 5; $i >= 0; $i--) {
            $month = date('Y-m', strtotime("-{$i} months"));
            $statement = $connection->prepare(
                'SELECT COUNT(*)
                 FROM tenants
                 WHERE DATE_FORMAT(created_at, "%Y-%m") = :month'
            );
            $statement->execute(['month' => $month]);
            $values[] = (int) $statement->fetchColumn();
        }

        return $values;
    }

    private function count(string $table, ?string $where = null): int
    {
        $allowedTables = [
            'tenants' => true,
            'users' => true,
        ];

        if (!isset($allowedTables[$table])) {
            return 0;
        }

        $sql = "SELECT COUNT(*) FROM {$table}";

        if ($where !== null) {
            $sql .= " WHERE {$where}";
        }

        $statement = Database::getInstance()->getConnection()->prepare($sql);
        $statement->execute();

        return (int) $statement->fetchColumn();
    }

    private function countActiveFeatures(): int
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT features FROM tenants WHERE status = 1'
        );
        $statement->execute();
        $featuresRows = $statement->fetchAll(PDO::FETCH_COLUMN);
        $total = 0;

        foreach ($featuresRows as $features) {
            $decoded = json_decode((string) $features, true);
            $total += is_array($decoded) ? count($decoded) : 0;
        }

        return $total;
    }
}
