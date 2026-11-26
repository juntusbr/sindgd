<?php

declare(strict_types=1);

use App\Core\Database;

$basePath = dirname(__DIR__);

require $basePath . '/vendor/autoload.php';

$envFile = $basePath . '/.env';
if (is_file($envFile)) {
    $env = parse_ini_file($envFile, false, INI_SCANNER_RAW);
    if (is_array($env)) {
        foreach ($env as $key => $value) {
            if (getenv((string) $key) === false) {
                putenv($key . '=' . $value);
            }
        }
    }
}

$tenantId = 13;
foreach ($argv as $arg) {
    if (str_starts_with($arg, '--tenant=')) {
        $tenantId = (int) substr($arg, 9);
    }
}

$pdo = Database::getInstance()->getConnection();
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

$boletoStmt = $pdo->prepare(
    'SELECT id, status, amount_original, amount_paid
       FROM boletos
      WHERE tenant_id = :tenant_id
        AND status IN ("paid", "partial")
        AND COALESCE(amount_paid, 0) > 0
      ORDER BY id DESC
      LIMIT 1'
);
$boletoStmt->execute(['tenant_id' => $tenantId]);
$boleto = $boletoStmt->fetch(PDO::FETCH_ASSOC);

if (!$boleto) {
    fwrite(STDERR, "No paid boleto found for tenant {$tenantId}\n");
    exit(1);
}

$totalsSql = 'SELECT
        SUM(CASE WHEN status NOT IN ("cancelled", "voided") THEN amount_original ELSE 0 END) AS valor_previsto,
        SUM(CASE WHEN status IN ("paid", "partial") THEN COALESCE(amount_paid, 0) ELSE 0 END) AS valor_recebido,
        SUM(CASE WHEN status = "voided" THEN 1 ELSE 0 END) AS desconsiderados
    FROM boletos
    WHERE tenant_id = :tenant_id';

$totals = static function () use ($pdo, $totalsSql, $tenantId): array {
    $stmt = $pdo->prepare($totalsSql);
    $stmt->execute(['tenant_id' => $tenantId]);

    return $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
};

$before = $totals();

$pdo->beginTransaction();

try {
    $pdo->prepare(
        'UPDATE boletos
            SET status = "voided",
                voided_at = NOW(),
                voided_by = NULL,
                void_reason = "Teste transacional de desconsideração",
                voided_original_status = :original_status
          WHERE id = :id
            AND tenant_id = :tenant_id
            AND status IN ("paid", "partial")'
    )->execute([
        'original_status' => (string) $boleto['status'],
        'id' => (int) $boleto['id'],
        'tenant_id' => $tenantId,
    ]);

    $afterVoid = $totals();

    $pdo->prepare(
        'UPDATE boletos
            SET status = voided_original_status,
                voided_at = NULL,
                voided_by = NULL,
                void_reason = NULL,
                voided_original_status = NULL
          WHERE id = :id
            AND tenant_id = :tenant_id
            AND status = "voided"'
    )->execute([
        'id' => (int) $boleto['id'],
        'tenant_id' => $tenantId,
    ]);

    $afterRestore = $totals();

    $pdo->rollBack();
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    throw $exception;
}

$paid = (float) $boleto['amount_paid'];
$original = (float) $boleto['amount_original'];
$receivedDelta = round((float) $before['valor_recebido'] - (float) $afterVoid['valor_recebido'], 2);
$forecastDelta = round((float) $before['valor_previsto'] - (float) $afterVoid['valor_previsto'], 2);
$restoredReceivedDelta = round((float) $before['valor_recebido'] - (float) $afterRestore['valor_recebido'], 2);
$restoredForecastDelta = round((float) $before['valor_previsto'] - (float) $afterRestore['valor_previsto'], 2);

$errors = [];
if (abs($receivedDelta - $paid) > 0.01) {
    $errors[] = "valor_recebido did not decrease by amount_paid";
}
if (abs($forecastDelta - $original) > 0.01) {
    $errors[] = "valor_previsto did not decrease by amount_original";
}
if ($restoredReceivedDelta !== 0.0 || $restoredForecastDelta !== 0.0) {
    $errors[] = "restore did not return totals to original values";
}

$result = [
    'tenant_id' => $tenantId,
    'boleto_id' => (int) $boleto['id'],
    'original_status' => (string) $boleto['status'],
    'amount_original' => $original,
    'amount_paid' => $paid,
    'received_delta_after_void' => $receivedDelta,
    'forecast_delta_after_void' => $forecastDelta,
    'received_delta_after_restore' => $restoredReceivedDelta,
    'forecast_delta_after_restore' => $restoredForecastDelta,
    'errors' => $errors,
];

echo json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . PHP_EOL;

if ($errors !== []) {
    exit(1);
}
