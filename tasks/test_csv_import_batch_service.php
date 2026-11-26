<?php

/**
 * Smoke test do CsvImportBatchService extraído na Fase 28C.
 *
 * Uso:
 *   php tasks/test_csv_import_batch_service.php
 */

declare(strict_types=1);

define('BASE_PATH', dirname(__DIR__));

$autoload = BASE_PATH . '/vendor/autoload.php';
if (!is_file($autoload)) {
    fwrite(STDERR, "vendor/autoload.php nao encontrado.\n");
    exit(1);
}
require $autoload;

use App\Services\CsvImportBatchService;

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

$baseDir = sys_get_temp_dir() . '/sindg_csv_batch_test_' . bin2hex(random_bytes(4));
$service = new CsvImportBatchService($baseDir);
$tenantId = 900001;

try {
    $rows = [
        ['action' => 'create', 'warnings' => [], 'quality_flags' => []],
        ['action' => 'update', 'warnings' => ['Aviso'], 'quality_flags' => ['pending']],
        ['action' => 'reject', 'warnings' => [], 'quality_flags' => []],
    ];

    $summary = $service->summarize($rows);
    assertTrue($summary === ['total' => 3, 'to_create' => 1, 'to_update' => 1, 'rejected' => 1, 'warnings' => 1, 'pending' => 1], 'Resumo do batch preserva contadores esperados');

    $token = $service->save($tenantId, 'contribuintes', $rows);
    assertTrue(preg_match('/^[a-f0-9]{32}$/', $token) === 1, 'Token gerado tem formato esperado');

    $loaded = $service->load($tenantId, $token);
    assertTrue(is_array($loaded), 'Batch salvo pode ser carregado pelo mesmo tenant');
    assertTrue(($loaded['type'] ?? '') === 'contribuintes', 'Batch preserva tipo de importação');
    assertTrue(count((array) ($loaded['rows'] ?? [])) === 3, 'Batch preserva linhas validadas');

    $otherTenant = $service->load($tenantId + 1, $token);
    assertTrue($otherTenant === null, 'Token não carrega em outro tenant');

    $service->delete($tenantId, $token);
    assertTrue($service->load($tenantId, $token) === null, 'Token removido deixa de carregar');

    echo PHP_EOL . 'Smoke test de batch CSV concluido.' . PHP_EOL;
    exit(0);
} catch (Throwable $exception) {
    fail($exception->getMessage());
} finally {
    if (is_dir($baseDir . '/' . $tenantId)) {
        foreach (glob($baseDir . '/' . $tenantId . '/*.json') ?: [] as $file) {
            unlink($file);
        }
        rmdir($baseDir . '/' . $tenantId);
    }
    if (is_dir($baseDir)) {
        rmdir($baseDir);
    }
}
