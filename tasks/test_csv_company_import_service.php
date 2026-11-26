<?php

/**
 * Smoke test do CsvCompanyImportService extraído na Fase 28C.
 *
 * Uso:
 *   php tasks/test_csv_company_import_service.php --tenant 9
 *
 * O teste usa transação e rollback. Ele valida preview/apply de contribuintes,
 * incluindo saneamento de CNPJ, lookups de cadastros base, escritório e vínculo
 * com tipo de contribuição.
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
use App\Services\CsvCompanyImportService;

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

function validCnpjFromBase(string $base12): string
{
    $base12 = str_pad(substr(preg_replace('/\D/', '', $base12) ?: '1', 0, 12), 12, '0', STR_PAD_LEFT);
    $weights1 = [5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2];
    $sum = 0;
    for ($i = 0; $i < 12; $i++) {
        $sum += (int) $base12[$i] * $weights1[$i];
    }
    $mod = $sum % 11;
    $digit1 = $mod < 2 ? 0 : 11 - $mod;

    $base13 = $base12 . (string) $digit1;
    $weights2 = [6, 5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2];
    $sum = 0;
    for ($i = 0; $i < 13; $i++) {
        $sum += (int) $base13[$i] * $weights2[$i];
    }
    $mod = $sum % 11;
    $digit2 = $mod < 2 ? 0 : 11 - $mod;

    return $base13 . (string) $digit2;
}

$pdo = null;

try {
    $pdo = Database::getInstance()->getConnection();
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->beginTransaction();

    $service = new CsvCompanyImportService();
    $suffix = date('His') . random_int(100, 999);
    $cnpj = validCnpjFromBase('98' . str_pad((string) random_int(1, 9999999999), 10, '0', STR_PAD_LEFT));
    $externalCode = 'CSV-COMP-' . $suffix;
    $cityName = 'Cidade CSV ' . $suffix;
    $cnaeCode = '99.99-9-99';
    $regimeName = 'Regime CSV ' . $suffix;
    $sizeAcronym = 'SZ' . substr($suffix, -4);
    $accountantCode = 'CSV-ACC-' . $suffix;
    $typeName = 'Tipo CSV Empresa ' . $suffix;
    $companyName = 'Contribuinte CSV Teste ' . $suffix;

    $bankAccountId = (int) $pdo->query('SELECT id FROM bank_accounts WHERE tenant_id = ' . (int) $tenantId . ' ORDER BY id ASC LIMIT 1')->fetchColumn();
    if ($bankAccountId <= 0) {
        throw new RuntimeException('Tenant sem conta bancária para validar vínculo de contribuição.');
    }

    $pdo->prepare('INSERT INTO cities (tenant_id, name, uf, status) VALUES (:tenant_id, :name, "SP", 1)')
        ->execute(['tenant_id' => $tenantId, 'name' => $cityName]);
    $cityId = (int) $pdo->lastInsertId();

    $pdo->prepare('INSERT INTO activities (tenant_id, cnae_code, description, status) VALUES (:tenant_id, :code, :description, 1)')
        ->execute(['tenant_id' => $tenantId, 'code' => $cnaeCode, 'description' => 'CNAE CSV Teste']);
    $activityId = (int) $pdo->lastInsertId();

    $pdo->prepare('INSERT INTO regimes (tenant_id, name, status) VALUES (:tenant_id, :name, 1)')
        ->execute(['tenant_id' => $tenantId, 'name' => $regimeName]);
    $regimeId = (int) $pdo->lastInsertId();

    $pdo->prepare('INSERT INTO company_sizes (tenant_id, acronym, name, status) VALUES (:tenant_id, :acronym, :name, 1)')
        ->execute(['tenant_id' => $tenantId, 'acronym' => $sizeAcronym, 'name' => 'Porte CSV Teste']);
    $sizeId = (int) $pdo->lastInsertId();

    $pdo->prepare(
        'INSERT INTO accountants (tenant_id, external_code, document, document_type, name, crc_status, status)
         VALUES (:tenant_id, :external_code, :document, "cnpj", :name, "unknown", 1)'
    )->execute([
        'tenant_id' => $tenantId,
        'external_code' => $accountantCode,
        'document' => validCnpjFromBase('97' . str_pad((string) random_int(1, 9999999999), 10, '0', STR_PAD_LEFT)),
        'name' => 'Escritorio CSV Teste ' . $suffix,
    ]);
    $accountantId = (int) $pdo->lastInsertId();

    $pdo->prepare(
        'INSERT INTO contribution_types (tenant_id, description, bank_account_id, periodicity, calculation_strategy, status)
         VALUES (:tenant_id, :description, :bank_account_id, "annual", "fixed_by_size", 1)'
    )->execute([
        'tenant_id' => $tenantId,
        'description' => $typeName,
        'bank_account_id' => $bankAccountId,
    ]);
    $typeId = (int) $pdo->lastInsertId();

    $row = [
        '_line' => '2',
        'external_code' => $externalCode,
        'cnpj' => $cnpj,
        'razao_social' => $companyName,
        'nome_fantasia' => 'Fantasia ' . $suffix,
        'phone' => '1633331111',
        'email_1' => "empresa.{$suffix}@example.test",
        'email_2' => "empresa2.{$suffix}@example.test",
        'email_3' => "empresa3.{$suffix}@example.test",
        'zip_code' => '14800000',
        'address' => 'Rua CSV Empresa',
        'number' => '456',
        'district' => 'Centro',
        'city_name' => $cityName,
        'city_uf' => 'SP',
        'cnae_code' => $cnaeCode,
        'regime_name' => $regimeName,
        'size_acronym' => $sizeAcronym,
        'accountant_code' => $accountantCode,
        'registered_at' => '01/06/2026',
        'capital_social' => '10.500,75',
        'status_repis' => 'sim',
        'direct_mail_enabled' => 'sim',
        'certificate_blocked' => '0',
        'legacy_company_type_code' => 'LEG-TP',
        'contribution_types' => $typeName,
        'status' => '1',
    ];

    $duplicatePreview = $service->validate([$row, $row], $tenantId);
    assertTrue($duplicatePreview[0]['action'] === 'reject' && $duplicatePreview[1]['action'] === 'reject', 'CNPJ duplicado no arquivo rejeita ambas as linhas');

    $invalidPreview = $service->validate([[
        '_line' => '3',
        'external_code' => 'CSV-COMP-INVALID-' . $suffix,
        'cnpj' => '00000000000000',
        'razao_social' => 'Contribuinte Documento Invalido',
    ]], $tenantId);
    assertTrue($invalidPreview[0]['action'] === 'create', 'CNPJ inválido entra em modo saneamento quando há razão social');
    assertTrue(in_array('document_pending_review', $invalidPreview[0]['quality_flags'], true), 'CNPJ inválido marca pendência de documento');

    $validated = $service->validate([$row, ['_line' => '4', 'cnpj' => '', 'razao_social' => '']], $tenantId);
    assertTrue($validated[0]['action'] === 'create', 'Contribuinte novo valida como create');
    assertTrue($validated[1]['action'] === 'reject', 'Contribuinte sem CNPJ e razão social valida como reject');
    assertTrue($validated[0]['data']['city_id'] === $cityId, 'Cidade foi resolvida pelo nome/UF');
    assertTrue($validated[0]['data']['main_activity_id'] === $activityId, 'CNAE foi resolvido pelo código');
    assertTrue($validated[0]['data']['regime_id'] === $regimeId, 'Regime foi resolvido pelo nome');
    assertTrue($validated[0]['data']['company_size_id'] === $sizeId, 'Porte foi resolvido pela sigla');
    assertTrue($validated[0]['data']['id_contador'] === $accountantId, 'Escritório foi resolvido pelo código legado');
    assertTrue((string) $validated[0]['data']['registered_at'] === '2026-06-01', 'Data de cadastro foi normalizada');

    $result = $service->apply($validated, $tenantId, false);
    assertTrue($result === ['created' => 1, 'updated' => 0, 'skipped' => 1], 'Apply cria contribuinte válido e ignora rejeitado');

    $stmt = $pdo->prepare('SELECT id, city_id, main_activity_id, regime_id, company_size_id, id_contador, capital_social FROM companies WHERE tenant_id = :tenant_id AND cnpj = :cnpj LIMIT 1');
    $stmt->execute(['tenant_id' => $tenantId, 'cnpj' => $cnpj]);
    $company = $stmt->fetch(PDO::FETCH_ASSOC);
    assertTrue(is_array($company), 'Contribuinte criado fica consultável por CNPJ');
    assertTrue((int) $company['city_id'] === $cityId, 'Contribuinte salvo com cidade resolvida');
    assertTrue((int) $company['id_contador'] === $accountantId, 'Contribuinte salvo com escritório resolvido');
    assertTrue(abs((float) $company['capital_social'] - 10500.75) < 0.01, 'Capital social foi normalizado');

    $linkStmt = $pdo->prepare('SELECT 1 FROM company_contribution_types WHERE tenant_id = :tenant_id AND company_id = :company_id AND contribution_type_id = :type_id LIMIT 1');
    $linkStmt->execute(['tenant_id' => $tenantId, 'company_id' => (int) $company['id'], 'type_id' => $typeId]);
    assertTrue((bool) $linkStmt->fetchColumn(), 'Vínculo com tipo de contribuição foi criado');

    $row['email_1'] = "empresa.atualizada.{$suffix}@example.test";
    $validatedUpdate = $service->validate([$row], $tenantId);
    assertTrue($validatedUpdate[0]['action'] === 'update', 'Contribuinte existente valida como update');

    $updateResult = $service->apply($validatedUpdate, $tenantId, false);
    assertTrue($updateResult === ['created' => 0, 'updated' => 1, 'skipped' => 0], 'Apply de contribuinte existente atualiza a linha');

    $emailStmt = $pdo->prepare('SELECT email_1 FROM companies WHERE tenant_id = :tenant_id AND cnpj = :cnpj LIMIT 1');
    $emailStmt->execute(['tenant_id' => $tenantId, 'cnpj' => $cnpj]);
    assertTrue((string) $emailStmt->fetchColumn() === "empresa.atualizada.{$suffix}@example.test", 'E-mail principal foi atualizado');

    $pdo->prepare('UPDATE companies SET deleted_at = NOW(), status = 0 WHERE id = :id AND tenant_id = :tenant_id')
        ->execute(['id' => (int) $company['id'], 'tenant_id' => $tenantId]);
    $row['email_1'] = "empresa.restaurada.{$suffix}@example.test";
    $validatedRestore = $service->validate([$row], $tenantId);
    assertTrue($validatedRestore[0]['action'] === 'restore', 'Contribuinte arquivado valida como restore');
    assertTrue(in_array('Contribuinte arquivado será restaurado e atualizado pela importação.', $validatedRestore[0]['warnings'], true), 'Restore de contribuinte mostra aviso claro');

    $restoreResult = $service->apply($validatedRestore, $tenantId, false);
    assertTrue($restoreResult === ['created' => 0, 'updated' => 1, 'skipped' => 0], 'Apply de contribuinte arquivado restaura como atualização');

    $restoreStmt = $pdo->prepare('SELECT email_1, status, deleted_at FROM companies WHERE id = :id AND tenant_id = :tenant_id LIMIT 1');
    $restoreStmt->execute(['id' => (int) $company['id'], 'tenant_id' => $tenantId]);
    $restoredCompany = $restoreStmt->fetch(PDO::FETCH_ASSOC);
    assertTrue((string) $restoredCompany['email_1'] === "empresa.restaurada.{$suffix}@example.test", 'Contribuinte restaurado recebe atualização do CSV');
    assertTrue((int) $restoredCompany['status'] === 1 && $restoredCompany['deleted_at'] === null, 'Contribuinte restaurado volta ativo e sem deleted_at');

    $pdo->rollBack();
    echo PHP_EOL . 'Smoke test de importação CSV de contribuintes concluido para tenant ' . $tenantId . '.' . PHP_EOL;
    exit(0);
} catch (Throwable $exception) {
    if ($pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    fail($exception->getMessage());
}
