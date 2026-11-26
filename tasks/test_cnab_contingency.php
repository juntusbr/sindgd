<?php

/**
 * Teste interno da contingencia CNAB Sicoob 240.
 *
 * Uso:
 *   php tasks/test_cnab_contingency.php
 *
 * Este teste nao chama banco externo e nao altera dados de negocio. Ele valida
 * a fundacao de arquivo: remessa, retorno em modo fundacao, instrucoes e
 * rejeicoes estruturais.
 */

declare(strict_types=1);

define('BASE_PATH', dirname(__DIR__));
define('APP_PATH', BASE_PATH . '/app');

$autoload = BASE_PATH . '/vendor/autoload.php';
if (!is_file($autoload)) {
    fwrite(STDERR, "vendor/autoload.php nao encontrado. Execute composer install.\n");
    exit(1);
}

require $autoload;

use App\Core\Database;
use App\Banking\BankProviderRegistry;
use App\Banking\ProviderFactory;
use App\Banking\CaixaCnabProvider;
use App\Banking\SicoobCnabProvider;
use App\Services\CnabSicoob240InstructionService;
use App\Services\CnabSicoob240ReturnService;
use App\Services\CnabSicoob240Service;

function line(string $text = ''): void
{
    echo $text . PHP_EOL;
}

function ok(bool $condition, string $label, string $details = ''): bool
{
    line(($condition ? '[OK] ' : '[FAIL] ') . $label . ($details !== '' ? ' - ' . $details : ''));
    return $condition;
}

function expectException(callable $callback, string $label, string $needle = ''): bool
{
    try {
        $callback();
    } catch (Throwable $exception) {
        $matches = $needle === '' || str_contains($exception->getMessage(), $needle);
        return ok($matches, $label, $exception->getMessage());
    }

    return ok(false, $label, 'nenhuma excecao lancada');
}

function cnabLines(string $content): array
{
    $normalized = str_replace(["\r\n", "\r"], "\n", $content);

    return array_values(array_filter(explode("\n", $normalized), static fn (string $line): bool => $line !== ''));
}

function linesAre240(string $content): bool
{
    foreach (cnabLines($content) as $line) {
        if (strlen($line) !== 240) {
            return false;
        }
    }

    return true;
}

$account = [
    'bank_code_febraban' => '756',
    'tenant_document' => '43975432000120',
    'tenant_name' => 'SINDICATO TESTE CNAB',
    'agreement_code' => '0000162329',
    'wallet_code' => '1',
    'branch_code' => '4434',
    'branch_digit' => '0',
    'account_number' => '0000162329',
    'account_digit' => '9',
    'next_batch_number' => 12,
    'next_boleto_number' => 5061724,
];

$item = [
    'id' => 9001,
    'protocol' => 'CNAB-TST-9001',
    'nosso_numero' => '5061724',
    'due_date' => '2026-11-17',
    'amount_original' => 514.00,
    'created_at' => '2026-10-21 09:15:00',
    'cnpj' => '05888497000140',
    'razao_social' => 'CONTRIBUINTE TESTE CNAB LTDA',
    'address' => 'AV BANDEIRANTES',
    'number' => '2166',
    'district' => 'SANTANA',
    'zip_code' => '14801180',
    'city_name' => 'ARARAQUARA',
    'city_uf' => 'SP',
];

$results = [];

line('# CNAB contingencia Sicoob 240');
line('Data: ' . date('Y-m-d H:i:s'));
line();

$remittanceService = new CnabSicoob240Service();
$returnService = new CnabSicoob240ReturnService();
$instructionService = new CnabSicoob240InstructionService();

$results[] = ok(ProviderFactory::forCnab($account) instanceof SicoobCnabProvider, 'ProviderFactory::forCnab resolve Sicoob CNAB para FEBRABAN 756');

$bbAccount = $account;
$bbAccount['bank_code_febraban'] = '001';
$results[] = expectException(
    static fn () => ProviderFactory::forCnab($bbAccount),
    'ProviderFactory::forCnab bloqueia CNAB BB ainda nao homologado',
    'Banco do Brasil'
);

