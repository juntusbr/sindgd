<?php

/**
 * Smoke test do CsvExportPresetRepository extraído na Fase 28C.
 *
 * Uso:
 *   php tasks/test_csv_export_preset_repository.php --tenant 9
 *
 * O teste usa transação e ROLLBACK. Ele valida listagem, criação, leitura de
 * colunas, atualização e inativação de presets de exportação CSV.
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
use App\Repositories\CsvExportPresetRepository;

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

$pdo = Database::getInstance()->getConnection();
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$repository = new CsvExportPresetRepository();
$name = 'Smoke Preset F28C ' . date('YmdHis') . '-' . bin2hex(random_bytes(3));
$type = 'contribuintes_legado';
$columns = ['CODIGO', 'NOME', 'CGC'];

try {
    $before = $repository->list($tenantId, $type);
    assertTrue(is_array($before), 'Listagem inicial retorna array');

    $pdo->beginTransaction();

    $id = $repository->save($tenantId, 1, null, $name, $type, $columns, 7);
    assertTrue($id >= 0, 'Preset pode ser salvo sem erro');

    $list = $repository->list($tenantId, $type);
    $created = null;
    foreach ($list as $row) {
        if (($row['name'] ?? '') === $name) {
            $created = $row;
            break;
        }
    }
    assertTrue($created !== null, 'Preset criado aparece na listagem filtrada');
    assertTrue(($created['columns'] ?? []) === $columns, 'Preset criado preserva colunas');
    assertTrue((int) ($created['sort_order'] ?? 0) === 7, 'Preset criado preserva ordenação');

    $createdId = (int) ($created['id'] ?? 0);
    $selectedColumns = $repository->columnsForPreset($tenantId, $createdId, $type);
    assertTrue($selectedColumns === $columns, 'columnsForPreset retorna colunas do preset ativo');

    $updatedColumns = ['NOME', 'EMAIL1'];
    $repository->save($tenantId, 1, $createdId, $name . ' Editado', $type, $updatedColumns, 2);
    $selectedColumns = $repository->columnsForPreset($tenantId, $createdId, $type);
    assertTrue($selectedColumns === $updatedColumns, 'Preset atualizado altera colunas');

    $repository->delete($tenantId, 1, $createdId);
    $selectedColumns = $repository->columnsForPreset($tenantId, $createdId, $type);
    assertTrue($selectedColumns === [], 'Preset inativado deixa de ser selecionável');

    $pdo->rollBack();

    $statement = $pdo->prepare('SELECT COUNT(*) FROM csv_export_presets WHERE tenant_id = :tenant_id AND name LIKE :name');
    $statement->execute(['tenant_id' => $tenantId, 'name' => $name . '%']);
    assertTrue((int) $statement->fetchColumn() === 0, 'Rollback remove preset de smoke test');

    echo PHP_EOL . 'Smoke test de presets CSV concluido para tenant ' . $tenantId . '.' . PHP_EOL;
    exit(0);
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    fail($exception->getMessage());
}
