<?php

/**
 * Smoke test do MailingCampaignService extraído na Fase 28C.
 *
 * Uso:
 *   php tasks/test_mailing_campaign_service.php --tenant 9
 *
 * O teste usa transação e ROLLBACK. Ele ajusta temporariamente um contribuinte
 * ativo para garantir destinatário elegível, cria campanha/fila/log e confirma
 * bloqueio de duplicidade sem enviar e-mail real.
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
use App\Services\MailingCampaignService;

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
$service = new MailingCampaignService();
$unique = date('YmdHis') . '-' . bin2hex(random_bytes(3));
$campaignName = 'Smoke Campanha F28C ' . $unique;
$campaignMessage = 'Mensagem smoke F28C ' . $unique;
$email = 'smoke-f28c-' . $unique . '@example.test';

try {
    $companyStatement = $pdo->prepare(
        'SELECT id
         FROM companies
         WHERE tenant_id = :tenant_id AND status = 1
         ORDER BY id ASC
         LIMIT 1'
    );
    $companyStatement->execute(['tenant_id' => $tenantId]);
    $companyId = (int) $companyStatement->fetchColumn();
    assertTrue($companyId > 0, 'Tenant possui contribuinte ativo para smoke test');

    $pdo->beginTransaction();
    $pdo->prepare(
        'UPDATE companies
         SET direct_mail_enabled = 1, email_1 = :email
         WHERE tenant_id = :tenant_id AND id = :id'
    )->execute(['email' => $email, 'tenant_id' => $tenantId, 'id' => $companyId]);

    $filters = [
        'city_id' => 0,
        'activity_id' => 0,
        'regime_id' => 0,
        'company_size_id' => 0,
        'accountant_id' => 0,
        'company_id' => $companyId,
        'status_repis' => '',
        'registered_from' => '',
        'registered_to' => '',
        'include_incomplete_address' => 1,
        'paid_only' => 0,
        'exercise_year' => 0,
        'contribution_type_id' => 0,
        'paid_from' => '',
        'paid_to' => '',
    ];

    $preview = $service->preview($tenantId, $filters);
    assertTrue(($preview['recipient_count'] ?? 0) > 0, 'Prévia encontra destinatário elegível');

    $result = $service->create($tenantId, 0, 0, $campaignName, $campaignMessage, $filters);
    assertTrue(($result['status'] ?? '') === 'created', 'Campanha criada em transação');
    $campaignId = (int) ($result['campaign_id'] ?? 0);
    $queuedCount = (int) ($result['queued_count'] ?? 0);
    assertTrue($campaignId > 0, 'Campanha criada possui ID');
    assertTrue($queuedCount > 0, 'Campanha criada possui destinatários enfileirados');

    $queueStatement = $pdo->prepare('SELECT COUNT(*) FROM mailing_email_queue WHERE tenant_id = :tenant_id AND campaign_id = :campaign_id');
    $queueStatement->execute(['tenant_id' => $tenantId, 'campaign_id' => $campaignId]);
    assertTrue((int) $queueStatement->fetchColumn() === $queuedCount, 'Fila criada bate com queued_count');

    $logStatement = $pdo->prepare('SELECT COUNT(*) FROM mailing_email_logs WHERE tenant_id = :tenant_id AND campaign_id = :campaign_id AND event = "queued"');
    $logStatement->execute(['tenant_id' => $tenantId, 'campaign_id' => $campaignId]);
    assertTrue((int) $logStatement->fetchColumn() === $queuedCount, 'Logs de enfileiramento criados');

    $duplicate = $service->create($tenantId, 0, 0, $campaignName . ' duplicada', $campaignMessage, $filters);
    assertTrue(($duplicate['status'] ?? '') === 'duplicate', 'Campanha pendente duplicada é bloqueada');
    assertTrue((int) ($duplicate['campaign_id'] ?? 0) === $campaignId, 'Duplicidade aponta para campanha pendente existente');

    $pdo->rollBack();

    $cleanupStatement = $pdo->prepare('SELECT COUNT(*) FROM mailing_email_campaigns WHERE tenant_id = :tenant_id AND name LIKE :name');
    $cleanupStatement->execute(['tenant_id' => $tenantId, 'name' => $campaignName . '%']);
    assertTrue((int) $cleanupStatement->fetchColumn() === 0, 'Rollback remove campanha de smoke test');

    echo PHP_EOL . 'Smoke test de criação de campanha de Mala Direta concluido para tenant ' . $tenantId . '.' . PHP_EOL;
    exit(0);
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    fail($exception->getMessage());
}
