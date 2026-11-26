<?php

declare(strict_types=1);

use App\Controllers\RelatoriosController;
use App\Core\Database;

$basePath = dirname(__DIR__);
require $basePath . '/vendor/autoload.php';

$envFile = $basePath . '/.env';
if (is_file($envFile)) {
    $env = parse_ini_file($envFile, false, INI_SCANNER_RAW);
    foreach (is_array($env) ? $env : [] as $key => $value) {
        if (getenv((string) $key) === false) putenv($key . '=' . $value);
    }
}

Database::getInstance()->getConnection();
$controller = new RelatoriosController();
$dataset = new ReflectionMethod(RelatoriosController::class, 'reportDataset');
$dataset->setAccessible(true);
$count = new ReflectionMethod(RelatoriosController::class, 'printTotalRows');
$count->setAccessible(true);
$order = new ReflectionMethod(RelatoriosController::class, 'printOrderSql');
$order->setAccessible(true);
$layout = new ReflectionMethod(RelatoriosController::class, 'printLayout');
$layout->setAccessible(true);
$matrix = new ReflectionMethod(RelatoriosController::class, 'reportSummaryMatrixGlobal');
$matrix->setAccessible(true);
$metrics = new ReflectionMethod(RelatoriosController::class, 'reportSummaryMetricsGlobal');
$metrics->setAccessible(true);

$baseFilters = [
    'exercise_year' => 0, 'contribution_type_id' => 0, 'status' => '',
    'due_from' => '', 'due_to' => '', 'paid_from' => '', 'paid_to' => '',
    'city_id' => 0, 'accountant_city' => '', 'activity_id' => [], 'regime_id' => 0,
    'company_size_id' => 0, 'accountant_id' => 0, 'company_id' => 0,
    'registration_status' => '1', 'status_repis' => '', 'direct_mail_enabled' => '',
    'registered_from' => '', 'registered_to' => '', 'cancelled_from' => '', 'cancelled_to' => '',
    'company_order' => 'alphabetic', 'payment_mode' => 'analytic', 'open_mode' => 'analytic',
];

$scenarios = [
    ['financial', [], '', 'Contribuinte'],
    ['payments', ['payment_mode' => 'analytic'], '', 'Valor pago'],
    ['payments', ['payment_mode' => 'month'], '', ''],
    ['payments', ['payment_mode' => 'general'], '', 'Valor recebido'],
    ['open', ['open_mode' => 'analytic'], '', 'Saldo'],
    ['open', ['open_mode' => 'general'], '', 'Em aberto'],
    ['overdue', [], '', 'Valor vencido'],
    ['by_dimension', [], 'type', 'Descrição'],
    ['by_dimension', [], 'city', 'Recebido'],
    ['company_summary', [], 'general', 'Total'],
    ['contribuintes', [], '', ''],
    ['contribuintes', ['company_order' => 'cancelled'], '', 'Cancelado em'],
    ['escritorios', [], '', ''],
    ['master_data', [], '', ''],
    ['repis_protocols', [], '', 'Recebido em'],
];

$tenantId = 13;
foreach ($scenarios as [$report, $overrides, $dimension, $sortColumn]) {
    $_GET = $dimension !== '' ? ['dimension' => $dimension] : [];
    $filters = array_replace($baseFilters, $overrides);
    $sort = ['column' => $sortColumn, 'index' => null, 'direction' => 'asc', 'source' => $sortColumn !== '' ? 'table' : 'none'];
    $orderArgs = [$report, $filters, &$sort];
    $orderSql = $order->invokeArgs($controller, $orderArgs);
    $total = $count->invoke($controller, $report, $tenantId, $filters);
    [$headers, $rows] = $dataset->invoke($controller, $report, $tenantId, $filters, 5, 0, $orderSql);
    $printLayout = $layout->invoke($controller, $report, $filters, $headers, $rows);
    if (!is_array($headers) || !is_array($rows) || count($printLayout['headers'] ?? []) === 0 || $total === null) {
        throw new RuntimeException("Contrato de impressão inválido em {$report} ({$dimension})");
    }
    echo "[PASS] {$report}" . ($dimension !== '' ? "/{$dimension}" : '')
        . " — total {$total}, amostra " . count($rows) . ", perfil {$printLayout['profile']}\n";
}

$_GET = [];
$financialMatrix = $matrix->invoke($controller, 'financial', $tenantId, $baseFilters);
if (($financialMatrix['first_header'] ?? '') !== 'Tipo de contribuição' || count($financialMatrix['rows'] ?? []) === 0) {
    throw new RuntimeException('Resumo financeiro global não foi gerado no formato vertical');
}
echo "[PASS] resumo financeiro global — " . count($financialMatrix['rows']) . " tipos\n";

$monthFilters = array_replace($baseFilters, ['payment_mode' => 'month']);
$monthMetrics = $metrics->invoke($controller, 'payments', $tenantId, $monthFilters, [], [], ['contribuintes_total' => 0], 61094);
if (count($monthMetrics) === 0 || ($monthMetrics[count($monthMetrics) - 1]['label'] ?? '') === '') {
    throw new RuntimeException('Resumo mensal global não foi gerado');
}
echo "[PASS] resumo mensal global — " . count($monthMetrics) . " linhas\n";

echo "Integração somente leitura da impressão validada.\n";
