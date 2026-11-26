<?php

/**
 * Smoke test do CsvMasterDataImportService extraído na Fase 28C.
 *
 * Uso:
 *   php tasks/test_csv_master_data_import_service.php --tenant 9
 *
 * O teste usa transação e rollback. Ele valida preview/apply de cadastros base
 * sem deixar cidades, CNAEs, regimes ou portes persistidos.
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
use App\Services\CsvMasterDataImportService;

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

    $service = new CsvMasterDataImportService();
    $suffix = date('His') . random_int(100, 999);

    $cityRows = [
        ['_line' => '2', 'name' => "Cidade Teste {$suffix}", 'uf' => 'SP', 'code_ibge' => substr("99{$suffix}", 0, 7), 'status' => '1'],
        ['_line' => '3', 'name' => '', 'uf' => 'SP', 'code_ibge' => '', 'status' => '1'],
    ];
    $validatedCities = $service->validate('cidades', $cityRows, $tenantId);
    assertTrue($validatedCities[0]['action'] === 'create', 'Cidade nova valida como create');
    assertTrue($validatedCities[1]['action'] === 'reject', 'Cidade sem nome valida como reject');

    $cityResult = $service->apply('cidades', $validatedCities, $tenantId);
    assertTrue($cityResult === ['created' => 1, 'updated' => 0, 'skipped' => 1], 'Apply de cidades cria uma linha e ignora rejeitada');

    $validatedExistingCity = $service->validate('cidades', [$cityRows[0]], $tenantId);
    assertTrue($validatedExistingCity[0]['action'] === 'update', 'Cidade existente na transação valida como update');

    $activityRows = [
        ['_line' => '2', 'cnae_code' => substr("99{$suffix}", 0, 10), 'description' => 'CNAE Teste', 'status' => '1'],
        ['_line' => '3', 'cnae_code' => '', 'description' => 'Sem código', 'status' => '1'],
    ];
    $validatedActivities = $service->validate('cnaes', $activityRows, $tenantId);
    assertTrue($validatedActivities[0]['action'] === 'create', 'CNAE novo valida como create');
    assertTrue($validatedActivities[1]['action'] === 'reject', 'CNAE sem código valida como reject');
    $activityResult = $service->apply('cnaes', $validatedActivities, $tenantId);
    assertTrue($activityResult === ['created' => 1, 'updated' => 0, 'skipped' => 1], 'Apply de CNAEs cria uma linha e ignora rejeitada');

    $regimeRows = [
        ['_line' => '2', 'name' => "Regime Teste {$suffix}", 'code' => "RT{$suffix}", 'status' => '1'],
    ];
    $validatedRegimes = $service->validate('regimes', $regimeRows, $tenantId);
    assertTrue($validatedRegimes[0]['action'] === 'create', 'Regime novo valida como create');
    $regimeResult = $service->apply('regimes', $validatedRegimes, $tenantId);
    assertTrue($regimeResult === ['created' => 1, 'updated' => 0, 'skipped' => 0], 'Apply de regimes cria uma linha');

    $sizeRows = [
        ['_line' => '2', 'name' => "Porte Teste {$suffix}", 'acronym' => 'pt', 'status' => '1'],
    ];
    $validatedSizes = $service->validate('portes', $sizeRows, $tenantId);
    assertTrue($validatedSizes[0]['action'] === 'create', 'Porte novo valida como create');
    assertTrue(($validatedSizes[0]['data']['acronym'] ?? '') === 'PT', 'Sigla de porte é normalizada para maiúsculas');
    $sizeResult = $service->apply('portes', $validatedSizes, $tenantId);
    assertTrue($sizeResult === ['created' => 1, 'updated' => 0, 'skipped' => 0], 'Apply de portes cria uma linha');

    $pdo->rollBack();
    echo PHP_EOL . 'Smoke test de importação CSV de cadastros base concluido para tenant ' . $tenantId . '.' . PHP_EOL;
    exit(0);
} catch (Throwable $exception) {
    if ($pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    fail($exception->getMessage());
}
