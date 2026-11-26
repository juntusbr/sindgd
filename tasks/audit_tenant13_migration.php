<?php

declare(strict_types=1);

use App\Core\Database;

$basePath = dirname(__DIR__);

require $basePath . '/vendor/autoload.php';

$envFile = $basePath . '/.env';
if (is_file($envFile)) {
    $env = parse_ini_file($envFile, false, INI_SCANNER_RAW);
    if (is_array($env)) {
        foreach ($env as $key => $value) {
            if (getenv((string) $key) === false) {
                putenv($key . '=' . $value);
            }
        }
    }
}

$tenantId = 13;
foreach ($argv as $arg) {
    if (str_starts_with($arg, '--tenant=')) {
        $tenantId = (int) substr($arg, 9);
    }
}

$pdo = Database::getInstance()->getConnection();
$scvaDir = $basePath . '/storage/imports/scva';

/**
 * @return list<array<string, mixed>>
 */
function auditRows(PDO $pdo, string $sql, array $params = []): array
{
    $statement = $pdo->prepare($sql);
    $statement->execute($params);

    return $statement->fetchAll(PDO::FETCH_ASSOC);
}

/**
 * @return array<string, mixed>
 */
function auditOne(PDO $pdo, string $sql, array $params = []): array
{
    return auditRows($pdo, $sql, $params)[0] ?? [];
}

/**
 * @return list<array<string, string|null>>
 */
function auditCsvRows(string $path): array
{
    if (!is_file($path)) {
        return [];
    }

    $handle = fopen($path, 'r');
    if ($handle === false) {
        return [];
    }

    $header = fgetcsv($handle) ?: [];
    $rows = [];
    while (($row = fgetcsv($handle)) !== false) {
        $rows[] = array_combine($header, array_pad($row, count($header), null)) ?: [];
    }
    fclose($handle);

    return $rows;
}

/**
 * @return array<string, bool>
 */
function auditExternalCodeSet(array $rows, string $column): array
{
    $codes = [];
    foreach ($rows as $row) {
        $code = trim((string) ($row[$column] ?? ''));
        if ($code !== '') {
            $codes[$code] = true;
        }
    }

    return $codes;
}

$rawCompanies = auditCsvRows($scvaDir . '/raw/CONTRIBUINTES.csv');
$rawCompanyCodes = auditExternalCodeSet($rawCompanies, 'CODIGO');
$dbCompanyRows = auditRows(
    $pdo,
    'SELECT external_code, status FROM companies WHERE tenant_id = ? AND deleted_at IS NULL',
    [$tenantId]
);
$dbCompanyCodes = auditExternalCodeSet($dbCompanyRows, 'external_code');

