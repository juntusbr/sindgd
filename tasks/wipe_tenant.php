<?php

declare(strict_types=1);

// Uso: php tasks/wipe_tenant.php --tenant-id=1 [--apply]
// Sem --apply: só gera o backup JSON e mostra a contagem de linhas que seriam apagadas (dry-run).
// Com --apply: gera o backup e executa a exclusão completa do tenant (irreversível).

$basePath = dirname(__DIR__);
require $basePath . '/vendor/autoload.php';

define('BASE_PATH', $basePath);

use App\Core\Database;

$options = getopt('', ['tenant-id:', 'apply']);
$tenantId = (int) ($options['tenant-id'] ?? 0);
$apply = isset($options['apply']);

if ($tenantId <= 0) {
    fwrite(STDERR, "Informe --tenant-id=N\n");
    exit(1);
}

$pdo = Database::getInstance()->getConnection();

$tenant = $pdo->prepare('SELECT * FROM tenants WHERE id = :id');
$tenant->execute(['id' => $tenantId]);
$tenantRow = $tenant->fetch(PDO::FETCH_ASSOC);

if ($tenantRow === false) {
    fwrite(STDERR, "Tenant {$tenantId} não encontrado.\n");
    exit(1);
}

echo "Tenant: {$tenantRow['name']} (id={$tenantId})\n";

$tenantScopedTables = $pdo->query(
    "SELECT TABLE_NAME FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE() AND COLUMN_NAME = 'tenant_id'
     ORDER BY TABLE_NAME"
)->fetchAll(PDO::FETCH_COLUMN);

$backup = ['tenant' => $tenantRow, 'tables' => []];
$counts = [];

foreach ($tenantScopedTables as $table) {
    $rows = $pdo->prepare("SELECT * FROM `{$table}` WHERE tenant_id = :tenant_id");
    $rows->execute(['tenant_id' => $tenantId]);
    $data = $rows->fetchAll(PDO::FETCH_ASSOC);

    if ($data !== []) {
        $backup['tables'][$table] = $data;
        $counts[$table] = count($data);
    }
}

// Tabelas sem tenant_id próprio, mas dependentes de entidades do tenant.
$userIds = array_column($backup['tables']['users'] ?? [], 'id');
$bankAccountIds = array_column($backup['tables']['bank_accounts'] ?? [], 'id');

if ($userIds !== []) {
    $placeholders = implode(',', array_fill(0, count($userIds), '?'));
    $stmt = $pdo->prepare("SELECT * FROM user_permission_overrides WHERE user_id IN ({$placeholders})");
    $stmt->execute($userIds);
    $data = $stmt->fetchAll(PDO::FETCH_ASSOC);
    if ($data !== []) {
        $backup['tables']['user_permission_overrides'] = $data;
        $counts['user_permission_overrides'] = count($data);
    }
}

if ($bankAccountIds !== []) {
    $placeholders = implode(',', array_fill(0, count($bankAccountIds), '?'));
    $stmt = $pdo->prepare("SELECT * FROM bank_api_credentials WHERE bank_account_id IN ({$placeholders})");
    $stmt->execute($bankAccountIds);
    $data = $stmt->fetchAll(PDO::FETCH_ASSOC);
    if ($data !== []) {
        $backup['tables']['bank_api_credentials'] = $data;
        $counts['bank_api_credentials'] = count($data);
    }
}

echo "\nLinhas encontradas por tabela:\n";
foreach ($counts as $table => $count) {
    echo "  {$table}: {$count}\n";
}
echo "\nTotal de tabelas afetadas: " . count($counts) . "\n";

$backupDir = $basePath . '/storage/backups';
if (!is_dir($backupDir)) {
    mkdir($backupDir, 0770, true);
}
$backupFile = $backupDir . '/tenant_' . $tenantId . '_' . date('Ymd_His') . '.json';
file_put_contents($backupFile, json_encode($backup, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
echo "\nBackup salvo em: {$backupFile}\n";

if (!$apply) {
    echo "\nDry-run (sem --apply). Nenhuma linha foi apagada.\n";
    exit(0);
}

echo "\nExecutando exclusão...\n";

$pdo->beginTransaction();
try {
    $pdo->exec('SET FOREIGN_KEY_CHECKS=0');

    if ($userIds !== []) {
        $placeholders = implode(',', array_fill(0, count($userIds), '?'));
        $pdo->prepare("DELETE FROM user_permission_overrides WHERE user_id IN ({$placeholders})")->execute($userIds);
    }

    if ($bankAccountIds !== []) {
        $placeholders = implode(',', array_fill(0, count($bankAccountIds), '?'));
        $pdo->prepare("DELETE FROM bank_api_credentials WHERE bank_account_id IN ({$placeholders})")->execute($bankAccountIds);
    }

    foreach ($tenantScopedTables as $table) {
        $pdo->prepare("DELETE FROM `{$table}` WHERE tenant_id = :tenant_id")->execute(['tenant_id' => $tenantId]);
    }

    $pdo->prepare('DELETE FROM tenants WHERE id = :id')->execute(['id' => $tenantId]);

    $pdo->exec('SET FOREIGN_KEY_CHECKS=1');
    $pdo->commit();
    echo "Concluído. Tenant {$tenantId} e todos os dados relacionados foram removidos.\n";
} catch (Throwable $exception) {
    $pdo->rollBack();
    fwrite(STDERR, "Falha na exclusão, rollback executado: " . $exception->getMessage() . "\n");
    exit(1);
}
