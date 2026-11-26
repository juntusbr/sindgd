<?php

declare(strict_types=1);

use App\Core\Database;
use App\Services\CaixaSitcsBarcodeService;
use App\Services\CnabCaixaSitcs240Service;

require __DIR__ . '/../vendor/autoload.php';

$pdo = Database::getInstance()->getConnection();

$tenantId = 13;
$accountId = 16;
$userId = 28;
$testProtocolLike = 'TESTE-SITCS%';
$newProtocol = 'TESTE-SITCS-VALIDO-20260707-2';
$testAmount = 2.50;
$fallbackTemplate = [
    'company_id' => 45,
    'contribution_type_id' => 15,
    'contribution_rate_id' => 108,
    'exercise_year' => 2026,
    'due_date' => '2026-07-31',
];

$oldFiles = [];
$newFilePath = null;

try {
    $pdo->beginTransaction();

    $oldStmt = $pdo->prepare(
        'SELECT *
           FROM boletos
          WHERE tenant_id = :tenant_id
            AND bank_account_id = :bank_account_id
            AND protocol LIKE :protocol
          ORDER BY id DESC
          FOR UPDATE'
    );
    $oldStmt->execute([
        'tenant_id' => $tenantId,
        'bank_account_id' => $accountId,
        'protocol' => $testProtocolLike,
    ]);
    $oldBoletos = $oldStmt->fetchAll(PDO::FETCH_ASSOC);
    $oldBoletoIds = array_map(static fn (array $row): int => (int) $row['id'], $oldBoletos);
    $template = $oldBoletos[0] ?? $fallbackTemplate;

    if ($oldBoletoIds !== []) {
        $placeholders = implode(',', array_fill(0, count($oldBoletoIds), '?'));

        $remittanceStmt = $pdo->prepare(
            "SELECT rf.id, rf.storage_path,
                    COUNT(ri_all.id) AS total_items,
                    SUM(CASE WHEN ri_old.boleto_id IS NULL THEN 0 ELSE 1 END) AS test_items
               FROM cnab_remittance_files rf
               INNER JOIN cnab_remittance_items ri_old
                       ON ri_old.remittance_file_id = rf.id
                      AND ri_old.tenant_id = rf.tenant_id
                      AND ri_old.boleto_id IN ({$placeholders})
               LEFT JOIN cnab_remittance_items ri_all
                      ON ri_all.remittance_file_id = rf.id
                     AND ri_all.tenant_id = rf.tenant_id
              WHERE rf.tenant_id = ?
              GROUP BY rf.id, rf.storage_path
              FOR UPDATE"
        );
        $remittanceStmt->execute([...$oldBoletoIds, $tenantId]);
        $remittanceFiles = $remittanceStmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($remittanceFiles as $file) {
            if ((int) $file['total_items'] !== (int) $file['test_items']) {
                throw new RuntimeException('Remessa de teste contém itens não relacionados ao teste; operação abortada.');
            }
            if (is_string($file['storage_path']) && $file['storage_path'] !== '') {
                $oldFiles[] = $file['storage_path'];
            }
        }
        $oldRemittanceFileIds = array_map(static fn (array $row): int => (int) $row['id'], $remittanceFiles);

        $returnStmt = $pdo->prepare(
            "SELECT rf.id, rf.storage_path,
                    COUNT(ri_all.id) AS total_items,
                    SUM(CASE WHEN ri_old.id IS NULL THEN 0 ELSE 1 END) AS test_items
               FROM cnab_return_files rf
               INNER JOIN cnab_return_items ri_old
                       ON ri_old.return_file_id = rf.id
                      AND ri_old.tenant_id = rf.tenant_id
                      AND (ri_old.boleto_id IN ({$placeholders}) OR ri_old.resolved_boleto_id IN ({$placeholders}))
               LEFT JOIN cnab_return_items ri_all
                      ON ri_all.return_file_id = rf.id
                     AND ri_all.tenant_id = rf.tenant_id
              WHERE rf.tenant_id = ?
              GROUP BY rf.id, rf.storage_path
              FOR UPDATE"
        );
        $returnStmt->execute([...$oldBoletoIds, ...$oldBoletoIds, $tenantId]);
        $returnFiles = $returnStmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($returnFiles as $file) {
            if ((int) $file['total_items'] !== (int) $file['test_items']) {
                throw new RuntimeException('Retorno/LOG de teste contém itens não relacionados ao teste; operação abortada.');
            }
            if (is_string($file['storage_path']) && $file['storage_path'] !== '') {
                $oldFiles[] = $file['storage_path'];
            }
        }
        $oldReturnFileIds = array_map(static fn (array $row): int => (int) $row['id'], $returnFiles);

        foreach ([
            'api_retry_queue',
            'bank_api_logs',
            'bank_reconciliation_items',
            'boleto_email_logs',
            'boleto_public_tokens',
            'cnab_instruction_items',
        ] as $table) {
            $pdo->prepare("DELETE FROM {$table} WHERE boleto_id IN ({$placeholders})")
                ->execute($oldBoletoIds);
        }

        if ($oldReturnFileIds !== []) {
            $returnPlaceholders = implode(',', array_fill(0, count($oldReturnFileIds), '?'));
            $pdo->prepare("DELETE FROM cnab_return_items WHERE return_file_id IN ({$returnPlaceholders})")
                ->execute($oldReturnFileIds);
            $pdo->prepare("DELETE FROM cnab_return_files WHERE tenant_id = ? AND id IN ({$returnPlaceholders})")
                ->execute([$tenantId, ...$oldReturnFileIds]);
        }

        $pdo->prepare(
            "UPDATE cnab_return_items
                SET boleto_id = NULL,
                    resolved_boleto_id = NULL
              WHERE tenant_id = ?
                AND (boleto_id IN ({$placeholders}) OR resolved_boleto_id IN ({$placeholders}))"
        )->execute([$tenantId, ...$oldBoletoIds, ...$oldBoletoIds]);

        if ($oldRemittanceFileIds !== []) {
            $remittancePlaceholders = implode(',', array_fill(0, count($oldRemittanceFileIds), '?'));
            $pdo->prepare("DELETE FROM cnab_remittance_items WHERE remittance_file_id IN ({$remittancePlaceholders})")
                ->execute($oldRemittanceFileIds);
            $pdo->prepare("DELETE FROM cnab_remittance_files WHERE tenant_id = ? AND id IN ({$remittancePlaceholders})")
                ->execute([$tenantId, ...$oldRemittanceFileIds]);
        }

        $pdo->prepare("DELETE FROM boletos WHERE tenant_id = ? AND id IN ({$placeholders})")
            ->execute([$tenantId, ...$oldBoletoIds]);

        $pdo->prepare(
            "DELETE FROM audit_logs
              WHERE tenant_id = ?
                AND (
                    (entity_type = 'boletos' AND entity_id IN ({$placeholders}))
                 OR (entity_type = 'cnab_remittance_files' AND entity_id IN (" . ($oldRemittanceFileIds !== [] ? implode(',', array_fill(0, count($oldRemittanceFileIds), '?')) : '0') . "))
                 OR (entity_type = 'cnab_return_files' AND entity_id IN (" . ($oldReturnFileIds !== [] ? implode(',', array_fill(0, count($oldReturnFileIds), '?')) : '0') . "))
                )"
        )->execute([$tenantId, ...$oldBoletoIds, ...$oldRemittanceFileIds, ...$oldReturnFileIds]);
    } else {
        $oldRemittanceFileIds = [];
        $oldReturnFileIds = [];
    }

    $accountStmt = $pdo->prepare(
        'SELECT bank_accounts.id, bank_accounts.tenant_id,
                bank_accounts.number AS account_number,
                bank_accounts.digit AS account_digit,
                bank_accounts.agreement_code, bank_accounts.wallet_code, bank_accounts.wallet_variation,
                bank_accounts.next_batch_number, bank_accounts.next_boleto_number,
                bank_accounts.caixa_sitcs_enabled, bank_accounts.caixa_sitcs_entity_type,
                bank_accounts.caixa_sitcs_union_code_5, bank_accounts.caixa_sitcs_payment_type,
                bank_accounts.caixa_sitcs_min_amount, bank_accounts.caixa_sitcs_max_amount,
                bank_branches.code AS branch_code, bank_branches.digit AS branch_digit,
                banks.code_febraban AS bank_code_febraban, banks.name AS bank_name,
                tenants.name AS tenant_name, tenants.cnpj AS tenant_document
           FROM bank_accounts
           INNER JOIN bank_branches ON bank_branches.id = bank_accounts.branch_id
                AND bank_branches.tenant_id = bank_accounts.tenant_id
           INNER JOIN banks ON banks.id = bank_branches.bank_id
                AND banks.tenant_id = bank_accounts.tenant_id
           INNER JOIN tenants ON tenants.id = bank_accounts.tenant_id
          WHERE bank_accounts.id = :id AND bank_accounts.tenant_id = :tenant_id
          LIMIT 1 FOR UPDATE'
    );
    $accountStmt->execute(['id' => $accountId, 'tenant_id' => $tenantId]);
    $account = $accountStmt->fetch(PDO::FETCH_ASSOC);
    if (!$account) {
        throw new RuntimeException('Conta Caixa SITCS nao encontrada.');
    }

    $insertBoleto = $pdo->prepare(
        'INSERT INTO boletos
            (tenant_id, billing_batch_id, company_id, contribution_type_id, contribution_rate_id,
             bank_account_id, exercise_year, protocol, due_date, amount_original, fine_amount,
             interest_amount, total_due_amount, days_late, amount_paid, bank_fee, pix_status, status,
             created_at, updated_at)
         VALUES
            (:tenant_id, NULL, :company_id, :contribution_type_id, :contribution_rate_id,
             :bank_account_id, :exercise_year, :protocol, :due_date, :amount_original, 0.00,
             0.00, :total_due_amount, 0, NULL, 0.00, "none", "open", NOW(), NOW())'
    );
    $insertBoleto->execute([
        'tenant_id' => $tenantId,
        'company_id' => (int) $template['company_id'],
        'contribution_type_id' => (int) $template['contribution_type_id'],
        'contribution_rate_id' => (int) $template['contribution_rate_id'],
        'bank_account_id' => $accountId,
        'exercise_year' => (int) $template['exercise_year'],
        'protocol' => $newProtocol,
        'due_date' => (string) $template['due_date'],
        'amount_original' => $testAmount,
        'total_due_amount' => $testAmount,
    ]);
    $newBoletoId = (int) $pdo->lastInsertId();

    $itemStmt = $pdo->prepare(
        'SELECT boletos.id, boletos.protocol, boletos.due_date, boletos.amount_original,
                boletos.created_at, boletos.nosso_numero,
                companies.razao_social, companies.cnpj, companies.address, companies.number,
                companies.complement, companies.district, companies.zip_code,
                companies.capital_social,
                cities.name AS city_name, cities.uf AS city_uf,
                activities.cnae_code AS activity_code,
                contribution_types.description AS contribution_type_description
           FROM boletos
           INNER JOIN companies ON companies.id = boletos.company_id
                AND companies.tenant_id = boletos.tenant_id
           LEFT JOIN cities ON cities.id = companies.city_id
                AND cities.tenant_id = companies.tenant_id
           LEFT JOIN activities ON activities.id = companies.main_activity_id
                AND activities.tenant_id = companies.tenant_id
           INNER JOIN contribution_types ON contribution_types.id = boletos.contribution_type_id
                AND contribution_types.tenant_id = boletos.tenant_id
          WHERE boletos.id = :id AND boletos.tenant_id = :tenant_id
          LIMIT 1 FOR UPDATE'
    );
    $itemStmt->execute(['id' => $newBoletoId, 'tenant_id' => $tenantId]);
    $item = $itemStmt->fetch(PDO::FETCH_ASSOC);
    if (!$item) {
        throw new RuntimeException('Nova guia nao encontrada para remessa.');
    }

    $batchNumber = (int) $account['next_batch_number'];
    $nossoNumero = (string) $account['next_boleto_number'];
    $item['nosso_numero'] = $nossoNumero;
    $generatedAt = date('Y-m-d H:i:s');

    $content = (new CnabCaixaSitcs240Service())->build($account, [$item], $batchNumber, $generatedAt);
    $lines = explode("\r\n", trim($content));
    $fileHeader = $lines[0] ?? '';
    $batchHeader = $lines[1] ?? '';
    $segmentP = $lines[2] ?? '';
    $expectedDocument = '0000' . date('m/Y', strtotime((string) $item['due_date']));
    $checks = [
        'file_header_length' => strlen($fileHeader) === 240,
        'batch_header_length' => strlen($batchHeader) === 240,
        'remittance_literal' => trim(substr($fileHeader, 178, 20)) === 'REMESSA-PRODUCAO',
        'caixa_app_version_blank' => substr($fileHeader, 198, 4) === str_repeat(' ', 4),
        'batch_message1_blank' => substr($batchHeader, 105, 40) === str_repeat(' ', 40),
        'batch_message2_blank' => substr($batchHeader, 145, 40) === str_repeat(' ', 40),
        'line_length' => strlen($segmentP) === 240,
        'emission' => substr($segmentP, 60, 1) === '2',
        'delivery' => substr($segmentP, 61, 1) === '0',
        'document' => substr($segmentP, 62, 11) === $expectedDocument,
        'company_use' => trim(substr($segmentP, 195, 25)) === $expectedDocument,
        'interest_code' => substr($segmentP, 117, 1) === '3',
        'interest_date' => substr($segmentP, 118, 8) === '00000000',
        'interest_value' => substr($segmentP, 126, 15) === str_repeat('0', 15),
        'writeoff_days' => substr($segmentP, 224, 3) === '090',
        'partial_payment' => substr($segmentP, 239, 1) === '1',
    ];
    foreach ($checks as $name => $ok) {
        if (!$ok) {
            throw new RuntimeException('Falha na validacao SITCS do campo: ' . $name);
        }
    }

    $filename = sprintf('sindg_remessa_caixa_sitcs_cnab240_%d_%06d_%s.rem', $tenantId, $batchNumber, date('Ymd_His'));
    $relativePath = sprintf('storage/cnab/remessas/%d/%s/%s', $tenantId, date('Y'), $filename);
    $absolutePath = dirname(__DIR__) . '/' . $relativePath;
    if (!is_dir(dirname($absolutePath)) && !mkdir(dirname($absolutePath), 0775, true) && !is_dir(dirname($absolutePath))) {
        throw new RuntimeException('Nao foi possivel criar diretorio de remessa.');
    }
    if (file_put_contents($absolutePath, $content) === false) {
        throw new RuntimeException('Nao foi possivel gravar nova remessa.');
    }
    $newFilePath = $absolutePath;
    $hash = hash('sha256', $content);

    $insertFile = $pdo->prepare(
        'INSERT INTO cnab_remittance_files
            (tenant_id, bank_account_id, layout, batch_number, filename, storage_path,
             file_hash, total_boletos, total_amount, created_by)
         VALUES
            (:tenant_id, :bank_account_id, :layout, :batch_number, :filename, :storage_path,
             :file_hash, 1, :total_amount, :created_by)'
    );
    $insertFile->execute([
        'tenant_id' => $tenantId,
        'bank_account_id' => $accountId,
        'layout' => CnabCaixaSitcs240Service::LAYOUT,
        'batch_number' => $batchNumber,
        'filename' => $filename,
        'storage_path' => $relativePath,
        'file_hash' => $hash,
        'total_amount' => $testAmount,
        'created_by' => $userId,
    ]);
    $newRemittanceId = (int) $pdo->lastInsertId();

    $pdo->prepare(
        'INSERT INTO cnab_remittance_items
            (tenant_id, remittance_file_id, boleto_id, nosso_numero, amount, due_date)
         VALUES
            (:tenant_id, :remittance_file_id, :boleto_id, :nosso_numero, :amount, :due_date)'
    )->execute([
        'tenant_id' => $tenantId,
        'remittance_file_id' => $newRemittanceId,
        'boleto_id' => $newBoletoId,
        'nosso_numero' => $nossoNumero,
        'amount' => $testAmount,
        'due_date' => (string) $item['due_date'],
    ]);

    $barcode = (new CaixaSitcsBarcodeService())->calculate(
        (string) $account['agreement_code'],
        $nossoNumero,
        (string) $item['due_date'],
        $testAmount
    );
    if ($barcode['codigo_barras'] === '') {
        throw new RuntimeException('Codigo de barras nao foi calculado.');
    }

    $pdo->prepare(
        'UPDATE boletos
         SET nosso_numero = :nosso_numero,
             bank_registration_method = "caixa_sitcs",
             codigo_barras = :codigo_barras,
             linha_digitavel = :linha_digitavel,
             updated_at = NOW()
         WHERE id = :id AND tenant_id = :tenant_id'
    )->execute([
        'nosso_numero' => $nossoNumero,
        'codigo_barras' => $barcode['codigo_barras'],
        'linha_digitavel' => $barcode['linha_digitavel'],
        'id' => $newBoletoId,
        'tenant_id' => $tenantId,
    ]);

    $pdo->prepare(
        'UPDATE bank_accounts
         SET next_batch_number = :next_batch_number,
             next_boleto_number = :next_boleto_number
         WHERE id = :id AND tenant_id = :tenant_id'
    )->execute([
        'next_batch_number' => $batchNumber + 1,
        'next_boleto_number' => ((int) $nossoNumero) + 1,
        'id' => $accountId,
        'tenant_id' => $tenantId,
    ]);

    $pdo->commit();

    $deletedFiles = [];
    foreach (array_unique($oldFiles) as $relative) {
        $absolute = dirname(__DIR__) . '/' . $relative;
        if (is_file($absolute)) {
            unlink($absolute);
            $deletedFiles[] = $relative;
        }
    }

    echo json_encode([
        'deleted' => [
            'boleto_ids' => $oldBoletoIds,
            'remittance_file_ids' => $oldRemittanceFileIds,
            'return_file_ids' => $oldReturnFileIds,
            'files' => $deletedFiles,
        ],
        'created' => [
            'boleto_id' => $newBoletoId,
            'protocol' => $newProtocol,
            'remittance_file_id' => $newRemittanceId,
            'batch_number' => $batchNumber,
            'amount' => $testAmount,
            'nosso_numero' => $nossoNumero,
            'document_number' => $expectedDocument,
            'codigo_barras' => $barcode['codigo_barras'],
            'linha_digitavel' => $barcode['linha_digitavel'],
            'filename' => $filename,
            'storage_path' => $relativePath,
            'file_hash' => $hash,
            'segment_p_checks' => $checks,
        ],
        'account' => [
            'id' => $accountId,
            'agreement_code' => (string) $account['agreement_code'],
            'next_batch_number' => $batchNumber + 1,
            'next_boleto_number' => ((int) $nossoNumero) + 1,
        ],
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    if ($newFilePath !== null && is_file($newFilePath)) {
        unlink($newFilePath);
    }
    fwrite(STDERR, $e->getMessage() . PHP_EOL);
    exit(1);
}
