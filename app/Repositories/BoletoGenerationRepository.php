<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use PDO;

final class BoletoGenerationRepository
{
    /**
     * @param array<int, int> $companyIds
     * @param array<int, int> $accountantIds
     * @return array<int, array<string, mixed>>
     */
    public function companiesForGeneration(int $tenantId, int $contributionTypeId, array $companyIds, array $accountantIds = []): array
    {
        $params = [];
        $companyClause = '';
        $accountantClause = '';

        if ($companyIds !== []) {
            $placeholders = implode(',', array_fill(0, count($companyIds), '?'));
            $companyClause = " AND companies.id IN ({$placeholders})";
            array_push($params, ...$companyIds);
        }

        $accountantIds = array_values(array_unique(array_filter(
            array_map(static fn (mixed $id): int => (int) $id, $accountantIds),
            static fn (int $id): bool => $id > 0
        )));
        if ($accountantIds !== []) {
            $placeholders = implode(',', array_fill(0, count($accountantIds), '?'));
            $accountantClause = " AND companies.id_contador IN ({$placeholders})";
            array_push($params, ...$accountantIds);
        }

        $statement = Database::getInstance()->getConnection()->prepare(
            "SELECT companies.id, companies.razao_social, companies.cnpj,
                    companies.capital_social, companies.company_size_id, companies.city_id,
                    companies.address, companies.number, companies.zip_code, companies.district,
                    companies.email_1,
                    cities.name AS city_name, cities.uf AS city_uf,
                    activities.cnae_code AS activity_code
             FROM companies
             LEFT JOIN cities ON cities.id = companies.city_id
                AND cities.tenant_id = companies.tenant_id
             LEFT JOIN activities ON activities.id = companies.main_activity_id
                AND activities.tenant_id = companies.tenant_id
             INNER JOIN company_contribution_types ON company_contribution_types.company_id = companies.id
                AND company_contribution_types.tenant_id = companies.tenant_id
                AND company_contribution_types.contribution_type_id = ?
                AND company_contribution_types.status = 1
             WHERE companies.tenant_id = ?
                AND companies.status = 1
                AND companies.deleted_at IS NULL
                AND companies.certificate_blocked = 0
                {$companyClause}
                {$accountantClause}
             ORDER BY companies.id ASC"
        );

        $statement->execute([$contributionTypeId, $tenantId, ...$params]);

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    /**
     * @param array<int, int> $accountantIds
     */
    public function companiesForDiagnostics(int $tenantId, int $contributionTypeId, array $accountantIds = []): array
    {
        $params = [
            'tenant_id' => $tenantId,
            'contribution_type_id' => $contributionTypeId,
        ];
        $accountantClause = '';

        $accountantIds = array_values(array_unique(array_filter(
            array_map(static fn (mixed $id): int => (int) $id, $accountantIds),
            static fn (int $id): bool => $id > 0
        )));
        if ($accountantIds !== []) {
            $named = [];
            foreach ($accountantIds as $index => $accountantId) {
                $key = 'accountant_id_' . $index;
                $named[] = ':' . $key;
                $params[$key] = $accountantId;
            }
            $accountantClause = ' AND companies.id_contador IN (' . implode(',', $named) . ')';
        }

        $statement = Database::getInstance()->getConnection()->prepare(
            "SELECT companies.id, companies.razao_social, companies.cnpj,
                    companies.address, companies.number, companies.district, companies.zip_code,
                    companies.capital_social, companies.company_size_id,
                    companies.id_contador, companies.city_id,
                    accountants.name AS accountant_name,
                    cities.name AS city_name, cities.uf AS city_uf,
                    activities.cnae_code AS activity_code,
                    company_sizes.acronym AS company_size_acronym,
                    company_sizes.name AS company_size_name
             FROM companies
             INNER JOIN company_contribution_types ON company_contribution_types.company_id = companies.id
                AND company_contribution_types.tenant_id = companies.tenant_id
                AND company_contribution_types.contribution_type_id = :contribution_type_id
                AND company_contribution_types.status = 1
             LEFT JOIN accountants ON accountants.id = companies.id_contador
                AND accountants.tenant_id = companies.tenant_id
                AND accountants.deleted_at IS NULL
             LEFT JOIN cities ON cities.id = companies.city_id
                AND cities.tenant_id = companies.tenant_id
             LEFT JOIN activities ON activities.id = companies.main_activity_id
                AND activities.tenant_id = companies.tenant_id
             LEFT JOIN company_sizes ON company_sizes.id = companies.company_size_id
                AND company_sizes.tenant_id = companies.tenant_id
             WHERE companies.tenant_id = :tenant_id
                AND companies.status = 1
                AND companies.deleted_at IS NULL
                AND companies.certificate_blocked = 0
                {$accountantClause}
             ORDER BY accountants.name ASC, companies.razao_social ASC, companies.id ASC"
        );
        $statement->execute($params);

        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * @param array<int, int> $companyIds
     * @return array<int, array{count:int,protocols:string,statuses:string}>
     */
    public function existingBoletosByCompany(int $tenantId, int $typeId, int $exerciseYear, array $companyIds): array
    {
        $companyIds = array_values(array_unique(array_filter($companyIds, static fn (int $id): bool => $id > 0)));

        if ($companyIds === []) {
            return [];
        }

        $placeholders = [];
        $params = [
            'tenant_id' => $tenantId,
            'contribution_type_id' => $typeId,
            'exercise_year' => $exerciseYear,
        ];

        foreach ($companyIds as $index => $companyId) {
            $key = 'company_id_' . $index;
            $placeholders[] = ':' . $key;
            $params[$key] = $companyId;
        }

        $pdo = Database::getInstance()->getConnection();

        $statement = $pdo->prepare(
            'SELECT company_id,
                    COUNT(*) AS boleto_count,
                    GROUP_CONCAT(protocol ORDER BY id ASC SEPARATOR ", ") AS protocols,
                    GROUP_CONCAT(DISTINCT status ORDER BY status ASC SEPARATOR ", ") AS statuses,
                    MAX(CASE WHEN bank_registration_method = \'api\'
                                  AND nosso_numero IS NULL
                                  AND status NOT IN (\'cancelled\', \'voided\')
                             THEN id ELSE NULL END) AS api_failed_boleto_id
             FROM boletos
             WHERE tenant_id = :tenant_id
                AND contribution_type_id = :contribution_type_id
                AND exercise_year = :exercise_year
                AND company_id IN (' . implode(',', $placeholders) . ')
             GROUP BY company_id'
        );
        $statement->execute($params);

        $rows = [];
        foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $rows[(int) $row['company_id']] = [
                'count'                => (int) $row['boleto_count'],
                'protocols'            => (string) ($row['protocols'] ?? ''),
                'statuses'             => (string) ($row['statuses'] ?? ''),
                'api_failed_boleto_id' => $row['api_failed_boleto_id'] !== null ? (int) $row['api_failed_boleto_id'] : null,
            ];
        }

        return $rows;
    }

    /**
     * @param int[] $boletoIds
     * @return array<int, string> boleto_id → last error_message
     */
    public function lastApiErrorsByBoletoIds(array $boletoIds, int $tenantId): array
    {
        $boletoIds = array_values(array_unique(array_filter($boletoIds, static fn (int $id): bool => $id > 0)));

        if ($boletoIds === []) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($boletoIds), '?'));
        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT boleto_id, error_message
             FROM bank_api_logs
             WHERE boleto_id IN (' . $placeholders . ')
               AND tenant_id = ?
               AND success = 0
               AND error_message IS NOT NULL
               AND error_message <> \'\'
             ORDER BY id DESC'
        );
        $statement->execute([...$boletoIds, $tenantId]);

