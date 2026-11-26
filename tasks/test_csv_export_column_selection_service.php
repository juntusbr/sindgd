<?php

/**
 * Smoke test do CsvExportColumnSelectionService extraído na Fase 28C.
 *
 * Uso:
 *   php tasks/test_csv_export_column_selection_service.php
 */

declare(strict_types=1);

define('BASE_PATH', dirname(__DIR__));

$autoload = BASE_PATH . '/vendor/autoload.php';
if (!is_file($autoload)) {
    fwrite(STDERR, "vendor/autoload.php nao encontrado.\n");
    exit(1);
}
require $autoload;

use App\Services\CsvExportColumnSelectionService;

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

$service = new CsvExportColumnSelectionService();
$headers = ['CODIGO', 'NOME', 'CGC', 'EMAIL1'];
$rows = [
    ['1', 'Empresa A', '00.000.000/0001-00', 'a@example.test'],
    ['2', 'Empresa B', '00.000.000/0002-00', 'b@example.test'],
];

[$filteredHeaders, $filteredRows] = $service->apply(9, 'contribuintes_legado', $headers, $rows, [
    'columns' => ['NOME', 'EMAIL1'],
]);
assertTrue($filteredHeaders === ['NOME', 'EMAIL1'], 'Filtro por array preserva colunas solicitadas');
assertTrue($filteredRows[0] === ['Empresa A', 'a@example.test'], 'Filtro por array preserva valores correspondentes');

[$filteredHeaders, $filteredRows] = $service->apply(9, 'contribuintes_legado', $headers, $rows, [
    'columns' => 'CODIGO, CGC',
]);
assertTrue($filteredHeaders === ['CODIGO', 'CGC'], 'Filtro por string CSV preserva colunas solicitadas');
assertTrue($filteredRows[1] === ['2', '00.000.000/0002-00'], 'Filtro por string CSV preserva valores correspondentes');

[$sameHeaders, $sameRows] = $service->apply(9, 'contribuintes_legado', $headers, $rows, [
    'columns' => ['INEXISTENTE'],
]);
assertTrue($sameHeaders === $headers && $sameRows === $rows, 'Coluna inexistente mantém exportação original');

[$sameHeaders, $sameRows] = $service->apply(9, 'contribuintes_legado', $headers, $rows, []);
assertTrue($sameHeaders === $headers && $sameRows === $rows, 'Sem seleção mantém exportação original');

echo PHP_EOL . 'Smoke test de seleção de colunas CSV concluido.' . PHP_EOL;
