<?php

/**
 * Baixa boletos liquidados no Sicoob e reconcilia a tarifa real via API de movimentações.
 *
 * Uso:
 *   php tasks/sync_sicoob_movements.php --tenant 13 --from 2026-07-01 --to 2026-07-02
 *   php tasks/sync_sicoob_movements.php --tenant 13 --account 14 --from 2026-07-01 --to 2026-07-02 --dry-run
 *
 * Observação: a API Sicoob limita movimentações a janelas de até 2 dias;
 * o serviço divide períodos maiores automaticamente.
 */

declare(strict_types=1);

define('BASE_PATH', dirname(__DIR__));
define('APP_PATH', BASE_PATH . '/app');

$envFile = BASE_PATH . '/.env';
if (is_file($envFile)) {
    $parsed = parse_ini_file($envFile, false, INI_SCANNER_RAW);
    if (is_array($parsed)) {
        foreach ($parsed as $key => $value) {
            if (getenv((string) $key) === false) {
                putenv("{$key}={$value}");
                $_ENV[(string) $key] = $value;
                $_SERVER[(string) $key] = $value;
            }
        }
    }
}
unset($envFile, $parsed, $key, $value);

$autoload = BASE_PATH . '/vendor/autoload.php';
if (!is_file($autoload)) {
    fwrite(STDERR, "vendor/autoload.php não encontrado. Execute: composer install\n");
    exit(1);
}
require $autoload;
require APP_PATH . '/Core/Database.php';

$args = parseArgs($argv);
$tenantId = (int) ($args['tenant'] ?? 0);
$accountId = (int) ($args['account'] ?? 0);
$from = (string) ($args['from'] ?? date('Y-m-d', strtotime('-2 days')));
$to = (string) ($args['to'] ?? date('Y-m-d'));
$dryRun = array_key_exists('dry-run', $args);
$waitSeconds = (int) ($args['wait'] ?? 30);
$pollSeconds = (int) ($args['poll'] ?? 5);

if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $from) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $to)) {
    fwrite(STDERR, "Informe --from e --to no formato YYYY-MM-DD.\n");
    exit(1);
}

$service = new App\Services\SicoobMovementReconciliationService();
$result = $service->reconcileLiquidations($tenantId, $accountId, $from, $to, $dryRun, $waitSeconds, $pollSeconds);

echo '[' . date('Y-m-d H:i:s') . '] Sicoob movimentações'
    . ($dryRun ? ' [DRY-RUN]' : '')
    . " tenant={$tenantId} account={$accountId} from={$from} to={$to}" . PHP_EOL;
echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL;

/** @return array<string, string|bool> */
function parseArgs(array $argv): array
{
    $parsed = [];
    for ($i = 1; $i < count($argv); $i++) {
        $arg = (string) $argv[$i];
        if (!str_starts_with($arg, '--')) {
            continue;
        }

        $key = substr($arg, 2);
        if (str_contains($key, '=')) {
            [$name, $value] = explode('=', $key, 2);
            $parsed[$name] = $value;
            continue;
        }

        $next = $argv[$i + 1] ?? null;
        if (is_string($next) && !str_starts_with($next, '--')) {
            $parsed[$key] = $next;
            $i++;
        } else {
            $parsed[$key] = true;
        }
    }

    return $parsed;
}
