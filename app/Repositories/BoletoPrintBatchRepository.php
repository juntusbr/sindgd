<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use PDO;

final class BoletoPrintBatchRepository
{
    /**
     * @return array<int, array{batch_index:int, printed_at:string, user_id:int, item_count:int}>
     */
    public function marksForScope(int $tenantId, string $scopeHash): array
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT batch_index, user_id, item_count, printed_at
             FROM boleto_print_batch_marks
             WHERE tenant_id = :tenant_id AND scope_hash = :scope_hash
             ORDER BY batch_index ASC'
        );
        $statement->execute([
            'tenant_id' => $tenantId,
            'scope_hash' => $scopeHash,
        ]);

        $rows = [];
        foreach ($statement->fetchAll(PDO::FETCH_ASSOC) ?: [] as $row) {
            $rows[] = [
                'batch_index' => (int) ($row['batch_index'] ?? 0),
                'user_id' => (int) ($row['user_id'] ?? 0),
                'item_count' => (int) ($row['item_count'] ?? 0),
                'printed_at' => (string) ($row['printed_at'] ?? ''),
            ];
        }

        return $rows;
    }

    public function markPrinted(int $tenantId, string $scopeHash, int $batchIndex, int $userId, int $itemCount): void
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            'INSERT INTO boleto_print_batch_marks
                (tenant_id, scope_hash, batch_index, user_id, item_count, printed_at)
             VALUES (:tenant_id, :scope_hash, :batch_index, :user_id, :item_count, NOW())
             ON DUPLICATE KEY UPDATE
                user_id = VALUES(user_id),
                item_count = VALUES(item_count),
                printed_at = NOW()'
        );
        $statement->execute([
            'tenant_id' => $tenantId,
            'scope_hash' => $scopeHash,
            'batch_index' => max(0, $batchIndex),
            'user_id' => $userId,
            'item_count' => max(0, $itemCount),
        ]);
    }

    public function clearScope(int $tenantId, string $scopeHash): int
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            'DELETE FROM boleto_print_batch_marks
             WHERE tenant_id = :tenant_id AND scope_hash = :scope_hash'
        );
        $statement->execute([
            'tenant_id' => $tenantId,
            'scope_hash' => $scopeHash,
        ]);

        return $statement->rowCount();
    }
}