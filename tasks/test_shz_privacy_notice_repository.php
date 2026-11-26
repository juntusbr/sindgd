<?php

/**
 * Smoke test do ShzPrivacyNoticeRepository extraído na Fase 28.
 *
 * Uso:
 *   php tasks/test_shz_privacy_notice_repository.php
 *
 * O teste usa transação e rollback. Ele valida listagem de tenants,
 * upsert do modelo global, upsert de exceção por tenant e remoção da exceção.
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
use App\Repositories\ShzPrivacyNoticeRepository;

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

$pdo = null;

try {
    $pdo = Database::getInstance()->getConnection();
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->beginTransaction();

    $repository = new ShzPrivacyNoticeRepository();
    assertTrue($repository->tableExists(), 'Tabela de modelos LGPD existe');

    $tenants = $repository->listTenants();
    assertTrue($tenants !== [], 'ListTenants retorna sindicatos');

    $tenantId = (int) ($tenants[0]['id'] ?? 0);
    assertTrue($tenantId > 0, 'Tenant de teste possui ID válido');
    assertTrue($repository->tenantExists($tenantId), 'TenantExists confirma tenant listado');
    assertTrue(!$repository->tenantExists($tenantId + 999999), 'TenantExists rejeita tenant inexistente');

    $globalId = $repository->upsert(
        'global',
        null,
        'Aviso LGPD Smoke Global',
        '<p>Conteúdo global smoke</p>',
        1,
        1
    );
    assertTrue($globalId > 0, 'Upsert global retorna ID válido');

    $global = $repository->current('global', null);
    assertTrue(is_array($global), 'Current global retorna modelo');
    assertTrue(($global['title'] ?? '') === 'Aviso LGPD Smoke Global', 'Current global retorna título salvo');

    $tenantOverrideId = $repository->upsert(
        'tenant',
        $tenantId,
        'Aviso LGPD Smoke Tenant',
        '<p>Conteúdo tenant smoke</p>',
        1,
        1
    );
    assertTrue($tenantOverrideId > 0, 'Upsert tenant retorna ID válido');

    $tenantOverride = $repository->current('tenant', $tenantId);
    assertTrue(is_array($tenantOverride), 'Current tenant retorna exceção');
    assertTrue(($tenantOverride['title'] ?? '') === 'Aviso LGPD Smoke Tenant', 'Current tenant retorna título salvo');

    assertTrue($repository->deleteTenantOverride($tenantId) >= 1, 'DeleteTenantOverride remove exceção criada');
    assertTrue($repository->current('tenant', $tenantId) === null, 'Current tenant não retorna exceção removida');

    $pdo->rollBack();
    echo PHP_EOL . 'Smoke test de LGPD SHZ concluido.' . PHP_EOL;
    exit(0);
} catch (Throwable $exception) {
    if ($pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    fail($exception->getMessage());
}
