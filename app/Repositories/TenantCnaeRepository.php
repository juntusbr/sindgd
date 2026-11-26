<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use PDO;

final class TenantCnaeRepository
{
    /**
     * @return array<int, array<string, mixed>>
     */
    public function list(int $tenantId): array
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT id, cnae_code AS codigo, description AS descricao, status
             FROM activities
             WHERE tenant_id = :tenant_id
             ORDER BY cnae_code ASC'
        );
        $statement->execute(['tenant_id' => $tenantId]);

        $items = $statement->fetchAll(PDO::FETCH_ASSOC);
        foreach ($items as &$row) {
            $row['status'] = (int) ($row['status'] ?? 0) === 1 ? 'Ativo' : 'Inativo';
        }
        unset($row);

        return $items;
    }

    public function codeExists(int $tenantId, string $code): bool
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT id
             FROM activities
             WHERE tenant_id = :tenant_id AND cnae_code = :code
             LIMIT 1'
        );
        $statement->execute([
            'tenant_id' => $tenantId,
            'code' => $code,
        ]);

        return $statement->fetchColumn() !== false;
    }

    public function create(int $tenantId, string $code, string $description, int $status): void
    {
        Database::getInstance()->getConnection()->prepare(
            'INSERT INTO activities (tenant_id, cnae_code, description, status)
             VALUES (:tenant_id, :code, :description, :status)'
        )->execute([
            'tenant_id' => $tenantId,
            'code' => $code,
            'description' => $description,
            'status' => $status,
        ]);
    }

    public function update(int $tenantId, int $id, string $description, int $status): bool
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            'UPDATE activities
             SET description = :description, status = :status
             WHERE id = :id AND tenant_id = :tenant_id'
        );
        $statement->execute([
            'description' => $description,
            'status' => $status,
            'id' => $id,
            'tenant_id' => $tenantId,
        ]);

        return $statement->rowCount() > 0;
    }
}
