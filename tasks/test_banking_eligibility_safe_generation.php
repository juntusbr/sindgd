<?php

/**
 * Smoke test da elegibilidade bancária e geração segura.
 *
 * Uso:
 *   php tasks/test_banking_eligibility_safe_generation.php --tenant 9
 *
 * Não chama APIs bancárias externas e não deixa dados persistidos: qualquer
 * atualização de flags e registros sintéticos de job/boleto acontece dentro de
 * transação com rollback.
 */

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
    fwrite(STDERR, "vendor/autoload.php nao encontrado.\n");
    exit(1);
}
require $autoload;

use App\Core\Database;
use App\Services\BankingEligibilityService;
use App\Services\BoletoApiRegistrationJobService;
use App\Services\CompanyBankingReadinessService;

$tenantId = 9;
foreach ($argv as $i => $arg) {
    if ($arg === '--tenant' && isset($argv[$i + 1]) && ctype_digit((string) $argv[$i + 1])) {
        $tenantId = (int) $argv[$i + 1];
    }
}

function pass(string $message): void
{
    echo '[PASS] ' . $message . PHP_EOL;
}

function fail(string $message): never
{
    fwrite(STDERR, '[FAIL] ' . $message . PHP_EOL);
    exit(1);
}

function assertTrue(bool $condition, string $message): void
{
    if (!$condition) {
        fail($message);
    }

    pass($message);
}

function flagsFromDbValue(mixed $value): array
{
    $decoded = is_string($value) ? json_decode($value, true) : [];
    if (!is_array($decoded)) {
        return [];
    }

    if (array_is_list($decoded)) {
        return array_values(array_map('strval', $decoded));
    }

    $flags = [];
    foreach ($decoded as $flag => $enabled) {
        if ($enabled) {
            $flags[] = (string) $flag;
        }
    }

    return $flags;
}

