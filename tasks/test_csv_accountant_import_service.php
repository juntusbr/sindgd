<?php

/**
 * Smoke test do CsvAccountantImportService extraído na Fase 28C.
 *
 * Uso:
 *   php tasks/test_csv_accountant_import_service.php --tenant 9
 *
 * O teste usa transação e rollback. Ele valida preview/apply de escritórios,
 * incluindo contato principal, update e rejeição sem persistir dados.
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
use App\Services\CsvAccountantImportService;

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

    $service = new CsvAccountantImportService();
    $suffix = date('His') . random_int(100, 999);
    $externalCode = 'CSV-ESC-' . $suffix;
    $document = '88' . str_pad((string) random_int(1, 999999999999), 12, '0', STR_PAD_LEFT);
    $name = "Escritorio CSV Teste {$suffix}";

    $rows = [
        [
            '_line' => '2',
            'external_code' => $externalCode,
            'document' => $document,
            'name' => $name,
            'trade_name' => "Fantasia {$suffix}",
            'crc_number' => 'CRC-' . $suffix,
            'crc_status' => 'active',
            'responsible_name' => 'Responsavel Teste',
            'contact_name' => 'Contato Teste',
            'contact_role' => 'Fiscal',
            'email' => "csv.{$suffix}@example.test",
            'email_2' => "csv2.{$suffix}@example.test",
            'email_3' => "csv3.{$suffix}@example.test",
            'phone' => '1633330000',
            'fax' => '1600000000',
            'zip_code' => '14800000',
            'address' => 'Rua CSV',
            'number' => '123',
            'district' => 'Centro',
            'city_code' => 'LEG-CID',
            'city' => 'Araraquara',
            'uf' => 'SP',
            'notes' => 'Observacao original',
            'status' => '1',
        ],
        [
            '_line' => '3',
            'external_code' => '',
            'document' => '',
            'name' => '',
            'status' => '1',
        ],
        [
            '_line' => '4',
            'external_code' => 'CSV-ESC-WARN-' . $suffix,
            'document' => '123',
            'name' => 'Escritorio Documento Invalido',
            'status' => '1',
        ],
    ];

    $validated = $service->validate($rows, $tenantId);
    assertTrue($validated[0]['action'] === 'create', 'Escritório novo valida como create');
    assertTrue($validated[1]['action'] === 'reject', 'Escritório sem nome e identificador valida como reject');
    assertTrue($validated[2]['action'] === 'create', 'Escritório com documento inválido e código legado valida como create saneável');
    assertTrue(in_array('Documento do escritório será importado como pendência de saneamento', $validated[2]['warnings'], true), 'Documento inválido gera aviso de saneamento');
    assertTrue(str_contains((string) $validated[0]['data']['notes'], 'Código legado da cidade: LEG-CID'), 'Código legado de cidade entra nas observações');

    $result = $service->apply($validated, $tenantId, false);
    assertTrue($result === ['created' => 2, 'updated' => 0, 'skipped' => 1], 'Apply cria válidos e ignora rejeitado');

    $stmt = $pdo->prepare('SELECT id, email, status FROM accountants WHERE tenant_id = :tenant_id AND external_code = :external_code LIMIT 1');
    $stmt->execute(['tenant_id' => $tenantId, 'external_code' => $externalCode]);
    $accountant = $stmt->fetch(PDO::FETCH_ASSOC);
    assertTrue(is_array($accountant), 'Escritório criado fica consultável por código legado');
    assertTrue((string) $accountant['email'] === "csv.{$suffix}@example.test", 'E-mail principal foi salvo no escritório');

    $contactStmt = $pdo->prepare('SELECT name, email, role, is_primary FROM accountant_contacts WHERE tenant_id = :tenant_id AND accountant_id = :accountant_id AND is_primary = 1 LIMIT 1');
    $contactStmt->execute(['tenant_id' => $tenantId, 'accountant_id' => (int) $accountant['id']]);
    $contact = $contactStmt->fetch(PDO::FETCH_ASSOC);
    assertTrue(is_array($contact), 'Contato principal foi criado');
    assertTrue((string) $contact['email'] === "csv.{$suffix}@example.test", 'Contato principal recebeu o e-mail principal');
    assertTrue((string) $contact['role'] === 'Fiscal', 'Contato principal recebeu a função');

    $rows[0]['email'] = "atualizado.{$suffix}@example.test";
    $rows[0]['contact_role'] = 'Contabil';
    $validatedUpdate = $service->validate([$rows[0]], $tenantId);
    assertTrue($validatedUpdate[0]['action'] === 'update', 'Escritório existente valida como update');

    $updateResult = $service->apply($validatedUpdate, $tenantId, false);
    assertTrue($updateResult === ['created' => 0, 'updated' => 1, 'skipped' => 0], 'Apply de escritório existente atualiza a linha');

    $contactStmt->execute(['tenant_id' => $tenantId, 'accountant_id' => (int) $accountant['id']]);
    $updatedContact = $contactStmt->fetch(PDO::FETCH_ASSOC);
    assertTrue((string) $updatedContact['email'] === "atualizado.{$suffix}@example.test", 'Contato principal é atualizado no reprocessamento');
    assertTrue((string) $updatedContact['role'] === 'Contabil', 'Função do contato é atualizada no reprocessamento');

    $pdo->prepare('UPDATE accountants SET deleted_at = NOW(), status = 0 WHERE id = :id AND tenant_id = :tenant_id')
        ->execute(['id' => (int) $accountant['id'], 'tenant_id' => $tenantId]);
    $rows[0]['email'] = "restaurado.{$suffix}@example.test";
    $validatedRestore = $service->validate([$rows[0]], $tenantId);
    assertTrue($validatedRestore[0]['action'] === 'restore', 'Escritório arquivado valida como restore');
    assertTrue(in_array('Escritório arquivado será restaurado e atualizado pela importação.', $validatedRestore[0]['warnings'], true), 'Restore de escritório mostra aviso claro');

    $restoreResult = $service->apply($validatedRestore, $tenantId, false);
    assertTrue($restoreResult === ['created' => 0, 'updated' => 1, 'skipped' => 0], 'Apply de escritório arquivado restaura como atualização');

    $restoreStmt = $pdo->prepare('SELECT email, status, deleted_at FROM accountants WHERE id = :id AND tenant_id = :tenant_id LIMIT 1');
    $restoreStmt->execute(['id' => (int) $accountant['id'], 'tenant_id' => $tenantId]);
    $restoredAccountant = $restoreStmt->fetch(PDO::FETCH_ASSOC);
    assertTrue((string) $restoredAccountant['email'] === "restaurado.{$suffix}@example.test", 'Escritório restaurado recebe atualização do CSV');
    assertTrue((int) $restoredAccountant['status'] === 1 && $restoredAccountant['deleted_at'] === null, 'Escritório restaurado volta ativo e sem deleted_at');

    $pdo->rollBack();
    echo PHP_EOL . 'Smoke test de importação CSV de escritórios concluido para tenant ' . $tenantId . '.' . PHP_EOL;
    exit(0);
} catch (Throwable $exception) {
    if ($pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    fail($exception->getMessage());
}
