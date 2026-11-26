<?php

declare(strict_types=1);

use App\Core\Database;
use App\Core\Session;
use App\Security\CredentialService;
use App\Security\Roles;
use App\Services\AuthEmailOutboxService;
use App\Services\CredentialSessionGuard;
use App\Services\InvitationSecondFactorService;
use App\Services\PasswordPolicyService;
use App\Services\PasswordResetCompletionException;
use App\Services\PasswordResetCompletionService;
use App\Services\TwoFactorVerificationService;

define('BASE_PATH', dirname(__DIR__));

$env = parse_ini_file(BASE_PATH . '/.env', false, INI_SCANNER_RAW) ?: [];
foreach ($env as $key => $value) {
    if (getenv((string) $key) === false) {
        putenv((string) $key . '=' . (string) $value);
    }
}

if ((string) getenv('APP_ENV') !== 'development') {
    throw new RuntimeException('Este teste de integração só pode rodar com APP_ENV=development.');
}

require BASE_PATH . '/vendor/autoload.php';

/** @param mixed $condition */
function assertPasswordCompletion($condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

/** @param callable(): mixed $operation */
function expectPasswordCompletionFailure(
    callable $operation,
    int $status,
    string $reason
): PasswordResetCompletionException {
    try {
        $operation();
    } catch (PasswordResetCompletionException $exception) {
        assertPasswordCompletion($exception->statusCode() === $status, "Status inesperado para {$reason}.");
        assertPasswordCompletion($exception->reasonCode() === $reason, "Reason code inesperado para {$reason}.");
        return $exception;
    }

    throw new RuntimeException("A operação deveria falhar com {$reason}.");
}

function freshPasswordCompletionPdo(): PDO
{
    $config = require BASE_PATH . '/config/database.php';
    return new PDO(
        sprintf(
            'mysql:host=%s;dbname=%s;charset=%s',
            $config['host'],
            $config['database'],
            $config['charset']
        ),
        $config['username'],
        $config['password'],
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]
    );
}

function passwordCompletionUuid(): string
{
    $bytes = random_bytes(16);
    $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
    $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
    $hex = bin2hex($bytes);
    return substr($hex, 0, 8) . '-' . substr($hex, 8, 4) . '-' . substr($hex, 12, 4)
        . '-' . substr($hex, 16, 4) . '-' . substr($hex, 20, 12);
}

function insertPasswordCompletionToken(
    PDO $pdo,
    int $userId,
    string $purpose = 'password_recovery'
): string {
    $plainToken = bin2hex(random_bytes(32));
    $pdo->prepare('DELETE FROM user_password_reset_tokens WHERE user_id = :user_id')
        ->execute(['user_id' => $userId]);
    $statement = $pdo->prepare(
        'INSERT INTO user_password_reset_tokens (user_id, token_hash, purpose, expires_at)
         VALUES (:user_id, :token_hash, :purpose, DATE_ADD(NOW(), INTERVAL 30 MINUTE))'
    );
    $statement->execute([
        'user_id' => $userId,
        'token_hash' => hash('sha256', $plainToken),
        'purpose' => $purpose,
    ]);
    return $plainToken;
}

$pdo = Database::getInstance()->getConnection();
$suffix = bin2hex(random_bytes(6));
$tenantIds = [];
$userIds = [];
$workerFiles = [];

