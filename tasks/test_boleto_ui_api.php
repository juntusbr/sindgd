<?php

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
use GuzzleHttp\Exception\RequestException;
use GuzzleHttp\RequestOptions;

$baseUrl = rtrim((string) (getenv('APP_BASE_URL') ?: 'https://sindgd.shz.com.br'), '/');
$email = 'boleto@email.test';
$password = (string) (getenv('SINDG_BOLETO_TEST_PASSWORD') ?: 'Boleto@123456');
$tenantId = 9;
$userId = 26;
$companyId = 0;
$exerciseYear = (int) ($argv[1] ?? 2027);
$dueDate = $exerciseYear . '-06-30';

$cfg = require BASE_PATH . '/config/database.php';
$pdo = new PDO(
    "mysql:host={$cfg['host']};dbname={$cfg['database']};charset={$cfg['charset']}",
    $cfg['username'],
    $cfg['password'],
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
);

$companyStatement = $pdo->prepare('SELECT id FROM companies WHERE tenant_id = :tenant_id AND cnpj = :cnpj LIMIT 1');
$companyStatement->execute(['tenant_id' => $tenantId, 'cnpj' => '74.910.037/0001-93']);
$companyId = (int) ($companyStatement->fetchColumn() ?: 0);

if ($companyId === 0) {
    fwrite(STDERR, "Contribuinte de homologação não encontrado. Execute tasks/seed_banking_homologation.php.\n");
    exit(1);
}

$types = $pdo->query(
    'SELECT contribution_types.id, contribution_types.description, banks.code_febraban
     FROM contribution_types
     INNER JOIN bank_accounts ON bank_accounts.id = contribution_types.bank_account_id
     INNER JOIN bank_branches ON bank_branches.id = bank_accounts.branch_id
     INNER JOIN banks ON banks.id = bank_branches.bank_id
     WHERE contribution_types.tenant_id = 9
       AND contribution_types.description IN ("HOMOLOGACAO API SICOOB", "HOMOLOGACAO API BB")
     ORDER BY banks.code_febraban DESC'
)->fetchAll(PDO::FETCH_ASSOC);

if ($types === []) {
    fwrite(STDERR, "Tipos de homologação não encontrados. Execute tasks/seed_banking_homologation.php.\n");
    exit(1);
}

$client = new Client([
    'base_uri' => $baseUrl,
    'timeout' => 45,
    RequestOptions::VERIFY => false,
    RequestOptions::HTTP_ERRORS => false,
]);
$cookies = new CookieJar();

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

echo str_repeat('=', 72) . "\n";
echo "Teste UI/API Boletos — {$baseUrl}\n";
echo "Usuário: {$email} (tenant {$tenantId})\n";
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

$results = [];
foreach ($types as $type) {
    $payload = [
        'contribution_type_id' => (int) $type['id'],
        'exercise_year' => $exerciseYear,
        'due_date' => $dueDate,
        'company_ids' => [$companyId],
    ];

    $result = postJson($client, $cookies, '/api/boletos/generate/', $payload);
    $data = $result['body']['data'] ?? [];
    $results[] = [
        'type_id' => (int) $type['id'],
        'description' => (string) $type['description'],
        'bank' => (string) $type['code_febraban'],
        'http' => $result['status'],
        'success' => (bool) ($result['body']['success'] ?? false),
        'message' => (string) ($result['body']['message'] ?? ''),
        'api_registered' => (int) ($data['api_registered'] ?? 0),
        'api_attempted' => (int) ($data['api_attempted'] ?? 0),
        'api_errors' => (array) ($data['api_errors'] ?? []),
        'generated_count' => count((array) ($data['generated'] ?? [])),
        'skipped_count' => count((array) ($data['skipped'] ?? [])),
    ];

    echo "\n{$type['description']} ({$type['code_febraban']}) HTTP {$result['status']}\n";
    echo json_encode(end($results), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";
}

echo "\nResumo\n";
echo json_encode($results, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";

exit(0);
