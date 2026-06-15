<?php

/**
 * Teste de webhooks bancarios Sicoob/BB.
 *
 * Uso:
 *   php tasks/test_webhook.php --provider sicoob --tenant 9
 *   php tasks/test_webhook.php --provider bb --tenant 9
 *
 * O script chama o endpoint HTTP real da aplicacao, assina o payload com o
 * webhook_secret_enc configurado em bank_api_credentials e confere o efeito no
 * banco. Ele altera boletos de teste: use apenas em homologacao/sandbox.
 */

declare(strict_types=1);

define('BASE_PATH', dirname(__DIR__));
define('APP_PATH', BASE_PATH . '/app');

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
    fwrite(STDERR, "vendor/autoload.php nao encontrado. Execute composer install.\n");
    exit(1);
}

require $autoload;

use App\Core\Database;
use App\Banking\BankProviderRegistry;
use App\Security\CredentialService;
use GuzzleHttp\Client;

$provider = '';
$tenantId = 0;
$baseUrl  = rtrim((string) (getenv('APP_BASE_URL') ?: 'https://sindgd.shz.com.br'), '/');

foreach ($argv as $i => $arg) {
    if ($arg === '--provider' && isset($argv[$i + 1])) {
        $provider = strtolower(trim((string) $argv[$i + 1]));
    }
    if ($arg === '--tenant' && isset($argv[$i + 1]) && ctype_digit((string) $argv[$i + 1])) {
        $tenantId = (int) $argv[$i + 1];
    }
    if ($arg === '--base-url' && isset($argv[$i + 1])) {
        $baseUrl = rtrim((string) $argv[$i + 1], '/');
    }
}

if (!in_array($provider, ['sicoob', 'bb'], true) || $tenantId <= 0) {
    fwrite(STDERR, "Uso: php tasks/test_webhook.php --provider sicoob|bb --tenant {id} [--base-url https://host]\n");
    exit(1);
}

if ((string) getenv('APP_ENCRYPTION_KEY') === '') {
    fwrite(STDERR, "Erro: APP_ENCRYPTION_KEY nao definida.\n");
    exit(1);
}

$pdo = Database::getInstance()->getConnection();
$credential = new CredentialService();

function line(string $text = ''): void
{
    echo $text . PHP_EOL;
}

function result(bool $ok, string $label, string $details = ''): bool
{
    line(($ok ? '[OK] ' : '[FAIL] ') . $label . ($details !== '' ? ' - ' . $details : ''));
    return $ok;
}

