<?php

/**
 * Auditoria de todos os boletos cuja baixa foi aplicada via API bancária
 * (payment_source = 'bank_api'), reconferindo o valor pago e a tarifa
 * contra a resposta REAL e ATUAL do banco (queryBoletoStatus), e não
 * apenas contra o que já está gravado no banco de dados.
 *
 * Motivação: SyncApiBoletos::reconcile()/BoletoStatusPollService::poll()/
 * BoletoController::syncBankStatus() tinham extração de valorPago/tarifa
 * sem (ou com) fallback textual incompleto para listaHistorico — corrigido
 * em App\Support\BankHistoryAmountParser. O bug deixa o registro
 * internamente consistente (amount_paid, fine_amount, interest_amount,
 * total_due_amount todos contaminados juntos), então SUM(total_due_amount
 * - amount_paid) sempre dá 0 mesmo nos casos errados — a única forma
 * confiável de saber se um boleto está certo é comparar contra a resposta
 * real do banco.
 *
 * Uso:
 *   php tasks/oneoff_audit_bank_api_boletos_20260903.php            # dry-run (padrão) — só imprime o diagnóstico
 *   php tasks/oneoff_audit_bank_api_boletos_20260903.php --apply    # grava as correções dos registros divergentes
 */

declare(strict_types=1);

use App\Banking\BankingApiException;
use App\Banking\ProviderFactory;
use App\Core\Database;
use App\Core\Logger;
use App\Services\BoletoPaymentService;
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

$pdo = Database::getInstance()->getConnection();
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

$stmt = $pdo->query(
    'SELECT
        b.id              AS boleto_id,
        b.tenant_id,
        b.nosso_numero,
        b.status,
        b.amount_original,
        b.amount_paid,
        b.bank_fee,
        b.fine_amount,
        b.interest_amount,
        b.total_due_amount,
        b.days_late,
        b.due_date,
        b.paid_at,
        b.contribution_type_id,
        b.company_id,
        b.bank_account_id,
        ba.number         AS account_number,
        ba.agreement_code,
        ba.wallet_code,
        ba.wallet_variation,
        ba.sicoob_contract,
        ba.account_type,
        bb2.code_febraban AS bank_code_febraban,
        bb2.name          AS bank_name,
        br.code           AS branch_code,
        br.digit          AS branch_digit,
        ba.digit          AS account_digit,
        t.name            AS tenant_name,
        t.cnpj            AS tenant_document,
        c.city_id
     FROM boletos b
     INNER JOIN bank_accounts ba  ON ba.id = b.bank_account_id
     INNER JOIN bank_branches br  ON br.id = ba.branch_id
     INNER JOIN banks bb2         ON bb2.id = br.bank_id
     INNER JOIN tenants t         ON t.id  = b.tenant_id
     INNER JOIN companies c       ON c.id = b.company_id AND c.tenant_id = b.tenant_id
     WHERE b.payment_source = "bank_api"
       AND b.status IN ("paid", "partial")
     ORDER BY b.tenant_id ASC, b.id ASC'
);
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

echo '[' . date('Y-m-d H:i:s') . '] ' . count($rows) . " boleto(s) com payment_source='bank_api' encontrados.\n";
echo ($apply ? '[APPLY MODE]' : '[DRY-RUN]') . "\n\n";

$paymentService = new BoletoPaymentService();

$countCorrect       = 0;
$countDivergent     = 0;
$countUnverifiable  = 0;
$countApplied       = 0;

