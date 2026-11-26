<?php

declare(strict_types=1);

// Worker interno usado por run_csv_import.php — lê o corpo JSON de STDIN e expõe como
// php://input (que não é populado a partir do STDIN pelo SAPI de CLI) para que
// CsvImportController::apply() funcione sem nenhuma alteração no código de produção.
// Não chamar diretamente: php tasks/_csv_import_apply_worker.php <tenant_id> < body.json

$basePath = dirname(__DIR__);
require $basePath . '/vendor/autoload.php';

define('BASE_PATH', $basePath);

use App\Controllers\CsvImportController;

$tenantId = (int) ($argv[1] ?? 0);

// Captura o STDIN real antes de sobrescrever o wrapper 'php://'.
$stdinBody = stream_get_contents(STDIN);

class ScvaPhpInputOverrideStream
{
    private static string $body = '';
    private int $position = 0;
    public $context;

    public static function setBody(string $body): void
    {
        self::$body = $body;
    }

    public function stream_open($path, $mode, $options, &$opened_path): bool
    {
        return $path === 'php://input';
    }

    public function stream_read($count)
    {
        $ret = substr(self::$body, $this->position, $count);
        $this->position += strlen($ret);
        return $ret;
    }

    public function stream_eof(): bool
    {
        return $this->position >= strlen(self::$body);
    }

    public function stream_stat()
    {
        return [];
    }
}

ScvaPhpInputOverrideStream::setBody($stdinBody);
stream_wrapper_unregister('php');
stream_wrapper_register('php', ScvaPhpInputOverrideStream::class);

session_start();
$_SESSION['user'] = [
    'id' => 1,
    'role' => 'super_admin',
    'tenant_id' => $tenantId,
    'features' => [],
];
$_SESSION['is_impersonating'] = true;

$controller = new CsvImportController();
$controller->apply();