        $errors = [];
        foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $id = (int) $row['boleto_id'];
            if (!isset($errors[$id])) {
                $errors[$id] = (string) $row['error_message'];
            }
        }

        return $errors;
    }

    public function hasActiveRateForTypeYear(int $tenantId, int $typeId, int $exerciseYear): bool
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT COUNT(*)
             FROM contribution_rates
             WHERE tenant_id = :tenant_id
                AND contribution_type_id = :contribution_type_id
                AND exercise_year = :exercise_year
                AND status = 1'
        );
        $statement->execute([
            'tenant_id' => $tenantId,
            'contribution_type_id' => $typeId,
            'exercise_year' => $exerciseYear,
        ]);

        return (int) $statement->fetchColumn() > 0;
    }

    public function hasExistingBoleto(int $tenantId, int $companyId, int $typeId, int $year, int $rateId, int $bankAccountId): bool
    {
        // Soft delete não libera a faixa: deleted_at preenchido continua
        // bloqueando, mesmo se o status for cancelled/voided. A unique key
        // uq_boletos_generation_guard também permanece.
        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT COUNT(*)
             FROM boletos
             WHERE tenant_id = :tenant_id
                AND company_id = :company_id
                AND contribution_type_id = :contribution_type_id
                AND exercise_year = :exercise_year
                AND contribution_rate_id = :contribution_rate_id
                AND bank_account_id = :bank_account_id
                AND (
                    deleted_at IS NOT NULL
                    OR status NOT IN ("cancelled", "voided")
                )'
        );
        $statement->execute([
            'tenant_id' => $tenantId,
            'company_id' => $companyId,
            'contribution_type_id' => $typeId,
            'exercise_year' => $year,
            'contribution_rate_id' => $rateId,
            'bank_account_id' => $bankAccountId,
        ]);

        return (int) $statement->fetchColumn() > 0;
    }

    public function purgeUnregisteredCancelledBoletos(int $tenantId, int $companyId, int $typeId, int $year, int $rateId, int $bankAccountId): void
    {
        // Remove cancelled/voided boletos que não estão registrados na API moderna do banco.
        // Boletos com bank_registration_method='api' têm registro vivo no Sicoob/BB e
        // exigem cancelamento formal antes de serem excluídos — esses são preservados.
        // Boleto com deleted_at nunca é apagado fisicamente: a linha segue travando a faixa.
        Database::getInstance()->getConnection()->prepare(
            'DELETE FROM boletos
              WHERE tenant_id = :tenant_id
                AND company_id = :company_id
                AND contribution_type_id = :contribution_type_id
                AND exercise_year = :exercise_year
                AND contribution_rate_id = :contribution_rate_id
                AND bank_account_id = :bank_account_id
                AND deleted_at IS NULL
                AND status IN ("cancelled", "voided")
                AND (bank_registration_method IS NULL OR bank_registration_method != "api")'
        )->execute([
            'tenant_id' => $tenantId,
            'company_id' => $companyId,
            'contribution_type_id' => $typeId,
            'exercise_year' => $year,
            'contribution_rate_id' => $rateId,
            'bank_account_id' => $bankAccountId,
        ]);
    }
}
