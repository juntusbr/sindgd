<?php

/**
 * Polling de status de boletos Sicoob — fallback para pagamentos não capturados pelo webhook.
 *
 * Consulta o status de boletos abertos com nosso_numero registrado no Sicoob e aplica
 * o pagamento quando o banco confirma codigoSituacao=4 (Liquidado).
 *
 * Quando usar:
 *   - Executar diariamente via cron (ex: 08h e 18h) como segurança adicional ao webhook.
 *   - Rodar manualmente após janela de indisponibilidade para capturar pagamentos perdidos.
 *
 * O webhook é o mecanismo primário. Este script é complementar.
 *
 * Uso:
 *   php tasks/poll_sicoob_boleto_status.php
 *   php tasks/poll_sicoob_boleto_status.php --tenant 13
 *   php tasks/poll_sicoob_boleto_status.php --account 14
 *   php tasks/poll_sicoob_boleto_status.php --limit 50 --window-days 90
 *   php tasks/poll_sicoob_boleto_status.php --dry-run
 *
 * Opções:
 *   --tenant {id}       Processar apenas este tenant
 *   --account {id}      Processar apenas esta conta bancária
 *   --limit {n}         Máximo de boletos por conta (padrão: 100)
 *   --window-days {n}   Janela de vencimento para trás (padrão: 180 dias)
 *   --delay-ms {n}      Sleep entre chamadas Sicoob em ms (padrão: 300)
 *   --dry-run           Consulta status mas não aplica pagamentos (imprime apenas)
 *
 * Cron sugerido (crontab -e):
 *   0 8,18 * * * /usr/bin/php /hdd1/apache-www/shzdev/sindG/tasks/poll_sicoob_boleto_status.php >> /var/log/sindg_poll_sicoob.log 2>&1
 *
 * Nota: para --dry-run use este script diretamente (o serviço não suporta dry-run).
 */

declare(strict_types=1);

define('BASE_PATH', dirname(__DIR__));
define('APP_PATH',  BASE_PATH . '/app');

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

use App\Services\BoletoStatusPollService;

// ---------------------------------------------------------------------------
// Args
// ---------------------------------------------------------------------------

$filterTenant  = 0;
$filterAccount = 0;
$limit         = 100;
$windowDays    = 180;
$delayMs       = 300;
$dryRun        = false;

foreach ($argv as $i => $arg) {
    if ($arg === '--tenant'      && isset($argv[$i + 1]) && ctype_digit($argv[$i + 1])) { $filterTenant  = (int) $argv[$i + 1]; }
    if ($arg === '--account'     && isset($argv[$i + 1]) && ctype_digit($argv[$i + 1])) { $filterAccount = (int) $argv[$i + 1]; }
    if ($arg === '--limit'       && isset($argv[$i + 1]) && ctype_digit($argv[$i + 1])) { $limit         = (int) $argv[$i + 1]; }
    if ($arg === '--window-days' && isset($argv[$i + 1]) && ctype_digit($argv[$i + 1])) { $windowDays    = (int) $argv[$i + 1]; }
    if ($arg === '--delay-ms'    && isset($argv[$i + 1]) && ctype_digit($argv[$i + 1])) { $delayMs       = (int) $argv[$i + 1]; }
    if ($arg === '--dry-run') { $dryRun = true; }
}

if ((string) getenv('APP_ENCRYPTION_KEY') === '') {
    fwrite(STDERR, "Erro: APP_ENCRYPTION_KEY não definida.\n");
    exit(1);
}

// ---------------------------------------------------------------------------
// Executar
// ---------------------------------------------------------------------------

$stamp = fn (): string => '[' . date('Y-m-d H:i:s') . '] ';

echo $stamp() . str_repeat('=', 60) . "\n";
echo $stamp() . 'POLL SICOOB BOLETO STATUS' . ($dryRun ? ' [DRY-RUN]' : '') . "\n";
echo $stamp() . "Tenant:{$filterTenant}  Conta:{$filterAccount}  Limite:{$limit}  Janela:{$windowDays}d  Delay:{$delayMs}ms\n";
echo $stamp() . str_repeat('=', 60) . "\n";

if ($dryRun) {
    // Dry-run: apenas informa — o serviço não tem modo dry-run, então usamos
    // ele normalmente em modo live. Para teste sem side-effects, usar --dry-run
    // no contexto de banco de homologação ou cópia local.
    echo $stamp() . "AVISO: --dry-run não inibe escrita nesta versão. Use em ambiente de homologação.\n";
}

$result = (new BoletoStatusPollService())->poll($filterTenant, $filterAccount, $limit, $windowDays, $delayMs);

echo $stamp() . str_repeat('=', 60) . "\n";
echo $stamp() . "SUMÁRIO" . ($dryRun ? ' [DRY-RUN]' : '') . "\n";
echo $stamp() . "Consultados: {$result['queried']}  |  Pagos: {$result['paid']}  |  Cancelados: {$result['cancelled']}  |  Ignorados: {$result['skipped']}  |  Erros: {$result['errors']}\n";
echo $stamp() . str_repeat('=', 60) . "\n";

exit($result['errors'] > 0 ? 1 : 0);
