<?php

declare(strict_types=1);

// Uso: php tasks/migrate_scva_movimentacoes_inactive_2019.php [--apply]
// Complementa tasks/migrate_scva_movimentacoes.php: migra os boletos "não baixados" (N) de
// contribuintes INATIVOS a partir do exercício 2019 (decisão tomada com o sindicato — o período
// 2001-2019 fica só como backup do banco antigo, fora do sistema novo).

$basePath = dirname(__DIR__);
require $basePath . '/vendor/autoload.php';
define('BASE_PATH', $basePath);

use App\Core\Database;

$apply = in_array('--apply', $argv, true);
$tenantId = 13;
$minExercise = 2019;
$rawDir = $basePath . '/storage/imports/scva/raw';

$pdo = Database::getInstance()->getConnection();

$typeRows = $pdo->query("SELECT id, bank_account_id, description FROM contribution_types WHERE tenant_id = {$tenantId}")->fetchAll(PDO::FETCH_ASSOC);
$classeToType = [];
foreach ($typeRows as $row) {
    if (str_contains(mb_strtoupper($row['description']), 'PATRONAL')) {
        $classeToType['1'] = [(int) $row['id'], (int) $row['bank_account_id']];
    } elseif (str_contains(mb_strtoupper($row['description']), 'SINDICAL')) {
        $classeToType['2'] = [(int) $row['id'], (int) $row['bank_account_id']];
    }
}
if (count($classeToType) !== 2) {
    fwrite(STDERR, "Não achei os 2 tipos de contribuição (Patronal/Sindical) do tenant {$tenantId}.\n");
    exit(1);
}

$companyMap = [];
$stmt = $pdo->query("SELECT id, external_code FROM companies WHERE tenant_id = {$tenantId}");
foreach ($stmt as $row) {
    $companyMap[trim((string) $row['external_code'])] = (int) $row['id'];
}

$duplicateRemap = [
    '13404' => '11322',
    '18712' => '18711',
];

$activeSet = [];
$fh = fopen($rawDir . '/CONTRIBUINTES.csv', 'r');
$header = fgetcsv($fh);
while (($data = fgetcsv($fh)) !== false) {
    $row = array_combine($header, $data);
    if (mb_strtoupper(trim((string) $row['ATIVO'])) === 'S') {
        $activeSet[trim((string) $row['CODIGO'])] = true;
    }
}
fclose($fh);

function parseLegacyDateTime(string $value): ?string
{
    $value = trim($value);
    if ($value === '') {
        return null;
    }
    $datePart = explode(' ', $value)[0];
    $parts = explode('/', $datePart);
    if (count($parts) !== 3) {
        return null;
    }
    [$month, $day, $year] = $parts;
    $year = (int) $year;
    $year += $year < 100 ? ($year < 50 ? 2000 : 1900) : 0;
    if (!checkdate((int) $month, (int) $day, $year)) {
        return null;
    }
    return sprintf('%04d-%02d-%02d', $year, (int) $month, (int) $day);
}

$insertSql = 'INSERT INTO boletos
    (tenant_id, company_id, contribution_type_id, contribution_rate_id, bank_account_id,
     exercise_year, protocol, nosso_numero, due_date, amount_original, fine_amount, interest_amount,
     total_due_amount, days_late, charges_calculated_at, amount_paid, paid_at, payment_source, payment_notes,
     status, created_at, updated_at)
    VALUES
    (:tenant_id, :company_id, :contribution_type_id, NULL, :bank_account_id,
     :exercise_year, :protocol, :nosso_numero, :due_date, :amount_original, :fine_amount, :interest_amount,
     :total_due_amount, :days_late, :charges_calculated_at, :amount_paid, :paid_at, :payment_source, :payment_notes,
     :status, :created_at, :updated_at)';
$insertStmt = $pdo->prepare($insertSql);

$fh = fopen($rawDir . '/MOVIMENTACOES.csv', 'r');
$header = fgetcsv($fh);

$counts = ['open' => 0];
$skippedOutOfScope = 0;
$orphanCompany = [];
$badExercise = 0;
$processed = 0;
$inTransaction = false;

