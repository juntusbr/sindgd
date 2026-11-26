<?php

/**
 * Smoke test do MailingOptOutService extraído na Fase 28C.
 *
 * Uso:
 *   php tasks/test_mailing_opt_out_service.php --tenant 9
 *
 * O teste usa transação e ROLLBACK. Ele cria uma campanha/fila temporária,
 * processa opt-out por token e confirma que o e-mail é registrado por hash.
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
use App\Security\DataMasker;
use App\Services\MailingOptOutPageRenderer;
use App\Services\MailingOptOutService;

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
$service = new MailingOptOutService();
$token = bin2hex(random_bytes(32));
$email = 'smoke-optout-' . bin2hex(random_bytes(3)) . '@example.test';

try {
    $invalid = $service->process('token-invalido');
    assertTrue((int) ($invalid['http_status'] ?? 0) === 422, 'Token inválido retorna 422');

    $notFound = $service->process(str_repeat('a', 64));
    assertTrue((int) ($notFound['http_status'] ?? 0) === 404, 'Token inexistente retorna 404');

    $pdo->beginTransaction();

    $pdo->prepare(
        'INSERT INTO mailing_email_campaigns
            (tenant_id, template_id, name, subject, filters_json, status, queued_count)
         VALUES
            (:tenant_id, NULL, :name, :subject, "{}", "queued", 1)'
    )->execute([
        'tenant_id' => $tenantId,
        'name' => 'Smoke OptOut F28C ' . date('YmdHis'),
        'subject' => 'Smoke opt-out',
    ]);
    $campaignId = (int) $pdo->lastInsertId();

    $pdo->prepare(
        'INSERT INTO mailing_email_queue
            (tenant_id, campaign_id, company_id, recipient_email, recipient_name, subject, body_html, body_text, opt_out_token, status)
         VALUES
            (:tenant_id, :campaign_id, NULL, :recipient_email, :recipient_name, :subject, :body_html, :body_text, :opt_out_token, "queued")'
    )->execute([
        'tenant_id' => $tenantId,
        'campaign_id' => $campaignId,
        'recipient_email' => $email,
        'recipient_name' => 'Smoke OptOut',
        'subject' => 'Smoke opt-out',
        'body_html' => '<p>Smoke</p>',
        'body_text' => 'Smoke',
        'opt_out_token' => $token,
    ]);

    $result = $service->process($token);
    assertTrue((int) ($result['http_status'] ?? 0) === 200, 'Token válido retorna 200');
    assertTrue((string) ($result['title'] ?? '') === 'Descadastro concluído', 'Resultado informa descadastro concluído');

    $statement = $pdo->prepare(
        'SELECT email_masked
           FROM mailing_opt_outs
          WHERE tenant_id = :tenant_id
            AND email_hash = :email_hash
          LIMIT 1'
    );
    $statement->execute([
        'tenant_id' => $tenantId,
        'email_hash' => hash('sha256', strtolower($email)),
    ]);
    $masked = (string) ($statement->fetchColumn() ?: '');
    assertTrue($masked === DataMasker::maskEmail($email), 'Opt-out grava e-mail mascarado e hash');

    $statement = $pdo->prepare('SELECT status FROM mailing_email_queue WHERE opt_out_token = :token LIMIT 1');
    $statement->execute(['token' => $token]);
    assertTrue((string) $statement->fetchColumn() === 'opted_out', 'Fila pendente muda para opted_out');

    $html = (new MailingOptOutPageRenderer())->render($result);
    assertTrue(str_contains($html, 'Descadastro concluído'), 'Renderer público inclui título');
    assertTrue(str_contains($html, 'Ver aviso de privacidade') || (string) ($result['privacy_url'] ?? '') === '', 'Renderer inclui privacidade quando disponível');

    $pdo->rollBack();

    echo PHP_EOL . 'Smoke test de opt-out de Mala Direta concluido para tenant ' . $tenantId . '.' . PHP_EOL;
    exit(0);
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    fail($exception->getMessage());
}
