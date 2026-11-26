<?php

/**
 * Smoke test do BoletoEmailSendService sem envio real.
 *
 * Uso:
 *   php tasks/test_boleto_email_send_service.php --tenant 9
 *
 * O teste usa SMTP falso em 127.0.0.1:9 dentro de transação, confirma
 * retorno de falha amigável e log transacional, depois executa ROLLBACK.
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
use App\Services\BoletoEmailSendService;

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

try {
    $pdo = Database::getInstance()->getConnection();
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    $statement = $pdo->prepare(
        'SELECT boletos.id, boletos.protocol, boletos.due_date, boletos.amount_original,
                boletos.exercise_year, boletos.contribution_type_id,
                companies.razao_social, companies.cnpj,
                contribution_types.description AS contribution_type_description
         FROM boletos
         INNER JOIN companies
            ON companies.id = boletos.company_id
           AND companies.tenant_id = boletos.tenant_id
         LEFT JOIN contribution_types
            ON contribution_types.id = boletos.contribution_type_id
           AND contribution_types.tenant_id = boletos.tenant_id
         WHERE boletos.tenant_id = :tenant_id
         ORDER BY boletos.id DESC
         LIMIT 1'
    );
    $statement->execute(['tenant_id' => $tenantId]);
    $boleto = $statement->fetch(PDO::FETCH_ASSOC);

    if ($boleto === false) {
        fail("Nenhum boleto encontrado para tenant {$tenantId}.");
    }

    $logCountBefore = (int) $pdo->query(
        'SELECT COUNT(*) FROM boleto_email_logs WHERE tenant_id = ' . (int) $tenantId
    )->fetchColumn();

    $pdo->beginTransaction();

    try {
        $result = (new BoletoEmailSendService())->sendSingle(
            $tenantId,
            0,
            $boleto,
            ['teste@example.com'],
            'Destinatário Teste',
            'Smoke boleto {protocolo} vence {vencimento}',
            'Mensagem de smoke test',
            [
                'enabled' => 1,
                'smtp_host' => '127.0.0.1',
                'smtp_port' => 9,
                'encryption' => 'none',
                'auth_required' => 0,
                'from_email' => 'no-reply@example.com',
                'from_name' => 'SindG Smoke',
                'reply_to_email' => 'no-reply@example.com',
            ],
            [
                'intro_text' => 'Olá {contribuinte}',
                'button_label' => 'Abrir boleto',
                'signature_text' => 'Equipe {sindicato}',
            ],
            'https://sindgd.shz.com.br',
            'smoke-token-nao-real'
        );

        assertTrue((int) $result['sent'] === 0, 'SMTP falso não envia e-mail');
        assertTrue((int) $result['failed'] === 1, 'SMTP falso registra uma falha');
        assertTrue((string) ($result['last_error'] ?? '') !== '', 'Falha SMTP retorna mensagem amigável');

        $logCountDuring = (int) $pdo->query(
            'SELECT COUNT(*) FROM boleto_email_logs WHERE tenant_id = ' . (int) $tenantId
        )->fetchColumn();
        assertTrue($logCountDuring === $logCountBefore + 1, 'Falha SMTP insere log transacional');

        $logStatement = $pdo->prepare(
            'SELECT recipient_email_masked, recipient_name, subject, status
             FROM boleto_email_logs
             WHERE tenant_id = :tenant_id
             ORDER BY id DESC
             LIMIT 1'
        );
        $logStatement->execute(['tenant_id' => $tenantId]);
        $logRow = $logStatement->fetch(PDO::FETCH_ASSOC) ?: [];
        assertTrue((string) ($logRow['status'] ?? '') === 'failed', 'Log transacional registra status failed');
        assertTrue(str_contains((string) ($logRow['recipient_email_masked'] ?? ''), '*'), 'Log transacional mascara e-mail');
        assertTrue(!str_contains((string) ($logRow['recipient_name'] ?? ''), '@'), 'Log transacional não usa e-mail cru como nome');
        assertTrue(!str_contains((string) ($logRow['subject'] ?? ''), '{vencimento}'), 'Assunto individual renderiza variável vencimento');
        assertTrue(str_contains((string) ($logRow['subject'] ?? ''), (string) ($boleto['protocol'] ?? '')), 'Assunto individual renderiza protocolo');
    } finally {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
    }

    $logCountAfter = (int) $pdo->query(
        'SELECT COUNT(*) FROM boleto_email_logs WHERE tenant_id = ' . (int) $tenantId
    )->fetchColumn();
    assertTrue($logCountAfter === $logCountBefore, 'Rollback remove log de smoke test');

    echo PHP_EOL . 'Smoke test de e-mail concluido para tenant ' . $tenantId . ', boleto ' . (int) $boleto['id'] . '.' . PHP_EOL;
    exit(0);
} catch (Throwable $exception) {
    fail($exception->getMessage());
}
