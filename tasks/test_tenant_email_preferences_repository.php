<?php

/**
 * Smoke test das preferências de destinatário/e-mail do tenant extraídas na Fase 28.
 *
 * Uso:
 *   php tasks/test_tenant_email_preferences_repository.php --tenant 9
 *
 * O teste usa transação e rollback. Ele valida configurações de boleto por
 * e-mail e preferências da Mala Direta.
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
use App\Repositories\BoletoEmailRepository;
use App\Repositories\TenantMailingSettingsRepository;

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

    $suffix = bin2hex(random_bytes(3));
    $boletoRepository = new BoletoEmailRepository();
    assertTrue(in_array('{link_segunda_via}', $boletoRepository->variables(), true), 'Variáveis de boleto incluem link de segunda via');

    $boletoRepository->saveSettings($tenantId, [
        'default_subject' => 'Boleto smoke ' . $suffix,
        'intro_text' => 'Introdução boleto smoke',
        'button_label' => 'Abrir boleto smoke',
        'signature_text' => 'Assinatura boleto smoke',
        'email_recipient' => 'accountant',
        'company_email_policy' => 'all',
        'accountant_email_policy' => 'general',
        'include_company_copy' => 1,
        'send_grouped_pdf' => 1,
        'updated_by' => $userId,
    ]);

    $boletoSettings = $boletoRepository->settings($tenantId);
    assertTrue(($boletoSettings['default_subject'] ?? '') === 'Boleto smoke ' . $suffix, 'Boleto settings salva assunto');
    assertTrue(($boletoSettings['button_label'] ?? '') === 'Abrir boleto smoke', 'Boleto settings salva label do botão');
    assertTrue(($boletoSettings['email_recipient'] ?? '') === 'accountant', 'Boleto settings salva destinatário escritório');
    assertTrue(($boletoSettings['company_email_policy'] ?? '') === 'all', 'Boleto settings salva política de e-mails do contribuinte');
    assertTrue(($boletoSettings['accountant_email_policy'] ?? '') === 'general', 'Boleto settings salva política de e-mails do escritório');
    assertTrue((int) ($boletoSettings['include_company_copy'] ?? 0) === 1, 'Boleto settings salva cópia ao contribuinte');
    assertTrue((int) ($boletoSettings['send_grouped_pdf'] ?? 0) === 1, 'Boleto settings salva agrupamento ao escritório');

    $mailingRepository = new TenantMailingSettingsRepository();
    $mailingRepository->save($tenantId, [
        'email_recipient' => 'accountant',
        'company_email_policy' => 'email_3',
        'accountant_email_policy' => 'all',
        'include_company_copy' => 1,
        'updated_by' => $userId,
    ]);

    $mailingSettings = $mailingRepository->settings($tenantId);
    assertTrue(($mailingSettings['email_recipient'] ?? '') === 'accountant', 'Mala Direta settings salva destinatário escritório');
    assertTrue(($mailingSettings['company_email_policy'] ?? '') === 'email_3', 'Mala Direta settings salva política de contribuinte');
    assertTrue(($mailingSettings['accountant_email_policy'] ?? '') === 'all', 'Mala Direta settings salva política de escritório');
    assertTrue((int) ($mailingSettings['include_company_copy'] ?? 0) === 1, 'Mala Direta settings salva cópia ao contribuinte');

    $pdo->rollBack();
    echo PHP_EOL . 'Smoke test de preferências de e-mail do tenant concluido para tenant ' . $tenantId . '.' . PHP_EOL;
    exit(0);
} catch (Throwable $exception) {
    if ($pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    fail($exception->getMessage());
}
