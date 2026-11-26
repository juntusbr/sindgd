<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use PDO;

final class CsvExportPresetRepository
{
    /** @return list<array{id:int,name:string,type:string,columns:list<string>,sort_order:int}> */
    public function list(int $tenantId, string $type = ''): array
    {
        $where = 'WHERE tenant_id = :tenant_id AND status = 1';
        $params = ['tenant_id' => $tenantId];

        if ($type !== '') {
            $where .= ' AND export_type = :type';
            $params['type'] = $type;
        }

        $statement = Database::getInstance()->getConnection()->prepare(
            "SELECT id, name, export_type, columns_json, sort_order
               FROM csv_export_presets {$where}
              ORDER BY sort_order ASC, name ASC"
        );
        $statement->execute($params);

        return array_map(
            fn (array $row): array => $this->normalizeRow($row),
            $statement->fetchAll(PDO::FETCH_ASSOC)
        );
    }

    /** @return list<string> */
    public function columnsForPreset(int $tenantId, int $id, string $type): array
    {
        if ($id <= 0 || $type === '') {
            return [];
        }

        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT columns_json
               FROM csv_export_presets
              WHERE id = :id
                AND tenant_id = :tenant_id
                AND export_type = :type
                AND status = 1
              LIMIT 1'
        );
        $statement->execute([
            'id' => $id,
            'tenant_id' => $tenantId,
            'type' => $type,
        ]);

        $json = $statement->fetchColumn();
        $columns = is_string($json) ? json_decode($json, true) : [];

        return is_array($columns) ? $this->normalizeColumns($columns) : [];
    }

    public function save(int $tenantId, int $userId, ?int $id, string $name, string $type, array $columns, int $sortOrder): int
    {
        $columns = $this->normalizeColumns($columns);
        $json = json_encode($columns, JSON_UNESCAPED_UNICODE);
        if (!is_string($json)) {
            $json = '[]';
        }

        $pdo = Database::getInstance()->getConnection();

        if ($id === null || $id <= 0) {
            $statement = $pdo->prepare(
                'INSERT INTO csv_export_presets
                    (tenant_id, name, export_type, columns_json, sort_order, created_by, updated_by)
                 VALUES
                    (:tenant_id, :name, :type, :columns, :sort_order, :created_by, :updated_by)
                 ON DUPLICATE KEY UPDATE
                    columns_json = VALUES(columns_json),
                    sort_order = VALUES(sort_order),
                    status = 1,
                    updated_by = VALUES(updated_by)'
            );
            $statement->execute([
                'tenant_id' => $tenantId,
                'name' => $name,
                'type' => $type,
                'columns' => $json,
                'sort_order' => $sortOrder,
                'created_by' => $userId,
                'updated_by' => $userId,
            ]);

            return (int) $pdo->lastInsertId();
        }

        $pdo->prepare(
            'UPDATE csv_export_presets
                SET name = :name,
                    export_type = :type,
                    columns_json = :columns,
                    sort_order = :sort_order,
                    status = 1,
                    updated_by = :user_id
              WHERE id = :id
                AND tenant_id = :tenant_id'
        )->execute([
            'name' => $name,
            'type' => $type,
            'columns' => $json,
            'sort_order' => $sortOrder,
            'user_id' => $userId,
            'id' => $id,
            'tenant_id' => $tenantId,
        ]);

        return $id;
    }

    public function delete(int $tenantId, int $userId, int $id): void
    {
        if ($id <= 0) {
            return;
        }

        Database::getInstance()->getConnection()->prepare(
            'UPDATE csv_export_presets
                SET status = 0,
                    updated_by = :user_id
              WHERE id = :id
                AND tenant_id = :tenant_id'
        )->execute([
            'user_id' => $userId,
            'id' => $id,
            'tenant_id' => $tenantId,
        ]);
    }

    /** @param array<string, mixed> $row */
    private function normalizeRow(array $row): array
    {
        $columns = json_decode((string) ($row['columns_json'] ?? '[]'), true);

        return [
            'id' => (int) $row['id'],
            'name' => (string) $row['name'],
            'type' => (string) $row['export_type'],
            'columns' => is_array($columns) ? $this->normalizeColumns($columns) : [],
            'sort_order' => (int) $row['sort_order'],
        ];
    }

    /** @return list<string> */
    private function normalizeColumns(array $columns): array
    {
        return array_values(array_filter(array_map(
            static fn (mixed $value): string => trim((string) $value),
            $columns
        )));
    }
}
