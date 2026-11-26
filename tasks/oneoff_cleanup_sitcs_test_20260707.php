<?php

declare(strict_types=1);

use App\Core\Database;

require __DIR__ . '/../vendor/autoload.php';

$pdo = Database::getInstance()->getConnection();

$tenantId = 13;
$accountId = 16;
$oldBoletoId = 205666;
$oldRemittanceId = 6;
$oldReturnFileId = 12;
$agreementCode = '0990965';
$nextBoletoNumber = 260579800000;

$oldFiles = [];

try {
    $pdo->beginTransaction();

    $remittanceStmt = $pdo->prepare(
        'SELECT storage_path FROM cnab_remittance_files WHERE id = :id AND tenant_id = :tenant_id FOR UPDATE'
    );
    $remittanceStmt->execute(['id' => $oldRemittanceId, 'tenant_id' => $tenantId]);
    $path = $remittanceStmt->fetchColumn();
    if (is_string($path) && $path !== '') {
        $oldFiles[] = $path;
    }

    $returnStmt = $pdo->prepare(
        'SELECT storage_path FROM cnab_return_files WHERE id = :id AND tenant_id = :tenant_id FOR UPDATE'
    );
    $returnStmt->execute(['id' => $oldReturnFileId, 'tenant_id' => $tenantId]);
    $path = $returnStmt->fetchColumn();
    if (is_string($path) && $path !== '') {
        $oldFiles[] = $path;
    }

    $boletoStmt = $pdo->prepare('SELECT id FROM boletos WHERE id = :id AND tenant_id = :tenant_id FOR UPDATE');
    $boletoStmt->execute(['id' => $oldBoletoId, 'tenant_id' => $tenantId]);
    if (!$boletoStmt->fetchColumn()) {
        throw new RuntimeException('Guia de teste antiga nao encontrada.');
    }

    foreach ([
        'api_retry_queue',
        'bank_api_logs',
        'bank_reconciliation_items',
        'boleto_email_logs',
        'boleto_public_tokens',
        'cnab_instruction_items',
    ] as $table) {
        $pdo->prepare("DELETE FROM {$table} WHERE boleto_id = :boleto_id")
            ->execute(['boleto_id' => $oldBoletoId]);
    }

    $pdo->prepare(
        'DELETE FROM cnab_return_items
         WHERE return_file_id = :return_file_id
            OR boleto_id = :boleto_id
            OR resolved_boleto_id = :resolved_boleto_id'
    )->execute([
        'return_file_id' => $oldReturnFileId,
        'boleto_id' => $oldBoletoId,
        'resolved_boleto_id' => $oldBoletoId,
    ]);

    $pdo->prepare('DELETE FROM cnab_return_files WHERE id = :id AND tenant_id = :tenant_id')
        ->execute(['id' => $oldReturnFileId, 'tenant_id' => $tenantId]);

    $pdo->prepare(
        'DELETE FROM cnab_remittance_items
         WHERE remittance_file_id = :remittance_id OR boleto_id = :boleto_id'
    )->execute([
        'remittance_id' => $oldRemittanceId,
        'boleto_id' => $oldBoletoId,
    ]);

    $pdo->prepare('DELETE FROM cnab_remittance_files WHERE id = :id AND tenant_id = :tenant_id')
        ->execute(['id' => $oldRemittanceId, 'tenant_id' => $tenantId]);

    $pdo->prepare('DELETE FROM boletos WHERE id = :id AND tenant_id = :tenant_id')
        ->execute(['id' => $oldBoletoId, 'tenant_id' => $tenantId]);

    $pdo->prepare(
        'DELETE FROM audit_logs
         WHERE tenant_id = :tenant_id
           AND (
                (entity_type = "boletos" AND entity_id = :boleto_id)
             OR (entity_type = "cnab_remittance_files" AND entity_id = :remittance_id)
             OR (entity_type = "cnab_return_files" AND entity_id = :return_file_id)
           )'
    )->execute([
        'tenant_id' => $tenantId,
        'boleto_id' => $oldBoletoId,
        'remittance_id' => $oldRemittanceId,
        'return_file_id' => $oldReturnFileId,
    ]);

    $pdo->prepare(
        'UPDATE bank_accounts
         SET agreement_code = :agreement_code,
             next_boleto_number = :next_boleto_number
         WHERE id = :id AND tenant_id = :tenant_id'
    )->execute([
        'agreement_code' => $agreementCode,
        'next_boleto_number' => $nextBoletoNumber,
        'id' => $accountId,
        'tenant_id' => $tenantId,
    ]);

    $pdo->commit();

    $deletedFiles = [];
    foreach ($oldFiles as $relative) {
        $absolute = dirname(__DIR__) . '/' . $relative;
        if (is_file($absolute)) {
            unlink($absolute);
            $deletedFiles[] = $relative;
        }
    }

    echo json_encode([
        'deleted' => [
            'boleto_id' => $oldBoletoId,
            'remittance_file_id' => $oldRemittanceId,
            'return_file_id' => $oldReturnFileId,
            'files' => $deletedFiles,
        ],
        'account' => [
            'id' => $accountId,
            'agreement_code' => $agreementCode,
            'next_boleto_number' => $nextBoletoNumber,
        ],
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    fwrite(STDERR, $e->getMessage() . PHP_EOL);
    exit(1);
}
