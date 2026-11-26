<?php

/**
 * Smoke test do MasterDataRepository extraído na Fase 28.
 *
 * Uso:
 *   php tasks/test_master_data_repository.php --tenant 9
 *
 * O teste usa transação e rollback. Ele valida cidades, CNAEs,
 * regimes, portes e os helpers genéricos whitelistados de status/exclusão.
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
use App\Repositories\MasterDataRepository;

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

    $repository = new MasterDataRepository();
    $cityName = 'Cidade Smoke Fase 28 ' . random_int(1000, 9999);
    $codeIbge = (string) random_int(9000000, 9999999);

    $id = $repository->createCity($tenantId, $cityName, 'SP', $codeIbge, '14800-000');
    assertTrue($id > 0, 'CreateCity retorna ID válido');

    $created = $repository->find('cities', $tenantId, $id);
    assertTrue(is_array($created), 'Find encontra cidade criada');
    assertTrue(($created['name'] ?? '') === $cityName, 'Find retorna nome criado');
    assertTrue(($created['reference_zip_code'] ?? '') === '14800-000', 'Find retorna CEP formatado salvo');

    $list = $repository->listCities($tenantId);
    $listed = null;
    foreach ($list as $row) {
        if ((int) ($row['id'] ?? 0) === $id) {
            $listed = $row;
            break;
        }
    }
    assertTrue(is_array($listed), 'ListCities retorna cidade criada');

    $resolved = $repository->resolveCity($tenantId, $cityName, 'SP');
    assertTrue(is_array($resolved), 'ResolveCity encontra cidade ativa criada');
    assertTrue((int) ($resolved['id'] ?? 0) === $id, 'ResolveCity retorna ID correto');

    assertTrue($repository->updateCity($tenantId, $id, $cityName . ' Editada', 'SP', $codeIbge, '14801-000'), 'UpdateCity atualiza cidade do tenant');
    $updated = $repository->find('cities', $tenantId, $id);
    assertTrue(($updated['name'] ?? '') === $cityName . ' Editada', 'UpdateCity persiste nome editado');
    assertTrue(($updated['reference_zip_code'] ?? '') === '14801-000', 'UpdateCity persiste CEP editado');

    assertTrue($repository->setStatus('cities', $tenantId, $id, 0), 'SetStatus altera status em tabela permitida');
    assertTrue($repository->resolveCity($tenantId, $cityName . ' Editada', 'SP') === null, 'ResolveCity ignora cidade inativa');

    assertTrue(!$repository->setStatus('cities', $tenantId + 9999, $id, 1), 'SetStatus não atravessa tenant');

    $blockedInvalidTable = false;
    try {
        $repository->find('tenants', $tenantId, $id);
    } catch (RuntimeException) {
        $blockedInvalidTable = true;
    }
    assertTrue($blockedInvalidTable, 'Repository bloqueia tabela fora da whitelist');

    assertTrue($repository->delete('cities', $tenantId, $id), 'Delete remove cidade criada dentro da transação');
    assertTrue($repository->find('cities', $tenantId, $id) === null, 'Find não retorna cidade removida');

    $activityCode = '98.76-5-43';
    $activityId = $repository->createActivity($tenantId, $activityCode, 'Atividade Smoke Fase 28');
    assertTrue($activityId > 0, 'CreateActivity retorna ID válido');

    $activity = $repository->resolveActivity($tenantId, $activityCode);
    assertTrue(is_array($activity), 'ResolveActivity encontra CNAE ativo criado');
    assertTrue((int) ($activity['id'] ?? 0) === $activityId, 'ResolveActivity retorna ID correto');

    assertTrue($repository->updateActivity($tenantId, $activityId, $activityCode, 'Atividade Smoke Editada'), 'UpdateActivity atualiza CNAE do tenant');
    $activityUpdated = $repository->find('activities', $tenantId, $activityId);
    assertTrue(($activityUpdated['description'] ?? '') === 'Atividade Smoke Editada', 'UpdateActivity persiste descrição');

    $activities = $repository->listActivities($tenantId);
    assertTrue(count(array_filter($activities, static fn (array $row): bool => (int) ($row['id'] ?? 0) === $activityId)) === 1, 'ListActivities retorna CNAE criado');

    $regimeId = $repository->createRegime($tenantId, 'Regime Smoke Fase 28');
    assertTrue($regimeId > 0, 'CreateRegime retorna ID válido');
    assertTrue($repository->updateRegime($tenantId, $regimeId, 'Regime Smoke Editado'), 'UpdateRegime atualiza regime do tenant');
    $regime = $repository->find('regimes', $tenantId, $regimeId);
    assertTrue(($regime['name'] ?? '') === 'Regime Smoke Editado', 'UpdateRegime persiste nome');

    $regimes = $repository->listRegimes($tenantId);
    assertTrue(count(array_filter($regimes, static fn (array $row): bool => (int) ($row['id'] ?? 0) === $regimeId)) === 1, 'ListRegimes retorna regime criado');

    $sizeId = $repository->createCompanySize($tenantId, 'SMK28', 'Porte Smoke Fase 28');
    assertTrue($sizeId > 0, 'CreateCompanySize retorna ID válido');
    assertTrue($repository->updateCompanySize($tenantId, $sizeId, 'SMK28E', 'Porte Smoke Editado'), 'UpdateCompanySize atualiza porte do tenant');
    $size = $repository->resolveCompanySize($tenantId, ['SMK28E']);
    assertTrue(is_array($size), 'ResolveCompanySize encontra porte ativo criado');
    assertTrue((int) ($size['id'] ?? 0) === $sizeId, 'ResolveCompanySize retorna ID correto');

    $sizes = $repository->listCompanySizes($tenantId);
    assertTrue(count(array_filter($sizes, static fn (array $row): bool => (int) ($row['id'] ?? 0) === $sizeId)) === 1, 'ListCompanySizes retorna porte criado');

    $pdo->rollBack();
    echo PHP_EOL . 'Smoke test de cadastros base concluido para tenant ' . $tenantId . '.' . PHP_EOL;
    exit(0);
} catch (Throwable $exception) {
    if ($pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    fail($exception->getMessage());
}
