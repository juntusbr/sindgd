<?php

/**
 * Smoke test do TenantCnaeRepository extraído na Fase 28.
 *
 * Uso:
 *   php tasks/test_tenant_cnae_repository.php --tenant 9
 *
 * O teste usa transação e rollback. Ele valida listagem, criação,
 * detecção de duplicidade por código e atualização limitada ao tenant.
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
use App\Repositories\TenantCnaeRepository;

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

$pdo = null;

try {
    $pdo = Database::getInstance()->getConnection();
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->beginTransaction();

    $repository = new TenantCnaeRepository();
    $code = '99.99-9-99';
    $description = 'CNAE temporário Fase 28';

    assertTrue(!$repository->codeExists($tenantId, $code), 'Código temporário ainda não existe no tenant');

    $repository->create($tenantId, $code, $description, 1);

    assertTrue($repository->codeExists($tenantId, $code), 'Código criado é encontrado no tenant');

    $rows = $repository->list($tenantId);
    $created = null;
    foreach ($rows as $row) {
        if (($row['codigo'] ?? '') === $code) {
            $created = $row;
            break;
        }
    }

    assertTrue(is_array($created), 'Listagem retorna CNAE criado');
    assertTrue(($created['descricao'] ?? '') === $description, 'Listagem retorna descrição criada');
    assertTrue(($created['status'] ?? '') === 'Ativo', 'Listagem normaliza status ativo');

    $id = (int) ($created['id'] ?? 0);
    assertTrue($id > 0, 'Listagem retorna ID do CNAE criado');

    assertTrue($repository->update($tenantId, $id, 'CNAE temporário editado', 0), 'Atualização encontra CNAE do tenant');

    $updatedRows = $repository->list($tenantId);
    $updated = null;
    foreach ($updatedRows as $row) {
        if ((int) ($row['id'] ?? 0) === $id) {
            $updated = $row;
            break;
        }
    }

    assertTrue(is_array($updated), 'Listagem retorna CNAE atualizado');
    assertTrue(($updated['descricao'] ?? '') === 'CNAE temporário editado', 'Descrição atualizada é retornada');
    assertTrue(($updated['status'] ?? '') === 'Inativo', 'Listagem normaliza status inativo');
    assertTrue(!$repository->update($tenantId + 9999, $id, 'Não deve editar', 1), 'Atualização não atravessa tenant');

    $pdo->rollBack();
    echo PHP_EOL . 'Smoke test de CNAEs tenant concluido para tenant ' . $tenantId . '.' . PHP_EOL;
    exit(0);
} catch (Throwable $exception) {
    if ($pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    fail($exception->getMessage());
}
