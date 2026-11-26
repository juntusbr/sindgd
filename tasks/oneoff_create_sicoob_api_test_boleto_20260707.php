<?php

declare(strict_types=1);

define('BASE_PATH', dirname(__DIR__));

$envFile = BASE_PATH . '/.env';
if (is_file($envFile)) {
    $parsed = parse_ini_file($envFile, false, INI_SCANNER_RAW);
    if (is_array($parsed)) {
        foreach ($parsed as $key => $value) {
            if (getenv((string) $key) === false) {
                putenv("{$key}={$value}");
                $_ENV[(string) $key] = $value;
                $_SERVER[(string) $key] = $value;
            }
        }
    }
}

require BASE_PATH . '/vendor/autoload.php';

use App\Banking\ProviderFactory;
use App\Core\Database;
use App\Services\BoletoBankRegistrationService;

$tenantId = 13;
$accountId = 14;
$contributionTypeId = 14;
$companyId = 45;
$createdBy = 32;
$amount = 2.50;
$dueDate = (new DateTimeImmutable('today'))->modify('+10 days')->format('Y-m-d');
$exerciseYear = (int) (new DateTimeImmutable('today'))->format('Y');
$protocol = 'SIC13' . (new DateTimeImmutable())->format('ymdHis');

$pdo = Database::getInstance()->getConnection();
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

$accountStatement = $pdo->prepare(
    'SELECT bank_accounts.id, bank_accounts.tenant_id,
            bank_accounts.number AS account_number,
            bank_accounts.digit AS account_digit,
            bank_accounts.agreement_code, bank_accounts.sicoob_contract,
            bank_accounts.wallet_code, bank_accounts.wallet_variation,
            bank_accounts.next_batch_number,
            bank_accounts.next_boleto_number, bank_accounts.status,
            bank_accounts.account_type, bank_accounts.boleto_registration_enabled,
            bank_accounts.bolepix_enabled, bank_accounts.pix_key, bank_accounts.pix_key_type,
            bank_accounts.pix_expiration_seconds,
            bank_branches.code AS branch_code, bank_branches.digit AS branch_digit,
            banks.code_febraban AS bank_code_febraban, banks.name AS bank_name,
            tenants.name AS tenant_name, tenants.cnpj AS tenant_document
       FROM bank_accounts
       INNER JOIN bank_branches ON bank_branches.id = bank_accounts.branch_id
            AND bank_branches.tenant_id = bank_accounts.tenant_id
       INNER JOIN banks ON banks.id = bank_branches.bank_id
            AND banks.tenant_id = bank_accounts.tenant_id
       INNER JOIN tenants ON tenants.id = bank_accounts.tenant_id
      WHERE bank_accounts.id = :id
        AND bank_accounts.tenant_id = :tenant_id
        AND bank_accounts.status = 1
      LIMIT 1'
);
$accountStatement->execute(['id' => $accountId, 'tenant_id' => $tenantId]);
$account = $accountStatement->fetch(PDO::FETCH_ASSOC);
if ($account === false) {
    throw new RuntimeException("Conta {$accountId} não encontrada para o tenant {$tenantId}.");
}

$credentialStatement = $pdo->prepare(
    'SELECT provider, environment, status
       FROM bank_api_credentials
      WHERE bank_account_id = :account_id
      LIMIT 1'
);
$credentialStatement->execute(['account_id' => $accountId]);
$credential = $credentialStatement->fetch(PDO::FETCH_ASSOC);
if ($credential === false || (string) $credential['provider'] !== 'sicoob_api') {
    throw new RuntimeException("Conta {$accountId} não está configurada com provider sicoob_api.");
}

$companyStatement = $pdo->prepare(
    'SELECT companies.id, companies.razao_social, companies.cnpj,
            companies.address, companies.number, companies.district,
            companies.zip_code, companies.email_1,
            cities.name AS city_name, cities.uf AS city_uf
       FROM companies
       INNER JOIN cities ON cities.id = companies.city_id
            AND cities.tenant_id = companies.tenant_id
      WHERE companies.id = :id
        AND companies.tenant_id = :tenant_id
        AND companies.status = 1
        AND companies.deleted_at IS NULL
      LIMIT 1'
);
$companyStatement->execute(['id' => $companyId, 'tenant_id' => $tenantId]);
$company = $companyStatement->fetch(PDO::FETCH_ASSOC);
if ($company === false) {
    throw new RuntimeException("Contribuinte {$companyId} não encontrado ou inativo.");
}

