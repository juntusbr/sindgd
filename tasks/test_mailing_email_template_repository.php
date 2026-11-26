<?php

/**
 * Smoke test do MailingEmailTemplateRepository extraído na Fase 28C.
 *
 * Uso:
 *   php tasks/test_mailing_email_template_repository.php --tenant 9
 *
 * O teste usa transação e ROLLBACK. Ele valida criação, edição, default,
 * inativação e listagem sem deixar template persistido.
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
use App\Repositories\MailingEmailTemplateRepository;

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
$repository = new MailingEmailTemplateRepository();
$uniqueName = 'Smoke Template F28C ' . date('YmdHis') . '-' . bin2hex(random_bytes(3));

try {
    $pdo->beginTransaction();

    $repository->ensureDefault($tenantId, 0);
    $defaultId = $repository->defaultId($tenantId, 0);
    assertTrue($defaultId > 0, 'Template padrão existe ou foi criado');

    $templatesBefore = $repository->list($tenantId, 0);
    assertTrue(is_array($templatesBefore), 'Listagem de templates retorna array');

    $id = $repository->create($tenantId, 0, [
        'name' => $uniqueName,
        'subject' => 'Assunto smoke',
        'body_html' => '<p>Olá, {contribuinte}</p>{mensagem}',
        'body_text' => "Olá, {contribuinte}\n{mensagem}",
        'is_default' => 1,
    ]);
    assertTrue($id > 0, 'Template de e-mail criado em transação');

    $created = $repository->fetch($tenantId, $id);
    assertTrue($created !== null, 'Template criado pode ser consultado');
    assertTrue((string) ($created['name'] ?? '') === $uniqueName, 'Template criado preserva nome');
    assertTrue((int) ($created['is_default'] ?? 0) === 1, 'Template criado pode virar padrão');

    $repository->update($tenantId, $id, 0, [
        'name' => $uniqueName . ' Editado',
        'subject' => 'Assunto smoke editado',
        'body_html' => '<p>Editado</p>{mensagem}',
        'body_text' => "Editado\n{mensagem}",
        'is_default' => 0,
    ]);
    $updated = $repository->fetch($tenantId, $id);
    assertTrue($updated !== null, 'Template atualizado pode ser consultado');
    assertTrue((string) ($updated['subject'] ?? '') === 'Assunto smoke editado', 'Template atualizado preserva assunto');
    assertTrue((int) ($updated['is_default'] ?? 1) === 0, 'Template atualizado pode deixar de ser padrão');

    $repository->delete($tenantId, $id);
    $deleted = $repository->fetch($tenantId, $id);
    assertTrue($deleted !== null && (int) ($deleted['status'] ?? 1) === 0, 'Template inativado fica com status 0');

    $pdo->rollBack();

    $statement = $pdo->prepare('SELECT COUNT(*) FROM mailing_email_templates WHERE tenant_id = :tenant_id AND name LIKE :name');
    $statement->execute(['tenant_id' => $tenantId, 'name' => $uniqueName . '%']);
    assertTrue((int) $statement->fetchColumn() === 0, 'Rollback remove template de smoke test');

    echo PHP_EOL . 'Smoke test de templates de e-mail da Mala Direta concluido para tenant ' . $tenantId . '.' . PHP_EOL;
    exit(0);
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    fail($exception->getMessage());
}
