<?php

/**
 * Backfill pontual do detalhe (bank_fee_breakdown) do boleto #205675
 * (tenant 13, nosso_numero=10012, bank_account_id=14).
 *
 * Esse boleto já foi corrigido nesta sessão (bank_fee=1.50, amount_paid=1044.48)
 * ANTES da coluna bank_fee_breakdown existir — ver
 * tasks/oneoff_audit_bank_api_boletos_20260903.php e a migration
 * app/Database/Migrations/131_boleto_bank_fee_breakdown.sql. Este script NÃO
 * mexe em amount_paid/bank_fee/encargos — só preenche o detalhe que faltou.
 *
 * Reconsulta queryBoletoStatus ao vivo (mesma estrutura de montagem de
 * $account usada em oneoff_audit_bank_api_boletos_20260903.php) e extrai o
 * breakdown via BankHistoryAmountParser::extractBankFeeBreakdown().
 *
 * Uso:
 *   php tasks/oneoff_backfill_bank_fee_breakdown_205675_20260903.php            # dry-run (padrão)
 *   php tasks/oneoff_backfill_bank_fee_breakdown_205675_20260903.php --apply    # grava
 */

declare(strict_types=1);

use App\Banking\ProviderFactory;
use App\Core\Database;
use App\Core\Logger;
use App\Support\BankHistoryAmountParser;

$basePath = dirname(__DIR__);
require $basePath . '/vendor/autoload.php';

$envFile = $basePath . '/.env';
if (is_file($envFile)) {
    $parsed = parse_ini_file($envFile, false, INI_SCANNER_RAW);
    if (is_array($parsed)) {
        foreach ($parsed as $key => $value) {
            if (getenv((string) $key) === false) {
                putenv("{$key}={$value}");
            }
        }
    }
}

$apply = in_array('--apply', $argv, true);

const BOLETO_ID = 205675;
const TENANT_ID = 13;

$pdo = Database::getInstance()->getConnection();
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

$stmt = $pdo->prepare(
    'SELECT
        b.id AS boleto_id, b.tenant_id, b.nosso_numero, b.bank_fee, b.bank_fee_breakdown,
        b.bank_account_id,
        ba.number AS account_number, ba.digit AS account_digit, ba.agreement_code,
        ba.wallet_code, ba.wallet_variation, ba.sicoob_contract, ba.account_type,
        bb2.code_febraban AS bank_code_febraban, bb2.name AS bank_name,
        br.code AS branch_code, br.digit AS branch_digit,
        t.name AS tenant_name, t.cnpj AS tenant_document
     FROM boletos b
     INNER JOIN bank_accounts ba ON ba.id = b.bank_account_id
     INNER JOIN bank_branches br ON br.id = ba.branch_id
     INNER JOIN banks bb2 ON bb2.id = br.bank_id
     INNER JOIN tenants t ON t.id = b.tenant_id
     WHERE b.id = :id AND b.tenant_id = :tenant_id
     LIMIT 1'
);
$stmt->execute(['id' => BOLETO_ID, 'tenant_id' => TENANT_ID]);
$row = $stmt->fetch(PDO::FETCH_ASSOC);

if ($row === false) {
    echo "Boleto #" . BOLETO_ID . " tenant " . TENANT_ID . " não encontrado. Abortando.\n";
    exit(1);
}

echo '[' . date('Y-m-d H:i:s') . "] Boleto #{$row['boleto_id']} tenant {$row['tenant_id']} nosso_numero={$row['nosso_numero']} (banco: {$row['bank_name']})\n";
echo ($apply ? '[APPLY MODE]' : '[DRY-RUN]') . "\n\n";

echo "Estado atual: bank_fee={$row['bank_fee']} bank_fee_breakdown=" . ($row['bank_fee_breakdown'] ?? 'NULL') . "\n";

if ($row['bank_fee_breakdown'] !== null) {
    echo "ABORTADO — bank_fee_breakdown já preenchido, nada a fazer (script é backfill pontual, não sobrescreve).\n";
    exit(0);
}

$account = $row;
$account['id'] = (int) $row['bank_account_id'];

$provider = ProviderFactory::for($account);
$bankStatus = $provider->queryBoletoStatus($account, (string) $row['nosso_numero']);

$breakdown = BankHistoryAmountParser::extractBankFeeBreakdown($bankStatus);
$bankFeeReal = BankHistoryAmountParser::extractBankFee($bankStatus);

echo "Breakdown extraído da resposta ao vivo:\n";
foreach ($breakdown as $entry) {
    echo "  - {$entry['descricao']} = R$ " . number_format($entry['valor'], 2, ',', '.')
        . ($entry['data'] ? " ({$entry['data']})" : '') . "\n";
}
echo "Soma (extractBankFee): " . ($bankFeeReal ?? 'null') . " | bank_fee já gravado: {$row['bank_fee']}\n\n";

if ($breakdown === []) {
    echo "ABORTADO — resposta ao vivo não trouxe nenhuma tarifa identificável. Nada será gravado.\n";
    exit(1);
}

if ($bankFeeReal === null || abs($bankFeeReal - round((float) $row['bank_fee'], 2)) > 0.01) {
    echo "ABORTADO — soma do breakdown (" . ($bankFeeReal ?? 'null') . ") não bate com bank_fee já gravado ({$row['bank_fee']}). Revisar manualmente antes de aplicar.\n";
    exit(1);
}

if (!$apply) {
    echo "Dry-run — nada foi gravado. Rode com --apply para persistir.\n";
    exit(0);
}

$pdo->beginTransaction();
try {
    $guard = $pdo->prepare(
        'SELECT bank_fee, bank_fee_breakdown FROM boletos
          WHERE id = :id AND tenant_id = :tenant_id LIMIT 1 FOR UPDATE'
    );
    $guard->execute(['id' => BOLETO_ID, 'tenant_id' => TENANT_ID]);
    $current = $guard->fetch(PDO::FETCH_ASSOC);

    if ($current === false
        || abs(round((float) $current['bank_fee'], 2) - round((float) $row['bank_fee'], 2)) > 0.001
        || $current['bank_fee_breakdown'] !== null
    ) {
        $pdo->rollBack();
        echo "ABORTADO — estado do registro mudou desde o diagnóstico, não aplicado.\n";
        exit(1);
    }

    $update = $pdo->prepare(
        'UPDATE boletos SET bank_fee_breakdown = :breakdown
          WHERE id = :id AND tenant_id = :tenant_id'
    );
    $update->execute([
        'breakdown' => json_encode($breakdown, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        'id' => BOLETO_ID,
        'tenant_id' => TENANT_ID,
    ]);

    $pdo->commit();

    Logger::write('oneoff_backfill_bank_fee_breakdown_205675: aplicado', 'INFO', [
        'boleto_id' => BOLETO_ID,
        'tenant_id' => TENANT_ID,
        'breakdown' => $breakdown,
    ]);

    echo "APLICADO.\n";
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    echo "ERRO ao aplicar — {$e->getMessage()}\n";
    exit(1);
}