while (($data = fgetcsv($fh)) !== false) {
    $row = array_combine($header, $data);
    $processed++;

    $baixado = trim((string) $row['BAIXADO']);
    $contribuinteCode = trim((string) $row['CONTRIBUINTE']);

    if ($baixado !== 'N' || isset($activeSet[$contribuinteCode])) {
        // Este script só cobre o complemento: N de inativos. Pagos/cancelados (qualquer status)
        // e N de ativos já foram migrados por migrate_scva_movimentacoes.php.
        $skippedOutOfScope++;
        continue;
    }

    $exercicio = (int) trim((string) $row['EXERCICIO']);
    if ($exercicio < $minExercise) {
        continue; // 2001-2019: fica só no backup do banco antigo, fora do sistema novo.
    }
    if ($exercicio > 2100) {
        $badExercise++;
        continue;
    }

    $resolvedCode = $duplicateRemap[$contribuinteCode] ?? $contribuinteCode;
    $companyId = $companyMap[$resolvedCode] ?? null;
    if ($companyId === null) {
        $orphanCompany[$contribuinteCode] = ($orphanCompany[$contribuinteCode] ?? 0) + 1;
        continue;
    }

    $classe = trim((string) $row['CLASSE']);
    if (!isset($classeToType[$classe])) {
        continue;
    }
    [$contributionTypeId, $bankAccountId] = $classeToType[$classe];

    $dueDate = parseLegacyDateTime((string) $row['VENCIMENTO']);
    if ($dueDate === null) {
        $dueDate = sprintf('%04d-12-31', $exercicio);
    }
    $createdAt = parseLegacyDateTime((string) $row['EMISSAO']) ?? $dueDate;

    $valor = (float) str_replace(',', '.', trim((string) $row['VALOR']));
    $nossoNumero = trim((string) $row['NOSSONUMERO']);
    $protocol = 'LEGADO-' . trim((string) $row['CODIGO']);

    $params = [
        'tenant_id' => $tenantId,
        'company_id' => $companyId,
        'contribution_type_id' => $contributionTypeId,
        'bank_account_id' => $bankAccountId,
        'exercise_year' => $exercicio,
        'protocol' => $protocol,
        'nosso_numero' => $nossoNumero !== '' ? $nossoNumero : null,
        'due_date' => $dueDate,
        'amount_original' => $valor,
        'fine_amount' => 0,
        'interest_amount' => 0,
        'total_due_amount' => $valor,
        'days_late' => 0,
        'charges_calculated_at' => null,
        'amount_paid' => null,
        'paid_at' => null,
        'payment_source' => null,
        'payment_notes' => 'ATENÇÃO (migração legado SCVA): boleto nº ' . trim((string) $row['CODIGO']) . ' de contribuinte hoje inativo, nunca foi baixado no sistema legado. Pode já ter sido pago por fora — confirmar antes de cobrar. Histórico anterior a 2019 ficou só no backup do banco antigo, não migrado.',
        'status' => 'open',
        'created_at' => $createdAt . ' 00:00:00',
        'updated_at' => $createdAt . ' 00:00:00',
    ];
    $counts['open']++;

    if ($apply) {
        if (!$inTransaction) {
            $pdo->beginTransaction();
            $inTransaction = true;
        }
        $insertStmt->execute($params);
        if ($counts['open'] % 5000 === 0) {
            $pdo->commit();
            $inTransaction = false;
            echo "Progresso: {$counts['open']} inseridos...\n";
        }
    }
}
fclose($fh);

if ($apply && $inTransaction) {
    $pdo->commit();
}

echo "Processadas: {$processed} linhas\n";
echo "Fora de escopo (não é N-de-inativo): {$skippedOutOfScope}\n";
echo "Exercício inválido (descartado): {$badExercise}\n";
echo "Companhia não encontrada (órfãos): " . array_sum($orphanCompany) . " linhas, " . count($orphanCompany) . " códigos distintos\n";
if (count($orphanCompany) > 0) {
    arsort($orphanCompany);
    echo "Amostra de códigos órfãos: " . implode(', ', array_slice(array_keys($orphanCompany), 0, 10)) . "\n";
}
echo "Total a inserir (abertos, inativos, exercício >= {$minExercise}): {$counts['open']}\n";
echo $apply ? "APLICADO.\n" : "DRY-RUN (sem --apply). Nada foi gravado.\n";
