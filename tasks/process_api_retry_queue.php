<?php

/**
 * Worker da fila api_retry_queue — retentativa de registro de boleto na API bancária.
 *
 * Percorre itens pending com next_attempt_at vencido, de todos os sindicatos,
 * e tenta registrar de novo. Não usa o endpoint HTTP.
 *
 * Uso:
 *   php tasks/process_api_retry_queue.php
 *   php tasks/process_api_retry_queue.php --tenant 13
 *   php tasks/process_api_retry_queue.php --limit 50
 *
 * Opções:
 *   --tenant {id}   Processar apenas este tenant
 *   --limit {n}     Máximo de itens nesta execução (padrão: 50)
 *
 * Cron sugerido, a cada 5 minutos (a linha copiável está logo abaixo deste bloco):
 *   /usr/bin/php /hdd1/apache-www/shzdev/sindG/tasks/process_api_retry_queue.php >> /var/log/sindg_api_retry.log 2>&1
 */

# */5 * * * * /usr/bin/php /hdd1/apache-www/shzdev/sindG/tasks/process_api_retry_queue.php >> /var/log/sindg_api_retry.log 2>&1

declare(strict_types=1);

define('BASE_PATH', dirname(__DIR__));
define('APP_PATH', BASE_PATH . '/app');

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

use App\Services\ApiRetryQueueService;

$tenantId = null;
$limit = 50;

foreach ($argv as $i => $arg) {
    if ($arg === '--tenant' && isset($argv[$i + 1]) && ctype_digit((string) $argv[$i + 1]) && (int) $argv[$i + 1] > 0) {
        $tenantId = (int) $argv[$i + 1];
    }
    if ($arg === '--limit' && isset($argv[$i + 1]) && ctype_digit((string) $argv[$i + 1]) && (int) $argv[$i + 1] > 0) {
        $limit = (int) $argv[$i + 1];
    }
}

if ((string) getenv('APP_ENCRYPTION_KEY') === '') {
    fwrite(STDERR, "Erro: APP_ENCRYPTION_KEY não definida.\n");
    exit(1);
}

$lockDir = BASE_PATH . '/storage/locks';
if (!is_dir($lockDir) && !mkdir($lockDir, 0775, true) && !is_dir($lockDir)) {
    fwrite(STDERR, "Não foi possível criar storage/locks.\n");
    exit(1);
}

$lockPath = $lockDir . '/api_retry_queue.lock';
$lockHandle = fopen($lockPath, 'c');
if ($lockHandle === false) {
    fwrite(STDERR, "Não foi possível abrir o arquivo de lock.\n");
    exit(1);
}
@chmod($lockDir, 0777);
@chmod($lockPath, 0666);
if (!flock($lockHandle, LOCK_EX | LOCK_NB)) {
    echo '[' . date('Y-m-d H:i:s') . "] Outra execução da fila api_retry_queue já está em andamento.\n";
    exit(0);
}

$stamp = static fn (): string => '[' . date('Y-m-d H:i:s') . '] ';

try {
    $result = (new ApiRetryQueueService())->process($tenantId, $limit);
} catch (Throwable $exception) {
    fwrite(STDERR, $stamp() . 'Falha ao processar a fila: ' . $exception->getMessage() . "\n");
    exit(1);
}

echo $stamp() . sprintf(
    'Fila processada: %d concluídos, %d reagendados, %d esgotados.',
    (int) $result['processed'],
    (int) $result['retried'],
    (int) $result['exhausted']
) . "\n";

foreach ($result['items'] as $item) {
    if (($item['error'] ?? null) === null || $item['error'] === '') {
        continue;
    }

    echo $stamp() . sprintf(
        'boleto %d (tenant %d, fila %d) %s: %s',
        (int) $item['boleto_id'],
        (int) $item['tenant_id'],
        (int) $item['queue_id'],
        (string) $item['outcome'],
        (string) $item['error']
    ) . "\n";
}

exit(0);
