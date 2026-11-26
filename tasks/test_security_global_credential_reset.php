<?php

declare(strict_types=1);

use App\Core\Database;
use App\Security\Permissions;
use App\Security\Roles;
use App\Services\CredentialResetException;
use App\Services\CredentialResetService;
use App\Services\CredentialSessionGuard;
use App\Services\RecentAuthenticationService;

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
function assertGlobalReset($condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

/** @param callable(): mixed $operation */
function expectGlobalResetFailure(callable $operation, int $status, string $reason): CredentialResetException
{
    try {
        $operation();
    } catch (CredentialResetException $exception) {
        assertGlobalReset($exception->statusCode() === $status, "Status inesperado para {$reason}.");
        assertGlobalReset($exception->reasonCode() === $reason, "Reason code inesperado para {$reason}.");
        return $exception;
    }

    throw new RuntimeException("A operação deveria falhar com {$reason}.");
}

$pdo = Database::getInstance()->getConnection();
$suffix = bin2hex(random_bytes(6));
$actorId = 0;
$targetIds = [];
$rateHashes = [];
$auditBaseline = (int) $pdo->query('SELECT COALESCE(MAX(id), 0) FROM audit_logs')->fetchColumn();
$sent = [];

try {
    $insertGlobal = $pdo->prepare(
        'INSERT INTO users (tenant_id, name, email, password, role, status)
         VALUES (NULL, :name, :email, :password, :role, :status)'
    );
    $insertGlobal->execute([
        'name' => 'Global Reset Actor',
        'email' => "security.global.reset.actor.{$suffix}@example.test",
        'password' => password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT),
        'role' => Roles::SUPER_ADMIN,
        'status' => 1,
    ]);
    $actorId = (int) $pdo->lastInsertId();
    $actor = [
        'id' => $actorId,
        'tenant_id' => null,
        'role' => Roles::SUPER_ADMIN,
        'credential_version' => 1,
    ];
    $recentAuth = RecentAuthenticationService::verifiedState($actor);

    $makeTarget = static function (string $label) use ($pdo, $insertGlobal, $suffix, &$targetIds): array {
        $password = "Old-{$label}-" . bin2hex(random_bytes(8));
        $insertGlobal->execute([
            'name' => "Global Reset {$label}",
            'email' => "security.global.reset.{$label}.{$suffix}@example.test",
            'password' => password_hash($password, PASSWORD_DEFAULT),
            'role' => Roles::SUPER_ADMIN,
            'status' => 1,
        ]);
        $id = (int) $pdo->lastInsertId();
        $targetIds[] = $id;
        return ['id' => $id, 'password' => $password];
    };

    $mainTarget = $makeTarget('main');
    $rateTarget = $makeTarget('rate');
    $failureTarget = $makeTarget('failure');

    $pdo->prepare(
        "INSERT INTO user_password_reset_tokens
            (user_id, token_hash, purpose, expires_at)
         VALUES (:user_id, :token_hash, 'password_recovery', DATE_ADD(NOW(), INTERVAL 1 HOUR))"
    )->execute(['user_id' => $mainTarget['id'], 'token_hash' => hash('sha256', 'old-global-token-' . $suffix)]);
    $pdo->prepare(
        'INSERT INTO user_2fa_codes (user_id, code_hash, expires_at)
         VALUES (:user_id, :code_hash, DATE_ADD(NOW(), INTERVAL 10 MINUTE))'
    )->execute(['user_id' => $mainTarget['id'], 'code_hash' => hash('sha256', '123456')]);

    $service = new CredentialResetService(
        $pdo,
        static function (string $email, string $name, string $link) use (&$sent): void {
            $sent[] = compact('email', 'name', 'link');
        }
    );

    $legacySession = ['id' => $mainTarget['id'], 'credential_version' => 1];
    expectGlobalResetFailure(
        static fn () => $service->requestGlobalReset($actor, $mainTarget['id'], false, $recentAuth, false),
        422,
        'reset_confirmation_required'
    );
    expectGlobalResetFailure(
        static fn () => $service->requestGlobalReset(
            $actor,
            $mainTarget['id'],
            false,
            RecentAuthenticationService::verifiedState($actor, time() - 901),
            true
        ),
        428,
        'recent_authentication_required'
    );
    expectGlobalResetFailure(
        static fn () => $service->requestGlobalReset($actor, $actorId, false, $recentAuth, true),
        422,
        'administrative_self_reset_forbidden'
    );

    $result = $service->requestGlobalReset($actor, $mainTarget['id'], false, $recentAuth, true);
    assertGlobalReset(!array_key_exists('new_password', $result), 'A resposta expôs new_password.');
    assertGlobalReset(($result['already_pending'] ?? true) === false, 'Primeiro reset foi tratado como repetição.');
    assertGlobalReset(count($sent) === 1, 'O convite global não foi enviado exatamente uma vez.');

    $link = (string) ($sent[0]['link'] ?? '');
    parse_str((string) parse_url($link, PHP_URL_QUERY), $query);
    $plainToken = (string) ($query['token'] ?? '');
    assertGlobalReset(preg_match('/^[a-f0-9]{64}$/', $plainToken) === 1, 'Convite global sem 256 bits.');

    $stored = $pdo->prepare('SELECT tenant_id, role, status, password, credential_version FROM users WHERE id = :id');
    $stored->execute(['id' => $mainTarget['id']]);
    $mainRow = $stored->fetch(PDO::FETCH_ASSOC) ?: [];
    assertGlobalReset($mainRow['tenant_id'] === null, 'Reset global atribuiu tenant ao alvo.');
    assertGlobalReset(($mainRow['role'] ?? '') === Roles::SUPER_ADMIN, 'Reset alterou o papel global.');
    assertGlobalReset((int) ($mainRow['status'] ?? 0) === 1, 'Reset alterou status sem decisão P4.');
    assertGlobalReset(!password_verify($mainTarget['password'], (string) ($mainRow['password'] ?? '')), 'Senha anterior continuou válida.');
    assertGlobalReset((int) ($mainRow['credential_version'] ?? 0) === 2, 'Versão global não foi incrementada.');

    $guard = new CredentialSessionGuard($pdo);
    assertGlobalReset(!$guard->isCurrent($legacySession), 'Sessão global antiga continuou válida.');
    assertGlobalReset($guard->isCurrent(['id' => $mainTarget['id'], 'credential_version' => 2]), 'Sessão na versão atual foi recusada.');

    $tokenRead = $pdo->prepare(
        'SELECT token_hash, purpose, issued_by, expires_at > NOW() AS valid_now, used_at
         FROM user_password_reset_tokens WHERE user_id = :user_id'
    );
    $tokenRead->execute(['user_id' => $mainTarget['id']]);
    $token = $tokenRead->fetch(PDO::FETCH_ASSOC) ?: [];
    assertGlobalReset(($token['purpose'] ?? '') === 'administrative_reset', 'Finalidade global incorreta.');
    assertGlobalReset((int) ($token['issued_by'] ?? 0) === $actorId, 'Emissor global não registrado.');
    assertGlobalReset(hash_equals((string) ($token['token_hash'] ?? ''), hash('sha256', $plainToken)), 'Hash do convite global divergiu.');
    assertGlobalReset((int) ($token['valid_now'] ?? 0) === 1 && $token['used_at'] === null, 'Convite não nasceu válido/uso único.');
    $twoFactorCount = $pdo->prepare('SELECT COUNT(*) FROM user_2fa_codes WHERE user_id = :id');
    $twoFactorCount->execute(['id' => $mainTarget['id']]);
    assertGlobalReset((int) $twoFactorCount->fetchColumn() === 0, 'Desafio 2FA global não foi removido.');

    $again = $service->requestGlobalReset($actor, $mainTarget['id'], false, $recentAuth, true);
    assertGlobalReset(($again['already_pending'] ?? false) === true, 'Repetição não reutilizou convite válido.');
    assertGlobalReset(count($sent) === 1, 'Repetição reenviou ou substituiu convite válido.');
    $stored->execute(['id' => $mainTarget['id']]);
    assertGlobalReset((int) (($stored->fetch(PDO::FETCH_ASSOC)['credential_version'] ?? 0)) === 2, 'Repetição incrementou a versão novamente.');

    expectGlobalResetFailure(
        static fn () => $service->requestGlobalReset($actor, $mainTarget['id'], true, $recentAuth, true),
        403,
        'global_context_impersonated'
    );

    $permissionId = (int) $pdo->query(
        "SELECT id FROM permissions WHERE slug = '" . Permissions::USERS_RESET_PASSWORD . "' LIMIT 1"
    )->fetchColumn();
    assertGlobalReset($permissionId > 0, 'Permissão users.reset_password ausente.');
    $pdo->prepare(
        'INSERT INTO user_permission_overrides (user_id, permission_id, is_allowed)
         VALUES (:user_id, :permission_id, 0)'
    )->execute(['user_id' => $actorId, 'permission_id' => $permissionId]);
    expectGlobalResetFailure(
        static fn () => $service->requestGlobalReset($actor, $mainTarget['id'], false, $recentAuth, true),
        403,
        'missing_global_reset_permission'
    );
    $pdo->prepare('DELETE FROM user_permission_overrides WHERE user_id = :id AND permission_id = :permission_id')
        ->execute(['id' => $actorId, 'permission_id' => $permissionId]);

    $pdo->prepare('UPDATE users SET status = 0 WHERE id = :id')->execute(['id' => $actorId]);
    expectGlobalResetFailure(
        static fn () => $service->requestGlobalReset($actor, $mainTarget['id'], false, $recentAuth, true),
        403,
        'actor_inactive'
    );
    $pdo->prepare('UPDATE users SET status = 1 WHERE id = :id')->execute(['id' => $actorId]);

    $targetRateHash = hash('sha256', "credential_reset:target:{$rateTarget['id']}");
    $rateHashes[] = $targetRateHash;
    $pdo->prepare(
        "INSERT INTO security_rate_limits
            (bucket_hash, action, actor_id, tenant_id, window_started_at, attempts)
         VALUES (:hash, 'credential_reset_target', :actor_id, NULL, NOW(), 3)"
    )->execute(['hash' => $targetRateHash, 'actor_id' => $actorId]);
    $rateFailure = expectGlobalResetFailure(
        static fn () => $service->requestGlobalReset($actor, $rateTarget['id'], false, $recentAuth, true),
        429,
        'rate_limit_exceeded'
    );
    assertGlobalReset(($rateFailure->retryAfter() ?? 0) > 0, 'Rate limit global sem Retry-After.');

    $pdo->prepare(
        "INSERT INTO user_password_reset_tokens
            (user_id, token_hash, purpose, expires_at)
         VALUES (:user_id, :token_hash, 'password_recovery', DATE_ADD(NOW(), INTERVAL 1 HOUR))"
    )->execute(['user_id' => $failureTarget['id'], 'token_hash' => hash('sha256', 'failure-global-' . $suffix)]);
    $pdo->prepare(
        'INSERT INTO user_2fa_codes (user_id, code_hash, expires_at)
         VALUES (:user_id, :code_hash, DATE_ADD(NOW(), INTERVAL 10 MINUTE))'
    )->execute(['user_id' => $failureTarget['id'], 'code_hash' => hash('sha256', '654321')]);
    $failingService = new CredentialResetService(
        $pdo,
        static function (): void {
            throw new RuntimeException('Falha SMTP simulada.');
        }
    );
    expectGlobalResetFailure(
        static fn () => $failingService->requestGlobalReset($actor, $failureTarget['id'], false, $recentAuth, true),
        503,
        'invitation_delivery_failed'
    );
    $stored->execute(['id' => $failureTarget['id']]);
    $failureRow = $stored->fetch(PDO::FETCH_ASSOC) ?: [];
    assertGlobalReset(password_verify($failureTarget['password'], (string) ($failureRow['password'] ?? '')), 'Falha SMTP perdeu a senha anterior.');
    assertGlobalReset((int) ($failureRow['credential_version'] ?? 0) === 1, 'Falha SMTP alterou a versão.');
    $tokenRead->execute(['user_id' => $failureTarget['id']]);
    assertGlobalReset(($tokenRead->fetch(PDO::FETCH_ASSOC)['purpose'] ?? '') === 'password_recovery', 'Falha SMTP substituiu token anterior.');
    $twoFactorCount->execute(['id' => $failureTarget['id']]);
    assertGlobalReset((int) $twoFactorCount->fetchColumn() === 1, 'Falha SMTP removeu 2FA anterior.');

    $auditRead = $pdo->prepare(
        'SELECT tenant_id, action, new_values
         FROM audit_logs
         WHERE id > :baseline AND user_id = :actor
         ORDER BY id'
    );
    $auditRead->execute(['baseline' => $auditBaseline, 'actor' => $actorId]);
    $auditRows = $auditRead->fetchAll(PDO::FETCH_ASSOC) ?: [];
    $actions = array_map(static fn (array $row): string => (string) ($row['action'] ?? ''), $auditRows);
    foreach ([
        'GLOBAL_CREDENTIAL_RESET_REQUESTED',
        'GLOBAL_CREDENTIAL_RESET_INVITATION_ISSUED',
        'GLOBAL_CREDENTIAL_RESET_IDEMPOTENT',
        'GLOBAL_CREDENTIAL_RESET_DENIED',
    ] as $action) {
        assertGlobalReset(in_array($action, $actions, true), "Evento global ausente: {$action}.");
    }
    foreach ($auditRows as $auditRow) {
        assertGlobalReset($auditRow['tenant_id'] === null, 'Evento global foi atribuído a tenant.');
    }
    $requested = null;
    foreach ($auditRows as $auditRow) {
        if (($auditRow['action'] ?? '') === 'GLOBAL_CREDENTIAL_RESET_REQUESTED') {
            $requested = json_decode((string) ($auditRow['new_values'] ?? ''), true) ?: [];
            break;
        }
    }
    assertGlobalReset(($requested['request_context'] ?? '') === 'global', 'Evento sem contexto global.');
    assertGlobalReset(($requested['target_scope'] ?? '') === 'global', 'Evento sem target_scope global.');
    assertGlobalReset(array_key_exists('effective_tenant_id', $requested) && $requested['effective_tenant_id'] === null, 'Evento global herdou tenant efetivo.');
    assertGlobalReset(($requested['result'] ?? '') === 'requested', 'Evento global sem resultado explícito.');
    assertGlobalReset(($requested['reason'] ?? '') === 'request_received', 'Evento global sem motivo explícito.');
    assertGlobalReset(($requested['step_up'] ?? '') === 'password_and_two_factor', 'Step-up global não registrado.');
    assertGlobalReset(strtotime((string) ($requested['authentication_recent'] ?? '')) !== false, 'Autenticação recente global não registrada.');
    assertGlobalReset(preg_match('/^[a-f0-9]{32}$/', (string) ($requested['correlation_id'] ?? '')) === 1, 'Correlação global inválida.');
    $auditJson = json_encode($auditRows) ?: '';
    assertGlobalReset(!str_contains($auditJson, (string) ($sent[0]['email'] ?? '')), 'Auditoria expôs e-mail completo.');
    assertGlobalReset(!str_contains($auditJson, 'token_hash') && !str_contains($auditJson, 'new_password'), 'Auditoria expôs credencial.');

    $frontController = file_get_contents(BASE_PATH . '/public/index.php') ?: '';
    $controller = file_get_contents(BASE_PATH . '/app/Controllers/UserController.php') ?: '';
    $view = file_get_contents(BASE_PATH . '/views/pages/users.php') ?: '';
    assertGlobalReset(
        str_contains($frontController, "'/admin/shz/api/users/{id}/reset-password'"),
        'Rota global por path ausente.'
    );
    $handlerStart = strpos($controller, 'public function masterResetPassword');
    $handlerEnd = strpos($controller, 'private function resolveUserId', $handlerStart ?: 0);
    $handler = substr($controller, (int) $handlerStart, ($handlerEnd ?: strlen($controller)) - (int) $handlerStart);
    assertGlobalReset(
        str_contains($handler, 'requestGlobalReset')
        && str_contains($handler, "\$_SESSION['recent_auth']")
        && str_contains($handler, "'step_up_required' => true")
        && str_contains($handler, '$confirmed'),
        'Handler global não exige confirmação e autenticação recente no serviço consolidado.'
    );
    assertGlobalReset(!str_contains($handler, 'new_password'), 'Handler global ainda devolve senha.');
    assertGlobalReset(!str_contains($view, 'passwordResultModal') && !str_contains($view, 'generatedPasswordField'), 'Frontend ainda mantém modal de senha provisória.');

    $resetStart = strpos($view, "document.querySelectorAll('.js-action-reset-password')");
    $resetEnd = strpos($view, "document.querySelectorAll('.js-action-block')", $resetStart ?: 0);
    $resetBlock = substr($view, (int) $resetStart, ($resetEnd ?: strlen($view)) - (int) $resetStart);
    assertGlobalReset(
        str_contains($resetBlock, 'SindGCredentialReset.request')
        && str_contains($resetBlock, '${usersApiBase}${userId}/reset-password/'),
        'Frontend global não usa confirmação compartilhada na rota canônica.'
    );

    $resetClient = file_get_contents(BASE_PATH . '/public/assets/js/credential_reset.js') ?: '';
    assertGlobalReset(
        str_contains($resetClient, 'JSON.stringify({confirmed: true})')
        && str_contains($resetClient, 'response.status === 428')
        && str_contains($resetClient, 'SindGRecentAuthentication.request'),
        'Cliente compartilhado não conduz confirmação e step-up.'
    );

    $openApi = json_decode((string) file_get_contents(BASE_PATH . '/docs/api/openapi.json'), true) ?: [];
    $resetOperation = $openApi['paths']['/admin/shz/api/users/{id}/reset-password']['post'] ?? [];
    assertGlobalReset(
        isset($resetOperation['responses']['422'], $resetOperation['responses']['428'])
        && in_array('confirmed', $resetOperation['requestBody']['content']['application/json']['schema']['required'] ?? [], true),
        'OpenAPI global não exige confirmação nem documenta autorreset/step-up.'
    );

    echo "OK: reset global com confirmação, step-up, autorreset, revogação, escopo nulo, limites, frontend e auditoria.\n";
} finally {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    if ($actorId > 0) {
        $pdo->prepare('DELETE FROM audit_logs WHERE id > :baseline AND user_id = :actor')
            ->execute(['baseline' => $auditBaseline, 'actor' => $actorId]);
        $pdo->prepare('DELETE FROM user_permission_overrides WHERE user_id = :id')->execute(['id' => $actorId]);
        $rateHashes[] = hash('sha256', "credential_reset:actor:{$actorId}:global");
    }
    foreach ($targetIds as $targetId) {
        $rateHashes[] = hash('sha256', "credential_reset:target:{$targetId}");
    }
    $deleteRate = $pdo->prepare('DELETE FROM security_rate_limits WHERE bucket_hash = :hash');
    foreach (array_unique($rateHashes) as $hash) {
        $deleteRate->execute(['hash' => $hash]);
    }
    foreach ($targetIds as $targetId) {
        $pdo->prepare('DELETE FROM users WHERE id = :id')->execute(['id' => $targetId]);
    }
    if ($actorId > 0) {
        $pdo->prepare('DELETE FROM users WHERE id = :id')->execute(['id' => $actorId]);
    }
}