try {
    $pdo = Database::getInstance()->getConnection();
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    $typeStmt = $pdo->prepare(
        'SELECT contribution_types.id, contribution_types.description, contribution_types.bank_account_id
         FROM contribution_types
         INNER JOIN bank_accounts ON bank_accounts.id = contribution_types.bank_account_id
            AND bank_accounts.tenant_id = contribution_types.tenant_id
         INNER JOIN bank_branches ON bank_branches.id = bank_accounts.branch_id
            AND bank_branches.tenant_id = bank_accounts.tenant_id
         INNER JOIN banks ON banks.id = bank_branches.bank_id
            AND banks.tenant_id = bank_branches.tenant_id
         WHERE contribution_types.tenant_id = :tenant_id
            AND contribution_types.status = 1
            AND banks.code_febraban = "756"
         ORDER BY contribution_types.id ASC
         LIMIT 1'
    );
    $typeStmt->execute(['tenant_id' => $tenantId]);
    $type = $typeStmt->fetch(PDO::FETCH_ASSOC);
    assertTrue($type !== false, "Tenant {$tenantId} possui tipo de contribuição Sicoob para teste");

    $companyStmt = $pdo->prepare(
        'SELECT companies.id, companies.razao_social, companies.cnpj,
                companies.address, companies.number, companies.district, companies.zip_code,
                companies.city_id, companies.capital_social,
                cities.name AS city_name, cities.uf AS city_uf,
                activities.cnae_code AS activity_code
         FROM companies
         INNER JOIN company_contribution_types
            ON company_contribution_types.company_id = companies.id
           AND company_contribution_types.tenant_id = companies.tenant_id
           AND company_contribution_types.contribution_type_id = :type_id
           AND company_contribution_types.status = 1
         LEFT JOIN cities ON cities.id = companies.city_id
            AND cities.tenant_id = companies.tenant_id
         LEFT JOIN activities ON activities.id = companies.main_activity_id
            AND activities.tenant_id = companies.tenant_id
         WHERE companies.tenant_id = :tenant_id
            AND companies.deleted_at IS NULL
         ORDER BY companies.id ASC'
    );
    $companyStmt->execute([
        'tenant_id' => $tenantId,
        'type_id' => (int) $type['id'],
    ]);
    $companies = $companyStmt->fetchAll(PDO::FETCH_ASSOC);
    assertTrue(count($companies) >= 2, 'Tenant de teste possui contribuintes suficientes para cenários válido/inválido');

    $eligibility = new BankingEligibilityService();
    $validCompany = null;
    $invalidCompany = null;
    foreach ($companies as $company) {
        $issues = $eligibility->validate(BankingEligibilityService::PROVIDER_SICOOB_API, $company);
        if ($issues === [] && $validCompany === null) {
            $validCompany = $company;
        }
        if ($issues !== [] && $invalidCompany === null) {
            $invalidCompany = $company + ['_issues' => $issues];
        }
    }

    assertTrue($validCompany !== null, 'Sicoob API: encontrou contribuinte válido localmente');
    assertTrue($invalidCompany !== null, 'Sicoob API: encontrou contribuinte inválido localmente');
    assertTrue(
        count($invalidCompany['_issues']) >= 1,
        'Sicoob API: inválido retorna lista de motivos'
    );

    $sitcsAccount = [
        'bank_code_febraban' => '104',
        'caixa_sitcs_payment_type' => 'range',
        'caixa_sitcs_min_amount' => 1.00,
        'caixa_sitcs_max_amount' => 1000000.00,
    ];
    $sitcsValidIssues = $eligibility->validate(
        BankingEligibilityService::PROVIDER_CAIXA_SITCS,
        $validCompany,
        $sitcsAccount,
        2034,
        '2034-06-30',
        ['amount' => 150.00]
    );
    $sitcsInvalidIssues = $eligibility->validate(
        BankingEligibilityService::PROVIDER_CAIXA_SITCS,
        $invalidCompany,
        $sitcsAccount,
        2034,
        '2034-06-30',
        ['amount' => 150.00]
    );
    assertTrue($sitcsValidIssues === [], 'Caixa SITCS: contribuinte válido passa na pré-validação local');
    assertTrue($sitcsInvalidIssues !== [], 'Caixa SITCS: contribuinte inválido retorna motivos preventivos');

    $pdo->beginTransaction();
    try {
        $issuesByCompany = [
            (int) $validCompany['id'] => [],
            (int) $invalidCompany['id'] => $invalidCompany['_issues'],
        ];
        $eligibility->syncQualityFlags(
            $pdo,
            $tenantId,
            BankingEligibilityService::PROVIDER_SICOOB_API,
            [$validCompany, $invalidCompany],
            $issuesByCompany
        );

        $flagsStmt = $pdo->prepare('SELECT quality_flags FROM companies WHERE id = :id AND tenant_id = :tenant_id');
        $flagsStmt->execute(['id' => (int) $invalidCompany['id'], 'tenant_id' => $tenantId]);
        $invalidFlags = flagsFromDbValue($flagsStmt->fetchColumn());
        assertTrue(
            in_array(CompanyBankingReadinessService::FLAG_BANK_BOLETO_INVALID, $invalidFlags, true),
            'Sicoob API: flags de inelegibilidade são persistidas'
        );

        $sitcsIssuesByCompany = [
            (int) $validCompany['id'] => [],
            (int) $invalidCompany['id'] => $sitcsInvalidIssues,
        ];
        $eligibility->syncQualityFlags(
            $pdo,
            $tenantId,
            BankingEligibilityService::PROVIDER_CAIXA_SITCS,
            [$validCompany, $invalidCompany],
            $sitcsIssuesByCompany
        );
        $flagsStmt->execute(['id' => (int) $invalidCompany['id'], 'tenant_id' => $tenantId]);
        $sitcsFlags = flagsFromDbValue($flagsStmt->fetchColumn());
        assertTrue(
            in_array(BankingEligibilityService::FLAG_SITCS_INVALID, $sitcsFlags, true),
            'Caixa SITCS: flags de inelegibilidade são persistidas'
        );

        $batchId = insertSyntheticBatch($pdo, $tenantId, (int) $type['id']);
        $boletoIds = [];
        for ($i = 0; $i < 3; $i++) {
            $boletoIds[] = insertSyntheticBoleto(
                $pdo,
                $tenantId,
                $batchId,
                (int) $validCompany['id'],
                (int) $type['id'],
                (int) $type['bank_account_id'],
                'SAFE-GEN-' . date('YmdHis') . '-' . $i
            );
        }

        $jobId = insertSyntheticJob($pdo, $tenantId, $batchId, (int) $type['id'], (int) $type['bank_account_id']);
        insertSyntheticJobItem($pdo, $tenantId, $jobId, (int) $validCompany['id'], $boletoIds[0], 'pending', null);
        insertSyntheticJobItem($pdo, $tenantId, $jobId, (int) $validCompany['id'], $boletoIds[1], 'registered', null);
        insertSyntheticJobItem($pdo, $tenantId, $jobId, (int) $validCompany['id'], $boletoIds[2], 'error', 'Erro sintético de validação');

        $status = (new BoletoApiRegistrationJobService())->status($tenantId, $jobId);
        assertTrue(is_array($status), 'Sicoob API async: endpoint de status retorna estrutura');
        assertTrue((int) $status['total'] === 3, 'Sicoob API async: total do job correto');
        assertTrue((int) $status['registered'] === 1, 'Sicoob API async: contador de registrados correto');
        assertTrue((int) $status['errors'] === 1, 'Sicoob API async: contador de erros correto');
        assertTrue((int) $status['pending'] === 1, 'Sicoob API async: contador de pendentes correto');
        assertTrue(count($status['error_items'] ?? []) === 1, 'Sicoob API async: erros retornam com item rastreável');
    } finally {
        $pdo->rollBack();
    }

    pass('Rollback executado: nenhum boleto, job ou flag do teste ficou persistido');
    pass('Teste concluído no tenant ' . $tenantId);
} catch (Throwable $exception) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    fail($exception->getMessage());
}

