<?php

/**
 * Smoke test do ShzProviderSettingsRepository extraído na Fase 28.
 *
 * Uso:
 *   php tasks/test_shz_provider_settings_repository.php
 *
 * O teste usa transação e rollback. Ele valida listagem segura,
 * atualização de provider e metadados do certificado de parceria.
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

use App\Banking\BankProviderRegistry;
use App\Core\Database;
use App\Repositories\ShzProviderSettingsRepository;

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

    $repository = new ShzProviderSettingsRepository();
    $rows = $repository->list();
    assertTrue($rows !== [], 'List retorna providers cadastrados');

    $provider = null;
    foreach (BankProviderRegistry::apiProviders() as $candidate) {
        if ($repository->find($candidate) !== null) {
            $provider = $candidate;
            break;
        }
    }
    assertTrue($provider !== null, 'Existe provider de API cadastrado para teste');

    $current = $repository->find((string) $provider);
    assertTrue(is_array($current), 'Find retorna provider escolhido');

    $listed = null;
    foreach ($rows as $row) {
        if (($row['provider'] ?? '') === $provider) {
            $listed = $row;
            break;
        }
    }
    assertTrue(is_array($listed), 'List inclui provider escolhido');
    assertTrue(!array_key_exists('partner_certificate_path', $listed), 'List não expõe caminho interno do certificado');
    assertTrue(array_key_exists('has_partner_certificate', $listed), 'List retorna flag pública de certificado');

    $hasCertificateColumns = $repository->hasPartnerCertificateColumns();
    $repository->update(
        (string) $provider,
        1,
        'https://portal-smoke.example.test',
        'Portal Smoke',
        'https://docs-smoke.example.test',
        $hasCertificateColumns ? 'partner_with_tenant_fallback' : 'tenant',
        $hasCertificateColumns ? 'Notas smoke Fase 28' : null
    );

    $updated = $repository->find((string) $provider);
    assertTrue((int) ($updated['enabled'] ?? 0) === 1, 'Update persiste status habilitado');
    assertTrue(($updated['portal_url'] ?? '') === 'https://portal-smoke.example.test', 'Update persiste URL do portal');
    assertTrue(($updated['portal_label'] ?? '') === 'Portal Smoke', 'Update persiste label do portal');
    assertTrue(($updated['docs_url'] ?? '') === 'https://docs-smoke.example.test', 'Update persiste URL de documentação');

    if ($hasCertificateColumns) {
        assertTrue(($updated['certificate_mode'] ?? '') === 'partner_with_tenant_fallback', 'Update persiste modo de certificado de parceria');
        assertTrue(($updated['partner_certificate_notes'] ?? '') === 'Notas smoke Fase 28', 'Update persiste observações do certificado');

        $repository->updatePartnerCertificate(
            (string) $provider,
            'certs/provider-partners/' . $provider . '/smoke-cert.pem',
            'encrypted-smoke-password',
            '2030-01-02 03:04:05',
            1
        );
        $withCertificate = $repository->find((string) $provider);
        assertTrue(($withCertificate['partner_certificate_path'] ?? '') === 'certs/provider-partners/' . $provider . '/smoke-cert.pem', 'UpdatePartnerCertificate persiste caminho interno');
        assertTrue(($withCertificate['partner_certificate_expires_at'] ?? '') === '2030-01-02 03:04:05', 'UpdatePartnerCertificate persiste validade');

        $listedAfterCert = null;
        foreach ($repository->list() as $row) {
            if (($row['provider'] ?? '') === $provider) {
                $listedAfterCert = $row;
                break;
            }
        }
        assertTrue(is_array($listedAfterCert), 'List retorna provider após certificado');
        assertTrue(($listedAfterCert['has_partner_certificate'] ?? false) === true, 'List expõe flag de certificado configurado');
        assertTrue(($listedAfterCert['partner_certificate_filename'] ?? '') === 'smoke-cert.pem', 'List expõe apenas nome do certificado');
        assertTrue(!array_key_exists('partner_certificate_path', $listedAfterCert), 'List continua ocultando caminho interno após certificado');
    }

    $pdo->rollBack();
    echo PHP_EOL . 'Smoke test de provider settings SHZ concluido.' . PHP_EOL;
    exit(0);
} catch (Throwable $exception) {
    if ($pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    fail($exception->getMessage());
}
