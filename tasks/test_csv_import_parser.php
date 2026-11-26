<?php

/**
 * Smoke test do CsvImportParser extraído na Fase 28C.
 *
 * Uso:
 *   php tasks/test_csv_import_parser.php
 *
 * O teste não acessa banco. Ele valida parsing, normalização de cabeçalhos
 * e mapeamento de linhas usados pela prévia de importação CSV.
 */

declare(strict_types=1);

define('BASE_PATH', dirname(__DIR__));

$autoload = BASE_PATH . '/vendor/autoload.php';
if (!is_file($autoload)) {
    fwrite(STDERR, "vendor/autoload.php nao encontrado.\n");
    exit(1);
}
require $autoload;

use App\Services\CsvImportParser;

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

try {
    $parser = new CsvImportParser();

    $semicolonRows = $parser->parseContent("NOME;CNPJ;Email\nSindicato Teste;00.000.000/0000-00;teste@example.test\n");
    assertTrue(count($semicolonRows) === 2, 'Parser lê CSV separado por ponto e vírgula');
    assertTrue($semicolonRows[1][0] === 'Sindicato Teste', 'Parser preserva primeira coluna do CSV com ponto e vírgula');

    $commaRows = $parser->parseContent("nome,documento,observacao\n\"Escritório, Centro\",123,\"Com vírgula\"\n");
    assertTrue(count($commaRows) === 2, 'Parser lê CSV separado por vírgula');
    assertTrue($commaRows[1][0] === 'Escritório, Centro', 'Parser respeita campos entre aspas com vírgula interna');

    $headers = $parser->normalizeHeaders($semicolonRows[0], [
        'nome' => 'razao_social',
        'cnpj' => 'cnpj',
        'email' => 'email_1',
    ]);
    assertTrue($headers === ['razao_social', 'cnpj', 'email_1'], 'Cabeçalhos são normalizados por alias case-insensitive');

    $mapped = $parser->mapRows([
        ['Empresa A', '11111111000111', 'a@example.test'],
        ['Empresa B', '22222222000122'],
    ], $headers);
    assertTrue($mapped[0]['_line'] === '2', 'Mapeamento registra linha original iniciando em 2');
    assertTrue($mapped[1]['email_1'] === '', 'Mapeamento preenche coluna ausente com string vazia');

    echo PHP_EOL . 'Smoke test do parser CSV concluido.' . PHP_EOL;
    exit(0);
} catch (Throwable $exception) {
    fail($exception->getMessage());
}
