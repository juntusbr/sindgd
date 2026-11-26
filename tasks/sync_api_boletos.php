<?php

/**
 * Batch reconciler: sincroniza status de boletos open/partial registrados via API.
 *
 * Uso:
 *   php tasks/sync_api_boletos.php
 *   php tasks/sync_api_boletos.php --dry-run
 *   php tasks/sync_api_boletos.php --limit 200
 *
 * Cron (a cada hora):
 *   0 * * * * php /hdd1/apache-www/shzdev/sindG/tasks/sync_api_boletos.php >> /var/log/sindg_sync_api.log 2>&1
 */

declare(strict_types=1);

define('BASE_PATH', dirname(__DIR__));
define('APP_PATH',  BASE_PATH . '/app');

// Bootstrap de ambiente — mesmo bug do sindg_certificates_sync.php: sem
// isso, Database::getInstance() (chamado no construtor de SyncApiBoletos)
// lança RuntimeException não capturada, porque config/database.php lê
// getenv() e nada aqui carregava o .env (mesmo padrão já usado em
// tasks/test_banking_eligibility_safe_generation.php e em public/index.php).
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
    fwrite(STDERR, "vendor/autoload.php não encontrado. Execute: composer install\n");
    exit(1);
}
require $autoload;

// Carrega configuração de BD (define DSN, usuário, senha)
require APP_PATH . '/Core/Database.php';

// Parse de argumentos CLI
$dryRun = in_array('--dry-run', $argv, true);
$limit  = 100;
foreach ($argv as $i => $arg) {
    if ($arg === '--limit' && isset($argv[$i + 1]) && ctype_digit($argv[$i + 1])) {
        $limit = (int) $argv[$i + 1];
    }
}

$task = new App\Tasks\SyncApiBoletos($dryRun, $limit);
$task->run();
