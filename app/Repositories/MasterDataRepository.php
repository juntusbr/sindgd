<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use PDO;
use PDOException;
use RuntimeException;

final class MasterDataRepository
{
    private const ALLOWED_TABLES = [
        'cities' => true,
        'activities' => true,
        'regimes' => true,
        'company_sizes' => true,
    ];

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listCities(int $tenantId): array
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT cities.id, cities.code_ibge, cities.reference_zip_code, cities.name, cities.uf,
                    cities.status, cities.notes, cities.is_legacy_import,
                    (SELECT COUNT(*) FROM companies
                     WHERE companies.city_id = cities.id
                        AND companies.status = 1 AND companies.deleted_at IS NULL) AS active_companies_count
             FROM cities
             WHERE cities.tenant_id = :tenant_id
             ORDER BY cities.id DESC'
        );
        $statement->execute(['tenant_id' => $tenantId]);

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    public function createCity(
        int $tenantId,
        string $name,
        string $uf,
        ?string $codeIbge,
        ?string $referenceZipCode
    ): int {
        $connection = Database::getInstance()->getConnection();
        $statement = $connection->prepare(
            'INSERT INTO cities (tenant_id, code_ibge, reference_zip_code, name, uf)
             VALUES (:tenant_id, :code_ibge, :reference_zip_code, :name, :uf)'
        );
        $statement->execute([
            'tenant_id' => $tenantId,
            'code_ibge' => $codeIbge,
            'reference_zip_code' => $referenceZipCode,
            'name' => $name,
            'uf' => $uf,
        ]);

        return (int) $connection->lastInsertId();
    }

    public function updateCity(
        int $tenantId,
        int $id,
        string $name,
        string $uf,
        ?string $codeIbge,
        ?string $referenceZipCode
    ): bool {
        $statement = Database::getInstance()->getConnection()->prepare(
            'UPDATE cities
             SET code_ibge = :code_ibge, reference_zip_code = :reference_zip_code, name = :name, uf = :uf
             WHERE id = :id AND tenant_id = :tenant_id'
        );
        $statement->execute([
            'code_ibge' => $codeIbge,
            'reference_zip_code' => $referenceZipCode,
            'name' => $name,
            'uf' => $uf,
            'id' => $id,
            'tenant_id' => $tenantId,
        ]);

        return $statement->rowCount() > 0;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function resolveCity(int $tenantId, string $name, string $uf): ?array
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT id, code_ibge, reference_zip_code, name, uf
             FROM cities
             WHERE tenant_id = :tenant_id
               AND status = 1
               AND uf = :uf
               AND name = :name
             LIMIT 1'
        );
        $statement->execute([
            'tenant_id' => $tenantId,
            'uf' => $uf,
            'name' => $name,
        ]);

        $city = $statement->fetch(PDO::FETCH_ASSOC);

        return $city !== false ? $city : null;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listActivities(int $tenantId): array
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT activities.id, activities.cnae_code, activities.description, activities.status,
                    activities.notes, activities.is_legacy_import,
                    (
                        (SELECT COUNT(*) FROM companies
                         WHERE companies.main_activity_id = activities.id
                            AND companies.status = 1 AND companies.deleted_at IS NULL)
                        +
                        (SELECT COUNT(*) FROM company_activities
                         INNER JOIN companies ON companies.id = company_activities.company_id
                         WHERE company_activities.activity_id = activities.id
                            AND companies.status = 1 AND companies.deleted_at IS NULL)
                    ) AS active_companies_count
             FROM activities
             WHERE activities.tenant_id = :tenant_id
             ORDER BY activities.id DESC'
        );
        $statement->execute(['tenant_id' => $tenantId]);

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    public function createActivity(int $tenantId, string $cnaeCode, string $description): int
    {
        $connection = Database::getInstance()->getConnection();
        $statement = $connection->prepare(
            'INSERT INTO activities (tenant_id, cnae_code, description) VALUES (:tenant_id, :cnae_code, :description)'
        );
        $statement->execute([
            'tenant_id' => $tenantId,
            'cnae_code' => $cnaeCode,
            'description' => $description,
        ]);

        return (int) $connection->lastInsertId();
    }

    public function updateActivity(int $tenantId, int $id, string $cnaeCode, string $description): bool
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            'UPDATE activities
             SET cnae_code = :cnae_code, description = :description
             WHERE id = :id AND tenant_id = :tenant_id'
        );
        $statement->execute([
            'cnae_code' => $cnaeCode,
            'description' => $description,
            'id' => $id,
            'tenant_id' => $tenantId,
        ]);

        return $statement->rowCount() > 0;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function resolveActivity(int $tenantId, string $cnaeCode): ?array
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT id, cnae_code, description
             FROM activities
             WHERE tenant_id = :tenant_id
               AND status = 1
               AND cnae_code = :cnae_code
             LIMIT 1'
        );
        $statement->execute([
            'tenant_id' => $tenantId,
            'cnae_code' => $cnaeCode,
        ]);
        $activity = $statement->fetch(PDO::FETCH_ASSOC);

        return $activity !== false ? $activity : null;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listRegimes(int $tenantId): array
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT id, name, status
             FROM regimes
             WHERE tenant_id = :tenant_id
             ORDER BY id DESC'
        );
        $statement->execute(['tenant_id' => $tenantId]);

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    public function createRegime(int $tenantId, string $name): int
    {
        $connection = Database::getInstance()->getConnection();
        $statement = $connection->prepare(
            'INSERT INTO regimes (tenant_id, name) VALUES (:tenant_id, :name)'
        );
        $statement->execute(['tenant_id' => $tenantId, 'name' => $name]);

        return (int) $connection->lastInsertId();
    }

    public function updateRegime(int $tenantId, int $id, string $name): bool
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            'UPDATE regimes SET name = :name WHERE id = :id AND tenant_id = :tenant_id'
        );
        $statement->execute(['name' => $name, 'id' => $id, 'tenant_id' => $tenantId]);

        return $statement->rowCount() > 0;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listCompanySizes(int $tenantId): array
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT id, acronym, name, display_order, status
             FROM company_sizes
             WHERE tenant_id = :tenant_id
             ORDER BY display_order ASC, acronym ASC, name ASC, id ASC'
        );
        $statement->execute(['tenant_id' => $tenantId]);

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    public function createCompanySize(int $tenantId, string $acronym, string $name, int $displayOrder = 500): int
    {
        $connection = Database::getInstance()->getConnection();
        $statement = $connection->prepare(
            'INSERT INTO company_sizes (tenant_id, acronym, name, display_order)
             VALUES (:tenant_id, :acronym, :name, :display_order)'
        );
        $statement->execute([
            'tenant_id' => $tenantId,
            'acronym' => $acronym,
            'name' => $name,
            'display_order' => $displayOrder,
        ]);

        return (int) $connection->lastInsertId();
    }

    public function updateCompanySize(int $tenantId, int $id, string $acronym, string $name, int $displayOrder = 500): bool
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            'UPDATE company_sizes
             SET acronym = :acronym, name = :name, display_order = :display_order
             WHERE id = :id AND tenant_id = :tenant_id'
        );
        $statement->execute([
            'acronym' => $acronym,
            'name' => $name,
            'display_order' => $displayOrder,
            'id' => $id,
            'tenant_id' => $tenantId,
        ]);

        return $statement->rowCount() > 0;
    }

    /**
     * @param array<int, string> $terms
     * @return array<string, mixed>|null
     */
    public function resolveCompanySize(int $tenantId, array $terms): ?array
    {
        if ($terms === []) {
            return null;
        }

        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT id, acronym, name
             FROM company_sizes
             WHERE tenant_id = ?
               AND status = 1
               AND (
                    UPPER(acronym) IN (' . implode(',', array_fill(0, count($terms), '?')) . ')
                    OR UPPER(name) IN (' . implode(',', array_fill(0, count($terms), '?')) . ')
               )
             ORDER BY display_order ASC, acronym ASC, name ASC, id ASC
             LIMIT 1'
        );
        $statement->execute(array_merge([$tenantId], $terms, $terms));
        $size = $statement->fetch(PDO::FETCH_ASSOC);

        return $size !== false ? $size : null;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function find(string $table, int $tenantId, int $id): ?array
    {
        $table = $this->validatedTable($table);
        $statement = Database::getInstance()->getConnection()->prepare(
            "SELECT * FROM {$table} WHERE id = :id AND tenant_id = :tenant_id LIMIT 1"
        );
        $statement->execute(['id' => $id, 'tenant_id' => $tenantId]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);

        return $row !== false ? $row : null;
    }

    public function setStatus(string $table, int $tenantId, int $id, int $status): bool
    {
        $table = $this->validatedTable($table);
        $statement = Database::getInstance()->getConnection()->prepare(
            "UPDATE {$table} SET status = :status WHERE id = :id AND tenant_id = :tenant_id"
        );
        $statement->execute(['status' => $status, 'id' => $id, 'tenant_id' => $tenantId]);

        return $statement->rowCount() > 0;
    }

    /**
     * @throws PDOException
     */
    public function delete(string $table, int $tenantId, int $id): bool
    {
        $table = $this->validatedTable($table);
        $statement = Database::getInstance()->getConnection()->prepare(
            "UPDATE {$table} SET status = 0 WHERE id = :id AND tenant_id = :tenant_id"
        );
        $statement->execute(['id' => $id, 'tenant_id' => $tenantId]);

        if ($statement->rowCount() > 0) {
            return true;
        }

        return $this->find($table, $tenantId, $id) !== null;
    }

    private function validatedTable(string $table): string
    {
        if (!isset(self::ALLOWED_TABLES[$table])) {
            throw new RuntimeException('Tabela de cadastro base não permitida.');
        }

        return $table;
    }
}
