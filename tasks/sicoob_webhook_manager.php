<?php

/**
 * Gerencia o webhook Sicoob (registro, consulta e remoção) para uma conta bancária.
 *
 * Uso:
 *   php tasks/sicoob_webhook_manager.php --account 14 --action get
 *   php tasks/sicoob_webhook_manager.php --account 14 --action register --url https://dominio/webhook/sicoob/13
 *   php tasks/sicoob_webhook_manager.php --account 14 --action delete
 *
 * Após registrar:
 *   1. Copie o hmacKey retornado pelo Sicoob (ou gere um próprio se o Sicoob não retornar).
 *   2. Salve em Configurações → Integrações bancárias → Segredo do webhook.
 *   3. Teste com: php tasks/test_webhook.php --provider sicoob --tenant {tenant_id}
 */

declare(strict_types=1);

define('BASE_PATH', dirname(__DIR__));
define('APP_PATH',  BASE_PATH . '/app');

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

use App\Banking\BankingApiException;
use App\Banking\SicoobApiProvider;
use App\Core\Database;
use App\Security\CredentialService;

// ---------------------------------------------------------------------------
// Args
// ---------------------------------------------------------------------------

$accountId  = 0;
$action     = '';
$webhookUrl = '';

foreach ($argv as $i => $arg) {
    if ($arg === '--account' && isset($argv[$i + 1]) && ctype_digit($argv[$i + 1])) {
        $accountId = (int) $argv[$i + 1];
    }
    if ($arg === '--action' && isset($argv[$i + 1])) {
        $action = trim($argv[$i + 1]);
    }
    if ($arg === '--url' && isset($argv[$i + 1])) {
        $webhookUrl = trim($argv[$i + 1]);
    }
}

if ($accountId <= 0 || !in_array($action, ['get', 'register', 'delete'], true)) {
    fwrite(STDERR, "Uso: php tasks/sicoob_webhook_manager.php --account {id} --action {get|register|delete} [--url {url}]\n");
    fwrite(STDERR, "  get      — consulta webhook atualmente registrado no Sicoob\n");
    fwrite(STDERR, "  register — registra/atualiza a URL de webhook (requer --url)\n");
    fwrite(STDERR, "  delete   — remove o webhook registrado\n");
    exit(1);
}

if ($action === 'register' && $webhookUrl === '') {
    fwrite(STDERR, "Ação 'register' requer --url {url}\n");
    exit(1);
}

if ((string) getenv('APP_ENCRYPTION_KEY') === '') {
    fwrite(STDERR, "Erro: APP_ENCRYPTION_KEY não definida.\n");
    exit(1);
}

// ---------------------------------------------------------------------------
// Carregar conta
// ---------------------------------------------------------------------------

$pdo  = Database::getInstance()->getConnection();
$stmt = $pdo->prepare('
    SELECT ba.id, ba.tenant_id, ba.number AS account_number, ba.digit AS account_digit,
           ba.agreement_code, ba.wallet_code, ba.wallet_variation, ba.sicoob_contract,
           ba.next_boleto_number, ba.boleto_registration_enabled,
           bb.code AS branch_code, bb.digit AS branch_digit,
           b.code_febraban AS bank_code_febraban, b.name AS bank_name,
           t.name AS tenant_name,
           bac.id AS cred_id, bac.provider, bac.environment,
           bac.client_id_enc, bac.client_secret_enc, bac.certificate_path,
           bac.certificate_password_enc, bac.oauth_scope, bac.token_type,
           bac.access_token_enc, bac.token_expires_at, bac.webhook_secret_enc
    FROM bank_accounts ba
    INNER JOIN bank_branches bb ON bb.id = ba.branch_id
    INNER JOIN banks b ON b.id = bb.bank_id
    INNER JOIN tenants t ON t.id = ba.tenant_id
    INNER JOIN bank_api_credentials bac ON bac.bank_account_id = ba.id
    WHERE ba.id = :id
    LIMIT 1
');
$stmt->execute(['id' => $accountId]);
$account = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$account) {
    fwrite(STDERR, "Conta {$accountId} não encontrada ou sem bank_api_credentials.\n");
    exit(1);
}

if ((string) ($account['provider'] ?? '') !== 'sicoob_api') {
    fwrite(STDERR, "Este script é exclusivo para provider=sicoob_api. Conta {$accountId} usa '{$account['provider']}'.\n");
    exit(1);
}

echo str_repeat('═', 64) . "\n";
printf("Conta:    %s ag %s  (%s)\n", $account['account_number'], $account['branch_code'], $account['bank_name']);
printf("Tenant:   %s (id=%d)\n", $account['tenant_name'], $account['tenant_id']);
printf("Ambiente: %s\n", $account['environment']);
printf("Ação:     %s\n", $action);
if ($action === 'register') {
    printf("URL:      %s\n", $webhookUrl);
}
echo str_repeat('─', 64) . "\n";

try {
    $provider = new SicoobApiProvider((array) $account);

    switch ($action) {
        case 'get':
            $result = $provider->getWebhook($account);
            echo "Webhook registrado:\n";
            echo json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";
            break;

        case 'register':
            $result = $provider->registerWebhook($account, $webhookUrl);
            echo "Webhook registrado com sucesso:\n";
            echo json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";

            // Se o Sicoob retornou um hmacKey, orientar o usuário a armazená-lo
            $hmacKey = (string) ($result['hmacKey'] ?? $result['chaveHmac'] ?? '');
            if ($hmacKey !== '') {
                echo "\n";
                echo "IMPORTANTE: O Sicoob retornou uma chave HMAC.\n";
                echo "Armazene-a em Configurações → Integrações bancárias → Segredo do webhook.\n";
                echo "Chave (NÃO REGISTRAR EM ARQUIVOS): {$hmacKey}\n";
            } else {
                $hasSecret = ($account['webhook_secret_enc'] ?? null) !== null;
                if (!$hasSecret) {
                    echo "\nAVISO: webhook_secret_enc não configurado em bank_api_credentials.\n";
                    echo "Configure o segredo HMAC em Configurações → Integrações bancárias antes de ativar.\n";
                }
            }
            break;

        case 'delete':
            $provider->deleteWebhook($account);
            echo "Webhook removido com sucesso.\n";
            break;
    }
} catch (BankingApiException $e) {
    fwrite(STDERR, "Erro Sicoob: " . $e->getMessage() . "\n");
    $payload = $e->toUserPayload();
    if (!empty($payload)) {
        fwrite(STDERR, json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . "\n");
    }
    exit(1);
} catch (Throwable $e) {
    fwrite(STDERR, "Exceção: " . $e->getMessage() . "\n");
    exit(1);
}

echo str_repeat('═', 64) . "\n";