$caixaAccount = $account;
$caixaAccount['bank_code_febraban'] = '104';
$results[] = ok(ProviderFactory::forCnab($caixaAccount) instanceof CaixaCnabProvider, 'ProviderFactory::forCnab resolve Caixa CNAB para FEBRABAN 104');

$remittance = $remittanceService->build($account, [$item], 12, '2026-05-22 10:00:00');
$remittanceLines = cnabLines($remittance);
$results[] = ok(count($remittanceLines) === 6, 'Remessa gera 6 linhas para 1 boleto', (string) count($remittanceLines));
$results[] = ok(linesAre240($remittance), 'Todas as linhas da remessa tem 240 posicoes');
$results[] = ok(str_starts_with($remittanceLines[0], '75600000'), 'Header de arquivo Sicoob 756 presente');
$results[] = ok(substr($remittanceLines[2], 13, 1) === 'P' && substr($remittanceLines[3], 13, 1) === 'Q', 'Segmentos P/Q de registro presentes');
$results[] = ok(str_contains($remittance, 'CNAB-TST-9001'), 'Protocolo do boleto consta na remessa');

$parsed = $returnService->parse($remittance);
$results[] = ok(count($parsed['items']) === 1, 'Parser de retorno em modo fundacao identifica item da remessa');
$parsedNossoNumero = (string) ($parsed['items'][0]['nosso_numero'] ?? '');
$results[] = ok(str_ends_with($parsedNossoNumero, '5061724'), 'Parser preserva nosso numero com padding CNAB', $parsedNossoNumero);
$results[] = ok((float) ($parsed['items'][0]['paid_amount'] ?? 0) === 514.00, 'Parser le valor nominal como valor pago em fixture fundacao');

$instruction = $instructionService->build($account, [$item], 13, '2026-05-22 10:05:00');
$instructionLines = cnabLines($instruction);
$results[] = ok(count($instructionLines) === 6, 'Instrucao gera 6 linhas para 1 boleto', (string) count($instructionLines));
$results[] = ok(linesAre240($instruction), 'Todas as linhas da instrucao tem 240 posicoes');
$results[] = ok(substr($instructionLines[2], 13, 1) === 'P' && substr($instructionLines[2], 15, 2) === '02', 'Segmento P da instrucao usa codigo de baixa/cancelamento 02');

$invalidAccount = $account;
$invalidAccount['bank_code_febraban'] = '001';
$results[] = expectException(
    static fn () => $remittanceService->build($invalidAccount, [$item], 1, '2026-05-22 10:00:00'),
    'Remessa rejeita banco diferente de Sicoob 756',
    BankProviderRegistry::cnabValidationLabel(BankProviderRegistry::FEBRABAN_SICOOB)
);
$results[] = expectException(
    static fn () => $returnService->parse("756123\n"),
    'Retorno rejeita linha fora de 240 posicoes',
    '240'
);
$results[] = expectException(
    static fn () => $returnService->parse(str_pad('001', 240, ' ') . "\r\n"),
    'Retorno rejeita banco diferente de 756',
    BankProviderRegistry::cnabValidationLabel(BankProviderRegistry::FEBRABAN_SICOOB)
);

try {
    $pdo = Database::getInstance()->getConnection();
    $requiredTables = [
        'cnab_remittance_files',
        'cnab_remittance_items',
        'cnab_return_files',
        'cnab_return_items',
        'cnab_instruction_files',
        'cnab_instruction_items',
    ];

    foreach ($requiredTables as $table) {
        $stmt = $pdo->prepare(
            'SELECT COUNT(*)
             FROM information_schema.tables
             WHERE table_schema = DATABASE()
                AND table_name = :table_name'
        );
        $stmt->execute(['table_name' => $table]);
        $results[] = ok((bool) $stmt->fetchColumn(), 'Tabela existe: ' . $table);
    }
} catch (Throwable $exception) {
    $results[] = ok(false, 'Smoke DB das tabelas CNAB', $exception->getMessage());
}

line();
$passed = count(array_filter($results));
$total = count($results);
line(sprintf('Resultado: %d/%d OK', $passed, $total));

exit($passed === $total ? 0 : 1);
