<?php

declare(strict_types=1);

use App\Core\Database;
use App\Core\Logger;
use App\Services\BoletoApiRegistrationJobService;

define('BASE_PATH', dirname(__DIR__));
define('APP_PATH', BASE_PATH . '/app');

require BASE_PATH . '/vendor/autoload.php';

$jobId = (int) ($argv[1] ?? 0);
if ($jobId <= 0) {
    fwrite(STDERR, "Informe o ID da tarefa.\n");
    exit(1);
}

try {
    $pdo = Database::getInstance()->getConnection();
    $statement = $pdo->prepare('SELECT tenant_id FROM boleto_generation_jobs WHERE id = :id LIMIT 1');
    $statement->execute(['id' => $jobId]);
    $tenantId = (int) $statement->fetchColumn();
    if ($tenantId <= 0) {
        fwrite(STDERR, "Tarefa não encontrada.\n");
        exit(1);
    }

    $service = new BoletoApiRegistrationJobService();
    for ($round = 0; $round < 1000; $round++) {
        $result = $service->process($tenantId, $jobId, 20);
        $job = $result['job'] ?? null;
        if (!is_array($job)) {
            break;
        }

        if (in_array((string) ($job['status'] ?? ''), ['completed', 'failed', 'cancelled'], true)) {
            break;
        }

        if ((int) ($job['pending'] ?? 0) <= 0 && (int) ($job['processing'] ?? 0) <= 0) {
            break;
        }

        sleep(1);
    }
} catch (Throwable $exception) {
    Logger::write('Worker de geração API encerrou com erro', 'ERROR', [
        'job_id' => $jobId,
        'error' => $exception->getMessage(),
    ]);
    fwrite(STDERR, $exception->getMessage() . "\n");
    exit(1);
}
