<?php

/**
 * Smoke test do ShzVisualCatalogRepository extraído na Fase 28.
 *
 * Uso:
 *   php tasks/test_shz_visual_catalog_repository.php
 *
 * O teste usa transação e rollback. Ele valida catálogo de logos
 * bancárias e templates globais de boleto.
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
use App\Repositories\ShzVisualCatalogRepository;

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

    $repository = new ShzVisualCatalogRepository();

    $repository->upsertBankLogo('998', 'Banco Smoke Fase 28', null, 1);
    $bankLogo = $repository->findBankLogo('998');
    assertTrue(($bankLogo['bank_name'] ?? '') === 'Banco Smoke Fase 28', 'UpsertBankLogo cria logo bancária');
    assertTrue((int) ($bankLogo['status'] ?? 0) === 1, 'UpsertBankLogo persiste status ativo');

    $repository->upsertBankLogo('998', 'Banco Smoke Editado', '/assets/img/banks/bb.svg', 0);
    $bankLogoUpdated = $repository->findBankLogo('998');
    assertTrue(($bankLogoUpdated['bank_name'] ?? '') === 'Banco Smoke Editado', 'UpsertBankLogo atualiza nome');
    assertTrue(($bankLogoUpdated['logo_path'] ?? '') === '/assets/img/banks/bb.svg', 'UpsertBankLogo atualiza caminho da logo');
    assertTrue((int) ($bankLogoUpdated['status'] ?? 1) === 0, 'UpsertBankLogo atualiza status inativo');

    $bankLogos = $repository->listBankLogos();
    assertTrue(count(array_filter($bankLogos, static fn (array $row): bool => ($row['febraban_code'] ?? '') === '998')) === 1, 'ListBankLogos retorna logo criada');

    $templates = $repository->listBoletoTemplates();
    assertTrue($templates !== [], 'ListBoletoTemplates retorna templates cadastrados');

    $templateKey = null;
    foreach ($templates as $template) {
        $candidate = (string) ($template['template_key'] ?? '');
        if ($candidate !== '' && is_file(BASE_PATH . '/views/boletos/templates/' . $candidate . '.php')) {
            $templateKey = $candidate;
            break;
        }
    }
    assertTrue($templateKey !== null, 'Existe template físico para teste');

    $repository->upsertBoletoTemplate(
        (string) $templateKey,
        'Template Smoke Fase 28',
        'Descrição smoke',
        'views/boletos/templates/' . $templateKey . '.php',
        1,
        1
    );

    $templatesAfterUpdate = $repository->listBoletoTemplates();
    $updatedTemplate = null;
    foreach ($templatesAfterUpdate as $template) {
        if (($template['template_key'] ?? '') === $templateKey) {
            $updatedTemplate = $template;
            break;
        }
    }
    assertTrue(is_array($updatedTemplate), 'ListBoletoTemplates retorna template atualizado');
    assertTrue(($updatedTemplate['name'] ?? '') === 'Template Smoke Fase 28', 'UpsertBoletoTemplate persiste nome');
    assertTrue((int) ($updatedTemplate['is_default'] ?? 0) === 1, 'UpsertBoletoTemplate persiste default');

    $pdo->rollBack();
    echo PHP_EOL . 'Smoke test de catálogo visual SHZ concluido.' . PHP_EOL;
    exit(0);
} catch (Throwable $exception) {
    if ($pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    fail($exception->getMessage());
}
