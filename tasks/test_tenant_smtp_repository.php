<?php

/**
 * Smoke test do TenantSmtpRepository expandido na Fase 28.
 *
 * Uso:
 *   php tasks/test_tenant_smtp_repository.php --tenant 9
 *
 * O teste usa transação e rollback. Ele valida leitura para UI,
 * persistência, snapshot seguro para auditoria e status do teste SMTP.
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
use App\Repositories\TenantSmtpRepository;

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

$pdo = null;

try {
    $pdo = Database::getInstance()->getConnection();
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->beginTransaction();

    $userId = (int) $pdo->query('SELECT id FROM users ORDER BY id ASC LIMIT 1')->fetchColumn();
    if ($userId <= 0) {
        throw new RuntimeException('Nenhum usuário encontrado para updated_by temporário.');
    }

    $repository = new TenantSmtpRepository();
    $suffix = bin2hex(random_bytes(3));
    $passwordEnc = 'encrypted-smoke-' . $suffix;

    $repository->save($tenantId, [
        'enabled' => 1,
        'allow_mailing' => 1,
        'from_name' => 'SMTP Smoke',
        'from_email' => "smtp-smoke-{$suffix}@example.test",
        'reply_to_email' => "reply-smoke-{$suffix}@example.test",
        'smtp_host' => "smtp-{$suffix}.example.test",
        'smtp_port' => 587,
        'smtp_username' => "smtp-user-{$suffix}",
        'smtp_password_enc' => $passwordEnc,
        'encryption' => 'tls',
        'auth_required' => 1,
        'mailing_process_limit' => 9999,
        'boleto_email_batch_limit' => 9999,
        'updated_by' => $userId,
    ]);

    $settings = $repository->settings($tenantId);
    assertTrue(($settings['smtp_password_enc'] ?? '') === $passwordEnc, 'Settings preserva senha criptografada para uso interno');
    assertTrue((int) ($settings['smtp_port'] ?? 0) === 587, 'Settings retorna porta salva');

    $formData = $repository->formData($tenantId);
    assertTrue(($formData['smtp_password_enc'] ?? null) === null, 'FormData não expõe senha criptografada');
    assertTrue(($formData['password_configured'] ?? false) === true, 'FormData informa senha configurada');
    assertTrue(($formData['mailing_process_limit'] ?? 0) === 500, 'FormData limita mailing_process_limit ao teto da UI');
    assertTrue(($formData['boleto_email_batch_limit'] ?? 0) === 2000, 'FormData limita boleto_email_batch_limit ao teto da UI');

    $safe = $repository->safeAuditSnapshot($settings);
    assertTrue(($safe['smtp_password_enc'] ?? '') === '[configured]', 'Snapshot seguro mascara senha configurada');

    $repository->updateTestStatus($tenantId, $userId, 'success', 'Teste SMTP OK');
    $tested = $repository->settings($tenantId);
    assertTrue(($tested['last_test_status'] ?? '') === 'success', 'UpdateTestStatus grava sucesso');
    assertTrue(($tested['last_test_message'] ?? '') === 'Teste SMTP OK', 'UpdateTestStatus grava mensagem');

    $repository->save($tenantId, [
        'enabled' => 1,
        'allow_mailing' => 1,
        'from_name' => 'SMTP Smoke',
        'from_email' => "smtp-smoke-{$suffix}@example.test",
        'reply_to_email' => "reply-smoke-{$suffix}@example.test",
        'smtp_host' => "smtp-alterado-{$suffix}.example.test",
        'smtp_port' => 465,
        'smtp_username' => "smtp-user-alt-{$suffix}",
        'smtp_password_enc' => $passwordEnc,
        'encryption' => 'ssl',
        'auth_required' => 1,
        'mailing_process_limit' => 20,
        'boleto_email_batch_limit' => 300,
        'updated_by' => $userId,
    ]);

    $changed = $repository->settings($tenantId);
    assertTrue(($changed['last_test_status'] ?? '') === 'not_tested', 'Alterar host/porta/usuário reseta status do teste');
    assertTrue(($changed['last_test_message'] ?? null) === null, 'Alterar host/porta/usuário limpa mensagem do teste');

    assertTrue($repository->mailingProcessLimit($tenantId, 20) === 20, 'MailingProcessLimit lê limite salvo');

    $pdo->rollBack();
    echo PHP_EOL . 'Smoke test de SMTP tenant concluido para tenant ' . $tenantId . '.' . PHP_EOL;
    exit(0);
} catch (Throwable $exception) {
    if ($pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    fail($exception->getMessage());
}
