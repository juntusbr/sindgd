<?php

/**
 * Smoke test do ShzDashboardRepository extraído na Fase 28.
 *
 * Uso:
 *   php tasks/test_shz_dashboard_repository.php
 *
 * O teste é somente leitura. Ele valida os cards do dashboard SHZ
 * e a série de crescimento de sindicatos.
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
    fwrite(STDERR, "vendor/autoload.php nao encontrado.\n");
    exit(1);
}
require $autoload;

use App\Repositories\ShzDashboardRepository;

function pass(string $message): void
{
    echo '[PASS] ' . $message . PHP_EOL;
}

function fail(string $message): never
{
    fwrite(STDERR, '[FAIL] ' . $message . PHP_EOL);
    exit(1);
}

function assertTrue(bool $condition, string $message): void
{
    if (!$condition) {
        fail($message);
    }
    pass($message);
}

try {
    $repository = new ShzDashboardRepository();
    $cards = $repository->cards();

    foreach (['sindicatos_ativos', 'usuarios_ativos', 'modulos_ativos', 'sindicatos_suspensos'] as $key) {
        assertTrue(array_key_exists($key, $cards), "Cards inclui {$key}");
        assertTrue(is_int($cards[$key]) && $cards[$key] >= 0, "{$key} é inteiro não negativo");
    }

    $series = $repository->growthSeriesValues();
    assertTrue(count($series) === 6, 'GrowthSeriesValues retorna 6 pontos');
    assertTrue(count(array_filter($series, static fn (mixed $value): bool => is_int($value) && $value >= 0)) === 6, 'GrowthSeriesValues retorna inteiros não negativos');

    echo PHP_EOL . 'Smoke test de dashboard SHZ concluido.' . PHP_EOL;
    exit(0);
} catch (Throwable $exception) {
    fail($exception->getMessage());
}
