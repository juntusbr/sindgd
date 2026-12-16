<?php

declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

use App\Support\ContributionAliquot;

$passed = 0;
$failed = 0;

function ok(bool $condition, string $label): void
{
    global $passed, $failed;
    if ($condition) {
        $passed++;
        echo "[OK] {$label}\n";
        return;
    }
    $failed++;
    echo "[FAIL] {$label}\n";
}

ok(
    abs(ContributionAliquot::percentPointsToFraction(0.20) - 0.002) < 0.000001,
    '0,20% vira fração 0,002'
);
ok(
    abs(ContributionAliquot::fractionToPercentPoints(0.008) - 0.8) < 0.000001,
    'fração 0,008 vira 0,8 em pontos percentuais'
);

$capital = 100_000.0;
$add = 527.96;
$amount = round($capital * ContributionAliquot::percentPointsToFraction(0.20) + $add, 2);
ok(abs($amount - 727.96) < 0.01, 'exemplo sindical 100k × 0,20% + parcela');

echo "\nResumo: {$passed} OK, {$failed} FAIL\n";
exit($failed > 0 ? 1 : 0);