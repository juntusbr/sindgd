<?php

declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

use App\Support\BankHistoryAmountParser;

$failures = 0;

function check(string $label, mixed $actual, mixed $expected): void
{
    global $failures;
    $ok = $actual === $expected
        || (is_float($actual) && is_float($expected) && abs($actual - $expected) < 0.0001);
    echo ($ok ? "  OK   " : "  FAIL ") . "{$label} = " . var_export($actual, true)
        . ($ok ? "" : " (esperado " . var_export($expected, true) . ")") . "\n";
    if (!$ok) {
        $failures++;
    }
}

echo "Caso 1: resposta real da Sicoob (boleto 205675/tenant 13) — inclui 'valor' nominal\n";
echo "        na raiz (armadilha: NÃO é o valor pago) + listaHistorico em texto livre\n";
$sicoobReal = [
    'valor' => 1024, // valor NOMINAL do título — nunca deve ser usado como valor pago
    'listaHistorico' => [
        ['tipoHistorico' => '1', 'descricaoHistorico' => 'ENTRADA - VALOR NOMINAL TÍTULO - R$ 1.024,00'],
        ['tipoHistorico' => '1', 'descricaoHistorico' => 'ORIGEM - CANAL DE REGISTRO - Sicoob API Manager'],
        ['tipoHistorico' => '4', 'dataHistorico' => '2026-08-31', 'descricaoHistorico' => 'TARIFA - TAR. MANUTENÇÃO DE TÍTULO VENCIDO - R$ 0,20'],
        ['tipoHistorico' => '4', 'dataHistorico' => '2026-09-01', 'descricaoHistorico' => 'TARIFA - TAR. LIQUIDAÇÃO TIT. REGISTRADO - R$ 1,30'],
        ['tipoHistorico' => '6', 'descricaoHistorico' => 'LIQUIDAÇÃO - LIQUIDAÇÃO - VIA COMPENSAÇÃO - R$1.044,48'],
    ],
];
check('valorPago (não cai na armadilha do valor nominal)', BankHistoryAmountParser::extractPaidAmount($sicoobReal), 1044.48);
check('bankFee (soma das 2 tarifas)', BankHistoryAmountParser::extractBankFee($sicoobReal), 1.50);
check('bankFeeBreakdown (2 itens, descrição bruta + data reais do 205675)', BankHistoryAmountParser::extractBankFeeBreakdown($sicoobReal), [
    ['descricao' => 'TARIFA - TAR. MANUTENÇÃO DE TÍTULO VENCIDO - R$ 0,20', 'valor' => 0.20, 'data' => '2026-08-31'],
    ['descricao' => 'TARIFA - TAR. LIQUIDAÇÃO TIT. REGISTRADO - R$ 1,30', 'valor' => 1.30, 'data' => '2026-09-01'],
]);

echo "\nCaso 2: campos estruturados no nível raiz — devem ganhar do texto\n";
$estruturado = [
    'valorPago' => 500.00, 'valorTarifaMovimento' => 2.75,
    'listaHistorico' => [['tipoHistorico' => '6', 'descricaoHistorico' => 'LIQUIDAÇÃO - R$ 999,99']],
];
check('valorPago (estruturado ganha)', BankHistoryAmountParser::extractPaidAmount($estruturado), 500.00);
check('bankFee (estruturado ganha)', BankHistoryAmountParser::extractBankFee($estruturado), 2.75);
check('bankFeeBreakdown (vazio quando só há total agregado, sem composição conhecida)', BankHistoryAmountParser::extractBankFeeBreakdown($estruturado), []);

echo "\nCaso 3: campos estruturados por item de listaHistorico (soma)\n";
$porItem = ['listaHistorico' => [
    ['tipoHistorico' => '4', 'valorTarifaMovimento' => 0.20],
    ['tipoHistorico' => '4', 'valorTarifa' => 1.30],
    ['tipoHistorico' => '6', 'valorPago' => 1044.48],
]];
check('valorPago (item estruturado)', BankHistoryAmountParser::extractPaidAmount($porItem), 1044.48);
check('bankFee (soma de itens estruturados)', BankHistoryAmountParser::extractBankFee($porItem), 1.50);
check('bankFeeBreakdown (fallback de descrição quando item só tem campo estruturado)', BankHistoryAmountParser::extractBankFeeBreakdown($porItem), [
    ['descricao' => 'Tarifa bancária', 'valor' => 0.20, 'data' => null],
    ['descricao' => 'Tarifa bancária', 'valor' => 1.30, 'data' => null],
]);

echo "\nCaso 4: resposta sem dado nenhum — defensivo, nunca deve quebrar\n";
check('valorPago (vazio)', BankHistoryAmountParser::extractPaidAmount([]), null);
check('bankFee (vazio)', BankHistoryAmountParser::extractBankFee([]), null);
check('bankFee (listaHistorico não é array)', BankHistoryAmountParser::extractBankFee(['listaHistorico' => 'oops']), null);
check('bankFeeBreakdown (vazio, retorna [] não null)', BankHistoryAmountParser::extractBankFeeBreakdown([]), []);
check('bankFeeBreakdown (listaHistorico não é array)', BankHistoryAmountParser::extractBankFeeBreakdown(['listaHistorico' => 'oops']), []);

echo "\n" . ($failures === 0 ? "TODOS OS CASOS PASSARAM.\n" : "{$failures} CASO(S) FALHARAM.\n");
exit($failures === 0 ? 0 : 1);
