<?php

/**
 * Testes transacionais do motor de cálculo CCT.
 *
 * Uso:
 *   php tasks/test_calculation_strategies.php --tenant 9 --year 2034
 *
 * O script cria tipos, faixas e contribuintes temporários dentro de uma
 * transação e executa rollback no final. Ele não chama APIs bancárias.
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
use App\Services\CalculationService;

$tenantId = 9;
$year = 2034;

foreach ($argv as $i => $arg) {
    if ($arg === '--tenant' && isset($argv[$i + 1]) && ctype_digit((string) $argv[$i + 1])) {
        $tenantId = (int) $argv[$i + 1];
    }
    if ($arg === '--year' && isset($argv[$i + 1]) && ctype_digit((string) $argv[$i + 1])) {
        $year = (int) $argv[$i + 1];
    }
}

$pdo = Database::getInstance()->getConnection();
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$calculator = new CalculationService();

$passed = 0;
$failed = 0;

function ok(bool $condition, string $label, mixed $actual = null, mixed $expected = null): void
{
    global $passed, $failed;

    if ($condition) {
        $passed++;
        echo "[OK] {$label}\n";
        return;
    }

    $failed++;
    echo "[FAIL] {$label}";
    if ($actual !== null || $expected !== null) {
        echo ' — esperado=' . json_encode($expected, JSON_UNESCAPED_UNICODE)
            . ' atual=' . json_encode($actual, JSON_UNESCAPED_UNICODE);
    }
    echo "\n";
}

function closeEnough(float $actual, float $expected): bool
{
    return abs($actual - $expected) < 0.01;
}

function fetchReference(PDO $pdo, int $tenantId): array
{
    $stmt = $pdo->prepare(
        'SELECT city_id, main_activity_id, regime_id, company_size_id
         FROM companies
         WHERE tenant_id = :tenant_id
           AND city_id IS NOT NULL
           AND main_activity_id IS NOT NULL
           AND regime_id IS NOT NULL
           AND company_size_id IS NOT NULL
         ORDER BY status DESC, id DESC
         LIMIT 1'
    );
    $stmt->execute(['tenant_id' => $tenantId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($row === false) {
        throw new RuntimeException("Tenant {$tenantId} sem contribuinte de referência para montar testes.");
    }

    return $row;
}

function fetchBankAccountId(PDO $pdo, int $tenantId): int
{
    $stmt = $pdo->prepare(
        'SELECT id
         FROM bank_accounts
         WHERE tenant_id = :tenant_id AND status = 1 AND account_type <> "unused"
         ORDER BY id ASC
         LIMIT 1'
    );
    $stmt->execute(['tenant_id' => $tenantId]);
    $id = (int) ($stmt->fetchColumn() ?: 0);

    if ($id <= 0) {
        throw new RuntimeException("Tenant {$tenantId} sem conta bancária ativa para teste.");
    }

    return $id;
}

function hasColumn(PDO $pdo, string $table, string $column): bool
{
    $stmt = $pdo->prepare(
        'SELECT COUNT(*)
         FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE()
           AND TABLE_NAME = :table_name
           AND COLUMN_NAME = :column_name'
    );
    $stmt->execute(['table_name' => $table, 'column_name' => $column]);

    return (int) $stmt->fetchColumn() > 0;
}

function createType(PDO $pdo, int $tenantId, int $bankAccountId, string $code, string $description, string $strategy, bool $includeFee = false): int
{
    $hasCode = hasColumn($pdo, 'contribution_types', 'code');
    $columns = $hasCode
        ? '(tenant_id, code, description, bank_account_id, periodicity, calculation_strategy,
             include_bank_fee, fine_percent, monthly_interest_percent, is_required_for_certificate, status)'
        : '(tenant_id, description, bank_account_id, periodicity, calculation_strategy,
             include_bank_fee, fine_percent, monthly_interest_percent, is_required_for_certificate, status)';
    $values = $hasCode
        ? '(:tenant_id, :code, :description, :bank_account_id, "annual", :strategy,
             :include_fee, 10.000000, 1.000000, 0, 1)'
        : '(:tenant_id, :description, :bank_account_id, "annual", :strategy,
             :include_fee, 10.000000, 1.000000, 0, 1)';

    $params = [
        'tenant_id' => $tenantId,
        'description' => $description,
        'bank_account_id' => $bankAccountId,
        'strategy' => $strategy,
        'include_fee' => $includeFee ? 1 : 0,
    ];
    if ($hasCode) {
        $params['code'] = $code;
    }

    $stmt = $pdo->prepare("INSERT INTO contribution_types {$columns} VALUES {$values}");
    $stmt->execute($params);

    return (int) $pdo->lastInsertId();
}

function createCompany(PDO $pdo, int $tenantId, array $reference, float $capital, int $seq): int
{
    $stmt = $pdo->prepare(
        'INSERT INTO companies
            (tenant_id, razao_social, nome_fantasia, cnpj, status, certificate_blocked,
             capital_social, city_id, main_activity_id, regime_id, company_size_id, registered_at)
         VALUES
            (:tenant_id, :razao_social, :nome_fantasia, :cnpj, 1, 0,
             :capital_social, :city_id, :main_activity_id, :regime_id, :company_size_id, CURDATE())'
    );
    $stmt->execute([
        'tenant_id' => $tenantId,
        'razao_social' => 'TESTE CALCULO CCT ' . $seq,
        'nome_fantasia' => 'TESTE CCT ' . $seq,
        'cnpj' => sprintf('99.999.%03d/%04d-%02d', $seq, $tenantId, $seq % 99),
        'capital_social' => $capital,
        'city_id' => (int) $reference['city_id'],
        'main_activity_id' => (int) $reference['main_activity_id'],
        'regime_id' => (int) $reference['regime_id'],
        'company_size_id' => (int) $reference['company_size_id'],
    ]);

    return (int) $pdo->lastInsertId();
}

function createRate(PDO $pdo, int $tenantId, int $typeId, int $year, ?int $companySizeId, float $start, ?float $end, float $aliquot, float $add, float $min, ?float $max, string $label): int
{
    $stmt = $pdo->prepare(
        'INSERT INTO contribution_rates
            (tenant_id, contribution_type_id, company_size_id, exercise_year, range_start, range_end,
             aliquot, add_amount, min_amount, max_amount, version, row_description, status)
         VALUES
            (:tenant_id, :type_id, :company_size_id, :year, :range_start, :range_end,
             :aliquot, :add_amount, :min_amount, :max_amount, 1, :label, 1)'
    );
    $stmt->execute([
        'tenant_id' => $tenantId,
        'type_id' => $typeId,
        'company_size_id' => $companySizeId,
        'year' => $year,
        'range_start' => $start,
        'range_end' => $end,
        'aliquot' => $aliquot,
        'add_amount' => $add,
        'min_amount' => $min,
        'max_amount' => $max,
        'label' => $label,
    ]);

    return (int) $pdo->lastInsertId();
}

try {
    $reference = fetchReference($pdo, $tenantId);
    $bankAccountId = fetchBankAccountId($pdo, $tenantId);
    $companySizeId = (int) $reference['company_size_id'];

    $pdo->beginTransaction();

    $pdo->prepare('UPDATE bank_accounts SET boleto_fee = 3.21 WHERE id = :id AND tenant_id = :tenant_id')
        ->execute(['id' => $bankAccountId, 'tenant_id' => $tenantId]);

    $suffix = date('His') . random_int(100, 999);
    $progressiveTypeId = createType($pdo, $tenantId, $bankAccountId, "TSTPROG{$suffix}", 'TESTE CCT PROGRESSIVO', 'progressive');
    $gapTypeId = createType($pdo, $tenantId, $bankAccountId, "TSTGAP{$suffix}", 'TESTE CCT GAP', 'progressive');
    $feeTypeId = createType($pdo, $tenantId, $bankAccountId, "TSTFEE{$suffix}", 'TESTE CCT TAXA', 'progressive', true);
    $fixedTypeId = createType($pdo, $tenantId, $bankAccountId, "TSTFIX{$suffix}", 'TESTE CCT FIXO', 'fixed_by_size');

    createRate($pdo, $tenantId, $progressiveTypeId, $year, null, 0.00, 1000.00, 0.010000, 0.00, 50.00, null, 'Minimo');
    createRate($pdo, $tenantId, $progressiveTypeId, $year, null, 1000.01, 100000.00, 0.010000, 100.00, 0.00, null, 'Faixa intermediaria');
    createRate($pdo, $tenantId, $progressiveTypeId, $year, null, 100000.01, null, 0.020000, 100.00, 0.00, 1000.00, 'Maximo');
    createRate($pdo, $tenantId, $gapTypeId, $year, null, 0.00, 1000.00, 0.010000, 0.00, 0.00, null, 'Gap inicial');
    createRate($pdo, $tenantId, $gapTypeId, $year, null, 2000.00, null, 0.010000, 0.00, 0.00, null, 'Gap final');
    createRate($pdo, $tenantId, $feeTypeId, $year, null, 0.00, null, 0.000000, 100.00, 0.00, null, 'Com taxa bancaria');
    createRate($pdo, $tenantId, $fixedTypeId, $year, $companySizeId, 0.00, null, 0.000000, 150.00, 0.00, null, 'Fixo por porte');

    $companyMin = createCompany($pdo, $tenantId, $reference, 100.00, 1);
    $companyMid = createCompany($pdo, $tenantId, $reference, 50000.00, 2);
    $companyMax = createCompany($pdo, $tenantId, $reference, 900000.00, 3);
    $companyGap = createCompany($pdo, $tenantId, $reference, 1500.00, 4);

    $min = $calculator->calculate($companyMin, $progressiveTypeId, $year, $pdo, $tenantId);
    ok($min !== null && closeEnough((float) $min['amount'], 50.00), 'Progressivo aplica valor mínimo', $min['amount'] ?? null, 50.00);

    $mid = $calculator->calculate($companyMid, $progressiveTypeId, $year, $pdo, $tenantId);
    ok($mid !== null && closeEnough((float) $mid['amount'], 600.00), 'Progressivo calcula faixa intermediária', $mid['amount'] ?? null, 600.00);

    $max = $calculator->calculate($companyMax, $progressiveTypeId, $year, $pdo, $tenantId);
    ok($max !== null && closeEnough((float) $max['amount'], 1000.00), 'Progressivo aplica teto máximo', $max['amount'] ?? null, 1000.00);

    $gap = $calculator->calculate($companyGap, $gapTypeId, $year, $pdo, $tenantId);
    ok($gap === null, 'Capital em lacuna retorna sem cálculo', $gap, null);

    $fee = $calculator->calculate($companyMin, $feeTypeId, $year, $pdo, $tenantId);
    ok($fee !== null && closeEnough((float) $fee['amount'], 103.21) && closeEnough((float) $fee['bank_fee'], 3.21), 'Taxa bancária compõe valor quando habilitada', $fee, ['amount' => 103.21, 'bank_fee' => 3.21]);

    $fixed = $calculator->calculate($companyMin, $fixedTypeId, $year, $pdo, $tenantId);
    ok($fixed !== null && closeEnough((float) $fixed['amount'], 150.00), 'Valor fixo por porte permanece válido', $fixed['amount'] ?? null, 150.00);

    $charges = $calculator->calculateCharges(
        100.00,
        new DateTimeImmutable('2026-01-12'),
        new DateTimeImmutable('2026-01-27'),
        10.00,
        1.00,
        $tenantId
    );
    ok(
        $charges['days_late'] === 15
        && closeEnough($charges['fine_amount'], 10.00)
        && closeEnough($charges['interest_amount'], 0.50)
        && closeEnough($charges['total_amount'], 110.50),
        'Encargos de mora calculam multa fixa e juros pro-rata',
        $charges,
        ['days_late' => 15, 'fine_amount' => 10.00, 'interest_amount' => 0.50, 'total_amount' => 110.50]
    );

    $pdo->rollBack();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    fwrite(STDERR, '[ERRO] ' . $e->getMessage() . PHP_EOL);
    exit(1);
}

echo "\nResumo: {$passed}/7 OK, {$failed}/7 FAIL\n";
exit($failed > 0 ? 1 : 0);
