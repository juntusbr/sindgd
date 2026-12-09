<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use PDO;

final class MailingRecipientRepository
{
    /**
     * @param array<string, mixed> $filters
     * @return array<int, array<string, mixed>>
     */
    public function recipientRows(int $tenantId, array $filters, int $limit, int $offset = 0): array
    {
        $limit = max(1, min(10000, $limit));
        $offset = max(0, $offset);
        [$where, $params] = $this->whereClause($tenantId, $filters);
        $statement = Database::getInstance()->getConnection()->prepare(
            "SELECT
                companies.id,
                companies.id_contador AS accountant_id,
                companies.razao_social,
                companies.nome_fantasia,
                companies.cnpj,
                companies.phone,
                companies.email_1,
                companies.email_2,
                companies.email_3,
                accountants.status AS accountant_status,
                accountants.email AS accountant_general_email,
                COALESCE(
                    (SELECT ac.email FROM accountant_contacts ac
                     WHERE ac.accountant_id = companies.id_contador
                       AND ac.tenant_id = companies.tenant_id
                       AND ac.status = 1
                     ORDER BY ac.is_primary DESC, ac.id ASC LIMIT 1),
                    accountants.email
                ) AS accountant_email,
                (SELECT GROUP_CONCAT(ac.email ORDER BY ac.is_primary DESC, ac.id ASC SEPARATOR ',')
                 FROM accountant_contacts ac
                 WHERE ac.accountant_id = companies.id_contador
                   AND ac.tenant_id = companies.tenant_id
                   AND ac.status = 1
                   AND ac.email IS NOT NULL
                   AND ac.email <> '') AS accountant_contact_emails,
                companies.zip_code,
                companies.address,
                companies.number,
                companies.district,
                companies.complement,
                companies.registered_at,
                companies.status_repis,
                cities.name AS city_name,
                cities.uf AS city_uf,
                activities.cnae_code,
                activities.description AS activity_description,
                regimes.name AS regime_name,
                company_sizes.acronym AS company_size_acronym,
                accountants.name AS accountant_name,
                accountants.document AS accountant_document,
                accountants.address AS accountant_address,
                accountants.number AS accountant_number,
                accountants.complement AS accountant_complement,
                accountants.district AS accountant_district,
                accountants.city AS accountant_city,
                accountants.uf AS accountant_uf,
                accountants.zip_code AS accountant_zip_code
             FROM companies
             LEFT JOIN cities ON cities.id = companies.city_id AND cities.tenant_id = companies.tenant_id
             LEFT JOIN activities ON activities.id = companies.main_activity_id AND activities.tenant_id = companies.tenant_id
             LEFT JOIN regimes ON regimes.id = companies.regime_id AND regimes.tenant_id = companies.tenant_id
             LEFT JOIN company_sizes ON company_sizes.id = companies.company_size_id AND company_sizes.tenant_id = companies.tenant_id
             LEFT JOIN accountants ON accountants.id = companies.id_contador
                AND accountants.tenant_id = companies.tenant_id
                AND accountants.deleted_at IS NULL
             {$where}
             ORDER BY companies.razao_social ASC
             LIMIT {$limit} OFFSET {$offset}"
        );
        $statement->execute($params);
        $rows = $statement->fetchAll(PDO::FETCH_ASSOC);

        return array_map([$this, 'normalizeRecipient'], $rows);
    }

    /**
     * Totais reais sobre todo o conjunto filtrado (sem limite) — usado pelos cards de resumo,
     * que não podem refletir só a página atual exibida na tabela.
     *
     * @param array<string, mixed> $filters
     * @return array{eligible:int,address_complete:int,address_incomplete:int,with_email:int}
     */
    public function recipientCounts(int $tenantId, array $filters): array
    {
        [$where, $params] = $this->whereClause($tenantId, $filters);
        $statement = Database::getInstance()->getConnection()->prepare(
            "SELECT
                COUNT(*) AS eligible,
                SUM(CASE WHEN COALESCE(companies.address, '') <> ''
                    AND COALESCE(companies.number, '') <> ''
                    AND COALESCE(companies.district, '') <> ''
                    AND COALESCE(companies.zip_code, '') <> ''
                    AND companies.city_id IS NOT NULL
                    THEN 1 ELSE 0 END) AS address_complete,
                SUM(CASE WHEN COALESCE(companies.email_1, '') <> '' THEN 1 ELSE 0 END) AS with_email
             FROM companies
             {$where}"
        );
        $statement->execute($params);
        $row = $statement->fetch(PDO::FETCH_ASSOC) ?: [];

        $eligible = (int) ($row['eligible'] ?? 0);
        $complete = (int) ($row['address_complete'] ?? 0);

        return [
            'eligible' => $eligible,
            'address_complete' => $complete,
            'address_incomplete' => $eligible - $complete,
            'with_email' => (int) ($row['with_email'] ?? 0),
        ];
    }

