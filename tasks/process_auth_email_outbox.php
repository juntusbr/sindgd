<?php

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
            }
        }
    }
}

require BASE_PATH . '/vendor/autoload.php';

use App\Services\AuthEmailOutboxService;

$queueId = 0;
foreach ($argv as $index => $argument) {
    if ($argument === '--id' && isset($argv[$index + 1]) && ctype_digit($argv[$index + 1])) {
        $queueId = (int) $argv[$index + 1];
    }
}

if ($queueId <= 0) {
    fwrite(STDERR, "Informe --id com o item da outbox de autenticação.\n");
    exit(1);
}

$result = (new AuthEmailOutboxService())->processId($queueId);

printf(
    "Outbox de autenticação %d: processado=%d enviado=%d falha=%d expirado=%d\n",
    $queueId,
    $result['processed'],
    $result['sent'],
    $result['failed'],
    $result['expired']
);