$checks = [
    'tenant' => auditOne($pdo, 'SELECT id, name, status, subdominio FROM tenants WHERE id = ?', [$tenantId]),
    'cities' => auditOne($pdo, 'SELECT COUNT(*) total, SUM(status = 1) active, SUM(is_legacy_import = 1) legacy FROM cities WHERE tenant_id = ?', [$tenantId]),
    'activities' => auditOne($pdo, 'SELECT COUNT(*) total, SUM(status = 1) active, SUM(is_legacy_import = 1) legacy FROM activities WHERE tenant_id = ?', [$tenantId]),
    'regimes' => auditRows($pdo, 'SELECT id, name, status FROM regimes WHERE tenant_id = ? ORDER BY id', [$tenantId]),
    'sizes' => auditRows($pdo, 'SELECT acronym, name, status FROM company_sizes WHERE tenant_id = ? ORDER BY acronym', [$tenantId]),
    'banks' => auditOne(
        $pdo,
        'SELECT COUNT(DISTINCT banks.id) banks,
                COUNT(DISTINCT bank_branches.id) branches,
                COUNT(DISTINCT bank_accounts.id) accounts
           FROM banks
      LEFT JOIN bank_branches ON bank_branches.bank_id = banks.id
                              AND bank_branches.tenant_id = banks.tenant_id
      LEFT JOIN bank_accounts ON bank_accounts.branch_id = bank_branches.id
                              AND bank_accounts.tenant_id = banks.tenant_id
          WHERE banks.tenant_id = ?',
        [$tenantId]
    ),
    'contribution_types' => auditRows(
        $pdo,
        'SELECT id, description, calculation_strategy, periodicity, status, fine_percent, monthly_interest_percent
           FROM contribution_types
          WHERE tenant_id = ?
       ORDER BY id',
        [$tenantId]
    ),
    'rates' => auditOne(
        $pdo,
        'SELECT COUNT(*) total, COUNT(DISTINCT contribution_type_id) types,
                MIN(exercise_year) min_year, MAX(exercise_year) max_year,
                SUM(status = 1) active
           FROM contribution_rates
          WHERE tenant_id = ?',
        [$tenantId]
    ),
    'accountants' => auditOne(
        $pdo,
        'SELECT COUNT(*) total,
                SUM(status = 1) active,
                SUM(status = 0) inactive,
                SUM(city IS NOT NULL AND LENGTH(TRIM(city)) > 0) with_city,
                SUM(uf IS NOT NULL AND LENGTH(TRIM(uf)) > 0) with_uf,
                COUNT(DISTINCT city) distinct_city,
                SUM(is_legacy_import = 1) legacy
           FROM accountants
          WHERE tenant_id = ?
            AND deleted_at IS NULL',
        [$tenantId]
    ),
    'accountant_contacts' => auditOne(
        $pdo,
        'SELECT COUNT(*) total,
                SUM(is_primary = 1) primaries,
                COUNT(DISTINCT accountant_id) accountants_with_contact
           FROM accountant_contacts
          WHERE tenant_id = ?',
        [$tenantId]
    ),
    'companies' => auditOne(
        $pdo,
        "SELECT COUNT(*) total,
                SUM(status = 1) active,
                SUM(status = 0) inactive,
                SUM(city_id IS NOT NULL) with_city,
                SUM(id_contador IS NOT NULL) with_accountant,
                SUM(regime_id IS NOT NULL) with_regime,
                SUM(company_size_id IS NOT NULL) with_size,
                SUM(main_activity_id IS NOT NULL) with_activity,
                SUM(is_legacy_import = 1) legacy,
                SUM(status_repis = 1) repis,
                SUM(direct_mail_enabled = 1) direct_mail,
                SUM(cnpj LIKE 'PEND%') placeholders
           FROM companies
          WHERE tenant_id = ?
            AND deleted_at IS NULL",
        [$tenantId]
    ),
    'company_code_reconciliation' => [
        'raw_total' => count($rawCompanies),
        'raw_active' => count(array_filter($rawCompanies, static fn (array $row): bool => strtoupper(trim((string) ($row['ATIVO'] ?? ''))) === 'S')),
        'raw_inactive' => count(array_filter($rawCompanies, static fn (array $row): bool => strtoupper(trim((string) ($row['ATIVO'] ?? ''))) !== 'S')),
        'db_codes' => count($dbCompanyCodes),
        'missing_raw_codes' => array_values(array_slice(array_keys(array_diff_key($rawCompanyCodes, $dbCompanyCodes)), 0, 50)),
        'extra_db_codes' => array_values(array_slice(array_keys(array_diff_key($dbCompanyCodes, $rawCompanyCodes)), 0, 50)),
    ],
    'companies_orphans' => auditOne(
        $pdo,
        'SELECT SUM(cities.id IS NULL) missing_city,
                SUM(accountants.id IS NULL) missing_accountant,
                SUM(regimes.id IS NULL) missing_regime,
                SUM(company_sizes.id IS NULL) missing_size,
                SUM(activities.id IS NULL AND companies.main_activity_id IS NOT NULL) missing_activity
           FROM companies
      LEFT JOIN cities ON cities.id = companies.city_id
                      AND cities.tenant_id = companies.tenant_id
      LEFT JOIN accountants ON accountants.id = companies.id_contador
                           AND accountants.tenant_id = companies.tenant_id
                           AND accountants.deleted_at IS NULL
      LEFT JOIN regimes ON regimes.id = companies.regime_id
                       AND regimes.tenant_id = companies.tenant_id
      LEFT JOIN company_sizes ON company_sizes.id = companies.company_size_id
                             AND company_sizes.tenant_id = companies.tenant_id
      LEFT JOIN activities ON activities.id = companies.main_activity_id
                          AND activities.tenant_id = companies.tenant_id
          WHERE companies.tenant_id = ?
            AND companies.deleted_at IS NULL',
        [$tenantId]
    ),
    'company_contributions' => auditOne(
        $pdo,
        'SELECT COUNT(*) total,
                COUNT(DISTINCT company_id) companies,
                COUNT(DISTINCT contribution_type_id) types,
                SUM(status = 1) active
           FROM company_contribution_types
          WHERE tenant_id = ?',
        [$tenantId]
    ),
    'boletos' => auditOne(
        $pdo,
        "SELECT COUNT(*) total,
                SUM(status = 'paid') paid,
                SUM(status = 'cancelled') cancelled,
                SUM(status = 'open') open_count,
                SUM(status = 'partial') partial,
                SUM(amount_paid > 0) with_paid_amount,
                MIN(exercise_year) min_year,
                MAX(exercise_year) max_year
           FROM boletos
          WHERE tenant_id = ?",
        [$tenantId]
    ),
    'boletos_orphans' => auditOne(
        $pdo,
        'SELECT SUM(companies.id IS NULL) missing_company,
                SUM(contribution_types.id IS NULL) missing_type
           FROM boletos
      LEFT JOIN companies ON companies.id = boletos.company_id
                         AND companies.tenant_id = boletos.tenant_id
      LEFT JOIN contribution_types ON contribution_types.id = boletos.contribution_type_id
                                  AND contribution_types.tenant_id = boletos.tenant_id
          WHERE boletos.tenant_id = ?',
        [$tenantId]
    ),
    'settings' => auditOne(
        $pdo,
        'SELECT (SELECT COUNT(*) FROM tenant_boleto_settings WHERE tenant_id = ?) boleto_settings,
                (SELECT COUNT(*) FROM contribution_type_boleto_settings WHERE tenant_id = ?) type_boleto_settings,
                (SELECT COUNT(*) FROM mailing_label_templates WHERE tenant_id = ?) label_templates,
                (SELECT COUNT(*) FROM tenant_smtp_settings WHERE tenant_id = ?) smtp_settings',
        [$tenantId, $tenantId, $tenantId, $tenantId]
    ),
    'cancelled_at' => auditOne(
        $pdo,
        "SELECT SUM(status = 0) inactive,
                SUM(status = 0 AND cancelled_at IS NOT NULL) inactive_with_cancelled_at,
                SUM(status = 0 AND cancellation_reason IS NOT NULL AND cancellation_reason <> '') inactive_with_reason
           FROM companies
          WHERE tenant_id = ?
            AND deleted_at IS NULL",
        [$tenantId]
    ),
    'companies_without_accountant' => auditRows(
        $pdo,
        'SELECT id, external_code, razao_social, cnpj, status, notes
           FROM companies
          WHERE tenant_id = ?
            AND deleted_at IS NULL
            AND id_contador IS NULL
       ORDER BY id
          LIMIT 50',
        [$tenantId]
    ),
    'companies_without_contribution_links' => auditRows(
        $pdo,
        'SELECT companies.id, companies.external_code, companies.razao_social, companies.cnpj, companies.status,
                COUNT(company_contribution_types.company_id) links
           FROM companies
      LEFT JOIN company_contribution_types
             ON company_contribution_types.company_id = companies.id
            AND company_contribution_types.tenant_id = companies.tenant_id
          WHERE companies.tenant_id = ?
            AND companies.deleted_at IS NULL
       GROUP BY companies.id
         HAVING links = 0
       ORDER BY companies.id
          LIMIT 50',
        [$tenantId]
    ),
    'companies_not_marked_legacy' => auditRows(
        $pdo,
        'SELECT id, external_code, razao_social, cnpj, status
           FROM companies
          WHERE tenant_id = ?
            AND deleted_at IS NULL
            AND COALESCE(is_legacy_import, 0) = 0
       ORDER BY id
          LIMIT 50',
        [$tenantId]
    ),
    'duplicate_documents_sample' => auditRows(
        $pdo,
        "SELECT clean_doc, COUNT(*) total, GROUP_CONCAT(external_code ORDER BY external_code SEPARATOR ',') codes
           FROM (
                SELECT external_code,
                       REPLACE(REPLACE(REPLACE(cnpj, '.', ''), '/', ''), '-', '') clean_doc
                  FROM companies
                 WHERE tenant_id = ?
                   AND deleted_at IS NULL
                   AND cnpj IS NOT NULL
                   AND cnpj <> ''
           ) documents
       GROUP BY clean_doc
         HAVING total > 1
       ORDER BY total DESC
          LIMIT 20",
        [$tenantId]
    ),
    'paid_boletos_without_amount_sample' => auditRows(
        $pdo,
        "SELECT id, protocol, company_id, contribution_type_id, status, amount_original, amount_paid, paid_at
           FROM boletos
          WHERE tenant_id = ?
            AND status = 'paid'
            AND COALESCE(amount_paid, 0) <= 0
       ORDER BY id
          LIMIT 20",
        [$tenantId]
    ),
];

foreach ($checks as $name => $value) {
    echo '## ' . $name . PHP_EOL;
    echo json_encode($value, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL;
}
