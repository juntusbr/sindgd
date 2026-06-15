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

$autoload = BASE_PATH . '/vendor/autoload.php';
if (!is_file($autoload)) {
    fwrite(STDERR, "vendor/autoload.php não encontrado. Execute composer install.\n");
    exit(1);
}

require $autoload;

use App\Services\MailingEmailQueueService;

$tenantId = null;
$limit = 20;

foreach ($argv as $index => $arg) {
    if ($arg === '--tenant' && isset($argv[$index + 1]) && ctype_digit($argv[$index + 1])) {
        $tenantId = (int) $argv[$index + 1];
    }

    if ($arg === '--limit' && isset($argv[$index + 1]) && ctype_digit($argv[$index + 1])) {
        $limit = (int) $argv[$index + 1];
    }
}

if ((string) getenv('APP_ENCRYPTION_KEY') === '') {
    fwrite(STDERR, "APP_ENCRYPTION_KEY não definida.\n");
    exit(1);
}

$result = (new MailingEmailQueueService())->process($tenantId, $limit);

printf(
    "Fila processada: %d | enviados: %d | falhas: %d | ignorados: %d\n",
    (int) $result['processed'],
    (int) $result['sent'],
    (int) $result['failed'],
    (int) $result['skipped']
);
