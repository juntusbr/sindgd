<?php

/**
 * Valida a query de agregação do Balanço SindG (RepisController::sindgBalance())
 * contra os dados reais já existentes em sindg_certificates_balance_counts e
 * sindg_certificates_revocation_markers — não faz chamada HTTP (a rota exige
 * sessão autenticada com Permissions::TENANT_REPIS_VIEW), só reproduz as
 * mesmas 5 queries do controller e confere invariantes contra oráculos
 * independentes (GROUP BY simples, COUNT(*) cru) — nunca compara com números
 * fixos de um dia específico, porque tasks/sindg_certificates_sync.php roda
 * periodicamente em produção (cron) e pode ter avançado os dados entre o
 * momento em que este teste foi escrito e o momento em que é executado.
 *
 * Uso:
 *   php tasks/test_sindg_certificates_balance_query.php --tenant 9
 */

declare(strict_types=1);

define('BASE_PATH', dirname(__DIR__));

$_envFile = BASE_PATH . '/.env';
if (is_file($_envFile)) {
    $parsed = parse_ini_file($_envFile, false, INI_SCANNER_RAW);
    if (is_array($parsed)) {
        foreach ($parsed as $key => $value) {
            if (getenv((string) $key) === false) {
                putenv("{$key}={$value}");
            }
        }
    }
}
unset($_envFile, $parsed, $key, $value);

$autoload = BASE_PATH . '/vendor/autoload.php';
if (!is_file($autoload)) {
    fwrite(STDERR, "vendor/autoload.php não encontrado.\n");
    exit(1);
}
require $autoload;

use App\Core\Database;

$tenantId = 9;
foreach ($argv as $i => $arg) {
    if ($arg === '--tenant' && isset($argv[$i + 1]) && ctype_digit((string) $argv[$i + 1])) {
        $tenantId = (int) $argv[$i + 1];
    }
}

$failures = 0;

function check(string $label, mixed $actual, mixed $expected): void
{
    global $failures;
    $ok = $actual === $expected;
    echo ($ok ? '  OK   ' : '  FAIL ') . "{$label} = " . var_export($actual, true)
        . ($ok ? '' : ' (esperado ' . var_export($expected, true) . ')') . "\n";
    if (!$ok) {
        $failures++;
    }
}

$pdo = Database::getInstance()->getConnection();
$tipoProcesso = 'ADESAO_REPIS';

echo "Balanço SindG — tenant {$tenantId}, tipo_processo={$tipoProcesso}\n\n";

// ── 1. Nenhum status inesperado (pré-condição pros 3 agrupamentos de cards do
//      controller cobrirem 100% das linhas, sem categoria "esquecida") ───────
$statusEsperados = ['aprovado', 'finalizado', 'rejeitada sincomercio', 'rejeitada sincomerciario'];
$placeholders = implode(',', array_fill(0, count($statusEsperados), '?'));
$stmtInesperados = $pdo->prepare(
    "SELECT DISTINCT status FROM sindg_certificates_balance_counts
     WHERE tenant_id = ? AND tipo_processo = ? AND status NOT IN ({$placeholders})"
);
$stmtInesperados->execute([$tenantId, $tipoProcesso, ...$statusEsperados]);
$inesperados = $stmtInesperados->fetchAll(PDO::FETCH_COLUMN);
if ($inesperados !== []) {
    echo '  Status inesperado(s): ' . implode(', ', $inesperados)
        . " (cards Expedidos/Indeferidos não contam isso — só Protocoladas)\n";
}
check('nenhum status fora do catálogo conhecido', $inesperados, []);

// ── 2. Reproduz as mesmas 5 queries de RepisController::sindgBalance() ──────
//      (mantido em sincronia manual — se a query do controller mudar, atualize aqui).
$countsWhere = 'tenant_id = :tenant_id AND tipo_processo = :tipo_processo';
$markersWhere = 'rm.tenant_id = :tenant_id AND rm.tipo_processo = :tipo_processo';
$params = ['tenant_id' => $tenantId, 'tipo_processo' => $tipoProcesso];

$statusStmt = $pdo->prepare(
    "SELECT status, exercise_year, quantidade, updated_at
     FROM sindg_certificates_balance_counts
     WHERE {$countsWhere}
     ORDER BY exercise_year DESC, status ASC"
);
$statusStmt->execute($params);
$statusBreakdown = $statusStmt->fetchAll(PDO::FETCH_ASSOC);

$summaryStmt = $pdo->prepare(
    "SELECT
        COALESCE(SUM(quantidade), 0) AS protocoladas,
        COALESCE(SUM(CASE WHEN status IN ('aprovado', 'finalizado') THEN quantidade ELSE 0 END), 0) AS expedidos,
        COALESCE(SUM(CASE WHEN status IN ('rejeitada sincomercio', 'rejeitada sincomerciario') THEN quantidade ELSE 0 END), 0) AS indeferidos
     FROM sindg_certificates_balance_counts
     WHERE {$countsWhere}"
);
$summaryStmt->execute($params);
$summary = $summaryStmt->fetch(PDO::FETCH_ASSOC) ?: [];

