<?php

/**
 * Teste controlado da api_retry_queue.
 *
 * Uso:
 *   php tasks/test_api_retry_queue.php --tenant 9 --bank-account 5
 *
 * O teste cria um boleto e uma entrada de retry em transação, força uma falha
 * transitória no OAuth Sicoob sandbox e confirma que o item volta para pending
 * com attempt_count incrementado. A transação é revertida ao final.
 */

declare(strict_types=1);

define('BASE_PATH', dirname(__DIR__));
define('APP_PATH', BASE_PATH . '/app');
define('VIEW_PATH', BASE_PATH . '/views');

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

use App\Controllers\BoletoController;
use App\Banking\BankProviderRegistry;
use App\Core\Database;
use App\Core\Session;
use App\Security\Permissions;

$tenantId = 0;
$bankAccountId = 0;

foreach ($argv as $i => $arg) {
    if ($arg === '--tenant' && isset($argv[$i + 1]) && ctype_digit((string) $argv[$i + 1])) {
        $tenantId = (int) $argv[$i + 1];
    }
    if ($arg === '--bank-account' && isset($argv[$i + 1]) && ctype_digit((string) $argv[$i + 1])) {
        $bankAccountId = (int) $argv[$i + 1];
    }
}

if ($tenantId <= 0 || $bankAccountId <= 0) {
    fwrite(STDERR, "Uso: php tasks/test_api_retry_queue.php --tenant {id} --bank-account {id}\n");
    exit(1);
}

function out(string $message): void
{
    echo $message . PHP_EOL;
}

function fail(string $message): never
{
    fwrite(STDERR, '[FAIL] ' . $message . PHP_EOL);
    exit(1);
}

$pdo = Database::getInstance()->getConnection();
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

$accountStmt = $pdo->prepare(
    'SELECT ba.id, ba.tenant_id, bac.id AS credential_id, bac.provider
     FROM bank_accounts ba
     INNER JOIN bank_branches br ON br.id = ba.branch_id AND br.tenant_id = ba.tenant_id
     INNER JOIN banks b ON b.id = br.bank_id AND b.tenant_id = ba.tenant_id
     INNER JOIN bank_api_credentials bac ON bac.bank_account_id = ba.id
     WHERE ba.id = :bank_account_id
       AND ba.tenant_id = :tenant_id
       AND b.code_febraban = :sicoob_febraban
       AND bac.provider = :sicoob_provider
     LIMIT 1'
);
$accountStmt->execute([
    'bank_account_id' => $bankAccountId,
    'tenant_id' => $tenantId,
    'sicoob_febraban' => BankProviderRegistry::FEBRABAN_SICOOB,
    'sicoob_provider' => BankProviderRegistry::PROVIDER_SICOOB_API,
]);
$account = $accountStmt->fetch(PDO::FETCH_ASSOC);

if ($account === false) {
    fail("Conta {$bankAccountId} nao e uma conta Sicoob API do tenant {$tenantId}.");
}

$companyId = (int) $pdo->query(
    'SELECT id FROM companies WHERE tenant_id = ' . (int) $tenantId . ' AND status = 1 ORDER BY id LIMIT 1'
)->fetchColumn();
$typeId = (int) $pdo->query(
    'SELECT id FROM contribution_types WHERE tenant_id = ' . (int) $tenantId . ' AND status = 1 ORDER BY id LIMIT 1'
)->fetchColumn();

if ($companyId <= 0 || $typeId <= 0) {
    fail('Tenant precisa ter ao menos um contribuinte ativo e um tipo de contribuicao ativo.');
}

putenv('SICOOB_AUTH_URL_SANDBOX=http://127.0.0.1:9/token');
$_SERVER['REQUEST_METHOD'] = 'POST';
$_SERVER['REQUEST_URI'] = '/api/boletos/retry-queue/process/';

Session::start();
$_SESSION['user'] = [
    'id' => 1,
    'tenant_id' => $tenantId,
    'role' => 'admin_sindicato',
    'permissions' => [Permissions::TENANT_BOLETOS_REMITTANCE],
];

$pdo->beginTransaction();

try {
    $pdo->prepare(
        'UPDATE bank_api_credentials
         SET environment = "sandbox",
             token_type = "oauth2",
             access_token_enc = NULL,
             token_expires_at = NULL,
             status = "testing"
         WHERE bank_account_id = :bank_account_id'
    )->execute(['bank_account_id' => $bankAccountId]);

    $protocol = 'TEST-RETRY-' . date('YmdHis');
    $pdo->prepare(
        'INSERT INTO boletos
            (tenant_id, company_id, contribution_type_id, bank_account_id, exercise_year,
             protocol, due_date, amount_original, total_due_amount, status)
         VALUES
            (:tenant_id, :company_id, :type_id, :bank_account_id, YEAR(CURDATE()),
             :protocol, DATE_ADD(CURDATE(), INTERVAL 30 DAY), 10.00, 10.00, "open")'
    )->execute([
        'tenant_id' => $tenantId,
        'company_id' => $companyId,
        'type_id' => $typeId,
        'bank_account_id' => $bankAccountId,
        'protocol' => $protocol,
    ]);
    $boletoId = (int) $pdo->lastInsertId();

    $pdo->prepare(
        'INSERT INTO api_retry_queue
            (tenant_id, boleto_id, bank_account_id, operation, next_attempt_at, status)
         VALUES
            (:tenant_id, :boleto_id, :bank_account_id, "register", DATE_SUB(NOW(), INTERVAL 1 MINUTE), "pending")'
    )->execute([
        'tenant_id' => $tenantId,
        'boleto_id' => $boletoId,
        'bank_account_id' => $bankAccountId,
    ]);
    $queueId = (int) $pdo->lastInsertId();

    ob_start();
    (new BoletoController())->processApiRetryQueue();
    $raw = (string) ob_get_clean();
    $payload = json_decode($raw, true);

    if (!is_array($payload) || ($payload['success'] ?? false) !== true) {
        fail('Resposta invalida do processador: ' . $raw);
    }

    $queueStmt = $pdo->prepare('SELECT * FROM api_retry_queue WHERE id = :id');
    $queueStmt->execute(['id' => $queueId]);
    $queue = $queueStmt->fetch(PDO::FETCH_ASSOC);

    if ($queue === false) {
        fail('Item de fila nao encontrado apos processamento.');
    }

    $ok = (string) $queue['status'] === 'pending'
        && (int) $queue['attempt_count'] === 1
        && str_contains((string) $queue['last_error'], 'Falha ao obter token OAuth2 Sicoob');

    out('Resposta: ' . ($payload['message'] ?? ''));
    out('Queue ID: ' . $queueId);
    out('Boleto ID: ' . $boletoId);
    out('Status: ' . $queue['status']);
    out('Tentativas: ' . $queue['attempt_count']);
    out('Proxima tentativa: ' . $queue['next_attempt_at']);
    out('Erro: ' . substr((string) $queue['last_error'], 0, 180));

    if (!$ok) {
        fail('Fila nao reagendou a falha transitoria como esperado.');
    }

    out('[OK] api_retry_queue reagendou falha transitoria controlada.');
} finally {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
}
