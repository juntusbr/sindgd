<?php

/**
 * Valida a query de "exercício atual" usada por
 * CertificateIntegrationController::exerciseCurrent() — compara
 * repis_settings.default_exercise_year (fonte primária) contra
 * MAX(contribution_rates.exercise_year WHERE status=1) (cross-check),
 * sinalizando divergência sem falhar o teste por isso — a divergência em
 * si já foi confirmada real no tenant piloto (dado de teste de outra
 * feature contaminando contribution_rates). Também confere que
 * decision_date, quando presente, é uniforme dentro do mesmo exercício
 * (pré-condição usada pela query real, que pega LIMIT 1).
 *
 * Uso:
 *   php tasks/test_exercicio_atual_query.php --tenant 9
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

require BASE_PATH . '/vendor/autoload.php';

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

echo "Exercício atual — tenant {$tenantId}\n\n";

$stmtRepis = $pdo->prepare('SELECT default_exercise_year FROM repis_settings WHERE tenant_id = :tenant_id LIMIT 1');
$stmtRepis->execute(['tenant_id' => $tenantId]);
$repisValue = $stmtRepis->fetchColumn();
$repisYear = $repisValue !== false && $repisValue !== null ? (int) $repisValue : null;

$stmtRates = $pdo->prepare('SELECT MAX(exercise_year) FROM contribution_rates WHERE tenant_id = :tenant_id AND status = 1');
$stmtRates->execute(['tenant_id' => $tenantId]);
$ratesValue = $stmtRates->fetchColumn();
$ratesYear = $ratesValue !== false && $ratesValue !== null ? (int) $ratesValue : null;

echo 'repis_settings.default_exercise_year = ' . var_export($repisYear, true) . "\n";
echo 'MAX(contribution_rates.exercise_year WHERE status=1) = ' . var_export($ratesYear, true) . "\n";

if ($repisYear !== null && $ratesYear !== null && abs($repisYear - $ratesYear) > 1) {
    echo "  ATENÇÃO: divergência > 1 ano entre as duas fontes — revisar dado de contribution_rates antes de confiar cegamente no MAX().\n";
}

check('repis_settings tem um valor plausível (2000-2100) quando presente', $repisYear === null || ($repisYear >= 2000 && $repisYear <= 2100), true);

$exerciseYear = $repisYear ?? $ratesYear ?? (int) date('Y');
echo "exercise_year resolvido (o que o endpoint retornaria) = {$exerciseYear}\n";
$anoReferencia = ($exerciseYear - 1) . '/' . $exerciseYear;
echo "ano_referencia correspondente (Certificados) = {$anoReferencia}\n\n";

// decision_date: confirma que é uniforme dentro do mesmo exercício (a
// query real do endpoint faz LIMIT 1 — se não fosse uniforme, pegar
// "qualquer uma" seria arbitrário).
$stmtDecision = $pdo->prepare(
    'SELECT COUNT(DISTINCT decision_date) qtd, MIN(decision_date) valor
       FROM contribution_rates
      WHERE tenant_id = :tenant_id AND exercise_year = :exercise_year AND status = 1
        AND decision_date IS NOT NULL'
);
$stmtDecision->execute(['tenant_id' => $tenantId, 'exercise_year' => $exerciseYear]);
$decision = $stmtDecision->fetch(PDO::FETCH_ASSOC);
$decisionCount = (int) ($decision['qtd'] ?? 0);

echo 'decision_date distintos para exercise_year=' . $exerciseYear . ': ' . $decisionCount
    . ($decisionCount > 0 ? ' (valor: ' . $decision['valor'] . ')' : ' (nenhum — decision_date é NULL nesse exercício)') . "\n";
check('decision_date é uniforme (0 ou 1 valor distinto) dentro do exercício', $decisionCount <= 1, true);

echo "\n" . ($failures === 0 ? "TODOS OS CASOS PASSARAM.\n" : "{$failures} CASO(S) FALHARAM.\n");
exit($failures === 0 ? 0 : 1);
