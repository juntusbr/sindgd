<?php

/**
 * Injeta um Access Token pré-gerado (sandbox estático) diretamente em
 * bank_api_credentials, bypassando o fluxo OAuth2.
 *
 * Use quando o sandbox do banco fornece apenas Client ID + Bearer Token,
 * sem Client Secret para o fluxo client_credentials (ex.: Sicoob sandbox).
 *
 * Uso:
 *   APP_ENCRYPTION_KEY='chave' \
 *   ACCOUNT_ID=5 \
 *   CLIENT_ID='seu_client_id' \
 *   ACCESS_TOKEN='seu_bearer_token' \
 *   EXPIRES_DAYS=30 \
 *     php tasks/inject_sandbox_token.php
 *
 * O script:
 *   1. Cria (ou atualiza) a linha em bank_api_credentials para a conta
 *   2. Criptografa client_id_enc, client_secret_enc (= CLIENT_ID como placeholder)
 *      e access_token_enc usando CredentialService
 *   3. Define token_expires_at = agora + EXPIRES_DAYS dias
 *   4. Define environment = 'sandbox'
 */

declare(strict_types=1);

define('BASE_PATH', dirname(__DIR__));
define('APP_PATH',  BASE_PATH . '/app');

$autoload = BASE_PATH . '/vendor/autoload.php';
if (!is_file($autoload)) {
    fwrite(STDERR, "vendor/autoload.php não encontrado. Execute: composer install\n");
    exit(1);
}
require $autoload;

use App\Core\Database;
use App\Banking\BankProviderRegistry;
use App\Security\CredentialService;

// ---------------------------------------------------------------------------
// Validar env vars
// ---------------------------------------------------------------------------

$encKey      = (string) getenv('APP_ENCRYPTION_KEY');
$accountId   = (int)    (getenv('ACCOUNT_ID') ?: 0);
$clientId    = (string) getenv('CLIENT_ID');
$accessToken = (string) getenv('ACCESS_TOKEN');
$expiresDays = max(1, (int) (getenv('EXPIRES_DAYS') ?: 30));

$errors = [];
if ($encKey === '')      $errors[] = 'APP_ENCRYPTION_KEY não definida';
if ($accountId <= 0)     $errors[] = 'ACCOUNT_ID inválido ou não definido';
if ($clientId === '')    $errors[] = 'CLIENT_ID não definido';
if ($accessToken === '') $errors[] = 'ACCESS_TOKEN não definido';

if ($errors) {
    foreach ($errors as $e) {
        fwrite(STDERR, "Erro: {$e}\n");
    }
    fwrite(STDERR, "\nUso:\n  APP_ENCRYPTION_KEY='...' ACCOUNT_ID=5 CLIENT_ID='...' ACCESS_TOKEN='...' EXPIRES_DAYS=30 php tasks/inject_sandbox_token.php\n");
    exit(1);
}

// ---------------------------------------------------------------------------
// Verificar que a conta existe e é sandbox-segura
// ---------------------------------------------------------------------------

$pdo = Database::getInstance()->getConnection();

$stmt = $pdo->prepare('
    SELECT ba.id, ba.tenant_id, ba.number, ba.agreement_code,
           b.code_febraban, b.name AS bank_name,
           bac.id AS cred_id, bac.environment, bac.provider
    FROM bank_accounts ba
    INNER JOIN bank_branches bb ON bb.id = ba.branch_id
    INNER JOIN banks b ON b.id = bb.bank_id
    LEFT JOIN bank_api_credentials bac ON bac.bank_account_id = ba.id
    WHERE ba.id = :id
    LIMIT 1
');
$stmt->execute(['id' => $accountId]);
$row = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$row) {
    fwrite(STDERR, "Conta {$accountId} não encontrada.\n");
    exit(1);
}

// Detectar provider pelo código do banco
$provider = match($row['code_febraban']) {
    BankProviderRegistry::FEBRABAN_SICOOB => BankProviderRegistry::PROVIDER_SICOOB_API,
    BankProviderRegistry::FEBRABAN_BB => BankProviderRegistry::PROVIDER_BB_API,
    default => BankProviderRegistry::PROVIDER_SICOOB_API,
};

echo str_repeat('─', 60) . "\n";
printf("Conta:    %s  (id=%d, tenant=%d)\n", $row['bank_name'], $accountId, $row['tenant_id']);
printf("Provider: %s\n", $provider);
printf("Token:    %s...%s\n", substr($accessToken, 0, 8), substr($accessToken, -6));
printf("Expira:   %d dias a partir de agora\n", $expiresDays);
echo str_repeat('─', 60) . "\n";

// ---------------------------------------------------------------------------
// Criptografar
// ---------------------------------------------------------------------------

$cred = new CredentialService();

$clientIdEnc     = $cred->encrypt($clientId);
$clientSecretEnc = $cred->encrypt($clientId); // placeholder: Sicoob sandbox não usa secret
$tokenEnc        = $cred->encrypt($accessToken);
$expiresAt       = date('Y-m-d H:i:s', time() + $expiresDays * 86400);

// ---------------------------------------------------------------------------
// Upsert em bank_api_credentials
// ---------------------------------------------------------------------------

if ($row['cred_id']) {
    // Atualizar linha existente
    $upd = $pdo->prepare('
        UPDATE bank_api_credentials
        SET provider          = :provider,
            environment       = "sandbox",
            client_id_enc     = :cid,
            client_secret_enc = :csec,
            access_token_enc  = :token,
            token_expires_at  = :expires,
            status            = "testing",
            last_error        = NULL,
            updated_at        = NOW()
        WHERE id = :id
    ');
    $upd->execute([
        'provider' => $provider,
        'cid'      => $clientIdEnc,
        'csec'     => $clientSecretEnc,
        'token'    => $tokenEnc,
        'expires'  => $expiresAt,
        'id'       => (int) $row['cred_id'],
    ]);
    printf("✓ Credenciais atualizadas (cred_id=%d)\n", (int) $row['cred_id']);
} else {
    // Inserir nova linha
    $ins = $pdo->prepare('
        INSERT INTO bank_api_credentials
            (bank_account_id, provider, environment,
             client_id_enc, client_secret_enc,
             access_token_enc, token_expires_at, status)
        VALUES
            (:account_id, :provider, "sandbox",
             :cid, :csec,
             :token, :expires, "testing")
    ');
    $ins->execute([
        'account_id' => $accountId,
        'provider'   => $provider,
        'cid'        => $clientIdEnc,
        'csec'       => $clientSecretEnc,
        'token'      => $tokenEnc,
        'expires'    => $expiresAt,
    ]);
    $newId = (int) $pdo->lastInsertId();
    printf("✓ Credenciais inseridas (cred_id=%d)\n", $newId);
}

printf("  access_token_enc válido até: %s\n", $expiresAt);
echo "\nPróximo passo:\n";
echo "  APP_ENCRYPTION_KEY='...' php tasks/test_banking_sandbox.php --account {$accountId}\n";
