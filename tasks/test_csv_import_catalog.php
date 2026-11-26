<?php

/**
 * Smoke test do CsvImportCatalog extraído na Fase 28C.
 *
 * Uso:
 *   php tasks/test_csv_import_catalog.php
 *
 * O teste não acessa banco. Ele valida catálogo de tipos, templates,
 * mapas de cabeçalho e delimitadores usados por importação/exportação CSV.
 */

declare(strict_types=1);

define('BASE_PATH', dirname(__DIR__));

$autoload = BASE_PATH . '/vendor/autoload.php';
if (!is_file($autoload)) {
    fwrite(STDERR, "vendor/autoload.php nao encontrado.\n");
    exit(1);
}
require $autoload;

use App\Services\CsvImportCatalog;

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
    $catalog = new CsvImportCatalog();

    assertTrue($catalog->isValidType('contribuintes'), 'Tipo contribuintes é válido');
    assertTrue($catalog->isValidType('cct_tabelas'), 'Tipo CCT/tabelas é válido');
    assertTrue(!$catalog->isValidType('tipo_inexistente'), 'Tipo inexistente é inválido');

    [$companyTemplate, $companyHeaders] = $catalog->template('contribuintes_completo');
    assertTrue($companyTemplate === 'template_contribuintes_completo.csv', 'Template completo de contribuintes preservado');
    assertTrue(in_array('Email 3', $companyHeaders, true), 'Template completo de contribuintes contém Email 3');

    [$certificateTemplate, $certificateHeaders] = $catalog->template('escritorios_certificados');
    assertTrue($certificateTemplate === 'template_escritorios_certificados.csv', 'Template de escritórios certificados preservado');
    assertTrue($certificateHeaders[0] === 'codigo', 'Template de escritórios certificados preserva cabeçalho legado minúsculo');

    $companyMap = $catalog->headerMap('contribuintes_legado');
    assertTrue(($companyMap['cgc'] ?? '') === 'cnpj', 'Alias CGC de contribuinte aponta para CNPJ');
    assertTrue(($companyMap['escrit_nome'] ?? '') === 'accountant', 'Alias ESCRIT_NOME aponta para escritório');

    $accountantMap = $catalog->headerMap('escritorios');
    assertTrue(($accountantMap['email2'] ?? '') === 'email_2', 'Alias email2 de escritório aponta para email_2');
    assertTrue(($accountantMap['cidade'] ?? '') === 'city', 'Alias Cidade de escritório aponta para cidade textual');
    assertTrue(($accountantMap['codigo_cidade'] ?? '') === 'city_code', 'Alias codigo_cidade de escritório aponta para código legado da cidade');

    assertTrue($catalog->delimiter('contribuintes_certificados') === ',', 'Exportação certificados usa vírgula');
    assertTrue($catalog->delimiter('contribuintes') === ';', 'Exportação padrão usa ponto e vírgula');

    echo PHP_EOL . 'Smoke test do catálogo CSV concluido.' . PHP_EOL;
    exit(0);
} catch (Throwable $exception) {
    fail($exception->getMessage());
}
