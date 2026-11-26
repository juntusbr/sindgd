<?php

/**
 * Smoke test do TenantBoletoTemplateRepository extraído na Fase 28.
 *
 * Uso:
 *   php tasks/test_tenant_boleto_template_repository.php --tenant 9
 *
 * O teste usa transação e rollback. Ele valida leitura, resolução de template,
 * upsert da configuração geral e textos por tipo de contribuição.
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
use App\Repositories\TenantBoletoTemplateRepository;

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

    $bankAccountStatement = $pdo->prepare('SELECT id FROM bank_accounts WHERE tenant_id = :tenant_id ORDER BY id ASC LIMIT 1');
    $bankAccountStatement->execute(['tenant_id' => $tenantId]);
    $bankAccountId = (int) $bankAccountStatement->fetchColumn();
    if ($bankAccountId <= 0) {
        throw new RuntimeException('Tenant informado não possui conta bancária para criar tipo de contribuição temporário.');
    }

    $repository = new TenantBoletoTemplateRepository();
    $initial = $repository->data($tenantId);
    assertTrue(isset($initial['settings'], $initial['templates'], $initial['contribution_types']), 'Data retorna settings, templates e tipos');
    assertTrue($repository->activeTemplateKey('template-inexistente') === 'legacy_a4', 'Template inexistente usa fallback legacy_a4');

    $suffix = bin2hex(random_bytes(3));
    $pdo->prepare(
        'INSERT INTO contribution_types (tenant_id, description, bank_account_id, periodicity, calculation_strategy, status)
         VALUES (:tenant_id, :description, :bank_account_id, "annual", "fixed_by_size", 1)'
    )->execute([
        'tenant_id' => $tenantId,
        'description' => 'Tipo boleto template smoke ' . $suffix,
        'bank_account_id' => $bankAccountId,
    ]);
    $typeId = (int) $pdo->lastInsertId();

    $repository->save($tenantId, [
        'template_key' => 'legacy_a4',
        'primary_color' => '#123456',
        'header_note' => 'Cabeçalho smoke',
        'footer_text' => 'Rodapé smoke',
        'show_logo' => 1,
        'show_union_code' => 0,
        'show_contribution_email' => 1,
    ], [
        [
            'contribution_type_id' => $typeId,
            'intro_text' => 'Introdução smoke',
            'late_payment_text' => 'Atraso smoke',
            'after_table_text' => 'Após tabela smoke',
            'bank_instruction_table_text' => 'SEGUIR TABELA SMOKE',
            'show_rates_table' => 0,
        ],
        [
            'contribution_type_id' => 999999999,
            'intro_text' => 'Ignorar',
            'late_payment_text' => 'Ignorar',
            'after_table_text' => 'Ignorar',
            'bank_instruction_table_text' => 'Ignorar',
            'show_rates_table' => 1,
        ],
    ]);

    $snapshot = $repository->snapshot($tenantId);
    assertTrue(($snapshot['settings']['primary_color'] ?? '') === '#123456', 'Snapshot retorna cor salva');
    assertTrue((int) ($snapshot['settings']['show_union_code'] ?? 1) === 0, 'Snapshot retorna flag salva');

    $textRow = null;
    foreach ($snapshot['contribution_texts'] as $row) {
        if ((int) ($row['contribution_type_id'] ?? 0) === $typeId) {
            $textRow = $row;
            break;
        }
    }
    assertTrue(is_array($textRow), 'Snapshot retorna texto do tipo temporário');
    assertTrue(($textRow['intro_text'] ?? '') === 'Introdução smoke', 'Texto introdutório foi salvo');
    assertTrue((int) ($textRow['show_rates_table'] ?? 1) === 0, 'Flag de tabela de valores foi salva');

    $data = $repository->data($tenantId);
    $listed = false;
    foreach ($data['contribution_types'] as $row) {
        if ((int) ($row['id'] ?? 0) === $typeId && ($row['bank_instruction_table_text'] ?? '') === 'SEGUIR TABELA SMOKE') {
            $listed = true;
            break;
        }
    }
    assertTrue($listed, 'Data retorna tipo temporário com texto salvo');

    $pdo->rollBack();
    echo PHP_EOL . 'Smoke test de template de boleto concluido para tenant ' . $tenantId . '.' . PHP_EOL;
    exit(0);
} catch (Throwable $exception) {
    if ($pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    fail($exception->getMessage());
}
