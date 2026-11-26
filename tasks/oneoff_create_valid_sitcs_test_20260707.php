<?php

declare(strict_types=1);

use App\Core\Database;
use App\Services\CaixaSitcsBarcodeService;
use App\Services\CnabCaixaSitcs240Service;

require __DIR__ . '/../vendor/autoload.php';

$pdo = Database::getInstance()->getConnection();

$tenantId = 13;
$accountId = 16;
$oldBoletoId = 205666;
$oldRemittanceId = 6;
$oldReturnFileId = 12;
$userId = 28;
$agreementCode = '0990965';
$nextBoletoNumber = 260579800000;
$newProtocol = 'TESTE-SITCS-VALIDO-20260707';
$testAmount = 2.50;
$oldFiles = [];
$newFilePath = null;

try {
    $pdo->beginTransaction();

    $oldBoletoStmt = $pdo->prepare('SELECT * FROM boletos WHERE id = :id AND tenant_id = :tenant_id FOR UPDATE');
    $oldBoletoStmt->execute(['id' => $oldBoletoId, 'tenant_id' => $tenantId]);
    $oldBoleto = $oldBoletoStmt->fetch(PDO::FETCH_ASSOC);

    if ($oldBoleto) {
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
             WHERE remittance_file_id = :remittance_file_id OR boleto_id = :boleto_id'
        )->execute([
            'remittance_file_id' => $oldRemittanceId,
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
                 OR (entity_type = "cnab_remittance_files" AND entity_id = :remittance_file_id)
                 OR (entity_type = "cnab_return_files" AND entity_id = :return_file_id)
               )'
        )->execute([
            'tenant_id' => $tenantId,
            'boleto_id' => $oldBoletoId,
            'remittance_file_id' => $oldRemittanceId,
            'return_file_id' => $oldReturnFileId,
        ]);
    } else {
        $oldBoleto = [
            'company_id' => 45,
            'contribution_type_id' => 15,
            'contribution_rate_id' => 108,
            'exercise_year' => 2026,
            'due_date' => '2026-07-31',
        ];
    }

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
        'company_id' => (int) $oldBoleto['company_id'],
        'contribution_type_id' => (int) $oldBoleto['contribution_type_id'],
        'contribution_rate_id' => (int) $oldBoleto['contribution_rate_id'],
        'bank_account_id' => $accountId,
        'exercise_year' => (int) $oldBoleto['exercise_year'],
        'protocol' => $newProtocol,
        'due_date' => (string) $oldBoleto['due_date'],
        'amount_original' => $testAmount,
        'total_due_amount' => $testAmount,
    ]);
    $newBoletoId = (int) $pdo->lastInsertId();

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
        $agreementCode,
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
        'created' => [
            'boleto_id' => $newBoletoId,
            'remittance_file_id' => $newRemittanceId,
            'batch_number' => $batchNumber,
            'amount' => $testAmount,
            'nosso_numero' => $nossoNumero,
            'codigo_barras' => $barcode['codigo_barras'],
            'linha_digitavel' => $barcode['linha_digitavel'],
            'filename' => $filename,
            'storage_path' => $relativePath,
            'file_hash' => $hash,
        ],
        'account' => [
            'id' => $accountId,
            'agreement_code' => $agreementCode,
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
