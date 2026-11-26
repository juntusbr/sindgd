<?php

/**
 * Smoke test do TenantAuditRepository extraído na Fase 28C.
 *
 * Uso:
 *   php tasks/test_tenant_audit_repository.php --tenant 9
 *
 * O teste usa transação e rollback. Ele valida listagem paginada, filtros,
 * labels amigáveis, mascaramento de e-mail e exportRows.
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
use App\Repositories\TenantAuditRepository;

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

    $userId = (int) $pdo->query('SELECT id FROM users ORDER BY id ASC LIMIT 1')->fetchColumn();
    if ($userId <= 0) {
        throw new RuntimeException('Nenhum usuário encontrado para criar log de auditoria temporário.');
    }

    $marker = 'audit-smoke-' . date('His') . '-' . bin2hex(random_bytes(2));
    $pdo->prepare(
        'INSERT INTO audit_logs (tenant_id, user_id, action, entity_type, entity_id, old_values, new_values, created_at)
         VALUES (:tenant_id, :user_id, "CSV_IMPORT", "companies", 12345, :old_values, :new_values, NOW())'
    )->execute([
        'tenant_id' => $tenantId,
        'user_id' => $userId,
        'old_values' => json_encode(['marker' => $marker, 'before' => 'x'], JSON_UNESCAPED_UNICODE),
        'new_values' => json_encode(['marker' => $marker, 'after' => 'y'], JSON_UNESCAPED_UNICODE),
    ]);

    $repository = new TenantAuditRepository();
    $page = $repository->paginated($tenantId, [
        'action' => 'CSV_IMPORT',
        'entity_type' => 'companies',
        'per_page' => 10,
        'page' => 1,
    ]);

    assertTrue(($page['pagination']['total'] ?? 0) >= 1, 'Paginação encontra evento temporário');
    assertTrue(isset($page['rows'][0]), 'Listagem retorna pelo menos uma linha');

    $row = $page['rows'][0];
    assertTrue(($row['action_label'] ?? '') === 'Importação CSV aplicada', 'Ação técnica recebe label amigável');
    assertTrue(($row['entity_label'] ?? '') === 'Contribuintes', 'Entidade técnica recebe label amigável');
    assertTrue(is_array($row['old_values'] ?? null) && ($row['old_values']['marker'] ?? '') === $marker, 'JSON antigo é decodificado');
    assertTrue(is_array($row['new_values'] ?? null) && ($row['new_values']['marker'] ?? '') === $marker, 'JSON novo é decodificado');
    assertTrue(($row['user_email'] ?? '') === ($row['user_email_masked'] ?? ''), 'E-mail bruto é substituído pelo mascarado');
    assertTrue(!str_contains((string) ($row['user_email'] ?? ''), '@') || str_contains((string) $row['user_email'], '*'), 'E-mail exibido está mascarado');

    assertTrue(in_array('CSV_IMPORT', $page['filters']['actions'] ?? [], true), 'Filtros incluem ação do evento');
    assertTrue(in_array('companies', $page['filters']['entities'] ?? [], true), 'Filtros incluem entidade do evento');

    $exportRows = $repository->exportRows($tenantId, ['action' => 'CSV_IMPORT', 'entity_type' => 'companies'], 100);
    assertTrue(count($exportRows) >= 1, 'ExportRows encontra evento temporário');
    assertTrue(($exportRows[0]['action_label'] ?? '') === 'Importação CSV aplicada', 'ExportRows retorna linhas normalizadas');

    $pdo->rollBack();
    echo PHP_EOL . 'Smoke test de auditoria tenant concluido para tenant ' . $tenantId . '.' . PHP_EOL;
    exit(0);
} catch (Throwable $exception) {
    if ($pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    fail($exception->getMessage());
}
