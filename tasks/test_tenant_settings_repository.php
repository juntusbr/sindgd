<?php

/**
 * Smoke test do TenantSettingsRepository extraído na Fase 28.
 *
 * Uso:
 *   php tasks/test_tenant_settings_repository.php --tenant 9
 *
 * O teste usa transação e rollback. Ele valida leitura do perfil,
 * snapshot para auditoria, atualização institucional e atualização de logo.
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
use App\Repositories\TenantSettingsRepository;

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

    $repository = new TenantSettingsRepository();
    $profile = $repository->profileData($tenantId);
    $snapshot = $repository->profileSnapshot($tenantId);

    assertTrue(($profile['id'] ?? 0) == $tenantId, 'ProfileData retorna tenant solicitado');
    assertTrue(array_key_exists('subscription_expires_at', $profile), 'ProfileData inclui campo de validade comercial, mesmo nulo');
    assertTrue(isset($snapshot['name']), 'Snapshot retorna nome institucional');
    assertTrue(array_key_exists('cnpj', $snapshot), 'Snapshot preserva CNPJ para auditoria');

    $repository->updateProfile($tenantId, [
        'name' => 'Sindicato Smoke Fase 28',
        'nome_fantasia' => 'Smoke F28',
        'codigo_sindical' => 'SMOKE-28',
        'logo' => $snapshot['logo'] ?? null,
        'logo_report' => $snapshot['logo_report'] ?? null,
        'logo_boleto' => $snapshot['logo_boleto'] ?? null,
        'address' => 'Rua de Teste',
        'address_number' => '28',
        'address_complement' => null,
        'district' => 'Centro',
        'city' => 'Araraquara',
        'state' => 'SP',
        'zip_code' => '14800-000',
        'inscricao_estadual' => null,
        'phone' => '(16) 3333-2828',
        'fax' => null,
        'site' => 'https://example.test',
        'email' => 'smoke28@example.test',
        'contribution_email' => 'contribuicoes-smoke28@example.test',
    ]);

    $updated = $repository->profileSnapshot($tenantId);
    assertTrue(($updated['name'] ?? '') === 'Sindicato Smoke Fase 28', 'UpdateProfile altera nome');
    assertTrue(($updated['codigo_sindical'] ?? '') === 'SMOKE-28', 'UpdateProfile altera código sindical');
    assertTrue(($updated['email'] ?? '') === 'smoke28@example.test', 'UpdateProfile altera e-mail institucional');
    assertTrue(($updated['contribution_email'] ?? '') === 'contribuicoes-smoke28@example.test', 'UpdateProfile altera e-mail de contribuições');

    $repository->updateLogoPath($tenantId, 'logo_boleto', '/uploads/tenant-logos/' . $tenantId . '/smoke-f28.png');
    $logoUpdated = $repository->profileSnapshot($tenantId);
    assertTrue(($logoUpdated['logo_boleto'] ?? '') === '/uploads/tenant-logos/' . $tenantId . '/smoke-f28.png', 'UpdateLogoPath altera slot de logo permitido');

    $invalidSlotBlocked = false;
    try {
        $repository->updateLogoPath($tenantId, 'logo_invalida', '/uploads/tenant-logos/x.png');
    } catch (InvalidArgumentException) {
        $invalidSlotBlocked = true;
    }
    assertTrue($invalidSlotBlocked, 'UpdateLogoPath bloqueia slot inválido');

    $pdo->rollBack();
    echo PHP_EOL . 'Smoke test de configurações institucionais concluido para tenant ' . $tenantId . '.' . PHP_EOL;
    exit(0);
} catch (Throwable $exception) {
    if ($pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    fail($exception->getMessage());
}