try {
    $insertTenant = $pdo->prepare(
        'INSERT INTO tenants (uuid, name, cnpj, subdominio, status, features)
         VALUES (:uuid, :name, :cnpj, :subdomain, :status, :features)'
    );
    foreach ([1, 0] as $status) {
        $insertTenant->execute([
            'uuid' => passwordCompletionUuid(),
            'name' => "Security Password Completion {$status} {$suffix}",
            'cnpj' => sprintf('96%012d', random_int(0, 999999999999)),
            'subdomain' => "security-password-completion-{$status}-{$suffix}",
            'status' => $status,
            'features' => json_encode(['users'], JSON_THROW_ON_ERROR),
        ]);
        $tenantIds[] = (int) $pdo->lastInsertId();
    }
    [$activeTenantId, $inactiveTenantId] = $tenantIds;

    $insertUser = $pdo->prepare(
        'INSERT INTO users (tenant_id, name, email, password, role, status)
         VALUES (:tenant_id, :name, :email, :password, :role, :status)'
    );
    $makeUser = static function (
        PDO $connection,
        PDOStatement $statement,
        array &$ids,
        int $tenantId,
        string $label,
        string $suffix,
        int $status = 1
    ): int {
        $statement->execute([
            'tenant_id' => $tenantId,
            'name' => "Security Password {$label}",
            'email' => "security.password.{$label}.{$suffix}@example.test",
            'password' => password_hash("Senha-Inicial {$label} 9082!", PASSWORD_DEFAULT),
            'role' => Roles::OPERADOR_SINDICATO,
            'status' => $status,
        ]);
        $id = (int) $connection->lastInsertId();
        $ids[] = $id;
        return $id;
    };

    $mainUserId = $makeUser($pdo, $insertUser, $userIds, $activeTenantId, 'main', $suffix);
    $inactiveUserId = $makeUser($pdo, $insertUser, $userIds, $activeTenantId, 'inactive', $suffix, 0);
    $inactiveTenantUserId = $makeUser($pdo, $insertUser, $userIds, $inactiveTenantId, 'tenant-off', $suffix);
    $invitedUserId = $makeUser($pdo, $insertUser, $userIds, $activeTenantId, 'invited', $suffix);
    $pdo->prepare('UPDATE users SET credential_activated_at = NULL WHERE id = :id')
        ->execute(['id' => $invitedUserId]);
    $raceUserId = $makeUser($pdo, $insertUser, $userIds, $activeTenantId, 'race', $suffix);

    $mainToken = insertPasswordCompletionToken($pdo, $mainUserId);
    $pdo->prepare(
        'INSERT INTO user_2fa_codes (user_id, code_hash, expires_at)
         VALUES (:user_id, :code_hash, DATE_ADD(NOW(), INTERVAL 10 MINUTE))'
    )->execute(['user_id' => $mainUserId, 'code_hash' => hash('sha256', '246810')]);

    $oldSession = ['id' => $mainUserId, 'credential_version' => 1];
    $newPassword = 'Cavalo-Correto 9082 Bateria!';
    $service = new PasswordResetCompletionService($pdo);
    $result = $service->complete($mainToken, $newPassword, $newPassword, '203.0.113.40');
    $notificationQueueId = (int) ($result['notification_queue_id'] ?? 0);
    assertPasswordCompletion($notificationQueueId > 0, 'Notificação independente não foi enfileirada.');
    assertPasswordCompletion($result['redirect'] === '/login/', 'Redirect principal mudou.');
    assertPasswordCompletion($result['invitation_activated'] === false, 'Recuperação comum ativou convite indevidamente.');

    $userRead = $pdo->prepare('SELECT password, credential_version, credential_activated_at FROM users WHERE id = :id');
    $userRead->execute(['id' => $mainUserId]);
    $mainRow = $userRead->fetch(PDO::FETCH_ASSOC) ?: [];
    assertPasswordCompletion(password_verify($newPassword, (string) ($mainRow['password'] ?? '')), 'Senha nova não foi persistida.');
    assertPasswordCompletion((int) ($mainRow['credential_version'] ?? 0) === 2, 'Versão da credencial não foi incrementada.');
    $guard = new CredentialSessionGuard($pdo);
    assertPasswordCompletion(!$guard->isCurrent($oldSession), 'Sessão anterior permaneceu válida.');
    assertPasswordCompletion($guard->isCurrent(['id' => $mainUserId, 'credential_version' => 2]), 'Sessão na versão nova foi recusada.');
    session_save_path(BASE_PATH . '/storage/sessions');
    session_id('security-reset-' . bin2hex(random_bytes(12)));
    session_start();
    $_SESSION['user'] = $oldSession;
    session_write_close();
    Session::start();
    assertPasswordCompletion(($_SESSION['user'] ?? []) === [], 'Inicialização central aceitou sessão revogada.');

    $tokenRead = $pdo->prepare(
        'SELECT used_at FROM user_password_reset_tokens WHERE user_id = :user_id ORDER BY id DESC LIMIT 1'
    );
    $tokenRead->execute(['user_id' => $mainUserId]);
    assertPasswordCompletion($tokenRead->fetchColumn() !== null, 'Token não foi consumido.');
    $challengeCount = $pdo->prepare('SELECT COUNT(*) FROM user_2fa_codes WHERE user_id = :user_id');
    $challengeCount->execute(['user_id' => $mainUserId]);
    assertPasswordCompletion((int) $challengeCount->fetchColumn() === 0, 'Desafio 2FA anterior não foi revogado.');
    $historyCount = $pdo->prepare('SELECT COUNT(*) FROM user_password_history WHERE user_id = :user_id');
    $historyCount->execute(['user_id' => $mainUserId]);
    assertPasswordCompletion((int) $historyCount->fetchColumn() === 1, 'Histórico de senha não foi persistido.');

    $queueRead = $pdo->prepare('SELECT * FROM auth_email_outbox WHERE id = :id');
    $queueRead->execute(['id' => $notificationQueueId]);
    $queue = $queueRead->fetch(PDO::FETCH_ASSOC) ?: [];
    assertPasswordCompletion(($queue['kind'] ?? '') === 'password_changed_notification', 'Tipo da notificação incorreto.');
    assertPasswordCompletion($queue['reset_token_id'] === null, 'Notificação ficou vinculada a bearer de reset.');
    $decrypted = (new CredentialService())->decrypt((string) ($queue['payload_enc'] ?? ''));
    assertPasswordCompletion(!str_contains($decrypted, $newPassword), 'Outbox contém a senha nova.');
    assertPasswordCompletion(!str_contains($decrypted, $mainToken), 'Outbox contém o bearer consumido.');

    $delivered = [];
    $outbox = new AuthEmailOutboxService(
        $pdo,
        null,
        static function (): void {
            throw new RuntimeException('Sender de recuperação não deveria ser usado.');
        },
        static function (string $email, string $name) use (&$delivered): void {
            $delivered = compact('email', 'name');
        }
    );
    $deliveryResult = $outbox->processId($notificationQueueId);
    assertPasswordCompletion($deliveryResult['sent'] === 1, 'Notificação de alteração não foi entregue pela outbox de autenticação.');
    assertPasswordCompletion(($delivered['email'] ?? '') === "security.password.main.{$suffix}@example.test", 'Notificação foi para destinatário incorreto.');
    $queueRead->execute(['id' => $notificationQueueId]);
    $sentQueue = $queueRead->fetch(PDO::FETCH_ASSOC) ?: [];
    assertPasswordCompletion(($sentQueue['status'] ?? '') === 'sent' && $sentQueue['payload_enc'] === null, 'Payload não foi apagado após envio.');

    $eventRead = $pdo->prepare(
        "SELECT result, reason, subject_hash, client_ip_hash, metadata
         FROM anonymous_security_events
         WHERE related_user_id = :user_id AND action = 'PASSWORD_RESET_COMPLETION'
         ORDER BY id DESC LIMIT 1"
    );
    $eventRead->execute(['user_id' => $mainUserId]);
    $event = $eventRead->fetch(PDO::FETCH_ASSOC) ?: [];
    $eventJson = json_encode($event, JSON_UNESCAPED_SLASHES) ?: '';
    assertPasswordCompletion(($event['result'] ?? '') === 'completed', 'Evento de sucesso ausente.');
    assertPasswordCompletion(strlen((string) ($event['subject_hash'] ?? '')) === 64, 'Identidade não foi pseudonimizada.');
    assertPasswordCompletion(strlen((string) ($event['client_ip_hash'] ?? '')) === 64, 'IP não foi pseudonimizado.');
    assertPasswordCompletion(!str_contains($eventJson, $mainToken) && !str_contains($eventJson, $newPassword), 'Evento contém segredo.');

    $reuseToken = insertPasswordCompletionToken($pdo, $mainUserId);
    expectPasswordCompletionFailure(
        static fn () => $service->complete($reuseToken, $newPassword, $newPassword, '203.0.113.40'),
        422,
        'password_recently_used'
    );
    $tokenRead->execute(['user_id' => $mainUserId]);
    assertPasswordCompletion($tokenRead->fetchColumn() === null, 'Falha de política consumiu o token.');

    $tooLongToken = insertPasswordCompletionToken($pdo, $mainUserId);
    $tooLongPassword = str_repeat('Aa1!', 19);
    expectPasswordCompletionFailure(
        static fn () => $service->complete($tooLongToken, $tooLongPassword, $tooLongPassword),
        422,
        'password_too_long'
    );

    $inactiveToken = insertPasswordCompletionToken($pdo, $inactiveUserId);
    expectPasswordCompletionFailure(
        static fn () => $service->complete($inactiveToken, 'Outra-Senha Forte 9082!', 'Outra-Senha Forte 9082!'),
        422,
        'target_inactive'
    );
    $inactiveTenantToken = insertPasswordCompletionToken($pdo, $inactiveTenantUserId);
    expectPasswordCompletionFailure(
        static fn () => $service->complete($inactiveTenantToken, 'Outra-Senha Forte 9083!', 'Outra-Senha Forte 9083!'),
        422,
        'tenant_inactive_or_missing'
    );
    $invalidPurposeToken = insertPasswordCompletionToken($pdo, $raceUserId, 'legacy_unknown');
    expectPasswordCompletionFailure(
        static fn () => $service->complete($invalidPurposeToken, 'Outra-Senha Forte 9084!', 'Outra-Senha Forte 9084!'),
        422,
        'target_role_or_purpose_invalid'
    );
    $pdo->prepare('DELETE FROM user_password_reset_tokens WHERE user_id = :user_id')
        ->execute(['user_id' => $raceUserId]);

    $invitationToken = insertPasswordCompletionToken($pdo, $invitedUserId, 'user_invitation');
    $invitationPassword = 'Convite Tenant Forte 9085!';
    $invitationResult = $service->complete(
        $invitationToken,
        $invitationPassword,
        $invitationPassword,
        '203.0.113.42'
    );
    assertPasswordCompletion($invitationResult['invitation_activated'] === true, 'Convite tenant não ativou a credencial.');
    assertPasswordCompletion((int) ($invitationResult['activated_user_id'] ?? 0) === $invitedUserId, 'Handoff do convite perdeu o usuário ativado.');
    assertPasswordCompletion((int) ($invitationResult['credential_version'] ?? 0) === 2, 'Handoff do convite perdeu a versão da credencial.');
    $userRead->execute(['id' => $invitedUserId]);
    $invitedRow = $userRead->fetch(PDO::FETCH_ASSOC) ?: [];
    assertPasswordCompletion(password_verify($invitationPassword, (string) ($invitedRow['password'] ?? '')), 'Convite tenant deixou de definir a senha.');
    assertPasswordCompletion(($invitedRow['credential_activated_at'] ?? null) !== null, 'Convite permaneceu pendente após definir a primeira senha.');

    $twoFactorDelivery = [];
    $invitationSecondFactor = new InvitationSecondFactorService(
        $pdo,
        null,
        static function (string $email, string $name, string $code) use (&$twoFactorDelivery): void {
            $twoFactorDelivery = compact('email', 'name', 'code');
        }
    );
    $handoff = $invitationSecondFactor->issue(
        (int) $invitationResult['activated_user_id'],
        (int) $invitationResult['credential_version']
    );
    assertPasswordCompletion($handoff['delivery_failed'] === false, 'Handoff do convite não entregou o desafio 2FA.');
    assertPasswordCompletion(($twoFactorDelivery['email'] ?? '') === "security.password.invited.{$suffix}@example.test", 'Desafio 2FA foi enviado ao destinatário incorreto.');
    assertPasswordCompletion(preg_match('/^\d{6}$/', (string) ($twoFactorDelivery['code'] ?? '')) === 1, 'Handoff não gerou código 2FA válido.');
    $authenticatedUser = (new TwoFactorVerificationService($pdo))->verify(
        $invitedUserId,
        (int) $invitationResult['credential_version'],
        (string) $twoFactorDelivery['code'],
        '203.0.113.43'
    );
    assertPasswordCompletion((int) ($authenticatedUser['id'] ?? 0) === $invitedUserId, '2FA do convite não concluiu a autenticação do titular.');

    $raceToken = insertPasswordCompletionToken($pdo, $raceUserId);
    $racePasswords = ['Concorrente Forte Alpha 9082!', 'Concorrente Forte Beta 9083!'];
    assertPasswordCompletion(function_exists('pcntl_fork'), 'Extensão pcntl necessária para o teste concorrente.');
    $startAt = microtime(true) + 0.4;
    $children = [];
    foreach ($racePasswords as $candidate) {
        $resultFile = tempnam(sys_get_temp_dir(), 'sindg-reset-');
        assertPasswordCompletion(is_string($resultFile), 'Não foi possível criar arquivo do worker.');
        $workerFiles[] = $resultFile;
        $pid = pcntl_fork();
        assertPasswordCompletion($pid >= 0, 'Não foi possível iniciar worker concorrente.');
        if ($pid === 0) {
            while (microtime(true) < $startAt) {
                usleep(1000);
            }
            try {
                $workerPdo = freshPasswordCompletionPdo();
                (new PasswordResetCompletionService($workerPdo))->complete(
                    $raceToken,
                    $candidate,
                    $candidate,
                    '203.0.113.41'
                );
                file_put_contents($resultFile, 'success');
            } catch (PasswordResetCompletionException $exception) {
                file_put_contents($resultFile, 'failure:' . $exception->reasonCode());
            } catch (Throwable $exception) {
                file_put_contents($resultFile, 'error:' . $exception::class);
            }
            exit(0);
        }
        $children[] = $pid;
    }
    foreach ($children as $pid) {
        pcntl_waitpid($pid, $status);
        assertPasswordCompletion(pcntl_wexitstatus($status) === 0, 'Worker concorrente terminou com erro.');
    }
    $workerResults = array_map(static fn (string $file): string => trim((string) file_get_contents($file)), $workerFiles);
    assertPasswordCompletion(count(array_filter($workerResults, static fn (string $value): bool => $value === 'success')) === 1, 'Token concorrente teve quantidade de sucessos diferente de um.');
    assertPasswordCompletion(count(array_filter($workerResults, static fn (string $value): bool => str_starts_with($value, 'failure:'))) === 1, 'Replay concorrente não foi recusado semanticamente.');

    $pdo = freshPasswordCompletionPdo();
    $userRead = $pdo->prepare('SELECT password, credential_version, credential_activated_at FROM users WHERE id = :id');
    $userRead->execute(['id' => $raceUserId]);
    $raceRow = $userRead->fetch(PDO::FETCH_ASSOC) ?: [];
    $matchingPasswords = count(array_filter(
        $racePasswords,
        static fn (string $candidate): bool => password_verify($candidate, (string) ($raceRow['password'] ?? ''))
    ));
    assertPasswordCompletion($matchingPasswords === 1, 'Senha final não corresponde exatamente a um vencedor.');
    assertPasswordCompletion((int) ($raceRow['credential_version'] ?? 0) === 2, 'Corrida incrementou a versão mais de uma vez.');
    $historyCount = $pdo->prepare('SELECT COUNT(*) FROM user_password_history WHERE user_id = :user_id');
    $historyCount->execute(['user_id' => $raceUserId]);
    assertPasswordCompletion((int) $historyCount->fetchColumn() === 1, 'Corrida gravou mais de uma senha no histórico.');

    $controller = file_get_contents(BASE_PATH . '/app/Controllers/AuthController.php') ?: '';
    $view = file_get_contents(BASE_PATH . '/views/auth/redefinir_senha.php') ?: '';
    $client = file_get_contents(BASE_PATH . '/public/assets/js/password_reset.js') ?: '';
    assertPasswordCompletion(str_contains($controller, "unset(\$result['notification_queue_id'], \$result['activated_user_id']"), 'Metadados internos podem chegar ao consumidor.');
    assertPasswordCompletion(str_contains($controller, 'AuthEmailOutboxDispatcher'), 'Controller não dispara a outbox após responder.');
    assertPasswordCompletion(str_contains($controller, 'InvitationSecondFactorService'), 'Controller não inicia o 2FA após aceitar convite.');
    assertPasswordCompletion(str_contains($controller, "'redirect' => '/auth/2fa/'"), 'Convite aceito não direciona ao 2FA.');
    assertPasswordCompletion(str_contains($view, 'src="/assets/js/password_reset.js"'), 'View não carrega o cliente local de redefinição.');
    assertPasswordCompletion(str_contains($client, 'new TextEncoder().encode(password).length > 72'), 'Frontend não aplica o limite por bytes.');
    assertPasswordCompletion(str_contains($client, 'payload.data?.redirect'), 'Frontend ignora o destino devolvido pelo fluxo de convite.');

    echo "OK: reset atômico, convite ativado com handoff 2FA, corrida de uso único, elegibilidade, política central, revogação, auditoria e notificação independente.\n";
} finally {
    foreach ($workerFiles as $file) {
        if (is_file($file)) {
            unlink($file);
        }
    }

    try {
        $cleanupPdo = freshPasswordCompletionPdo();
        if ($userIds !== []) {
            $placeholders = implode(',', array_fill(0, count($userIds), '?'));
            $cleanupPdo->prepare("DELETE FROM anonymous_security_events WHERE related_user_id IN ({$placeholders})")
                ->execute($userIds);
            $cleanupPdo->prepare("DELETE FROM audit_logs WHERE user_id IN ({$placeholders}) OR entity_id IN ({$placeholders})")
                ->execute(array_merge($userIds, $userIds));
            $cleanupPdo->prepare("DELETE FROM users WHERE id IN ({$placeholders})")->execute($userIds);
        }
        if ($tenantIds !== []) {
            $placeholders = implode(',', array_fill(0, count($tenantIds), '?'));
            $cleanupPdo->prepare("DELETE FROM tenants WHERE id IN ({$placeholders})")->execute($tenantIds);
        }
    } catch (Throwable $cleanupException) {
        fwrite(STDERR, 'WARN cleanup: ' . $cleanupException->getMessage() . PHP_EOL);
    }
}