function fetchCredential(PDO $pdo, CredentialService $credential, string $provider, int $tenantId): array
{
    $credentialProviders = $provider === 'sicoob'
        ? ['sicoob', BankProviderRegistry::PROVIDER_SICOOB_API]
        : ['bb', BankProviderRegistry::PROVIDER_BB_API];
    $placeholders = implode(',', array_fill(0, count($credentialProviders), '?'));
    $stmt = $pdo->prepare(
        'SELECT bac.webhook_secret_enc, bac.bank_account_id, ba.tenant_id, b.code_febraban
         FROM bank_api_credentials bac
         INNER JOIN bank_accounts ba ON ba.id = bac.bank_account_id
         INNER JOIN bank_branches bb ON bb.id = ba.branch_id
         INNER JOIN banks b ON b.id = bb.bank_id
         WHERE ba.tenant_id = ?
           AND bac.provider IN (' . $placeholders . ')
           AND bac.webhook_secret_enc IS NOT NULL
           AND bac.status IN ("configured", "testing", "active")
         ORDER BY bac.id DESC
         LIMIT 1'
    );
    $stmt->execute([$tenantId, ...$credentialProviders]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($row === false) {
        throw new RuntimeException("Nenhuma credencial {$provider} com webhook_secret_enc encontrada para tenant {$tenantId}.");
    }

    $row['webhook_secret'] = $credential->decrypt((string) $row['webhook_secret_enc']);
    unset($row['webhook_secret_enc']);

    return $row;
}

function fetchOpenBoleto(PDO $pdo, string $provider, int $tenantId, int $bankAccountId): array
{
    $stmt = $pdo->prepare(
        'SELECT boletos.id, boletos.tenant_id, boletos.bank_account_id, boletos.nosso_numero,
                boletos.protocol, boletos.amount_original, boletos.status
         FROM boletos
         LEFT JOIN webhook_queue
           ON webhook_queue.provider = :provider
          AND webhook_queue.bank_transaction_id = boletos.nosso_numero
         WHERE boletos.tenant_id = :tenant_id
           AND boletos.bank_account_id = :bank_account_id
           AND boletos.bank_registration_method = "api"
           AND boletos.status = "open"
           AND boletos.nosso_numero IS NOT NULL
           AND boletos.nosso_numero <> ""
           AND webhook_queue.id IS NULL
         ORDER BY boletos.id DESC
         LIMIT 1'
    );
    $stmt->execute(['provider' => $provider, 'tenant_id' => $tenantId, 'bank_account_id' => $bankAccountId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($row === false) {
        throw new RuntimeException("Nenhum boleto aberto/API com nosso_numero encontrado para {$provider}, tenant {$tenantId}, conta {$bankAccountId}.");
    }

    return $row;
}

function queueCount(PDO $pdo, string $provider, string $transactionId): int
{
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM webhook_queue WHERE provider = :provider AND bank_transaction_id = :txn');
    $stmt->execute(['provider' => $provider, 'txn' => $transactionId]);
    return (int) $stmt->fetchColumn();
}

function queueStatus(PDO $pdo, string $provider, string $transactionId): ?string
{
    $stmt = $pdo->prepare(
        'SELECT status FROM webhook_queue
         WHERE provider = :provider AND bank_transaction_id = :txn
         ORDER BY id DESC LIMIT 1'
    );
    $stmt->execute(['provider' => $provider, 'txn' => $transactionId]);
    $status = $stmt->fetchColumn();

    return $status === false ? null : (string) $status;
}

function boletoStatus(PDO $pdo, int $id): ?array
{
    $stmt = $pdo->prepare('SELECT status, payment_source, amount_paid, paid_at FROM boletos WHERE id = :id LIMIT 1');
    $stmt->execute(['id' => $id]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    return $row === false ? null : $row;
}

function makePayload(string $provider, string $nossoNumero, float $amount, bool $paid, string $date): array
{
    if ($provider === 'sicoob') {
        return [[
            'nossoNumero'    => $nossoNumero,
            'codigoSituacao' => $paid ? '4' : '1',
            'valorPago'      => $amount,
            'dataCredito'    => $date,
        ]];
    }

    return [[
        'numeroBoletoBB'       => $nossoNumero,
        'codigoSituacaoBoleto' => $paid ? 6 : 1,
        'valorPago'            => $amount,
        'dataMovimento'        => date('d.m.Y', strtotime($date)),
    ]];
}

function hmacHeaderName(string $provider): string
{
    return $provider === 'sicoob' ? 'X-Sicoob-Hmac-SHA256' : 'X-BB-HMAC';
}

function postWebhook(Client $client, string $baseUrl, string $provider, int $tenantId, array $payload, string $secret, bool $validSignature = true): array
{
    $raw = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($raw === false) {
        throw new RuntimeException('Falha ao serializar payload.');
    }

    $signature = base64_encode(hash_hmac('sha256', $raw, $validSignature ? $secret : 'invalid-secret', true));
    $response = $client->post("{$baseUrl}/webhook/{$provider}/?tenant_id={$tenantId}", [
        'headers' => [
            'Content-Type' => 'application/json',
            hmacHeaderName($provider) => $signature,
        ],
        'body' => $raw,
        'http_errors' => false,
    ]);

    return [
        'status' => $response->getStatusCode(),
        'body'   => (string) $response->getBody(),
    ];
}

try {
    $cred = fetchCredential($pdo, $credential, $provider, $tenantId);
    $boleto = fetchOpenBoleto($pdo, $provider, $tenantId, (int) $cred['bank_account_id']);
} catch (Throwable $e) {
    fwrite(STDERR, 'Erro de pre-requisito: ' . $e->getMessage() . PHP_EOL);
    exit(1);
}

$client = new Client([
    'timeout' => 20,
    'verify' => false,
]);

$secret = (string) $cred['webhook_secret'];
$nossoNumero = (string) $boleto['nosso_numero'];
$amount = max(round((float) $boleto['amount_original'], 2), 1.00);
$date = date('Y-m-d');
$passed = 0;
$failed = 0;

line("Webhook test {$provider} tenant {$tenantId}");
line("Base URL: {$baseUrl}");
line("Boleto alvo: #{$boleto['id']} / {$boleto['protocol']} / nosso_numero {$nossoNumero}");
line('');

// 1. HMAC valido + pagamento.
$payload = makePayload($provider, $nossoNumero, $amount, true, $date);
$response = postWebhook($client, $baseUrl, $provider, $tenantId, $payload, $secret, true);
$status = boletoStatus($pdo, (int) $boleto['id']);
$ok = $response['status'] === 200 && $status !== null && $status['status'] === 'paid' && $status['payment_source'] === 'bank_api';
($ok ? $passed++ : $failed++);
result($ok, 'HMAC valido aplica pagamento', 'HTTP ' . $response['status'] . ', status=' . ($status['status'] ?? 'n/a'));

// 2. HMAC invalido nao enfileira.
$invalidTxn = $provider === 'sicoob' ? '9999999001' : 'BB-INVALID-' . time();
$before = queueCount($pdo, $provider, $invalidTxn);
$payload = makePayload($provider, $invalidTxn, $amount, true, $date);
$response = postWebhook($client, $baseUrl, $provider, $tenantId, $payload, $secret, false);
$after = queueCount($pdo, $provider, $invalidTxn);
$ok = $response['status'] === 401 && $before === $after;
($ok ? $passed++ : $failed++);
result($ok, 'HMAC invalido rejeitado sem fila', 'HTTP ' . $response['status'] . ", queue_delta=" . ($after - $before));

// 3. Evento duplicado idempotente.
$before = queueCount($pdo, $provider, $nossoNumero);
$response = postWebhook($client, $baseUrl, $provider, $tenantId, makePayload($provider, $nossoNumero, $amount, true, $date), $secret, true);
$after = queueCount($pdo, $provider, $nossoNumero);
$ok = $response['status'] === 200 && $after === $before;
($ok ? $passed++ : $failed++);
result($ok, 'Evento duplicado idempotente', 'HTTP ' . $response['status'] . ", queue_delta=" . ($after - $before));

// 4. Evento de nao-pagamento fica ignored.
$ignoredTxn = $provider === 'sicoob' ? '9999999002' : 'BB-IGNORED-' . time();
$response = postWebhook($client, $baseUrl, $provider, $tenantId, makePayload($provider, $ignoredTxn, $amount, false, $date), $secret, true);
$ignoredStatus = queueStatus($pdo, $provider, $ignoredTxn);
$ok = $response['status'] === 200 && $ignoredStatus === 'ignored';
($ok ? $passed++ : $failed++);
result($ok, 'Evento nao-pagamento ignorado', 'HTTP ' . $response['status'] . ", queue={$ignoredStatus}");

// 5. Nosso numero inexistente fica failed porque nao localiza boleto.
$missingTxn = $provider === 'sicoob' ? '9999999003' : 'BB-MISSING-' . time();
$response = postWebhook($client, $baseUrl, $provider, $tenantId, makePayload($provider, $missingTxn, $amount, true, $date), $secret, true);
$missingStatus = queueStatus($pdo, $provider, $missingTxn);
$ok = $response['status'] === 200 && $missingStatus === 'failed';
($ok ? $passed++ : $failed++);
result($ok, 'Nosso numero inexistente registrado como falha', 'HTTP ' . $response['status'] . ", queue={$missingStatus}");

line('');
line("Resumo: {$passed}/5 OK, {$failed}/5 FAIL");
exit($failed > 0 ? 1 : 0);
