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
    $service = new BoletoEmailSendService();
    $settings = [
        'default_subject' => 'Padrão {vencimento}',
        'intro_text' => 'Intro padrão {contribuinte}',
        'button_label' => 'Botão padrão',
        'signature_text' => 'Assinatura padrão',
        'type_templates' => [
            10 => [
                'default_subject' => 'Patronal A {tipo_contribuicao}',
                'intro_text' => 'Intro A',
                'button_label' => 'Botão A',
                'signature_text' => 'Assinatura A',
            ],
            20 => [
                'default_subject' => 'Patronal B {tipo_contribuicao}',
                'intro_text' => 'Intro B',
                'button_label' => 'Botão B',
                'signature_text' => 'Assinatura B',
            ],
        ],
    ];
    $boletoA = ['id' => 1, 'contribution_type_id' => 10];
    $boletoB = ['id' => 2, 'contribution_type_id' => 20];
    $boletoSemTipo = ['id' => 3, 'contribution_type_id' => 99];

    $fallback = $service->resolveOutgoingCopy($settings, [$boletoSemTipo], '', '');
    assertTrue($fallback['subject'] === 'Padrão {vencimento}', 'Tipo sem texto próprio usa o assunto padrão');
    assertTrue($fallback['intro_text'] === 'Intro padrão {contribuinte}', 'Tipo sem texto próprio usa o intro padrão');
    assertTrue($fallback['button_label'] === 'Botão padrão', 'Tipo sem texto próprio usa o botão padrão');
    assertTrue($fallback['signature_text'] === 'Assinatura padrão', 'Tipo sem texto próprio usa a assinatura padrão');

    $tipoA = $service->resolveOutgoingCopy($settings, [$boletoA], '', '');
    assertTrue($tipoA['subject'] === 'Patronal A {tipo_contribuicao}', 'Boleto do tipo 10 usa o assunto daquele tipo');
    $tipoB = $service->resolveOutgoingCopy($settings, [$boletoB], '', '');
    assertTrue($tipoB['subject'] === 'Patronal B {tipo_contribuicao}' && $tipoB['button_label'] === 'Botão B', 'Outro tipo usa o próprio texto, não o do tipo vizinho');
    assertTrue($tipoA['intro_text'] === 'Intro A', 'Boleto do tipo 10 usa o intro daquele tipo');
    assertTrue($tipoA['button_label'] === 'Botão A', 'Boleto do tipo 10 usa o botão daquele tipo');
    assertTrue($tipoA['signature_text'] === 'Assinatura A', 'Boleto do tipo 10 usa a assinatura daquele tipo');

    $override = $service->resolveOutgoingCopy($settings, [$boletoA], 'Assunto do operador', 'Mensagem do operador');
    assertTrue($override['subject'] === 'Assunto do operador', 'Assunto informado substitui o template do tipo');
    assertTrue($override['intro_text'] === 'Mensagem do operador', 'Mensagem informada substitui o intro do tipo');
    assertTrue($override['button_label'] === 'Botão A', 'Override de assunto/mensagem não troca o botão do tipo');

    $blankIntro = $service->resolveOutgoingCopy($settings, [$boletoA], '', '', true);
    assertTrue($blankIntro['intro_text'] === '', 'Override explícito de mensagem vazia zera o intro');
    assertTrue($blankIntro['subject'] === 'Patronal A {tipo_contribuicao}', 'Mensagem vazia forçada não troca o assunto do tipo');

    $pacoteHomogeneo = $service->resolveOutgoingCopy($settings, [$boletoA, ['id' => 4, 'contribution_type_id' => 10]], '', '', false, true);
    assertTrue($pacoteHomogeneo['subject'] === 'Patronal A {tipo_contribuicao}', 'Pacote do mesmo tipo usa o template desse tipo');

    $pacoteMisto = $service->resolveOutgoingCopy($settings, [$boletoA, $boletoB], 'Assunto único', '', false, true);
    assertTrue($pacoteMisto['subject'] === 'Assunto único', 'Override de assunto vale para o pacote misto');
    assertTrue($pacoteMisto['button_label'] === 'Botão padrão', 'Pacote com tipos diferentes usa botão do padrão');
    assertTrue($pacoteMisto['intro_text'] === 'Intro padrão {contribuinte}', 'Pacote misto sem override de mensagem usa o intro padrão');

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
