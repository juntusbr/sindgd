<?php

declare(strict_types=1);

// Uso:
//   php tasks/repair_scva_legacy_bank_fees.php
//   php tasks/repair_scva_legacy_bank_fees.php --apply
//
// Repara a migração inicial do SCVA: MOVIMENTACOES.TARIFA existia no legado, mas não foi
// copiada para boletos.bank_fee. O script é idempotente e só preenche boletos LEGADO-*
// pagos (BAIXADO=S) do tenant 13 que ainda estejam sem tarifa.

$basePath = dirname(__DIR__);
require $basePath . '/vendor/autoload.php';
define('BASE_PATH', $basePath);

use App\Core\Database;

$apply = in_array('--apply', $argv, true);
$tenantId = 13;
$rawFile = $basePath . '/storage/imports/scva/raw/MOVIMENTACOES.csv';

if (!is_file($rawFile)) {
    fwrite(STDERR, "Arquivo legado não encontrado: {$rawFile}\n");
    exit(1);
}

function parseMoney(string $value): float
{
    $normalized = str_replace(',', '.', trim($value));
    return $normalized === '' ? 0.0 : (float) $normalized;
}

$pdo = Database::getInstance()->getConnection();

$findStmt = $pdo->prepare(
    'SELECT id, status, bank_fee
       FROM boletos
      WHERE tenant_id = :tenant_id
        AND protocol = :protocol
        AND status = "paid"
      LIMIT 1'
);
$updateStmt = $pdo->prepare(
    'UPDATE boletos
        SET bank_fee = :bank_fee,
            updated_at = updated_at
      WHERE id = :id
        AND tenant_id = :tenant_id
        AND (bank_fee IS NULL OR bank_fee = 0)'
);

$fh = fopen($rawFile, 'r');
if ($fh === false) {
    fwrite(STDERR, "Não foi possível abrir {$rawFile}\n");
    exit(1);
}

$header = fgetcsv($fh);
if ($header === false || !in_array('CODIGO', $header, true) || !in_array('TARIFA', $header, true)) {
    fwrite(STDERR, "CSV de MOVIMENTACOES não possui as colunas esperadas CODIGO/TARIFA.\n");
    exit(1);
}

$stats = [
    'rows' => 0,
    'with_fee' => 0,
    'matched' => 0,
    'updated' => 0,
    'already_filled' => 0,
    'missing_boleto' => 0,
    'not_paid_in_legacy' => 0,
];
$feeTotal = 0.0;
$updatedTotal = 0.0;
$alreadyFilledTotal = 0.0;
$missingSamples = [];

if ($apply) {
    $pdo->beginTransaction();
}

while (($data = fgetcsv($fh)) !== false) {
    $stats['rows']++;
    $row = array_combine($header, $data);
    if ($row === false) {
        continue;
    }

    if (mb_strtoupper(trim((string) ($row['BAIXADO'] ?? ''))) !== 'S') {
        $stats['not_paid_in_legacy']++;
        continue;
    }

    $tarifa = parseMoney((string) ($row['TARIFA'] ?? '0'));
    if ($tarifa <= 0) {
        continue;
    }

    $stats['with_fee']++;
    $feeTotal += $tarifa;

    $protocol = 'LEGADO-' . trim((string) $row['CODIGO']);
    $findStmt->execute([
        'tenant_id' => $tenantId,
        'protocol' => $protocol,
    ]);
    $boleto = $findStmt->fetch(PDO::FETCH_ASSOC);

    if (!$boleto) {
        $stats['missing_boleto']++;
        if (count($missingSamples) < 10) {
            $missingSamples[] = $protocol;
        }
        continue;
    }

    $stats['matched']++;
    $currentFee = $boleto['bank_fee'] === null ? 0.0 : (float) $boleto['bank_fee'];
    if ($currentFee > 0) {
        $stats['already_filled']++;
        $alreadyFilledTotal += $currentFee;
        continue;
    }

    $stats['updated']++;
    $updatedTotal += $tarifa;

    if ($apply) {
        $updateStmt->execute([
            'bank_fee' => $tarifa,
            'id' => (int) $boleto['id'],
            'tenant_id' => $tenantId,
        ]);
    }
}
fclose($fh);

if ($apply) {
    $pdo->commit();
}

echo "Tenant: {$tenantId}\n";
echo "Linhas lidas: {$stats['rows']}\n";
echo "Linhas ignoradas por não serem baixadas no legado: {$stats['not_paid_in_legacy']}\n";
echo "Pagamentos com tarifa no legado: {$stats['with_fee']} (R$ " . number_format($feeTotal, 2, ',', '.') . ")\n";
echo "Boletos encontrados: {$stats['matched']}\n";
echo "Boletos já preenchidos: {$stats['already_filled']} (R$ " . number_format($alreadyFilledTotal, 2, ',', '.') . ")\n";
echo "Boletos a atualizar: {$stats['updated']} (R$ " . number_format($updatedTotal, 2, ',', '.') . ")\n";
echo "Boletos não encontrados: {$stats['missing_boleto']}\n";
if ($missingSamples !== []) {
    echo "Amostra não encontrada: " . implode(', ', $missingSamples) . "\n";
}
echo $apply ? "APLICADO.\n" : "DRY-RUN (sem --apply). Nada foi gravado.\n";
