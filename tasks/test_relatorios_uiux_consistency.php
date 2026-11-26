<?php

declare(strict_types=1);

define('BASE_PATH', dirname(__DIR__));
require BASE_PATH . '/vendor/autoload.php';

use App\Controllers\RelatoriosController;

function assertSameValue(mixed $expected, mixed $actual, string $message): void
{
    if ($expected !== $actual) {
        fwrite(STDERR, "[FAIL] {$message}\nEsperado: " . var_export($expected, true) . "\nObtido: " . var_export($actual, true) . "\n");
        exit(1);
    }
    echo "[PASS] {$message}\n";
}

function privateMethod(string $name): ReflectionMethod
{
    $method = new ReflectionMethod(RelatoriosController::class, $name);
    $method->setAccessible(true);
    return $method;
}

$controller = new RelatoriosController();

$netPaid = privateMethod('netPaidValue');
assertSameValue(90.0, $netPaid->invoke($controller, 95, 2, 3), 'Líquido desconta tarifa e repasse do valor efetivamente pago');
assertSameValue(1.2, $netPaid->invoke($controller, 2, 0, 0.8), 'Líquido SITCS corresponde ao valor do sindicato');
assertSameValue(38.0, $netPaid->invoke($controller, 40, 2, 0), 'Pagamento parcial independe do valor original');
assertSameValue(0.0, $netPaid->invoke($controller, 1, 2, 0), 'Líquido nunca fica negativo');

$pagination = privateMethod('printPagination');
assertSameValue(1, $pagination->invoke($controller, 1999, 2000, 1)['total_blocks'], '1.999 registros ocupam um bloco');
assertSameValue(1, $pagination->invoke($controller, 2000, 2000, 1)['total_blocks'], 'Limite exato não cria bloco vazio');
$page2001 = $pagination->invoke($controller, 2001, 2000, 2);
assertSameValue(2, $page2001['total_blocks'], '2.001 registros ocupam dois blocos');
assertSameValue(2000, $page2001['offset'], 'Segundo bloco começa no registro 2.001');
$total10000 = $pagination->invoke($controller, 10000, 0, 1);
assertSameValue(true, $total10000['allow_total_mode'], 'Até 10 mil registros podem ser impressos de uma vez');
assertSameValue(10000, $total10000['page_size'], 'Modo Todos usa a contagem exata');
$total10001 = $pagination->invoke($controller, 10001, 0, 1);
assertSameValue(true, $total10001['total_mode_adjusted'], 'Acima de 10 mil registros o modo Todos é normalizado');
assertSameValue(6, $total10001['total_blocks'], 'Resultado acima do limite é dividido sem truncamento');

$filters = [
    'payment_mode' => 'month', 'open_mode' => 'analytic', 'company_order' => 'alphabetic',
];
$headers = ['Dt. Pagto', 'Contrib.', 'CNPJ', 'Dt. Vencto', 'Valor', 'Desc.', 'Juros', 'Tarifa', 'Pago pelo Contribuinte', 'Valor do Sindicato', 'Repasse SITCS', 'Valor Líquido'];
$rows = [['2026-07-20', 'Empresa Teste', '00.000.000/0001-00', '2026-07-10', 100.0, 10.0, 5.0, 2.0, 95.0, 90.0, 3.0, 90.0]];
$layout = privateMethod('printLayout')->invoke($controller, 'payments', $filters, $headers, $rows);
assertSameValue(6, count($layout['headers']), 'Impressão de pagamentos compacta campos em seis colunas');
assertSameValue('Valor Líquido', $layout['headers'][5], 'Última coluna impressa identifica o líquido');
assertSameValue(90.0, $layout['rows'][0][5], 'Layout preserva o líquido calculado pelo backend');
assertSameValue('2026-07', $layout['month_group_keys'][0], 'Agrupamento mensal permanece estável após compactação');

$sort = ['column' => 'Valor pago', 'index' => 3, 'direction' => 'desc', 'source' => 'table'];
$orderMethod = privateMethod('printOrderSql');
$args = ['payments', ['payment_mode' => 'analytic', 'open_mode' => 'analytic'], &$sort];
$order = $orderMethod->invokeArgs($controller, $args);
assertSameValue('boletos.amount_paid DESC, boletos.id ASC', $order, 'Ordenação financeira é resolvida para expressão SQL permitida');

echo "Consistência de UI/UX e impressão de relatórios validada.\n";
