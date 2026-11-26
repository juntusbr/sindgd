<?php

/**
 * Smoke test do MailingRecipientRepository extraído na Fase 28C.
 *
 * Uso:
 *   php tasks/test_mailing_recipient_repository.php --tenant 9
 *
 * O teste não altera dados. Ele valida opções de filtros, consulta de
 * destinatários e normalização básica usada por Mala Direta.
 */

declare(strict_types=1);

define('BASE_PATH', dirname(__DIR__));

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
    fwrite(STDERR, "vendor/autoload.php nao encontrado.\n");
    exit(1);
}
require $autoload;

use App\Core\Database;
use App\Repositories\MailingRecipientRepository;

$tenantId = 9;
foreach ($argv as $i => $arg) {
    if ($arg === '--tenant' && isset($argv[$i + 1]) && ctype_digit((string) $argv[$i + 1])) {
        $tenantId = (int) $argv[$i + 1];
    }
}

function pass(string $message): void
{
    echo '[PASS] ' . $message . PHP_EOL;
}

function fail(string $message): never
{
    fwrite(STDERR, '[FAIL] ' . $message . PHP_EOL);
    exit(1);
}

function assertTrue(bool $condition, string $message): void
{
    if (!$condition) {
        fail($message);
    }

    pass($message);
}

try {
    Database::getInstance()->getConnection()->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $repository = new MailingRecipientRepository();

    $years = $repository->years($tenantId);
    assertTrue(in_array((int) date('Y'), $years, true), 'Lista de exercícios inclui ano atual');

    $cities = $repository->cityOptions($tenantId);
    assertTrue(is_array($cities), 'Opções de cidades retornam array');

    $types = $repository->options('contribution_types', 'description', $tenantId);
    assertTrue(is_array($types), 'Opções de tipos de contribuição retornam array');

    $unsafeOptions = $repository->options('companies', 'razao_social', $tenantId);
    assertTrue($unsafeOptions === [], 'Repository bloqueia options genérico fora da allowlist');

    $filters = [
        'city_id' => 0,
        'activity_id' => 0,
        'regime_id' => 0,
        'company_size_id' => 0,
        'accountant_id' => 0,
        'company_id' => 0,
        'status_repis' => '',
        'registered_from' => '',
        'registered_to' => '',
        'include_incomplete_address' => 1,
        'paid_only' => 0,
        'exercise_year' => 0,
        'contribution_type_id' => 0,
        'paid_from' => '',
        'paid_to' => '',
    ];

    $rows = $repository->recipientRows($tenantId, $filters, 10);
    assertTrue(is_array($rows), 'Destinatários retornam array');

    if ($rows === []) {
        pass('Tenant sem destinatários de mala direta na massa atual; validação de shape ignorada.');
    } else {
        $first = $rows[0];
        foreach (['id', 'razao_social', 'address_complete', 'address_line', 'city_line'] as $key) {
            assertTrue(array_key_exists($key, $first), "Destinatário contém campo {$key}");
        }
        assertTrue(is_bool($first['address_complete']), 'Campo address_complete é booleano');
    }

    $paidFilters = $filters;
    $paidFilters['paid_only'] = 1;
    $paidRows = $repository->recipientRows($tenantId, $paidFilters, 5);
    assertTrue(is_array($paidRows), 'Filtro pagos retorna array sem erro');

    echo PHP_EOL . 'Smoke test de repository de Mala Direta concluido para tenant ' . $tenantId . '.' . PHP_EOL;
    exit(0);
} catch (Throwable $exception) {
    fail($exception->getMessage());
}