function insertSyntheticBatch(PDO $pdo, int $tenantId, int $typeId): int
{
    $stmt = $pdo->prepare(
        'INSERT INTO billing_batches
            (tenant_id, contribution_type_id, exercise_year, due_date, total_boletos, total_amount)
         VALUES
            (:tenant_id, :type_id, 2034, "2034-06-30", 3, 450.00)'
    );
    $stmt->execute(['tenant_id' => $tenantId, 'type_id' => $typeId]);

    return (int) $pdo->lastInsertId();
}

function insertSyntheticBoleto(
    PDO $pdo,
    int $tenantId,
    int $batchId,
    int $companyId,
    int $typeId,
    int $accountId,
    string $protocol
): int {
    $stmt = $pdo->prepare(
        'INSERT INTO boletos
            (tenant_id, billing_batch_id, company_id, contribution_type_id, contribution_rate_id,
             bank_account_id, exercise_year, protocol, due_date, amount_original, total_due_amount, status)
         VALUES
            (:tenant_id, :batch_id, :company_id, :type_id, NULL,
             :account_id, 2034, :protocol, "2034-06-30", 150.00, 150.00, "open")'
    );
    $stmt->execute([
        'tenant_id' => $tenantId,
        'batch_id' => $batchId,
        'company_id' => $companyId,
        'type_id' => $typeId,
        'account_id' => $accountId,
        'protocol' => $protocol,
    ]);

    return (int) $pdo->lastInsertId();
}

function insertSyntheticJob(PDO $pdo, int $tenantId, int $batchId, int $typeId, int $accountId): int
{
    $stmt = $pdo->prepare(
        'INSERT INTO boleto_generation_jobs
            (tenant_id, billing_batch_id, contribution_type_id, bank_account_id,
             exercise_year, due_date, registration_mode, provider, status,
             total_candidates, total_valid, total_generated, total_amount)
         VALUES
            (:tenant_id, :batch_id, :type_id, :account_id,
             2034, "2034-06-30", "api", "sicoob_api", "processing",
             3, 3, 3, 450.00)'
    );
    $stmt->execute([
        'tenant_id' => $tenantId,
        'batch_id' => $batchId,
        'type_id' => $typeId,
        'account_id' => $accountId,
    ]);

    return (int) $pdo->lastInsertId();
}

function insertSyntheticJobItem(
    PDO $pdo,
    int $tenantId,
    int $jobId,
    int $companyId,
    int $boletoId,
    string $status,
    ?string $error
): void {
    $stmt = $pdo->prepare(
        'INSERT INTO boleto_generation_job_items
            (tenant_id, job_id, company_id, boleto_id, status, amount, due_date, error_message)
         VALUES
            (:tenant_id, :job_id, :company_id, :boleto_id, :status, 150.00, "2034-06-30", :error_message)'
    );
    $stmt->execute([
        'tenant_id' => $tenantId,
        'job_id' => $jobId,
        'company_id' => $companyId,
        'boleto_id' => $boletoId,
        'status' => $status,
        'error_message' => $error,
    ]);
}
