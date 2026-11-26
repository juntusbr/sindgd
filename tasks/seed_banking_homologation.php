<?php

declare(strict_types=1);

define('BASE_PATH', dirname(__DIR__));

$_envFile = BASE_PATH . '/.env';
if (is_file($_envFile)) {
    $parsed = parse_ini_file($_envFile, false, INI_SCANNER_RAW);
    if (is_array($parsed)) {
        foreach ($parsed as $key => $value) {
            if (getenv((string) $key) === false) {
                putenv("{$key}={$value}");
            }
        }
    }
}
unset($_envFile, $parsed, $key, $value);

$autoload = BASE_PATH . '/vendor/autoload.php';
if (!is_file($autoload)) {
    fwrite(STDERR, "vendor/autoload.php não encontrado.\n");
    exit(1);
}
require $autoload;

$tenantId = 9;
$companySizeId = 9;
$exerciseYear = (int) ($argv[1] ?? 2027);

$cfg = require BASE_PATH . '/config/database.php';
$pdo = new PDO(
    "mysql:host={$cfg['host']};dbname={$cfg['database']};charset={$cfg['charset']}",
    $cfg['username'],
    $cfg['password'],
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
);

$companyStatement = $pdo->prepare('SELECT id FROM companies WHERE tenant_id = :tenant_id AND cnpj = :cnpj LIMIT 1');
$companyStatement->execute(['tenant_id' => $tenantId, 'cnpj' => '74.910.037/0001-93']);
$companyId = (int) ($companyStatement->fetchColumn() ?: 0);

if ($companyId === 0) {
    $reference = $pdo->query(
        'SELECT city_id, main_activity_id, regime_id, company_size_id
         FROM companies
         WHERE tenant_id = 9 AND city_id IS NOT NULL AND main_activity_id IS NOT NULL
         ORDER BY status DESC, id DESC
         LIMIT 1'
    )->fetch(PDO::FETCH_ASSOC);

    if ($reference === false) {
        fwrite(STDERR, "Nenhum contribuinte de referência encontrado para tenant 9.\n");
        exit(1);
    }

    $insertCompany = $pdo->prepare(
        'INSERT INTO companies
            (tenant_id, razao_social, nome_fantasia, cnpj, status, capital_social,
             city_id, main_activity_id, regime_id, company_size_id, registered_at)
         VALUES
            (:tenant_id, "TECIDOS FARIA DUARTE", "TECIDOS FARIA DUARTE",
             "74.910.037/0001-93", 1, 7200000.00,
             :city_id, :main_activity_id, :regime_id, :company_size_id, CURDATE())'
    );
    $insertCompany->execute([
        'tenant_id' => $tenantId,
        'city_id' => (int) $reference['city_id'],
        'main_activity_id' => (int) $reference['main_activity_id'],
        'regime_id' => (int) $reference['regime_id'],
        'company_size_id' => (int) $reference['company_size_id'],
    ]);
    $companyId = (int) $pdo->lastInsertId();
    $companySizeId = (int) $reference['company_size_id'];
} else {
    $sizeStatement = $pdo->prepare('SELECT company_size_id FROM companies WHERE id = :id AND tenant_id = :tenant_id');
    $sizeStatement->execute(['id' => $companyId, 'tenant_id' => $tenantId]);
    $companySizeId = (int) ($sizeStatement->fetchColumn() ?: $companySizeId);
}

$definitions = [
    ['description' => 'HOMOLOGACAO API SICOOB', 'bank_account_id' => 5],
    ['description' => 'HOMOLOGACAO API BB', 'bank_account_id' => 6],
];

foreach ($definitions as $definition) {
    $description = $definition['description'];
    $bankAccountId = (int) $definition['bank_account_id'];

    $minimumSequence = 700000 + (int) date('His');
    $pdo->prepare(
        'UPDATE bank_accounts
         SET next_boleto_number = GREATEST(next_boleto_number, :minimum_sequence)
         WHERE id = :id AND tenant_id = :tenant_id'
    )->execute([
        'minimum_sequence' => $minimumSequence,
        'id' => $bankAccountId,
        'tenant_id' => $tenantId,
    ]);

    $selectType = $pdo->prepare(
        'SELECT id FROM contribution_types WHERE tenant_id = :tenant_id AND description = :description LIMIT 1'
    );
    $selectType->execute(['tenant_id' => $tenantId, 'description' => $description]);
    $typeId = (int) ($selectType->fetchColumn() ?: 0);

    if ($typeId === 0) {
        $insertType = $pdo->prepare(
            'INSERT INTO contribution_types
                (tenant_id, description, bank_account_id, periodicity, calculation_strategy,
                 include_bank_fee, fine_percent, monthly_interest_percent,
                 is_required_for_certificate, status)
             VALUES
                (:tenant_id, :description, :bank_account_id, "annual", "fixed_by_size",
                 0, 2.000000, 1.000000, 0, 1)'
        );
        $insertType->execute([
            'tenant_id' => $tenantId,
            'description' => $description,
            'bank_account_id' => $bankAccountId,
        ]);
        $typeId = (int) $pdo->lastInsertId();
    }

    $selectRate = $pdo->prepare(
        'SELECT id
         FROM contribution_rates
         WHERE tenant_id = :tenant_id
           AND contribution_type_id = :type_id
           AND company_size_id = :company_size_id
           AND exercise_year = :exercise_year
           AND version = 1
         LIMIT 1'
    );
    $selectRate->execute([
        'tenant_id' => $tenantId,
        'type_id' => $typeId,
        'company_size_id' => $companySizeId,
        'exercise_year' => $exerciseYear,
    ]);

    if (!$selectRate->fetchColumn()) {
        $insertRate = $pdo->prepare(
            'INSERT INTO contribution_rates
                (tenant_id, contribution_type_id, company_size_id, exercise_year,
                 range_start, range_end, aliquot, add_amount, min_amount, max_amount,
                 version, decision_date, standard_due_date, row_description, status)
             VALUES
                (:tenant_id, :type_id, :company_size_id, :exercise_year,
                 0.00, NULL, 0.000000, 150.00, 0.00, NULL,
                 1, CURDATE(), :standard_due_date, "Homologacao API", 1)'
        );
        $insertRate->execute([
            'tenant_id' => $tenantId,
            'type_id' => $typeId,
            'company_size_id' => $companySizeId,
            'exercise_year' => $exerciseYear,
            'standard_due_date' => $exerciseYear . '-06-30',
        ]);
    }

    $link = $pdo->prepare(
        'INSERT INTO company_contribution_types
            (tenant_id, company_id, contribution_type_id, status)
         VALUES
            (:tenant_id, :company_id, :type_id, 1)
         ON DUPLICATE KEY UPDATE status = 1'
    );
    $link->execute([
        'tenant_id' => $tenantId,
        'company_id' => $companyId,
        'type_id' => $typeId,
    ]);

    echo "{$description}: type_id={$typeId}, bank_account_id={$bankAccountId}, company_id={$companyId}, year={$exerciseYear}\n";
}
