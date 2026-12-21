<?php

declare(strict_types=1);

/**
 * Uso restrito (CLI / operação no servidor). Recupera a senha do .p12 gravada em
 * bank_api_credentials.certificate_password_enc (requer APP_ENCRYPTION_KEY no .env).
 *
 *   php tasks/decrypt_bank_certificate_password.php --bank-account-id=14
 *   php tasks/decrypt_bank_certificate_password.php --credential-id=5
 *
 * Preferir redirecionar para arquivo local: ... > /tmp/cert-pwd.txt && chmod 600 /tmp/cert-pwd.txt
 */

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "Somente CLI.\n");
    exit(1);
}

require __DIR__ . '/../vendor/autoload.php';

$envFile = dirname(__DIR__) . '/.env';
if (is_readable($envFile)) {
    foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) {
            continue;
        }
        [$k, $v] = explode('=', $line, 2);
        $k = trim($k);
        $v = trim($v, " \t\"'");
        if (getenv($k) === false) {
            putenv("$k=$v");
        }
    }
}

use App\Core\Database;
use App\Security\CredentialService;

$bankAccountId = 0;
$credentialId = 0;
foreach ($argv as $arg) {
    if (str_starts_with($arg, '--bank-account-id=')) {
        $bankAccountId = (int) substr($arg, strlen('--bank-account-id='));
    }
    if (str_starts_with($arg, '--credential-id=')) {
        $credentialId = (int) substr($arg, strlen('--credential-id='));
    }
}

if ($bankAccountId <= 0 && $credentialId <= 0) {
    fwrite(STDERR, "Informe --bank-account-id=ID ou --credential-id=ID\n");
    exit(1);
}

$pdo = Database::getInstance()->getConnection();
if ($credentialId > 0) {
    $stmt = $pdo->prepare(
        'SELECT id, bank_account_id, provider, certificate_password_enc, certificate_path
         FROM bank_api_credentials WHERE id = :id LIMIT 1'
    );
    $stmt->execute(['id' => $credentialId]);
} else {
    $stmt = $pdo->prepare(
        'SELECT id, bank_account_id, provider, certificate_password_enc, certificate_path
         FROM bank_api_credentials WHERE bank_account_id = :ba LIMIT 1'
    );
    $stmt->execute(['ba' => $bankAccountId]);
}

$row = $stmt->fetch(PDO::FETCH_ASSOC);
if ($row === false) {
    fwrite(STDERR, "Credencial não encontrada.\n");
    exit(1);
}

$enc = (string) ($row['certificate_password_enc'] ?? '');
if ($enc === '') {
    fwrite(STDERR, "Nenhuma senha gravada (certificado .pem sem senha ou upload sem campo).\n");
    exit(2);
}

try {
    $plain = (new CredentialService())->decrypt($enc);
} catch (Throwable $e) {
    fwrite(STDERR, 'Falha ao descriptografar: ' . $e->getMessage() . "\n");
    exit(3);
}

fwrite(STDERR, sprintf(
    "credential_id=%d bank_account_id=%d provider=%s\n",
    (int) $row['id'],
    (int) $row['bank_account_id'],
    (string) $row['provider']
));

// Senha somente em stdout (para redirecionamento seguro pelo operador).
fwrite(STDOUT, $plain);