$revocationCountStmt = $pdo->prepare(
    "SELECT COUNT(*) FROM sindg_certificates_revocation_markers rm WHERE {$markersWhere}"
);
$revocationCountStmt->execute($params);
$revocationCount = (int) $revocationCountStmt->fetchColumn();

$revocationsStmt = $pdo->prepare(
    "SELECT rm.external_code, rm.exercise_year, rm.created_at,
            companies.razao_social, companies.cnpj
     FROM sindg_certificates_revocation_markers rm
     LEFT JOIN companies ON companies.tenant_id = rm.tenant_id
        AND companies.external_code = rm.external_code
     WHERE {$markersWhere}
     ORDER BY rm.created_at DESC"
);
$revocationsStmt->execute($params);
$revocations = $revocationsStmt->fetchAll(PDO::FETCH_ASSOC);

echo "\nDado bruto hoje (informativo — muda a cada sync, não é asserção):\n";
foreach ($statusBreakdown as $row) {
    echo "  {$row['exercise_year']} / {$row['status']} = {$row['quantidade']} (atualizado {$row['updated_at']})\n";
}
echo '  Resumo: protocoladas=' . ($summary['protocoladas'] ?? 0)
    . ' expedidos=' . ($summary['expedidos'] ?? 0)
    . ' indeferidos=' . ($summary['indeferidos'] ?? 0)
    . " revogados={$revocationCount}\n";
echo '  Revogações sem contribuinte correspondente: '
    . count(array_filter($revocations, static fn (array $r): bool => $r['razao_social'] === null))
    . ' de ' . count($revocations) . "\n\n";

// ── 3. Invariantes contra oráculos independentes ─────────────────────────────

$oracleTotalStmt = $pdo->prepare(
    'SELECT COALESCE(SUM(quantidade), 0) FROM sindg_certificates_balance_counts
     WHERE tenant_id = :tenant_id AND tipo_processo = :tipo_processo'
);
$oracleTotalStmt->execute(['tenant_id' => $tenantId, 'tipo_processo' => $tipoProcesso]);
check('protocoladas bate com SUM(quantidade) irrestrito (oráculo)', (int) ($summary['protocoladas'] ?? 0), (int) $oracleTotalStmt->fetchColumn());

check(
    'protocoladas = expedidos + indeferidos (nenhum status "esquecido" fora dos 2 grupos)',
    (int) ($summary['protocoladas'] ?? 0),
    (int) ($summary['expedidos'] ?? 0) + (int) ($summary['indeferidos'] ?? 0)
);

check('COUNT(*) de revocation_markers bate com o tamanho da lista detalhada (LEFT JOIN não descarta linha)', $revocationCount, count($revocations));

$oracleRevocationStmt = $pdo->prepare(
    'SELECT COUNT(*) FROM sindg_certificates_revocation_markers
     WHERE tenant_id = :tenant_id AND tipo_processo = :tipo_processo'
);
$oracleRevocationStmt->execute(['tenant_id' => $tenantId, 'tipo_processo' => $tipoProcesso]);
check('revogados bate com COUNT(*) cru em revocation_markers (oráculo)', $revocationCount, (int) $oracleRevocationStmt->fetchColumn());

$negativas = array_filter($statusBreakdown, static fn (array $r): bool => (int) $r['quantidade'] < 0);
check('nenhuma quantidade negativa em balance_counts', count($negativas), 0);

// ── 4. Filtro por exercise_year (mesmo padrão de listProtocols()) ───────────
$anoComDado = $statusBreakdown[0]['exercise_year'] ?? null;
if ($anoComDado !== null) {
    $statusAnoStmt = $pdo->prepare(
        "SELECT exercise_year FROM sindg_certificates_balance_counts
         WHERE {$countsWhere} AND exercise_year = :exercise_year"
    );
    $statusAnoStmt->execute($params + ['exercise_year' => (int) $anoComDado]);
    $anos = array_unique(array_map('intval', $statusAnoStmt->fetchAll(PDO::FETCH_COLUMN)));
    check("filtro exercise_year={$anoComDado} retorna só esse ano", $anos, [(int) $anoComDado]);
} else {
    echo "  (sem nenhuma linha em balance_counts para tenant {$tenantId} — pulei o teste de filtro por ano)\n";
}

echo "\n" . ($failures === 0 ? "TODOS OS CASOS PASSARAM.\n" : "{$failures} CASO(S) FALHARAM.\n");
exit($failures === 0 ? 0 : 1);
