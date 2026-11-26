<?php

/**
 * Smoke test do CsvExportRepository extraído na Fase 28C.
 *
 * Uso:
 *   php tasks/test_csv_export_repository.php --tenant 9
 *
 * O teste é somente leitura. Ele valida os exportadores de cadastros base
 * usados pela página de Importação/Exportação CSV.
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
use App\Repositories\CsvExportRepository;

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

try {
    Database::getInstance()->getConnection()->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $repository = new CsvExportRepository();

    [$companyHeaders, $companyRows] = $repository->companiesBasic($tenantId);
    assertTrue($companyHeaders === ['Código Externo', 'Contribuinte', 'Fantasia', 'CNPJ', 'Telefone', 'Email Principal', 'Cidade', 'UF', 'CNAE', 'Regime', 'Porte', 'Escritório', 'Status'], 'Cabeçalhos de contribuintes básicos preservados');
    assertTrue(is_array($companyRows), 'Linhas de contribuintes básicos retornam array');

    [$companyFilteredHeaders, $companyFilteredRows] = $repository->companiesBasic($tenantId, ['status' => '1']);
    assertTrue($companyFilteredHeaders === $companyHeaders, 'Cabeçalhos de contribuintes básicos com status preservados');
    assertTrue(is_array($companyFilteredRows), 'Filtro de status de contribuintes básicos retorna array');

    $companyCompleteExpected = ['Código Externo', 'Contribuinte', 'Fantasia', 'CNPJ', 'Inscrição Estadual', 'NIRE', 'Telefone', 'Email Principal', 'Email 2', 'Email 3', 'CEP', 'Logradouro', 'Número', 'Bairro', 'Complemento', 'Cidade', 'UF', 'CNAE', 'Regime', 'Porte', 'Escritório', 'Data Cadastro', 'Capital Social', 'REPIS', 'Mala Direta', 'Certificado Bloqueado', 'Tipos de Contribuição', 'Observações', 'Status'];
    [$companyCompleteHeaders, $companyCompleteRows] = $repository->companiesComplete($tenantId);
    assertTrue($companyCompleteHeaders === $companyCompleteExpected, 'Cabeçalhos de contribuintes completos preservados');
    assertTrue(is_array($companyCompleteRows), 'Linhas de contribuintes completos retornam array');

    [$companyCompleteFilteredHeaders, $companyCompleteFilteredRows] = $repository->companiesComplete($tenantId, ['status' => '1']);
    assertTrue($companyCompleteFilteredHeaders === $companyCompleteExpected, 'Cabeçalhos de contribuintes completos com status preservados');
    assertTrue(is_array($companyCompleteFilteredRows), 'Filtro de status de contribuintes completos retorna array');

    [$companyLegacyHeaders, $companyLegacyRows] = $repository->companiesLegacy($tenantId);
    assertTrue($companyLegacyHeaders === CsvExportRepository::CERTIFICATES_COMPANY_COLUMNS, 'Cabeçalhos de contribuintes legado/certificados preservados');
    assertTrue(is_array($companyLegacyRows), 'Linhas de contribuintes legado/certificados retornam array');

    [$companyLegacyFilteredHeaders, $companyLegacyFilteredRows] = $repository->companiesLegacy($tenantId, ['status' => '1']);
    assertTrue($companyLegacyFilteredHeaders === CsvExportRepository::CERTIFICATES_COMPANY_COLUMNS, 'Cabeçalhos de contribuintes legado/certificados com status preservados');
    assertTrue(is_array($companyLegacyFilteredRows), 'Filtro de status de contribuintes legado/certificados retorna array');

    [$accountantHeaders, $accountantRows] = $repository->accountantsBasic($tenantId);
    assertTrue($accountantHeaders === ['Código Externo', 'Escritório', 'Fantasia', 'Documento', 'CRC', 'Status CRC', 'Responsável', 'Cidade', 'UF', 'Status', 'Email Principal', 'Email 2', 'Email 3', 'Telefone Principal', 'Fax'], 'Cabeçalhos de escritórios básicos preservados');
    assertTrue(is_array($accountantRows), 'Linhas de escritórios básicos retornam array');

    [$accountantFilteredHeaders, $accountantFilteredRows] = $repository->accountantsBasic($tenantId, ['status' => '1']);
    assertTrue($accountantFilteredHeaders === $accountantHeaders, 'Cabeçalhos de escritórios básicos com status preservados');
    assertTrue(is_array($accountantFilteredRows), 'Filtro de status de escritórios básicos retorna array');

    [$accountantCompleteHeaders, $accountantCompleteRows] = $repository->accountantsComplete($tenantId);
    assertTrue($accountantCompleteHeaders === ['Código Externo', 'Escritório', 'Fantasia', 'Documento', 'CRC', 'Status CRC', 'Responsável', 'Responsável RH', 'CEP', 'Logradouro', 'Número', 'Bairro', 'Complemento', 'Cidade', 'UF', 'Status', 'Email Principal', 'Email 2', 'Email 3', 'Telefone Principal', 'Fax', 'Contato Principal', 'Cargo Contato', 'Observações'], 'Cabeçalhos de escritórios completos preservados');
    assertTrue(is_array($accountantCompleteRows), 'Linhas de escritórios completos retornam array');

    [$accountantLegacyHeaders, $accountantLegacyRows] = $repository->accountantsLegacy($tenantId);
    assertTrue($accountantLegacyHeaders === CsvExportRepository::CERTIFICATES_ACCOUNTANT_COLUMNS, 'Cabeçalhos de escritórios legado/certificados preservados');
    assertTrue(is_array($accountantLegacyRows), 'Linhas de escritórios legado/certificados retornam array');

    $expectedHeaders = [
        'cidades' => ['Cidade', 'UF', 'IBGE', 'Status'],
        'cnaes' => ['CNAE', 'Descrição', 'Status'],
        'regimes' => ['Regime', 'Código', 'Status'],
        'portes' => ['Porte', 'Sigla', 'Status'],
    ];

    foreach ($expectedHeaders as $type => $headers) {
        [$actualHeaders, $rows] = $repository->masterData($tenantId, $type);
        assertTrue($actualHeaders === $headers, "Cabeçalhos de {$type} preservados");
        assertTrue(is_array($rows), "Linhas de {$type} retornam array");

        [$filteredHeaders, $filteredRows] = $repository->masterData($tenantId, $type, '1');
        assertTrue($filteredHeaders === $headers, "Cabeçalhos de {$type} com status preservados");
        assertTrue(is_array($filteredRows), "Filtro de status de {$type} retorna array");
    }

    [$linkHeaders, $linkRows] = $repository->contributionLinks($tenantId);
    assertTrue($linkHeaders === ['CNPJ', 'Contribuinte', 'Tipo de Contribuição', 'Status'], 'Cabeçalhos de vínculos de contribuição preservados');
    assertTrue(is_array($linkRows), 'Linhas de vínculos de contribuição retornam array');

    [$typeHeaders, $typeRows] = $repository->contributionTypes($tenantId);
    assertTrue($typeHeaders === ['Tipo de Contribuição', 'Periodicidade', 'Cálculo', 'Conta Bancária ID', 'Incluir Tarifa', 'Multa %', 'Juros % Mensal', 'Instrução 1', 'Instrução 2', 'Instrução 3', 'Instrução 4', 'Obrigatório Certificado', 'Status'], 'Cabeçalhos de tipos de contribuição preservados');
    assertTrue(is_array($typeRows), 'Linhas de tipos de contribuição retornam array');

    [$rateHeaders, $rateRows] = $repository->contributionRates($tenantId);
    assertTrue($rateHeaders === ['Tipo de Contribuição', 'Exercício', 'Versão', 'Porte', 'Faixa Inicial', 'Faixa Final', 'Alíquota %', 'Parcela Adicional', 'Valor Mínimo', 'Valor Máximo', 'Data Decisão', 'Vencimento Padrão', 'Descrição Impressa', 'Status'], 'Cabeçalhos de CCT/tabelas preservados');
    assertTrue(is_array($rateRows), 'Linhas de CCT/tabelas retornam array');

    $thrown = false;
    try {
        $repository->masterData($tenantId, 'tipo_invalido');
    } catch (InvalidArgumentException) {
        $thrown = true;
    }
    assertTrue($thrown, 'Tipo inválido gera InvalidArgumentException');

    echo PHP_EOL . 'Smoke test de exportação CSV de cadastros base concluido para tenant ' . $tenantId . '.' . PHP_EOL;
    exit(0);
} catch (Throwable $exception) {
    fail($exception->getMessage());
}