foreach ($rows as $row) {
    $boletoId    = (int) $row['boleto_id'];
    $tenantId    = (int) $row['tenant_id'];
    $nossoNumero = (string) $row['nosso_numero'];

    $account = $row;
    $account['id'] = (int) $row['bank_account_id'];

    echo "Boleto #{$boletoId} tenant {$tenantId} nosso_numero={$nossoNumero} (banco: {$row['bank_name']})\n";

    try {
        $provider   = ProviderFactory::for($account);
        $bankStatus = $provider->queryBoletoStatus($account, $nossoNumero);
    } catch (BankingApiException $e) {
        echo "  NÃO VERIFICÁVEL — erro ao consultar API: {$e->getMessage()}\n\n";
        $countUnverifiable++;
        continue;
    } catch (Throwable $e) {
        echo "  NÃO VERIFICÁVEL — erro inesperado: {$e->getMessage()}\n\n";
        $countUnverifiable++;
        continue;
    }

    $valorPagoReal = BankHistoryAmountParser::extractPaidAmount($bankStatus);
    $bankFeeReal   = BankHistoryAmountParser::extractBankFee($bankStatus);

    if ($valorPagoReal === null) {
        echo "  NÃO VERIFICÁVEL — resposta do banco não trouxe valor pago identificável.\n\n";
        $countUnverifiable++;
        continue;
    }

    $amountPaidAtual = round((float) $row['amount_paid'], 2);
    $bankFeeAtual    = $row['bank_fee'] !== null ? round((float) $row['bank_fee'], 2) : null;
    $bankFeeRealCmp  = $bankFeeReal ?? 0.0;
    $bankFeeAtualCmp = $bankFeeAtual ?? 0.0;

    $divergeValor = abs($valorPagoReal - $amountPaidAtual) > 0.01;
    $divergeTarifa = abs($bankFeeRealCmp - $bankFeeAtualCmp) > 0.01;

    if (!$divergeValor && !$divergeTarifa) {
        echo "  OK — amount_paid={$amountPaidAtual} bank_fee=" . ($bankFeeAtual ?? 'null') . " já batem com o banco.\n\n";
        $countCorrect++;
        continue;
    }

    $countDivergent++;

    echo "  DIVERGENTE:\n";
    if ($divergeValor) {
        echo "    amount_paid: {$amountPaidAtual} -> {$valorPagoReal}\n";
    }
    if ($divergeTarifa) {
        echo "    bank_fee:    " . ($bankFeeAtual ?? 'null') . ' -> ' . ($bankFeeReal ?? 'null') . "\n";
    }

    $boletoForCharges = [
        'amount_original'      => $row['amount_original'],
        'due_date'             => $row['due_date'],
        'contribution_type_id' => $row['contribution_type_id'],
        'city_id'              => $row['city_id'],
    ];
    $paidAtForCharges = (string) $row['paid_at'];

    $charges = $paymentService->chargesFromBankPayment($pdo, $tenantId, $boletoForCharges, $valorPagoReal, $paidAtForCharges);

    echo "    fine_amount:      {$row['fine_amount']} -> {$charges['fine_amount']}\n";
    echo "    interest_amount:  {$row['interest_amount']} -> {$charges['interest_amount']}\n";
    echo "    total_due_amount: {$row['total_due_amount']} -> {$charges['total_amount']}\n";
    echo "    days_late:        {$row['days_late']} -> {$charges['days_late']}\n";

    if (!$apply) {
        echo "\n";
        continue;
    }

    $pdo->beginTransaction();
    try {
        $guard = $pdo->prepare(
            'SELECT amount_paid, bank_fee, status
               FROM boletos
              WHERE id = :id AND tenant_id = :tenant_id
              LIMIT 1 FOR UPDATE'
        );
        $guard->execute(['id' => $boletoId, 'tenant_id' => $tenantId]);
        $current = $guard->fetch(PDO::FETCH_ASSOC);

        $currentAmountPaid = $current !== false ? round((float) $current['amount_paid'], 2) : null;
        $currentBankFee    = $current !== false && $current['bank_fee'] !== null ? round((float) $current['bank_fee'], 2) : null;

        if ($current === false
            || abs($currentAmountPaid - $amountPaidAtual) > 0.001
            || abs(($currentBankFee ?? 0.0) - $bankFeeAtualCmp) > 0.001
        ) {
            $pdo->rollBack();
            echo "    ABORTADO — estado do registro mudou desde o diagnóstico, não aplicado.\n\n";
            continue;
        }

        $update = $pdo->prepare(
            'UPDATE boletos
                SET amount_paid = :amount_paid,
                    bank_fee = :bank_fee,
                    fine_amount = :fine_amount,
                    interest_amount = :interest_amount,
                    total_due_amount = :total_due_amount,
                    days_late = :days_late,
                    charges_calculated_at = NOW()
              WHERE id = :id AND tenant_id = :tenant_id'
        );
        $update->execute([
            'amount_paid'       => $valorPagoReal,
            'bank_fee'          => $bankFeeReal,
            'fine_amount'       => $charges['fine_amount'],
            'interest_amount'   => $charges['interest_amount'],
            'total_due_amount'  => $charges['total_amount'],
            'days_late'         => $charges['days_late'],
            'id'                => $boletoId,
            'tenant_id'         => $tenantId,
        ]);

        $pdo->commit();

        Logger::write('oneoff_audit_bank_api_boletos: correção aplicada', 'INFO', [
            'boleto_id'          => $boletoId,
            'tenant_id'          => $tenantId,
            'amount_paid_before' => $amountPaidAtual,
            'amount_paid_after'  => $valorPagoReal,
            'bank_fee_before'    => $bankFeeAtual,
            'bank_fee_after'     => $bankFeeReal,
            'charges'            => $charges,
        ]);

        $countApplied++;
        echo "    APLICADO.\n\n";
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        echo "    ERRO ao aplicar — {$e->getMessage()}\n\n";
    }
}

echo "Resumo: {$countCorrect} corretos, {$countDivergent} divergentes, {$countUnverifiable} não verificáveis"
    . ($apply ? ", {$countApplied} aplicados" : ' (dry-run — nada foi gravado)') . ".\n";