$pdo->beginTransaction();
try {
    $batchStatement = $pdo->prepare(
        'INSERT INTO billing_batches
            (tenant_id, contribution_type_id, exercise_year, due_date,
             total_boletos, total_amount, created_by)
         VALUES
            (:tenant_id, :contribution_type_id, :exercise_year, :due_date,
             1, :total_amount, :created_by)'
    );
    $batchStatement->execute([
        'tenant_id' => $tenantId,
        'contribution_type_id' => $contributionTypeId,
        'exercise_year' => $exerciseYear,
        'due_date' => $dueDate,
        'total_amount' => $amount,
        'created_by' => $createdBy,
    ]);
    $batchId = (int) $pdo->lastInsertId();

    $boletoStatement = $pdo->prepare(
        'INSERT INTO boletos
            (tenant_id, billing_batch_id, company_id, contribution_type_id,
             contribution_rate_id, bank_account_id, exercise_year, protocol,
             due_date, amount_original, fine_amount, interest_amount,
             total_due_amount, days_late, status)
         VALUES
            (:tenant_id, :billing_batch_id, :company_id, :contribution_type_id,
             NULL, :bank_account_id, :exercise_year, :protocol,
             :due_date, :amount_original, 0.00, 0.00,
             :total_due_amount, 0, "open")'
    );
    $boletoStatement->execute([
        'tenant_id' => $tenantId,
        'billing_batch_id' => $batchId,
        'company_id' => $companyId,
        'contribution_type_id' => $contributionTypeId,
        'bank_account_id' => $accountId,
        'exercise_year' => $exerciseYear,
        'protocol' => $protocol,
        'due_date' => $dueDate,
        'amount_original' => $amount,
        'total_due_amount' => $amount,
    ]);
    $boletoId = (int) $pdo->lastInsertId();

    $pdo->commit();
} catch (Throwable $exception) {
    $pdo->rollBack();
    throw $exception;
}

$registrationInput = [[
    'id' => $boletoId,
    'company_id' => $companyId,
    'protocol' => $protocol,
    'amount_original' => $amount,
    'due_date' => $dueDate,
    'razao_social' => (string) $company['razao_social'],
    'cnpj' => (string) $company['cnpj'],
    'address' => (string) ($company['address'] ?? ''),
    'number' => (string) ($company['number'] ?? ''),
    'district' => (string) ($company['district'] ?? ''),
    'zip_code' => (string) ($company['zip_code'] ?? ''),
    'city_name' => (string) ($company['city_name'] ?? ''),
    'city_uf' => (string) ($company['city_uf'] ?? ''),
    'email_1' => (string) ($company['email_1'] ?? ''),
]];

$result = (new BoletoBankRegistrationService())->registerGeneratedBoletos(
    $tenantId,
    $accountId,
    $contributionTypeId,
    $registrationInput
);

$finalStatement = $pdo->prepare(
    'SELECT boletos.id, boletos.billing_batch_id, boletos.protocol,
            boletos.nosso_numero, boletos.bank_registration_method,
            boletos.linha_digitavel, boletos.codigo_barras,
            boletos.pix_status, boletos.due_date, boletos.amount_original,
            boletos.status, bank_accounts.next_boleto_number
       FROM boletos
       INNER JOIN bank_accounts ON bank_accounts.id = boletos.bank_account_id
            AND bank_accounts.tenant_id = boletos.tenant_id
      WHERE boletos.id = :id
        AND boletos.tenant_id = :tenant_id
      LIMIT 1'
);
$finalStatement->execute(['id' => $boletoId, 'tenant_id' => $tenantId]);
$final = $finalStatement->fetch(PDO::FETCH_ASSOC);

$bankStatus = null;
if ($final !== false && (string) ($final['nosso_numero'] ?? '') !== '') {
    try {
        $bankResponse = ProviderFactory::for($account)->queryBoletoStatus($account, (string) $final['nosso_numero']);
        $bankStatus = [
            'parsed' => ProviderFactory::for($account)->parseBoletoStatus($bankResponse),
            'raw' => $bankResponse,
        ];
    } catch (Throwable $exception) {
        $bankStatus = ['error' => $exception->getMessage()];
    }
}

echo json_encode([
    'created' => [
        'tenant_id' => $tenantId,
        'bank_account_id' => $accountId,
        'contribution_type_id' => $contributionTypeId,
        'company_id' => $companyId,
        'company' => (string) $company['razao_social'],
        'credential' => $credential,
    ],
    'registration_result' => $result,
    'boleto' => $final,
    'bank_status' => $bankStatus,
], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;