    /**
     * @return array<int, array{id:int,label:string}>
     */
    public function options(string $table, string $labelColumn, int $tenantId): array
    {
        $allowed = [
            'regimes' => 'name',
            'accountants' => 'name',
            'contribution_types' => 'description',
        ];

        if (($allowed[$table] ?? null) !== $labelColumn) {
            return [];
        }

        $where = 'tenant_id = :tenant_id';
        if ($table === 'accountants') {
            $where .= ' AND status = 1 AND deleted_at IS NULL';
        }

        $statement = Database::getInstance()->getConnection()->prepare(
            "SELECT id, {$labelColumn} AS label FROM {$table} WHERE {$where} ORDER BY {$labelColumn} ASC"
        );
        $statement->execute(['tenant_id' => $tenantId]);

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    /** @return array<int, array{id:int,label:string}> */
    public function cityOptions(int $tenantId): array
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            "SELECT id, CONCAT(name, '/', uf) AS label FROM cities WHERE tenant_id = :tenant_id ORDER BY name ASC"
        );
        $statement->execute(['tenant_id' => $tenantId]);

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    public function accountantCityOptions(int $tenantId): array
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            "SELECT DISTINCT TRIM(city) AS city
             FROM accountants
             WHERE tenant_id = :tenant_id
               AND deleted_at IS NULL
               AND TRIM(COALESCE(city,'')) <> ''
             ORDER BY city ASC"
        );
        $statement->execute(['tenant_id' => $tenantId]);

        return array_map(
            fn(string $city) => ['id' => $city, 'label' => $city],
            $statement->fetchAll(PDO::FETCH_COLUMN)
        );
    }

    public function cityNameById(int $tenantId, int $cityId): string
    {
        if ($cityId <= 0) {
            return '';
        }

        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT name FROM cities WHERE id = :id AND tenant_id = :tenant_id LIMIT 1'
        );
        $statement->execute(['id' => $cityId, 'tenant_id' => $tenantId]);
        $name = $statement->fetchColumn();

        return is_string($name) ? $name : '';
    }

    /** @return array<int, array{id:int,label:string}> */
    public function activityOptions(int $tenantId): array
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            "SELECT id, CONCAT(cnae_code, ' - ', description) AS label FROM activities WHERE tenant_id = :tenant_id ORDER BY cnae_code ASC"
        );
        $statement->execute(['tenant_id' => $tenantId]);

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    /** @return array<int, array{id:int,label:string}> */
    public function sizeOptions(int $tenantId): array
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            "SELECT id, CONCAT(acronym, ' - ', name) AS label
             FROM company_sizes
             WHERE tenant_id = :tenant_id
             ORDER BY display_order ASC, acronym ASC, name ASC"
        );
        $statement->execute(['tenant_id' => $tenantId]);

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    /** @return array<int, array{id:int,label:string}> */
    public function companyOptions(int $tenantId): array
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            "SELECT id, CONCAT(razao_social, ' - ', cnpj) AS label
             FROM companies
             WHERE tenant_id = :tenant_id
                AND status = 1
                AND deleted_at IS NULL
                AND direct_mail_enabled = 1
             ORDER BY razao_social ASC
             LIMIT 10000"
        );
        $statement->execute(['tenant_id' => $tenantId]);

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    /** @return array<int, int> */
    public function years(int $tenantId): array
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT DISTINCT exercise_year FROM boletos WHERE tenant_id = :tenant_id AND deleted_at IS NULL ORDER BY exercise_year DESC'
        );
        $statement->execute(['tenant_id' => $tenantId]);
        $years = array_map('intval', $statement->fetchAll(PDO::FETCH_COLUMN));
        $current = (int) date('Y');

        return array_values(array_unique([$current, ...$years]));
    }

    /**
     * @param array<string, mixed> $filters
     * @return array{0:string,1:array<string,int|string>}
     */
    private function whereClause(int $tenantId, array $filters): array
    {
        $where = 'WHERE companies.tenant_id = :tenant_id
            AND companies.status = 1
            AND companies.deleted_at IS NULL';
        if ((int) ($filters['require_direct_mail'] ?? 1) === 1) {
            $where .= ' AND companies.direct_mail_enabled = 1';
        }
        $params = ['tenant_id' => $tenantId];

        if (array_key_exists('company_ids', $filters)) {
            $companyIds = array_values(array_unique(array_filter(
                array_map('intval', is_array($filters['company_ids']) ? $filters['company_ids'] : []),
                static fn (int $id): bool => $id > 0
            )));
            if ($companyIds === []) {
                $where .= ' AND 1 = 0';
            } else {
                $placeholders = [];
                foreach ($companyIds as $index => $companyId) {
                    $key = 'mailing_company_id_' . $index;
                    $placeholders[] = ':' . $key;
                    $params[$key] = $companyId;
                }
                $where .= ' AND companies.id IN (' . implode(', ', $placeholders) . ')';
            }
        }

        foreach ([
            'city_id' => 'companies.city_id',
            'activity_id' => 'companies.main_activity_id',
            'regime_id' => 'companies.regime_id',
            'company_size_id' => 'companies.company_size_id',
            'accountant_id' => 'companies.id_contador',
            'company_id' => 'companies.id',
        ] as $key => $column) {
            if ((int) ($filters[$key] ?? 0) > 0) {
                $where .= " AND {$column} = :{$key}";
                $params[$key] = (int) $filters[$key];
            }
        }

        if (($filters['accountant_city'] ?? '') !== '') {
            $where .= ' AND EXISTS (
                SELECT 1 FROM accountants ac
                WHERE ac.id = companies.id_contador
                  AND ac.tenant_id = companies.tenant_id
                  AND ac.deleted_at IS NULL
                  AND LOWER(TRIM(ac.city)) = LOWER(TRIM(:accountant_city))
            )';
            $params['accountant_city'] = (string) $filters['accountant_city'];
        }

        if (in_array((string) ($filters['status_repis'] ?? ''), ['0', '1'], true)) {
            $where .= ' AND companies.status_repis = :status_repis';
            $params['status_repis'] = (int) $filters['status_repis'];
        }

        if (($filters['registered_from'] ?? '') !== '') {
            $where .= ' AND companies.registered_at >= :registered_from';
            $params['registered_from'] = (string) $filters['registered_from'];
        }

        if (($filters['registered_to'] ?? '') !== '') {
            $where .= ' AND companies.registered_at <= :registered_to';
            $params['registered_to'] = (string) $filters['registered_to'];
        }

        if ((int) ($filters['include_incomplete_address'] ?? 0) !== 1) {
            $where .= " AND COALESCE(companies.address, '') <> ''
                AND COALESCE(companies.number, '') <> ''
                AND COALESCE(companies.district, '') <> ''
                AND COALESCE(companies.zip_code, '') <> ''
                AND companies.city_id IS NOT NULL";
        }

        if ((int) ($filters['email_only'] ?? 0) === 1) {
            $where .= " AND COALESCE(companies.email_1, '') <> ''";
        }

        if ((int) ($filters['paid_only'] ?? 0) === 1) {
            $where .= " AND EXISTS (
                SELECT 1
                FROM boletos paid_boletos
                WHERE paid_boletos.tenant_id = companies.tenant_id
                  AND paid_boletos.company_id = companies.id
                  AND paid_boletos.deleted_at IS NULL
                  AND paid_boletos.status IN ('paid', 'partial')
                  AND paid_boletos.paid_at IS NOT NULL";

            if ((int) ($filters['exercise_year'] ?? 0) > 0) {
                $where .= ' AND paid_boletos.exercise_year = :paid_exercise_year';
                $params['paid_exercise_year'] = (int) $filters['exercise_year'];
            }

            if ((int) ($filters['contribution_type_id'] ?? 0) > 0) {
                $where .= ' AND paid_boletos.contribution_type_id = :paid_contribution_type_id';
                $params['paid_contribution_type_id'] = (int) $filters['contribution_type_id'];
            }

            if (($filters['paid_from'] ?? '') !== '') {
                $where .= ' AND paid_boletos.paid_at >= :paid_from';
                $params['paid_from'] = (string) $filters['paid_from'];
            }

            if (($filters['paid_to'] ?? '') !== '') {
                $where .= ' AND paid_boletos.paid_at <= :paid_to';
                $params['paid_to'] = (string) $filters['paid_to'];
            }

            $where .= ')';
        }

        return [$where, $params];
    }

    /** @param array<string, mixed> $row */
    private function normalizeRecipient(array $row): array
    {
        $row['address_complete'] = $this->hasCompleteAddress($row);
        $row['address_line'] = trim((string) ($row['address'] ?? '') . ', ' . (string) ($row['number'] ?? ''));
        $row['city_line'] = trim((string) ($row['city_name'] ?? '') . '/' . (string) ($row['city_uf'] ?? ''));
        $row['accountant_address_line'] = rtrim(trim((string) ($row['accountant_address'] ?? '') . ', ' . (string) ($row['accountant_number'] ?? '')), ' ,');
        $row['accountant_city_line'] = trim((string) ($row['accountant_city'] ?? '') . '/' . (string) ($row['accountant_uf'] ?? ''), '/');
        $row['accountant_address_complete'] = $this->hasCompleteAccountantAddress($row);

        return $row;
    }

    /** @param array<string, mixed> $row */
    private function hasCompleteAccountantAddress(array $row): bool
    {
        foreach (['accountant_address', 'accountant_district', 'accountant_zip_code', 'accountant_city'] as $field) {
            if (trim((string) ($row[$field] ?? '')) === '') {
                return false;
            }
        }

        return true;
    }

    /** @param array<string, mixed> $row */
    private function hasCompleteAddress(array $row): bool
    {
        foreach (['address', 'number', 'district', 'zip_code', 'city_name', 'city_uf'] as $field) {
            if (trim((string) ($row[$field] ?? '')) === '') {
                return false;
            }
        }

        return true;
    }
}
