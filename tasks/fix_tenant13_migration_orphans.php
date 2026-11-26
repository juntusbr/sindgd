<?php

declare(strict_types=1);

use App\Core\Database;

/**
 * One-off, idempotent migration correction for tenant 13.
 *
 * Legacy company code 23050 is active in SCVA and has accountant code 1 plus
 * both contribution flags enabled. It was imported with a synthetic document,
 * but missed the accountant/contribution links during the legacy sanitation
 * path. This script restores only those links.
 */

$root = dirname(__DIR__);

require $root . '/vendor/autoload.php';

$envFile = $root . '/.env';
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

$pdo = Database::getInstance()->getConnection();
$pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

$tenantId = 13;
$companyExternalCode = '23050';
$accountantExternalCode = '1';
$contributionTypeNames = ['Contribuição Patronal', 'Contribuição Sindical'];

$companyStmt = $pdo->prepare(
    'SELECT id, id_contador FROM companies WHERE tenant_id = :tenant_id AND external_code = :external_code LIMIT 1'
);
$companyStmt->execute([':tenant_id' => $tenantId, ':external_code' => $companyExternalCode]);
$company = $companyStmt->fetch();

if (!$company) {
    fwrite(STDERR, "Company external_code {$companyExternalCode} not found\n");
    exit(1);
}

$accountantStmt = $pdo->prepare(
    'SELECT id FROM accountants WHERE tenant_id = :tenant_id AND external_code = :external_code AND deleted_at IS NULL LIMIT 1'
);
$accountantStmt->execute([':tenant_id' => $tenantId, ':external_code' => $accountantExternalCode]);
$accountant = $accountantStmt->fetch();

if (!$accountant) {
    fwrite(STDERR, "Accountant external_code {$accountantExternalCode} not found\n");
    exit(1);
}

$typePlaceholders = implode(',', array_fill(0, count($contributionTypeNames), '?'));
$typesStmt = $pdo->prepare(
    "SELECT id, description FROM contribution_types WHERE tenant_id = ? AND description IN ({$typePlaceholders})"
);
$typesStmt->execute(array_merge([$tenantId], $contributionTypeNames));
$types = $typesStmt->fetchAll();

if (count($types) !== count($contributionTypeNames)) {
    fwrite(STDERR, "Expected contribution types not found\n");
    exit(1);
}

$pdo->beginTransaction();

$linkedAccountant = 0;
if (empty($company['id_contador'])) {
    $updateCompany = $pdo->prepare(
        'UPDATE companies SET id_contador = :accountant_id, updated_at = NOW() WHERE tenant_id = :tenant_id AND id = :company_id'
    );
    $updateCompany->execute([
        ':accountant_id' => (int) $accountant['id'],
        ':tenant_id' => $tenantId,
        ':company_id' => (int) $company['id'],
    ]);
    $linkedAccountant = $updateCompany->rowCount();
}

$createdLinks = 0;
foreach ($types as $type) {
    $exists = $pdo->prepare(
        'SELECT COUNT(*) FROM company_contribution_types WHERE tenant_id = :tenant_id AND company_id = :company_id AND contribution_type_id = :type_id'
    );
    $exists->execute([
        ':tenant_id' => $tenantId,
        ':company_id' => (int) $company['id'],
        ':type_id' => (int) $type['id'],
    ]);

    if ((int) $exists->fetchColumn() > 0) {
        continue;
    }

    $insert = $pdo->prepare(
        'INSERT INTO company_contribution_types (tenant_id, company_id, contribution_type_id, status, created_at, updated_at)
         VALUES (:tenant_id, :company_id, :type_id, 1, NOW(), NOW())'
    );
    $insert->execute([
        ':tenant_id' => $tenantId,
        ':company_id' => (int) $company['id'],
        ':type_id' => (int) $type['id'],
    ]);
    $createdLinks++;
}

$pdo->commit();

echo json_encode([
    'tenant_id' => $tenantId,
    'company_external_code' => $companyExternalCode,
    'company_id' => (int) $company['id'],
    'accountant_external_code' => $accountantExternalCode,
    'accountant_id' => (int) $accountant['id'],
    'accountant_linked' => $linkedAccountant,
    'contribution_links_created' => $createdLinks,
], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . PHP_EOL;
