<?php

declare(strict_types=1);

use App\Core\Database;
use App\Security\CredentialService;
use App\Security\Roles;
use App\Services\AuthEmailOutboxService;
use App\Services\CredentialSessionGuard;
use App\Services\OwnPasswordChangeException;
use App\Services\OwnPasswordChangeService;
use App\Services\PasswordPolicyService;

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
function assertOwnPassword($condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

/** @param callable(): mixed $operation */
function expectOwnPasswordFailure(
    callable $operation,
    int $status,
    string $reason,
    ?bool $invalidateSession = null
): OwnPasswordChangeException {
    try {
        $operation();
    } catch (OwnPasswordChangeException $exception) {
        assertOwnPassword($exception->statusCode() === $status, "Status inesperado para {$reason}.");
        assertOwnPassword($exception->reasonCode() === $reason, "Reason code inesperado para {$reason}.");
        if ($invalidateSession !== null) {
            assertOwnPassword(
                $exception->shouldInvalidateSession() === $invalidateSession,
                "Decisão de sessão inesperada para {$reason}."
            );
        }
        return $exception;
    }
    throw new RuntimeException("A operação deveria falhar com {$reason}.");
}

function ownPasswordUuid(string $seed): string
{
    $hex = hash('sha256', $seed);
    return substr($hex, 0, 8) . '-' . substr($hex, 8, 4) . '-4' . substr($hex, 13, 3)
        . '-a' . substr($hex, 17, 3) . '-' . substr($hex, 20, 12);
}

$pdo = Database::getInstance()->getConnection();
$suffix = bin2hex(random_bytes(6));
$tenantId = 0;
$userIds = [];
$auditBaseline = (int) $pdo->query('SELECT COALESCE(MAX(id), 0) FROM audit_logs')->fetchColumn();
$clientIp = '198.51.100.' . random_int(1, 180);
$sessionId = 'own-password-session-' . $suffix;
$originalPassword = 'Orig#' . $suffix . 'Aa9!';
$newPassword = 'Nova#' . $suffix . 'Bb8!';

try {
    $pdo->prepare(
        'INSERT INTO tenants (uuid, name, cnpj, subdominio, status, features)
         VALUES (:uuid, :name, :cnpj, :subdomain, 1, :features)'
    )->execute([
        'uuid' => ownPasswordUuid($suffix),
        'name' => "Security Own Password {$suffix}",
        'cnpj' => (string) (94000000000000 + random_int(0, 999999999999)),
        'subdomain' => "security-own-password-{$suffix}",
        'features' => '[]',
    ]);
    $tenantId = (int) $pdo->lastInsertId();

    $insertUser = $pdo->prepare(
        'INSERT INTO users (tenant_id, name, email, password, role, status, credential_version)
         VALUES (:tenant_id, :name, :email, :password, :role, 1, 1)'
    );
    $insertUser->execute([
        'tenant_id' => $tenantId,
        'name' => 'Security Own Password User',
        'email' => "security.own.password.{$suffix}@example.test",
        'password' => password_hash($originalPassword, PASSWORD_DEFAULT),
        'role' => Roles::OPERADOR_SINDICATO,
    ]);
    $userId = (int) $pdo->lastInsertId();
    $userIds[] = $userId;
    $actor = [
        'id' => $userId,
        'tenant_id' => $tenantId,
        'role' => Roles::OPERADOR_SINDICATO,
        'credential_version' => 1,
    ];

    $plainRecoveryToken = bin2hex(random_bytes(32));
    $pdo->prepare(
        "INSERT INTO user_password_reset_tokens (user_id, token_hash, purpose, expires_at)
         VALUES (:user_id, :token_hash, 'password_recovery', DATE_ADD(NOW(), INTERVAL 30 MINUTE))"
    )->execute(['user_id' => $userId, 'token_hash' => hash('sha256', $plainRecoveryToken)]);
    $tokenId = (int) $pdo->lastInsertId();
    $recoveryPayload = (new CredentialService())->encrypt(json_encode([
        'email' => "security.own.password.{$suffix}@example.test",
        'name' => 'Security Own Password User',
        'token' => $plainRecoveryToken,
        'base_url' => (string) getenv('APP_BASE_URL'),
    ], JSON_THROW_ON_ERROR));
    $pdo->prepare(
        "INSERT INTO auth_email_outbox
            (message_key, kind, user_id, reset_token_id, subject_hash, correlation_id, payload_enc, status)
         VALUES
            (:message_key, 'password_recovery', :user_id, :token_id, :subject_hash, :correlation_id, :payload, 'pending')"
    )->execute([
        'message_key' => hash('sha256', "own-password-recovery\0{$suffix}"),
        'user_id' => $userId,
        'token_id' => $tokenId,
        'subject_hash' => hash('sha256', "subject\0{$suffix}"),
        'correlation_id' => bin2hex(random_bytes(16)),
        'payload' => $recoveryPayload,
    ]);
    $recoveryQueueId = (int) $pdo->lastInsertId();
    $pdo->prepare(
        'INSERT INTO user_2fa_codes (user_id, code_hash, expires_at)
         VALUES (:user_id, SHA2(:code, 256), DATE_ADD(NOW(), INTERVAL 10 MINUTE))'
    )->execute(['user_id' => $userId, 'code' => '123456']);

    $delays = [];
    $policy = new PasswordPolicyService(static fn (string $password): bool => $password === 'Password123!');
    $service = new OwnPasswordChangeService(
        $pdo,
        $policy,
        new CredentialService(),
        static function (int $microseconds) use (&$delays): void {
            $delays[] = $microseconds;
        }
    );
    $result = $service->change(
        $actor,
        $sessionId,
        $clientIp,
        $originalPassword,
        $newPassword,
        $newPassword,
        false,
        false
    );
    assertOwnPassword((int) $result['credential_version'] === 2, 'Versão nova incorreta.');
    assertOwnPassword($result['logout_current'] === false, 'Opção de manter sessão foi ignorada.');
    assertOwnPassword((int) $result['notification_queue_id'] > 0, 'Notificação independente não foi enfileirada.');

    $userRead = $pdo->prepare('SELECT password, credential_version FROM users WHERE id = :id');
    $userRead->execute(['id' => $userId]);
    $changed = $userRead->fetch(PDO::FETCH_ASSOC) ?: [];
    assertOwnPassword(password_verify($newPassword, (string) ($changed['password'] ?? '')), 'Nova senha não foi persistida.');
    assertOwnPassword(!password_verify($originalPassword, (string) ($changed['password'] ?? '')), 'Senha anterior ainda verifica.');
    assertOwnPassword((int) ($changed['credential_version'] ?? 0) === 2, 'Versão não foi incrementada atomicamente.');
    $guard = new CredentialSessionGuard($pdo);
    assertOwnPassword(!$guard->isCurrent(['id' => $userId, 'credential_version' => 1]), 'Sessão antiga continuou válida.');
    assertOwnPassword($guard->isCurrent(['id' => $userId, 'credential_version' => 2]), 'Versão atual foi recusada.');

    $tokenCount = $pdo->prepare('SELECT COUNT(*) FROM user_password_reset_tokens WHERE user_id = :id');
    $tokenCount->execute(['id' => $userId]);
    assertOwnPassword((int) $tokenCount->fetchColumn() === 0, 'Tokens de recuperação não foram revogados.');
    $codeCount = $pdo->prepare('SELECT COUNT(*) FROM user_2fa_codes WHERE user_id = :id');
    $codeCount->execute(['id' => $userId]);
    assertOwnPassword((int) $codeCount->fetchColumn() === 0, 'Desafios 2FA não foram revogados.');
    $recoveryQueue = $pdo->prepare('SELECT status, payload_enc FROM auth_email_outbox WHERE id = :id');
    $recoveryQueue->execute(['id' => $recoveryQueueId]);
    $expiredRecovery = $recoveryQueue->fetch(PDO::FETCH_ASSOC) ?: [];
    assertOwnPassword(($expiredRecovery['status'] ?? '') === 'expired', 'Mensagem de recuperação anterior não foi expirada.');
    assertOwnPassword($expiredRecovery['payload_enc'] === null, 'Bearer anterior permaneceu na outbox.');

    $history = $pdo->prepare('SELECT password_hash FROM user_password_history WHERE user_id = :id ORDER BY id');
    $history->execute(['id' => $userId]);
    $historyHashes = array_map('strval', $history->fetchAll(PDO::FETCH_COLUMN) ?: []);
    assertOwnPassword(count($historyHashes) >= 2, 'Histórico não preservou credencial anterior e atual.');
    assertOwnPassword(count(array_filter($historyHashes, static fn (string $hash): bool => password_verify($originalPassword, $hash))) === 1, 'Senha anterior ausente do histórico.');
    assertOwnPassword(count(array_filter($historyHashes, static fn (string $hash): bool => password_verify($newPassword, $hash))) === 1, 'Senha nova ausente do histórico.');

    $notificationRead = $pdo->prepare('SELECT * FROM auth_email_outbox WHERE id = :id');
    $notificationRead->execute(['id' => (int) $result['notification_queue_id']]);
    $notification = $notificationRead->fetch(PDO::FETCH_ASSOC) ?: [];
    assertOwnPassword(($notification['kind'] ?? '') === 'password_changed_notification', 'Tipo da notificação incorreto.');
    assertOwnPassword(!str_contains((string) ($notification['payload_enc'] ?? ''), 'security.own.password'), 'Outbox expôs e-mail em claro.');
    $sent = [];
    $outbox = new AuthEmailOutboxService(
        $pdo,
        new CredentialService(),
        null,
        static function (string $email, string $name) use (&$sent): void {
            $sent[] = compact('email', 'name');
        }
    );
    $delivery = $outbox->processId((int) $result['notification_queue_id']);
    assertOwnPassword(($delivery['sent'] ?? 0) === 1 && count($sent) === 1, 'Notificação não foi entregue uma vez.');
    $notificationRead->execute(['id' => (int) $result['notification_queue_id']]);
    $sentNotification = $notificationRead->fetch(PDO::FETCH_ASSOC) ?: [];
    assertOwnPassword($sentNotification['payload_enc'] === null, 'Payload da notificação não foi apagado.');

    $actorV2 = $actor;
    $actorV2['credential_version'] = 2;
    expectOwnPasswordFailure(
        static fn () => $service->change($actorV2, $sessionId, $clientIp, $newPassword, $originalPassword, $originalPassword, false, false),
        422,
        'password_recently_used'
    );
    expectOwnPasswordFailure(
        static fn () => $service->change($actorV2, $sessionId, $clientIp, $newPassword, 'Password123!', 'Password123!', false, false),
        422,
        'password_compromised'
    );
    $tooLong = str_repeat('Aa9!', 19);
    expectOwnPasswordFailure(
        static fn () => $service->change($actorV2, $sessionId, $clientIp, $newPassword, $tooLong, $tooLong, false, false),
        422,
        'password_too_long'
    );
    $userRead->execute(['id' => $userId]);
    assertOwnPassword((int) (($userRead->fetch(PDO::FETCH_ASSOC)['credential_version'] ?? 0)) === 2, 'Falha P3 alterou a versão.');

    expectOwnPasswordFailure(
        static fn () => $service->change($actorV2, $sessionId, $clientIp, $newPassword, 'Outra#Senha123!', 'Outra#Senha123!', false, true),
        403,
        'impersonated_context_denied',
        false
    );
    $staleActor = $actorV2;
    $staleActor['role'] = Roles::ADMIN_SINDICATO;
    expectOwnPasswordFailure(
        static fn () => $service->change($staleActor, $sessionId, $clientIp, $newPassword, 'Outra#Senha123!', 'Outra#Senha123!', false, false),
        403,
        'actor_context_stale',
        true
    );
    $pdo->prepare('UPDATE tenants SET status = 0 WHERE id = :id')->execute(['id' => $tenantId]);
    expectOwnPasswordFailure(
        static fn () => $service->change($actorV2, $sessionId, $clientIp, $newPassword, 'Outra#Senha123!', 'Outra#Senha123!', false, false),
        403,
        'actor_context_stale',
        true
    );
    $pdo->prepare('UPDATE tenants SET status = 1 WHERE id = :id')->execute(['id' => $tenantId]);

    $ratePassword = 'Rate#' . $suffix . 'Cc7!';
    $insertUser->execute([
        'tenant_id' => $tenantId,
        'name' => 'Security Own Password Rate User',
        'email' => "security.own.password.rate.{$suffix}@example.test",
        'password' => password_hash($ratePassword, PASSWORD_DEFAULT),
        'role' => Roles::OPERADOR_SINDICATO,
    ]);
    $rateUserId = (int) $pdo->lastInsertId();
    $userIds[] = $rateUserId;
    $rateActor = [
        'id' => $rateUserId,
        'tenant_id' => $tenantId,
        'role' => Roles::OPERADOR_SINDICATO,
        'credential_version' => 1,
    ];
    $rateSession = 'own-password-rate-session-' . $suffix;
    for ($attempt = 1; $attempt <= 4; $attempt++) {
        expectOwnPasswordFailure(
            static fn () => $service->change($rateActor, $rateSession, $clientIp, 'senha-incorreta', 'RateNova#Senha123!', 'RateNova#Senha123!', false, false),
            401,
            'current_password_invalid',
            false
        );
    }
    $limited = expectOwnPasswordFailure(
        static fn () => $service->change($rateActor, $rateSession, $clientIp, 'senha-incorreta', 'RateNova#Senha123!', 'RateNova#Senha123!', false, false),
        429,
        'current_password_rate_limited',
        true
    );
    assertOwnPassword(($limited->retryAfter() ?? 0) > 0, 'Rate limit não informou espera.');
    assertOwnPassword($delays === [100000, 200000, 400000, 800000, 1200000], 'Atraso progressivo divergente.');
    expectOwnPasswordFailure(
        static fn () => $service->change($rateActor, $rateSession, $clientIp, $ratePassword, 'RateNova#Senha123!', 'RateNova#Senha123!', false, false),
        429,
        'current_password_rate_limited',
        true
    );

    $audits = $pdo->prepare('SELECT action, new_values FROM audit_logs WHERE id > :baseline ORDER BY id');
    $audits->execute(['baseline' => $auditBaseline]);
    $auditRows = $audits->fetchAll(PDO::FETCH_ASSOC) ?: [];
    $actions = array_column($auditRows, 'action');
    assertOwnPassword(in_array('OWN_PASSWORD_CHANGED', $actions, true), 'Auditoria de sucesso ausente.');
    assertOwnPassword(in_array('OWN_PASSWORD_CHANGE_DENIED', $actions, true), 'Auditoria de recusa ausente.');
    assertOwnPassword(in_array('OWN_PASSWORD_CHANGE_RATE_LIMITED', $actions, true), 'Auditoria de limite ausente.');
    $auditJson = json_encode($auditRows, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '';
    foreach ([$originalPassword, $newPassword, $ratePassword, 'senha-incorreta'] as $secret) {
        assertOwnPassword(!str_contains($auditJson, $secret), 'Auditoria expôs senha.');
    }

    $controller = file_get_contents(BASE_PATH . '/app/Controllers/UserController.php') ?: '';
    $view = file_get_contents(BASE_PATH . '/views/pages/perfil.php') ?: '';
    assertOwnPassword(str_contains($controller, 'new OwnPasswordChangeService()'), 'Controller não delega ao serviço transacional.');
    assertOwnPassword(str_contains($controller, "file_get_contents('php://input', false, null, 0, 4097)"), 'Handler não limita leitura do corpo.');
    assertOwnPassword(str_contains($controller, "header('Retry-After: '"), 'Handler não propaga Retry-After.');
    assertOwnPassword(str_contains($controller, "\$_SESSION['user']['credential_version']"), 'Sessão corrente não recebe a versão nova.');
    assertOwnPassword(str_contains($controller, 'AuthEmailOutboxDispatcher'), 'Handler não dispara notificação independente.');
    assertOwnPassword(str_contains($view, 'Mínimo 12 caracteres'), 'Frontend ainda comunica política antiga.');
    assertOwnPassword(str_contains($view, 'new TextEncoder().encode(newPw).length > 72'), 'Frontend não limita bytes.');
    assertOwnPassword(str_contains($view, 'logout_current_session'), 'Frontend não oferece encerrar a sessão atual.');
    assertOwnPassword(str_contains($view, 'payload.data?.reauthenticate'), 'Frontend não trata sessão revogada por limite.');

    echo "OK: troca própria revalidada, P3, limite progressivo, revogação global, sessão corrente e notificação independente.\n";
} finally {
    $pdo->prepare('DELETE FROM audit_logs WHERE id > :baseline')->execute(['baseline' => $auditBaseline]);
    $pdo->prepare("DELETE FROM security_rate_limits WHERE action LIKE 'own_password_change_%'")->execute();
    foreach ($userIds as $userId) {
        $pdo->prepare('DELETE FROM users WHERE id = :id')->execute(['id' => $userId]);
    }
    if ($tenantId > 0) {
        $pdo->prepare('DELETE FROM tenants WHERE id = :id')->execute(['id' => $tenantId]);
    }
}
