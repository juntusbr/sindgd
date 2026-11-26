<?php

/**
 * Smoke test do CsvContributionImportService extraído na Fase 28C.
 *
 * Uso:
 *   php tasks/test_csv_contribution_import_service.php --tenant 9
 *
 * O teste usa transação e rollback. Ele valida preview/apply de tipos de
 * contribuição, vínculos e CCT/tabelas sem deixar dados persistidos.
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
use App\Services\CsvContributionImportService;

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

$pdo = null;

try {
    $pdo = Database::getInstance()->getConnection();
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->beginTransaction();

    $service = new CsvContributionImportService();
    $suffix = date('His') . random_int(100, 999);
    $typeName = "Tipo CSV Teste {$suffix}";
    $cnpj = '99' . str_pad((string) random_int(1, 999999999999), 12, '0', STR_PAD_LEFT);
    $bankAccountId = (int) $pdo->query('SELECT id FROM bank_accounts WHERE tenant_id = ' . (int) $tenantId . ' ORDER BY id ASC LIMIT 1')->fetchColumn();
    if ($bankAccountId <= 0) {
        throw new RuntimeException('Tenant sem conta bancária para validar tipos de contribuição.');
    }

    $pdo->prepare(
        'INSERT INTO companies (tenant_id, cnpj, razao_social, status, registered_at)
         VALUES (:tenant_id, :cnpj, :name, 1, CURDATE())'
    )->execute([
        'tenant_id' => $tenantId,
        'cnpj' => $cnpj,
        'name' => "Contribuinte CSV Teste {$suffix}",
    ]);

    $typeRows = [
        [
            '_line' => '2',
            'description' => $typeName,
            'periodicity' => 'single',
            'calculation_strategy' => 'fixed_by_size',
            'bank_account_id' => (string) $bankAccountId,
            'include_bank_fee' => 'sim',
            'fine_percent' => '1,50',
            'monthly_interest_percent' => '0,50',
            'instruction_1' => 'Instrucao teste',
            'is_required_for_certificate' => '1',
            'status' => '1',
        ],
        ['_line' => '3', 'description' => '', 'bank_account_id' => (string) $bankAccountId, 'status' => '1'],
        ['_line' => '4', 'description' => "Tipo Sem Conta {$suffix}", 'status' => '1'],
    ];
    $validatedTypes = $service->validate('tipos_contribuicao', $typeRows, $tenantId);
    assertTrue($validatedTypes[0]['action'] === 'create', 'Tipo de contribuição novo valida como create');
    assertTrue($validatedTypes[1]['action'] === 'reject', 'Tipo de contribuição sem descrição valida como reject');
    assertTrue($validatedTypes[2]['action'] === 'reject', 'Tipo de contribuição sem conta bancária valida como reject');

    $typeResult = $service->apply('tipos_contribuicao', $validatedTypes, $tenantId);
    assertTrue($typeResult === ['created' => 1, 'updated' => 0, 'skipped' => 2], 'Apply de tipos cria uma linha e ignora rejeitadas');

    $validatedExistingTypes = $service->validate('tipos_contribuicao', [$typeRows[0]], $tenantId);
    assertTrue($validatedExistingTypes[0]['action'] === 'update', 'Tipo existente na transação valida como update');

    $linkRows = [
        ['_line' => '2', 'cnpj' => $cnpj, 'contribution_type' => $typeName, 'status' => '1'],
        ['_line' => '3', 'cnpj' => '00000000000000', 'contribution_type' => $typeName, 'status' => '1'],
    ];
    $validatedLinks = $service->validate('vinculos_contribuicao', $linkRows, $tenantId);
    assertTrue($validatedLinks[0]['action'] === 'update', 'Vínculo válido valida como update/upsert');
    assertTrue($validatedLinks[1]['action'] === 'reject', 'Vínculo com contribuinte inexistente valida como reject');

    $linkResult = $service->apply('vinculos_contribuicao', $validatedLinks, $tenantId);
    assertTrue($linkResult === ['created' => 1, 'updated' => 0, 'skipped' => 1], 'Apply de vínculos cria uma linha e ignora rejeitada');

    $linkUpdateResult = $service->apply('vinculos_contribuicao', $validatedLinks, $tenantId);
    assertTrue($linkUpdateResult === ['created' => 0, 'updated' => 1, 'skipped' => 1], 'Apply repetido de vínculos atualiza linha existente');

    $rateRows = [
        [
            '_line' => '2',
            'contribution_type' => $typeName,
            'exercise_year' => '2026',
            'version' => '1',
            'range_start' => '0',
            'range_end' => '',
            'aliquot' => '0',
            'add_amount' => '0',
            'min_amount' => '123,45',
            'max_amount' => '',
            'decision_date' => '01/01/2026',
            'standard_due_date' => '31/01/2026',
            'row_description' => 'Linha teste',
            'status' => '1',
        ],
        ['_line' => '3', 'contribution_type' => $typeName, 'exercise_year' => '1900', 'status' => '1'],
    ];
    $validatedRates = $service->validate('cct_tabelas', $rateRows, $tenantId);
    assertTrue($validatedRates[0]['action'] === 'create', 'CCT nova valida como create');
    assertTrue($validatedRates[1]['action'] === 'reject', 'CCT com exercício inválido valida como reject');
    assertTrue(($validatedRates[0]['data']['standard_due_date'] ?? '') === '2026-01-31', 'Data da CCT é normalizada para ISO');

    $rateResult = $service->apply('cct_tabelas', $validatedRates, $tenantId);
    assertTrue($rateResult === ['created' => 1, 'updated' => 0, 'skipped' => 1], 'Apply de CCT cria uma linha e ignora rejeitada');

    $validatedExistingRates = $service->validate('cct_tabelas', [$rateRows[0]], $tenantId);
    assertTrue($validatedExistingRates[0]['action'] === 'update', 'CCT existente na transação valida como update');

    $pdo->rollBack();
    echo PHP_EOL . 'Smoke test de importação CSV de contribuições concluido para tenant ' . $tenantId . '.' . PHP_EOL;
    exit(0);
} catch (Throwable $exception) {
    if ($pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    fail($exception->getMessage());
}
