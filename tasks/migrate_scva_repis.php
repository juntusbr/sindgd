<?php

declare(strict_types=1);

// Uso: php tasks/migrate_scva_repis.php [--apply]
// Migra CERTIFICADO.csv (protocolos REPIS históricos do SCVA) para repis_protocols do tenant 13.
// Mapa de SITUACAO: "Emitido" => approved; "Ind.*" => rejected; demais => pending.

$basePath = dirname(__DIR__);
require $basePath . '/vendor/autoload.php';
define('BASE_PATH', $basePath);

use App\Core\Database;

$apply = in_array('--apply', $argv, true);
$tenantId = 13;
$csvPath = $basePath . '/storage/imports/scva/raw/CERTIFICADO.csv';

if (!file_exists($csvPath)) {
    fwrite(STDERR, "Arquivo não encontrado: {$csvPath}\n");
    exit(1);
}

$pdo = Database::getInstance()->getConnection();

// Mapa CNPJ → company_id para o tenant 13.
$companyByCnpj = [];
$rows = $pdo->query("SELECT id, cnpj FROM companies WHERE tenant_id = {$tenantId}")->fetchAll(PDO::FETCH_ASSOC);
foreach ($rows as $row) {
    $cnpjNorm = preg_replace('/\D/', '', (string) $row['cnpj']);
    $companyByCnpj[$cnpjNorm] = (int) $row['id'];
}
echo 'Empresas carregadas no mapa: ' . count($companyByCnpj) . "\n";

// Lista de valores distintos de SITUACAO antes de iniciar.
$situacaoDistinct = [];

$fp = fopen($csvPath, 'r');
fgetcsv($fp); // cabeçalho

$inserted = 0;
$skipped = 0;
$errors = 0;

$stmt = $apply ? $pdo->prepare(
    'INSERT INTO repis_protocols
        (tenant_id, company_id, exercise_year, protocol_number, situation, received_at, issued_at, notes, source, created_by)
     VALUES
        (:tenant_id, :company_id, :exercise_year, :protocol_number, :situation, :received_at, :issued_at, :notes, "legacy", NULL)'
) : null;

while (($row = fgetcsv($fp)) !== false) {
    // CODIGO,STATUS,CONTRIBUINTE,NOME,CNPJ,ESCRITORIO,DTCADASTRO,PERIODO,PORTE,OBS,SITUACAO,DTEXPEDICAO
    [$codigo, $status, $contribuinte, $nome, $cnpjRaw, $escritorio, $dtCadastro, $periodo, $porte, $obs, $situacaoRaw, $dtExpedicao] = array_pad($row, 12, '');

    $situacaoDistinct[$situacaoRaw] = ($situacaoDistinct[$situacaoRaw] ?? 0) + 1;

    $cnpj = preg_replace('/\D/', '', trim($cnpjRaw));
    if (strlen($cnpj) !== 14) {
        echo "  CNPJ inválido ({$cnpjRaw}) — pulando linha.\n";
        $skipped++;
        continue;
    }

    $companyId = $companyByCnpj[$cnpj] ?? null;
    if ($companyId === null) {
        $skipped++;
        continue;
    }

    $year = (int) trim($periodo);
    if ($year < 2000 || $year > 2100) {
        echo "  Exercício inválido ({$periodo}) para CNPJ {$cnpjRaw} — pulando.\n";
        $skipped++;
        continue;
    }

    $situacaoTrim = trim($situacaoRaw);
    if ($situacaoTrim === 'Emitido') {
        $situation = 'approved';
    } elseif (str_starts_with($situacaoTrim, 'Ind.')) {
        $situation = 'rejected';
    } else {
        $situation = 'pending';
    }

    $receivedAt = null;
    if ($dtCadastro !== '') {
        $ts = strtotime(trim($dtCadastro));
        if ($ts !== false) {
            $receivedAt = date('Y-m-d', $ts);
        }
    }

    $issuedAt = null;
    if ($dtExpedicao !== '') {
        $ts = strtotime(trim($dtExpedicao));
        if ($ts !== false) {
            $issuedAt = date('Y-m-d', $ts);
        }
    }

    $protocolNumber = 'SCVA-' . ltrim(trim($codigo), '0') . '-' . $year;
    $notes = trim($obs) !== '' ? trim($obs) : null;

    if ($apply) {
        try {
            $stmt->execute([
                'tenant_id' => $tenantId,
                'company_id' => $companyId,
                'exercise_year' => $year,
                'protocol_number' => $protocolNumber,
                'situation' => $situation,
                'received_at' => $receivedAt,
                'issued_at' => $issuedAt,
                'notes' => $notes,
            ]);
            $inserted++;
        } catch (Throwable $e) {
            fwrite(STDERR, "  Erro ao inserir CNPJ {$cnpjRaw}: {$e->getMessage()}\n");
            $errors++;
        }
    } else {
        $inserted++;
    }
}

fclose($fp);

echo "\n=== Valores distintos de SITUACAO ===\n";
arsort($situacaoDistinct);
foreach ($situacaoDistinct as $sit => $count) {
    echo "  '{$sit}': {$count}\n";
}

echo "\n=== Resultado " . ($apply ? '(APLICADO)' : '(dry-run — use --apply para gravar)') . " ===\n";
echo "  Inseridos : {$inserted}\n";
echo "  Pulados   : {$skipped} (CNPJ não encontrado ou inválido)\n";
echo "  Erros     : {$errors}\n";
