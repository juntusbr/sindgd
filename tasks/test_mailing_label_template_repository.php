<?php

/**
 * Smoke test do MailingLabelTemplateRepository extraído na Fase 28C.
 *
 * Uso:
 *   php tasks/test_mailing_label_template_repository.php --tenant 9
 *
 * O teste usa transação e ROLLBACK. Ele valida listagem/default, criação,
 * edição, seleção para impressão e inativação sem deixar modelo persistido.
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
use App\Repositories\MailingLabelTemplateRepository;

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

$pdo = Database::getInstance()->getConnection();
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$repository = new MailingLabelTemplateRepository();
$uniqueName = 'Smoke Etiqueta F28C ' . date('YmdHis') . '-' . bin2hex(random_bytes(3));

$baseData = [
    'name' => $uniqueName,
    'template_type' => 'adhesive',
    'paper_size' => 'A4',
    'orientation' => 'portrait',
    'columns_count' => 2,
    'rows_count' => 5,
    'margin_top_mm' => 12.0,
    'margin_right_mm' => 10.0,
    'margin_bottom_mm' => 12.0,
    'margin_left_mm' => 10.0,
    'label_width_mm' => 92.0,
    'label_height_mm' => 52.0,
    'gap_x_mm' => 4.0,
    'gap_y_mm' => 2.0,
    'font_size_pt' => 9.0,
    'show_sender' => 0,
    'show_document' => 1,
    'show_contact' => 0,
    'show_contribution_info' => 0,
    'uppercase_name' => 1,
    'extra_text' => 'Smoke test',
    'is_default' => 1,
];

try {
    $repository->ensureDefault($tenantId);
    $templates = $repository->list($tenantId);
    assertTrue($templates !== [], 'Listagem/default de modelos de etiqueta disponível');

    $pdo->beginTransaction();

    $id = $repository->create($tenantId, $baseData);
    assertTrue($id > 0, 'Modelo de etiqueta criado em transação');

    $created = $repository->fetch($tenantId, $id);
    assertTrue($created !== null, 'Modelo criado pode ser consultado');
    assertTrue((string) ($created['name'] ?? '') === $uniqueName, 'Modelo criado preserva nome');

    $printTemplate = $repository->forPrint($tenantId, $id);
    assertTrue((int) ($printTemplate['id'] ?? 0) === $id, 'Modelo criado pode ser selecionado para impressão');
    assertTrue(is_int($printTemplate['columns_count'] ?? null), 'Modelo para impressão normaliza inteiros');
    assertTrue(is_float($printTemplate['font_size_pt'] ?? null), 'Modelo para impressão normaliza decimais');

    $updatedData = $baseData;
    $updatedData['name'] = $uniqueName . ' Editado';
    $updatedData['is_default'] = 0;
    $updatedData['show_contact'] = 1;
    $repository->update($tenantId, $id, $updatedData);

    $updated = $repository->fetch($tenantId, $id);
    assertTrue($updated !== null, 'Modelo atualizado pode ser consultado');
    assertTrue((string) ($updated['name'] ?? '') === $uniqueName . ' Editado', 'Modelo atualizado preserva novo nome');
    assertTrue((int) ($updated['is_default'] ?? 1) === 0, 'Modelo atualizado pode deixar de ser padrão');

    $repository->delete($tenantId, $id);
    $deleted = $repository->fetch($tenantId, $id);
    assertTrue($deleted !== null && (int) ($deleted['status'] ?? 1) === 0, 'Modelo inativado fica com status 0');

    $pdo->rollBack();

    $statement = $pdo->prepare('SELECT COUNT(*) FROM mailing_label_templates WHERE tenant_id = :tenant_id AND name LIKE :name');
    $statement->execute(['tenant_id' => $tenantId, 'name' => $uniqueName . '%']);
    assertTrue((int) $statement->fetchColumn() === 0, 'Rollback remove modelo de smoke test');

    echo PHP_EOL . 'Smoke test de modelos de etiqueta da Mala Direta concluido para tenant ' . $tenantId . '.' . PHP_EOL;
    exit(0);
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    fail($exception->getMessage());
}
