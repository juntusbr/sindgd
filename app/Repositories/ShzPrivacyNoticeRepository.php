<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use PDO;
use Throwable;

final class ShzPrivacyNoticeRepository
{
    public function tableExists(): bool
    {
        try {
            $statement = Database::getInstance()->getConnection()->query(
                "SHOW TABLES LIKE 'privacy_notice_templates'"
            );

            return $statement !== false && $statement->fetchColumn() !== false;
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listTenants(): array
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT id, name, subdominio, status
               FROM tenants
              ORDER BY name ASC'
        );
        $statement->execute();

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    public function tenantExists(int $tenantId): bool
    {
        if ($tenantId <= 0) {
            return false;
        }

        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT id FROM tenants WHERE id = :id LIMIT 1'
        );
        $statement->execute(['id' => $tenantId]);

        return $statement->fetchColumn() !== false;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function current(string $scope, ?int $tenantId): ?array
    {
        $connection = Database::getInstance()->getConnection();

        if ($scope === 'global') {
            $statement = $connection->prepare(
                "SELECT *
                   FROM privacy_notice_templates
                  WHERE scope = 'global'
                    AND tenant_id IS NULL
                  ORDER BY id DESC
                  LIMIT 1"
            );
            $statement->execute();
        } else {
            $statement = $connection->prepare(
                "SELECT *
                   FROM privacy_notice_templates
                  WHERE scope = 'tenant'
                    AND tenant_id = :tenant_id
                  LIMIT 1"
            );
            $statement->execute(['tenant_id' => $tenantId]);
        }

        $row = $statement->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? $row : null;
    }

    public function upsert(string $scope, ?int $tenantId, string $title, string $bodyHtml, int $status, int $userId): int
    {
        $connection = Database::getInstance()->getConnection();
        $current = $this->current($scope, $tenantId);

        if ($current === null) {
            $statement = $connection->prepare(
                'INSERT INTO privacy_notice_templates
                    (scope, tenant_id, title, body_html, status, created_by, updated_by)
                 VALUES
                    (:scope, :tenant_id, :title, :body_html, :status, :created_by, :updated_by)'
            );
            $statement->execute([
                'scope' => $scope,
                'tenant_id' => $scope === 'tenant' ? $tenantId : null,
                'title' => $title,
                'body_html' => $bodyHtml,
                'status' => $status,
                'created_by' => $userId,
                'updated_by' => $userId,
            ]);

            return (int) $connection->lastInsertId();
        }

        $id = (int) ($current['id'] ?? 0);
        $statement = $connection->prepare(
            'UPDATE privacy_notice_templates
                SET title = :title,
                    body_html = :body_html,
                    status = :status,
                    updated_by = :updated_by
              WHERE id = :id'
        );
        $statement->execute([
            'title' => $title,
            'body_html' => $bodyHtml,
            'status' => $status,
            'updated_by' => $userId,
            'id' => $id,
        ]);

        return $id;
    }

    public function deleteTenantOverride(int $tenantId): int
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            "DELETE FROM privacy_notice_templates
              WHERE scope = 'tenant'
                AND tenant_id = :tenant_id"
        );
        $statement->execute(['tenant_id' => $tenantId]);

        return $statement->rowCount();
    }
}
