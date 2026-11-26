<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Logger;
use Closure;

final class AuthEmailOutboxDispatcher
{
    private Closure $launcher;

    public function __construct(?callable $launcher = null)
    {
        $this->launcher = $launcher !== null
            ? Closure::fromCallable($launcher)
            : static function (string $command): int {
                $output = [];
                $status = 1;
                @exec($command, $output, $status);
                return $status;
            };
    }

    public function dispatch(int $queueId): bool
    {
        if ($queueId <= 0 || !function_exists('exec')) {
            return false;
        }

        $basePath = defined('BASE_PATH') ? BASE_PATH : dirname(__DIR__, 2);
        $script = $basePath . '/tasks/process_auth_email_outbox.php';
        $phpBinary = (string) (getenv('PHP_CLI_BINARY') ?: '/usr/bin/php');

        if (!is_file($script) || !is_file($phpBinary) || !is_executable($phpBinary)) {
            Logger::write('Authentication email worker could not be dispatched', 'ERROR', [
                'queue_id' => $queueId,
                'reason' => 'worker_runtime_unavailable',
            ]);
            return false;
        }

        $command = escapeshellarg($phpBinary)
            . ' ' . escapeshellarg($script)
            . ' --id ' . $queueId
            . ' > /dev/null 2>&1 &';
        $status = ($this->launcher)($command);

        if ($status !== 0) {
            Logger::write('Authentication email worker could not be dispatched', 'ERROR', [
                'queue_id' => $queueId,
                'reason' => 'worker_launch_failed',
                'launcher_status' => $status,
            ]);
            return false;
        }

        return true;
    }
}
