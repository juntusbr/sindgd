<?php

/**
 * Teste end-to-end de boleto com tabela CCT progressiva.
 *
 * Uso:
 *   php tasks/test_boleto_progressive_ui_api.php 2035
 *
 * O teste cria/garante um tipo de contribuição progressivo BB, gera boleto
 * pela mesma API usada por /app/boletos/ e valida o valor persistido.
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
    fwrite(STDERR, "vendor/autoload.php não encontrado.\n");
    exit(1);
}
require $autoload;

use GuzzleHttp\Client;
use GuzzleHttp\Cookie\CookieJar;
use GuzzleHttp\RequestOptions;

$baseUrl = rtrim((string) (getenv('APP_BASE_URL') ?: 'https://sindgd.shz.com.br'), '/');
$email = 'boleto@email.test';
$password = (string) (getenv('SINDG_BOLETO_TEST_PASSWORD') ?: 'Boleto@123456');
$tenantId = 9;
$bankAccountId = 6; // BB sandbox
$exerciseYear = (int) ($argv[1] ?? 2035);
$dueDate = $exerciseYear . '-06-30';
$description = 'HOMOLOGACAO API BB PROGRESSIVA';

$cfg = require BASE_PATH . '/config/database.php';
$pdo = new PDO(
    "mysql:host={$cfg['host']};dbname={$cfg['database']};charset={$cfg['charset']}",
    $cfg['username'],
    $cfg['password'],
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
);

function postJson(Client $client, CookieJar $cookies, string $uri, array $payload): array
{
    $response = $client->post($uri, [
        RequestOptions::COOKIES => $cookies,
        RequestOptions::JSON => $payload,
        RequestOptions::HEADERS => ['Accept' => 'application/json'],
    ]);

    return [
        'status' => $response->getStatusCode(),
        'body' => json_decode((string) $response->getBody(), true) ?: [],
        'raw' => (string) $response->getBody(),
    ];
}

function getJson(Client $client, CookieJar $cookies, string $uri): array
{
    $response = $client->get($uri, [
        RequestOptions::COOKIES => $cookies,
        RequestOptions::HEADERS => ['Accept' => 'application/json'],
    ]);

    return [
        'status' => $response->getStatusCode(),
        'body' => json_decode((string) $response->getBody(), true) ?: [],
        'raw' => (string) $response->getBody(),
    ];
}

function ensureProgressiveType(PDO $pdo, int $tenantId, int $bankAccountId, string $description): int
{
    $stmt = $pdo->prepare(
        'SELECT id FROM contribution_types
         WHERE tenant_id = :tenant_id AND description = :description
         LIMIT 1'
    );
    $stmt->execute(['tenant_id' => $tenantId, 'description' => $description]);
    $id = (int) ($stmt->fetchColumn() ?: 0);

    if ($id > 0) {
        $pdo->prepare(
            'UPDATE contribution_types
             SET bank_account_id = :bank_account_id,
                 calculation_strategy = "progressive",
                 include_bank_fee = 0,
                 status = 1
             WHERE id = :id AND tenant_id = :tenant_id'
        )->execute(['bank_account_id' => $bankAccountId, 'id' => $id, 'tenant_id' => $tenantId]);

        return $id;
    }

    $pdo->prepare(
        'INSERT INTO contribution_types
            (tenant_id, description, bank_account_id, periodicity, calculation_strategy,
             include_bank_fee, fine_percent, monthly_interest_percent,
             is_required_for_certificate, status)
         VALUES
            (:tenant_id, :description, :bank_account_id, "annual", "progressive",
             0, 2.000000, 1.000000, 0, 1)'
    )->execute([
        'tenant_id' => $tenantId,
        'description' => $description,
        'bank_account_id' => $bankAccountId,
    ]);

    return (int) $pdo->lastInsertId();
}

function ensureRates(PDO $pdo, int $tenantId, int $typeId, int $exerciseYear): void
{
    $count = $pdo->prepare(
        'SELECT COUNT(*) FROM contribution_rates
         WHERE tenant_id = :tenant_id
           AND contribution_type_id = :type_id
           AND exercise_year = :exercise_year
           AND version = 1'
    );
    $count->execute(['tenant_id' => $tenantId, 'type_id' => $typeId, 'exercise_year' => $exerciseYear]);

    if ((int) $count->fetchColumn() > 0) {
        return;
    }

    $insert = $pdo->prepare(
        'INSERT INTO contribution_rates
            (tenant_id, contribution_type_id, company_size_id, exercise_year,
             range_start, range_end, aliquot, add_amount, min_amount, max_amount,
             version, decision_date, standard_due_date, row_description, status)
         VALUES
            (:tenant_id, :type_id, NULL, :exercise_year,
             :range_start, :range_end, :aliquot, :add_amount, :min_amount, :max_amount,
             1, CURDATE(), :standard_due_date, :row_description, 1)'
    );

    $rows = [
        [0.00, 1000.00, 0.010000, 0.00, 50.00, null, 'Progressiva minimo'],
        [1000.01, 100000.00, 0.010000, 100.00, 0.00, null, 'Progressiva intermediaria'],
        [100000.01, null, 0.020000, 100.00, 0.00, 1000.00, 'Progressiva teto'],
    ];

    foreach ($rows as $row) {
        $insert->execute([
            'tenant_id' => $tenantId,
            'type_id' => $typeId,
            'exercise_year' => $exerciseYear,
            'range_start' => $row[0],
            'range_end' => $row[1],
            'aliquot' => $row[2],
            'add_amount' => $row[3],
            'min_amount' => $row[4],
            'max_amount' => $row[5],
            'standard_due_date' => $exerciseYear . '-06-30',
            'row_description' => $row[6],
        ]);
    }
}

$companyStatement = $pdo->prepare('SELECT id, capital_social FROM companies WHERE tenant_id = :tenant_id AND cnpj = :cnpj LIMIT 1');
$companyStatement->execute(['tenant_id' => $tenantId, 'cnpj' => '74.910.037/0001-93']);
$company = $companyStatement->fetch(PDO::FETCH_ASSOC);

if ($company === false) {
    fwrite(STDERR, "Contribuinte oficial de homologação BB não encontrado. Execute tasks/seed_banking_homologation.php.\n");
    exit(1);
}

$companyId = (int) $company['id'];
$capitalSocial = (float) $company['capital_social'];
$expectedAmount = 1000.00;
$typeId = ensureProgressiveType($pdo, $tenantId, $bankAccountId, $description);
ensureRates($pdo, $tenantId, $typeId, $exerciseYear);

$pdo->prepare(
    'INSERT INTO company_contribution_types
        (tenant_id, company_id, contribution_type_id, status)
     VALUES
        (:tenant_id, :company_id, :type_id, 1)
     ON DUPLICATE KEY UPDATE status = 1'
)->execute([
    'tenant_id' => $tenantId,
    'company_id' => $companyId,
    'type_id' => $typeId,
]);

$client = new Client([
    'base_uri' => $baseUrl,
    'timeout' => 60,
    RequestOptions::VERIFY => false,
    RequestOptions::HTTP_ERRORS => false,
]);
$cookies = new CookieJar();

echo str_repeat('=', 72) . "\n";
echo "Teste UI/API Progressivo — {$baseUrl}\n";
echo "Usuário: {$email} / tenant {$tenantId}\n";
echo "Tipo: {$description} (#{$typeId}) / exercício {$exerciseYear}\n";
echo "Contribuinte: #{$companyId} / capital social {$capitalSocial}\n";
echo str_repeat('=', 72) . "\n";

$login = postJson($client, $cookies, '/auth/login/', [
    'email' => $email,
    'password' => $password,
]);

echo "Login HTTP {$login['status']} — " . ($login['body']['message'] ?? '') . "\n";
if ($login['status'] >= 400 || (bool) ($login['body']['success'] ?? false) !== true) {
    echo $login['raw'] . "\n";
    exit(1);
}

$formData = getJson($client, $cookies, '/api/boletos/form-data/');
echo "Form-data HTTP {$formData['status']} — " . ($formData['body']['message'] ?? '') . "\n";
if ($formData['status'] >= 400) {
    echo $formData['raw'] . "\n";
    exit(1);
}

$result = postJson($client, $cookies, '/api/boletos/generate/', [
    'contribution_type_id' => $typeId,
    'exercise_year' => $exerciseYear,
    'due_date' => $dueDate,
    'company_ids' => [$companyId],
]);

$data = $result['body']['data'] ?? [];
echo "Generate HTTP {$result['status']} — " . ($result['body']['message'] ?? '') . "\n";
echo json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";

if ($result['status'] >= 400 || (bool) ($result['body']['success'] ?? false) !== true) {
    echo $result['raw'] . "\n";
    exit(1);
}

$generated = (array) ($data['generated'] ?? []);
if ($generated === []) {
    fwrite(STDERR, "Nenhum boleto gerado. Skipped: " . json_encode($data['skipped'] ?? [], JSON_UNESCAPED_UNICODE) . "\n");
    exit(1);
}

$boletoId = (int) ($generated[0]['id'] ?? 0);
$stmt = $pdo->prepare(
    'SELECT boletos.id, boletos.amount_original, boletos.total_due_amount,
            boletos.contribution_rate_id, boletos.bank_registration_method,
            boletos.nosso_numero, boletos.linha_digitavel, boletos.codigo_barras,
            contribution_rates.row_description
     FROM boletos
     INNER JOIN contribution_rates ON contribution_rates.id = boletos.contribution_rate_id
     WHERE boletos.id = :id AND boletos.tenant_id = :tenant_id
     LIMIT 1'
);
$stmt->execute(['id' => $boletoId, 'tenant_id' => $tenantId]);
$boleto = $stmt->fetch(PDO::FETCH_ASSOC);

if ($boleto === false) {
    fwrite(STDERR, "Boleto {$boletoId} não encontrado após geração.\n");
    exit(1);
}

$amountOk = abs((float) $boleto['amount_original'] - $expectedAmount) < 0.01;
$apiAttempted = (int) ($data['api_attempted'] ?? 0);
$apiRegistered = (int) ($data['api_registered'] ?? 0);
$apiOk = $apiAttempted === 1 && $apiRegistered === 1;

echo "\nValidações\n";
echo ($amountOk ? "[OK]" : "[FAIL]") . " Valor progressivo persistido: {$boleto['amount_original']} esperado {$expectedAmount}\n";
echo ($apiAttempted === 1 ? "[OK]" : "[FAIL]") . " Tentativa API: {$apiAttempted}\n";
echo ($apiOk ? "[OK]" : "[WARN]") . " Registro API BB: {$apiRegistered}/{$apiAttempted}\n";
echo json_encode($boleto, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";

exit($amountOk && $apiAttempted === 1 ? 0 : 1);

