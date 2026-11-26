<?php

/**
 * Consumidor da Direção 2 da integração com o sistema de certificados:
 * para cada tenant com credencial configurada, busca o histórico de
 * certificados que mudou e atualiza contagens agregadas
 * (sindg_certificates_balance_counts) e marcadores mínimos de revogação
 * (sindg_certificates_revocation_markers) — nunca guarda uma cópia por
 * linha do histórico.
 *
 * Uso:
 *   php tasks/sindg_certificates_sync.php
 *   php tasks/sindg_certificates_sync.php --dry-run
 *   php tasks/sindg_certificates_sync.php --limit 200
 *
 * Cron (a cada 15 minutos — cada tenant é uma instalação própria do
 * sistema de certificados, com seu próprio rate limit de 30 req/60s;
 * não há necessidade de cadência mais curta que isso):
 *   0,15,30,45 * * * * php /hdd1/apache-www/shzdev/sindG/tasks/sindg_certificates_sync.php >> /var/log/sindg_certificates_sync.log 2>&1
 */

declare(strict_types=1);

define('BASE_PATH', dirname(__DIR__));
define('APP_PATH',  BASE_PATH . '/app');

// Bootstrap de ambiente — sem isso, Database::getInstance() (chamado logo no
// construtor de SindgCertificatesSync) lança RuntimeException não capturada
// antes mesmo de logar "Início", porque config/database.php lê getenv() e
// nada aqui carregava o .env (mesmo padrão já usado em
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

require APP_PATH . '/Core/Database.php';

$dryRun = in_array('--dry-run', $argv, true);
$limit  = 200;
foreach ($argv as $i => $arg) {
    if ($arg === '--limit' && isset($argv[$i + 1]) && ctype_digit($argv[$i + 1])) {
        $limit = (int) $argv[$i + 1];
    }
}

$task = new App\Tasks\SindgCertificatesSync($dryRun, $limit);
$task->run();
