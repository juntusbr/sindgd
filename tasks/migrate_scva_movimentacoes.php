<?php

declare(strict_types=1);

// Uso: php tasks/migrate_scva_movimentacoes.php [--apply]
// Migra MOVIMENTACOES.csv (boletos históricos do SCVA) para a tabela `boletos` do tenant 13.
// Escopo (decidido com o usuário): pagos (S) e cancelados (C) de TODOS os contribuintes (ativos+inativos);
// não baixados (N) SOMENTE de contribuintes hoje ativos. Não baixados de inativos ficam de fora.

$basePath = dirname(__DIR__);
require $basePath . '/vendor/autoload.php';
define('BASE_PATH', $basePath);

use App\Core\Database;

$apply = in_array('--apply', $argv, true);
$tenantId = 13;
$rawDir = $basePath . '/storage/imports/scva/raw';

$pdo = Database::getInstance()->getConnection();

// Mapas de contribution_type -> bank_account (já existentes no tenant 13).
$typeRows = $pdo->query("SELECT id, bank_account_id, description FROM contribution_types WHERE tenant_id = {$tenantId}")->fetchAll(PDO::FETCH_ASSOC);
$classeToType = []; // CLASSE legado (1=Patronal, 2=Sindical) -> [type_id, bank_account_id]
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

// Mapa external_code -> company id (cobre ativos e inativos, já migrados).
$companyMap = [];
$stmt = $pdo->query("SELECT id, external_code FROM companies WHERE tenant_id = {$tenantId}");
foreach ($stmt as $row) {
    $companyMap[trim((string) $row['external_code'])] = (int) $row['id'];
}

// Códigos de contribuintes descartados por serem duplicata 100% idêntica na criação do dataset
// de inativos (ver companies_inactive_final.json) — boletos desses códigos remapeiam para o
// código que sobreviveu, em vez de virarem órfãos.
$duplicateRemap = [
    '13404' => '11322',
    '18712' => '18711',
];

// Conjunto de contribuintes ATIVOS no legado (para filtrar o bucket N).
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
     total_due_amount, days_late, charges_calculated_at, amount_paid, paid_at, bank_fee, payment_source, payment_notes,
     status, created_at, updated_at)
    VALUES
    (:tenant_id, :company_id, :contribution_type_id, NULL, :bank_account_id,
     :exercise_year, :protocol, :nosso_numero, :due_date, :amount_original, :fine_amount, :interest_amount,
     :total_due_amount, :days_late, :charges_calculated_at, :amount_paid, :paid_at, :bank_fee, :payment_source, :payment_notes,
     :status, :created_at, :updated_at)';
$insertStmt = $pdo->prepare($insertSql);

$fh = fopen($rawDir . '/MOVIMENTACOES.csv', 'r');
$header = fgetcsv($fh);

$counts = ['paid' => 0, 'cancelled' => 0, 'open' => 0];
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

    if ($baixado === 'N' && !isset($activeSet[$contribuinteCode])) {
        $skippedOutOfScope++;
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

    $exercicio = (int) trim((string) $row['EXERCICIO']);
    if ($exercicio < 1990 || $exercicio > 2100) {
        $badExercise++;
        continue;
    }

    $dueDate = parseLegacyDateTime((string) $row['VENCIMENTO']);
    if ($dueDate === null) {
        $dueDate = sprintf('%04d-12-31', $exercicio);
    }
    $createdAt = parseLegacyDateTime((string) $row['EMISSAO']) ?? $dueDate;

    $valor = (float) str_replace(',', '.', trim((string) $row['VALOR']));
    $total = (float) str_replace(',', '.', trim((string) $row['TOTAL']));
    $juros = (float) str_replace(',', '.', trim((string) $row['JUROS']));
    $tarifa = (float) str_replace(',', '.', trim((string) ($row['TARIFA'] ?? '0')));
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
        'created_at' => $createdAt . ' 00:00:00',
        'updated_at' => $createdAt . ' 00:00:00',
    ];

    if ($baixado === 'S') {
        $paidAt = parseLegacyDateTime((string) $row['PAGAMENTO']) ?? $dueDate;
        $params += [
            'fine_amount' => 0,
            'interest_amount' => $juros,
            'total_due_amount' => $total > 0 ? $total : $valor,
            'days_late' => 0,
            'charges_calculated_at' => $paidAt . ' 00:00:00',
            'amount_paid' => $total > 0 ? $total : $valor,
            'paid_at' => $paidAt,
            'bank_fee' => $tarifa,
            'payment_source' => 'bank_return',
            'payment_notes' => 'Migração legado (SCVA) — boleto legado nº ' . trim((string) $row['CODIGO']),
            'status' => 'paid',
        ];
        $counts['paid']++;
    } elseif ($baixado === 'C') {
        $params += [
            'fine_amount' => 0,
            'interest_amount' => 0,
            'total_due_amount' => $valor,
            'days_late' => 0,
            'charges_calculated_at' => null,
            'amount_paid' => null,
            'paid_at' => null,
            'bank_fee' => 0,
            'payment_source' => null,
            'payment_notes' => 'Migração legado (SCVA) — boleto legado nº ' . trim((string) $row['CODIGO']) . ' (cancelado no legado).',
            'status' => 'cancelled',
        ];
        $counts['cancelled']++;
    } else { // N, só ativos chegam aqui
        $params += [
            'fine_amount' => 0,
            'interest_amount' => 0,
            'total_due_amount' => $valor,
            'days_late' => 0,
            'charges_calculated_at' => null,
            'amount_paid' => null,
            'paid_at' => null,
            'bank_fee' => 0,
            'payment_source' => null,
            'payment_notes' => 'ATENÇÃO (migração legado SCVA): boleto nº ' . trim((string) $row['CODIGO']) . ' nunca foi baixado no sistema legado. Pode já ter sido pago por fora — confirmar com o contribuinte antes de cobrar.',
            'status' => 'open',
        ];
        $counts['open']++;
    }

    if ($apply) {
        if (!$inTransaction) {
            $pdo->beginTransaction();
            $inTransaction = true;
        }
        $insertStmt->execute($params);
        if (($counts['paid'] + $counts['cancelled'] + $counts['open']) % 5000 === 0) {
            $pdo->commit();
            $inTransaction = false;
            echo "Progresso: " . ($counts['paid'] + $counts['cancelled'] + $counts['open']) . " inseridos...\n";
        }
    }
}
fclose($fh);

if ($apply && $inTransaction) {
    $pdo->commit();
}

echo "Processadas: {$processed} linhas\n";
echo "Fora de escopo (N de inativos): {$skippedOutOfScope}\n";
echo "Exercício inválido (descartado): {$badExercise}\n";
echo "Companhia não encontrada (órfãos): " . array_sum($orphanCompany) . " linhas, " . count($orphanCompany) . " códigos distintos\n";
if (count($orphanCompany) > 0) {
    arsort($orphanCompany);
    echo "Amostra de códigos órfãos: " . implode(', ', array_slice(array_keys($orphanCompany), 0, 10)) . "\n";
}
echo "Resultado: pagos={$counts['paid']}, cancelados={$counts['cancelled']}, abertos={$counts['open']}\n";
echo "Total a inserir: " . array_sum($counts) . "\n";
echo $apply ? "APLICADO.\n" : "DRY-RUN (sem --apply). Nada foi gravado.\n";
