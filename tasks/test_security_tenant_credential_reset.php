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
function assertCredentialReset($condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

/** @param callable(): mixed $operation */
function expectCredentialResetFailure(callable $operation, int $status, string $reason): CredentialResetException
{
    try {
        $operation();
    } catch (CredentialResetException $exception) {
        assertCredentialReset($exception->statusCode() === $status, "Status inesperado para {$reason}.");
        assertCredentialReset($exception->reasonCode() === $reason, "Reason code inesperado para {$reason}.");
        return $exception;
    }

    throw new RuntimeException("A operação deveria falhar com {$reason}.");
}

$pdo = Database::getInstance()->getConnection();
$suffix = bin2hex(random_bytes(6));
$auditBaseline = (int) $pdo->query('SELECT COALESCE(MAX(id), 0) FROM audit_logs')->fetchColumn();
$actorId = 0;
$unauthorizedId = 0;
$tenantId = 0;
$targetIds = [];
$rateHashes = [];

try {
    $tenantId = (int) $pdo->query('SELECT id FROM tenants ORDER BY id LIMIT 1')->fetchColumn();
    assertCredentialReset($tenantId > 0, 'Nenhum tenant disponível para o teste.');

    $insertUser = $pdo->prepare(
        'INSERT INTO users (tenant_id, name, email, password, role, status)
         VALUES (:tenant_id, :name, :email, :password, :role, 1)'
    );
    $insertUser->execute([
        'tenant_id' => null,
        'name' => 'Credential Reset Support Actor',
        'email' => "security.reset.actor.{$suffix}@example.test",
        'password' => password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT),
        'role' => Roles::SUPER_ADMIN,
    ]);
    $actorId = (int) $pdo->lastInsertId();

    $insertUser->execute([
        'tenant_id' => $tenantId,
        'name' => 'Credential Reset Unauthorized Actor',
        'email' => "security.reset.unauthorized.{$suffix}@example.test",
        'password' => password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT),
        'role' => Roles::ADMIN_SINDICATO,
    ]);
    $unauthorizedId = (int) $pdo->lastInsertId();

    $createTarget = static function (string $label) use ($insertUser, $tenantId, $suffix, &$targetIds, $pdo): array {
        $knownPassword = 'Known-' . bin2hex(random_bytes(10));
        $insertUser->execute([
            'tenant_id' => $tenantId,
            'name' => "Credential Reset {$label}",
            'email' => 'security.reset.' . strtolower($label) . ".{$suffix}@example.test",
            'password' => password_hash($knownPassword, PASSWORD_DEFAULT),
            'role' => Roles::OPERADOR_SINDICATO,
        ]);
        $id = (int) $pdo->lastInsertId();
        $targetIds[] = $id;

        return ['id' => $id, 'password' => $knownPassword];
    };

    $mainTarget = $createTarget('Main');
    $rateTarget = $createTarget('Rate');
    $failureTarget = $createTarget('Failure');
    $actor = ['id' => $actorId, 'role' => Roles::SUPER_ADMIN, 'credential_version' => 1];
    $recentAuth = RecentAuthenticationService::verifiedState($actor);

    $pdo->prepare(
        "INSERT INTO user_password_reset_tokens
            (user_id, token_hash, purpose, issued_by, expires_at)
         VALUES (:user_id, :token_hash, 'password_recovery', NULL, DATE_ADD(NOW(), INTERVAL 1 HOUR))"
    )->execute(['user_id' => $mainTarget['id'], 'token_hash' => hash('sha256', 'old-recovery-' . $suffix)]);
    $pdo->prepare(
        "INSERT INTO user_2fa_codes (user_id, code_hash, expires_at)
         VALUES (:user_id, :code_hash, DATE_ADD(NOW(), INTERVAL 10 MINUTE))"
    )->execute(['user_id' => $mainTarget['id'], 'code_hash' => hash('sha256', '123456')]);

    $guard = new CredentialSessionGuard($pdo);
    $oldSession = ['id' => $mainTarget['id']];
    assertCredentialReset($guard->isCurrent($oldSession), 'A sessão legada deveria estar válida antes do reset.');

    $sent = [];
    $service = new CredentialResetService(
        $pdo,
        static function (string $email, string $name, string $link) use (&$sent): void {
            $sent[] = compact('email', 'name', 'link');
        }
    );
    expectCredentialResetFailure(
        static fn () => $service->requestTenantReset($actor, $tenantId, $mainTarget['id'], false, $recentAuth, false),
        422,
        'reset_confirmation_required'
    );
    expectCredentialResetFailure(
        static fn () => $service->requestTenantReset(
            $actor,
            $tenantId,
            $mainTarget['id'],
            false,
            RecentAuthenticationService::verifiedState($actor, time() - 901),
            true
        ),
        428,
        'recent_authentication_required'
    );

    $result = $service->requestTenantReset($actor, $tenantId, $mainTarget['id'], false, $recentAuth, true);

    assertCredentialReset(!array_key_exists('new_password', $result), 'A resposta expôs new_password.');
    assertCredentialReset(count($sent) === 1, 'O convite principal não foi enviado exatamente uma vez.');
    parse_str((string) parse_url((string) $sent[0]['link'], PHP_URL_QUERY), $query);
    $plainToken = (string) ($query['token'] ?? '');
    assertCredentialReset(preg_match('/^[a-f0-9]{64}$/', $plainToken) === 1, 'O convite não tem 256 bits.');

    $mainRead = $pdo->prepare('SELECT password, credential_version FROM users WHERE id = :id');
    $mainRead->execute(['id' => $mainTarget['id']]);
    $mainRow = $mainRead->fetch(PDO::FETCH_ASSOC) ?: [];
    assertCredentialReset(!password_verify($mainTarget['password'], (string) ($mainRow['password'] ?? '')), 'A credencial anterior continuou válida.');
    assertCredentialReset((int) ($mainRow['credential_version'] ?? 0) === 2, 'A versão de credencial não foi incrementada.');
    assertCredentialReset(!$guard->isCurrent($oldSession), 'A sessão anterior não foi revogada.');
    assertCredentialReset(
        $guard->isCurrent(['id' => $mainTarget['id'], 'credential_version' => 2]),
        'Uma nova sessão emitida após o reset deveria permanecer válida.'
    );
    assertCredentialReset(
        $guard->isCurrent(['id' => $actorId, 'credential_version' => 1]),
        'O reset do alvo invalidou indevidamente a sessão do ator.'
    );

    $tokenRead = $pdo->prepare(
        'SELECT token_hash, purpose, issued_by, expires_at > NOW() AS valid_now, used_at
         FROM user_password_reset_tokens WHERE user_id = :user_id'
    );
    $tokenRead->execute(['user_id' => $mainTarget['id']]);
    $token = $tokenRead->fetch(PDO::FETCH_ASSOC) ?: [];
    assertCredentialReset((string) ($token['purpose'] ?? '') === 'administrative_reset', 'O token anterior não foi substituído pelo convite administrativo.');
    assertCredentialReset(hash_equals((string) ($token['token_hash'] ?? ''), hash('sha256', $plainToken)), 'O token persistido diverge do convite.');
    assertCredentialReset((int) ($token['issued_by'] ?? 0) === $actorId, 'O emissor do convite não foi registrado.');
    assertCredentialReset((int) ($token['valid_now'] ?? 0) === 1 && $token['used_at'] === null, 'O convite não nasceu válido e de uso único.');
    $twoFactorCount = $pdo->prepare('SELECT COUNT(*) FROM user_2fa_codes WHERE user_id = :id');
    $twoFactorCount->execute(['id' => $mainTarget['id']]);
    assertCredentialReset((int) $twoFactorCount->fetchColumn() === 0, 'O desafio 2FA anterior não foi revogado.');

    $idempotent = $service->requestTenantReset($actor, $tenantId, $mainTarget['id'], false, $recentAuth, true);
    assertCredentialReset(($idempotent['already_pending'] ?? false) === true, 'A segunda solicitação não foi idempotente.');
    assertCredentialReset(count($sent) === 1, 'A solicitação idempotente reenviou e-mail.');
    $mainRead->execute(['id' => $mainTarget['id']]);
    assertCredentialReset((int) ($mainRead->fetch(PDO::FETCH_ASSOC)['credential_version'] ?? 0) === 2, 'A solicitação idempotente revogou a credencial novamente.');

    expectCredentialResetFailure(
        static fn () => $service->requestTenantReset(
            ['id' => $unauthorizedId, 'role' => Roles::ADMIN_SINDICATO],
            $tenantId,
            $mainTarget['id'],
            false,
            $recentAuth,
            true
        ),
        403,
        'actor_role_not_allowed'
    );
    expectCredentialResetFailure(
        static fn () => $service->requestTenantReset($actor, $tenantId, $mainTarget['id'], true, $recentAuth, true),
        403,
        'support_context_impersonated'
    );

    $permissionId = (int) $pdo->query(
        "SELECT id FROM permissions WHERE slug = '" . Permissions::SHZ_USERS_RESET_PASSWORD . "' LIMIT 1"
    )->fetchColumn();
    assertCredentialReset($permissionId > 0, 'A permissão dedicada não foi provisionada.');
    $pdo->prepare(
        'INSERT INTO user_permission_overrides (user_id, permission_id, is_allowed)
         VALUES (:user_id, :permission_id, 0)'
    )->execute(['user_id' => $actorId, 'permission_id' => $permissionId]);
    expectCredentialResetFailure(
        static fn () => $service->requestTenantReset($actor, $tenantId, $mainTarget['id'], false, $recentAuth, true),
        403,
        'missing_support_reset_permission'
    );
    $pdo->prepare('DELETE FROM user_permission_overrides WHERE user_id = :id AND permission_id = :permission_id')
        ->execute(['id' => $actorId, 'permission_id' => $permissionId]);

    $pdo->prepare('UPDATE users SET status = 0 WHERE id = :id')->execute(['id' => $actorId]);
    expectCredentialResetFailure(
        static fn () => $service->requestTenantReset($actor, $tenantId, $mainTarget['id'], false, $recentAuth, true),
        403,
        'actor_inactive'
    );
    $pdo->prepare('UPDATE users SET status = 1 WHERE id = :id')->execute(['id' => $actorId]);

    $targetRateHash = hash('sha256', "credential_reset:target:{$rateTarget['id']}");
    $rateHashes[] = $targetRateHash;
    $pdo->prepare(
        "INSERT INTO security_rate_limits
            (bucket_hash, action, actor_id, tenant_id, window_started_at, attempts)
         VALUES (:hash, 'credential_reset_target', :actor_id, :tenant_id, NOW(), 3)"
    )->execute(['hash' => $targetRateHash, 'actor_id' => $actorId, 'tenant_id' => $tenantId]);
    $rateFailure = expectCredentialResetFailure(
        static fn () => $service->requestTenantReset($actor, $tenantId, $rateTarget['id'], false, $recentAuth, true),
        429,
        'rate_limit_exceeded'
    );
    assertCredentialReset(($rateFailure->retryAfter() ?? 0) > 0, 'O bloqueio 429 não informou Retry-After.');
    $rateRead = $pdo->prepare('SELECT password, credential_version FROM users WHERE id = :id');
    $rateRead->execute(['id' => $rateTarget['id']]);
    $rateRow = $rateRead->fetch(PDO::FETCH_ASSOC) ?: [];
    assertCredentialReset(password_verify($rateTarget['password'], (string) ($rateRow['password'] ?? '')), 'O rate limit alterou a senha do alvo.');
    assertCredentialReset((int) ($rateRow['credential_version'] ?? 0) === 1, 'O rate limit alterou a versão de credencial.');

    $oldFailureHash = hash('sha256', 'failure-old-token-' . $suffix);
    $pdo->prepare(
        "INSERT INTO user_password_reset_tokens
            (user_id, token_hash, purpose, issued_by, expires_at)
         VALUES (:user_id, :token_hash, 'password_recovery', NULL, DATE_ADD(NOW(), INTERVAL 1 HOUR))"
    )->execute(['user_id' => $failureTarget['id'], 'token_hash' => $oldFailureHash]);
    $pdo->prepare(
        "INSERT INTO user_2fa_codes (user_id, code_hash, expires_at)
         VALUES (:user_id, :code_hash, DATE_ADD(NOW(), INTERVAL 10 MINUTE))"
    )->execute(['user_id' => $failureTarget['id'], 'code_hash' => hash('sha256', '654321')]);
    $failingService = new CredentialResetService(
        $pdo,
        static function (): void {
            throw new RuntimeException('Falha SMTP simulada.');
        }
    );
    expectCredentialResetFailure(
        static fn () => $failingService->requestTenantReset($actor, $tenantId, $failureTarget['id'], false, $recentAuth, true),
        503,
        'invitation_delivery_failed'
    );
    $failureRead = $pdo->prepare('SELECT password, credential_version FROM users WHERE id = :id');
    $failureRead->execute(['id' => $failureTarget['id']]);
    $failureRow = $failureRead->fetch(PDO::FETCH_ASSOC) ?: [];
    assertCredentialReset(password_verify($failureTarget['password'], (string) ($failureRow['password'] ?? '')), 'Falha de e-mail descartou a credencial anterior.');
    assertCredentialReset((int) ($failureRow['credential_version'] ?? 0) === 1, 'Falha de e-mail incrementou a versão de credencial.');
    $tokenRead->execute(['user_id' => $failureTarget['id']]);
    assertCredentialReset((string) ($tokenRead->fetch(PDO::FETCH_ASSOC)['token_hash'] ?? '') === $oldFailureHash, 'Falha de e-mail descartou o token anterior.');
    $twoFactorCount->execute(['id' => $failureTarget['id']]);
    assertCredentialReset((int) $twoFactorCount->fetchColumn() === 1, 'Falha de e-mail descartou o desafio 2FA anterior.');

    $auditRead = $pdo->prepare('SELECT action, new_values FROM audit_logs WHERE id > :baseline AND user_id IN (:actor, :unauthorized)');
    $auditRead->execute(['baseline' => $auditBaseline, 'actor' => $actorId, 'unauthorized' => $unauthorizedId]);
    $auditRows = $auditRead->fetchAll(PDO::FETCH_ASSOC) ?: [];
    $actions = array_map(static fn (array $row): string => (string) ($row['action'] ?? ''), $auditRows);
    foreach ([
        'TENANT_CREDENTIAL_RESET_REQUESTED',
        'TENANT_CREDENTIAL_RESET_INVITATION_ISSUED',
        'TENANT_CREDENTIAL_RESET_IDEMPOTENT',
        'TENANT_CREDENTIAL_RESET_DENIED',
    ] as $action) {
        assertCredentialReset(in_array($action, $actions, true), "Evento semântico ausente: {$action}.");
    }

    $requestedEvent = null;
    $deniedEvent = null;
    $issuedEvent = null;
    foreach ($auditRows as $auditRow) {
        $values = json_decode((string) ($auditRow['new_values'] ?? ''), true) ?: [];
        if (($auditRow['action'] ?? '') === 'TENANT_CREDENTIAL_RESET_REQUESTED') {
            $requestedEvent = $values;
        } elseif (($auditRow['action'] ?? '') === 'TENANT_CREDENTIAL_RESET_DENIED') {
            $deniedEvent = $values;
        } elseif (($auditRow['action'] ?? '') === 'TENANT_CREDENTIAL_RESET_INVITATION_ISSUED') {
            $issuedEvent = $values;
        }
    }
    foreach ([$requestedEvent, $deniedEvent, $issuedEvent] as $event) {
        assertCredentialReset(is_array($event), 'Evento semântico sem payload estruturado.');
        assertCredentialReset(preg_match('/^[a-f0-9]{32}$/', (string) ($event['correlation_id'] ?? '')) === 1, 'Evento sem correlação válida.');
        assertCredentialReset(($event['step_up'] ?? '') === 'password_and_two_factor', 'Evento não registra o step-up aplicado.');
    }
    assertCredentialReset(($requestedEvent['request_context'] ?? '') === 'support', 'Solicitação sem contexto de suporte.');
    assertCredentialReset(
        strtotime((string) ($requestedEvent['authentication_recent'] ?? '')) !== false,
        'Autenticação recente confirmada não foi registrada.'
    );
    assertCredentialReset(($requestedEvent['approver'] ?? '') === 'product_pending', 'Aprovador P4 pendente não foi explicitado.');
    assertCredentialReset((string) ($deniedEvent['reason'] ?? '') !== '', 'Recusa sem reason code.');
    assertCredentialReset(($deniedEvent['request_context'] ?? '') === 'support', 'Recusa sem contexto de suporte.');
    $auditJson = json_encode($auditRows) ?: '';
    assertCredentialReset(!str_contains($auditJson, (string) $sent[0]['email']), 'Auditoria expôs e-mail completo.');
    assertCredentialReset(!str_contains($auditJson, 'token_hash') && !str_contains($auditJson, 'new_password'), 'Auditoria expôs material de credencial.');

    $controller = file_get_contents(BASE_PATH . '/app/Controllers/ShzAdminController.php') ?: '';
    $handlerStart = strpos($controller, 'public function sindicatoResetUserPassword');
    $handlerEnd = strpos($controller, '#[OA\\Get(', $handlerStart ?: 0);
    $handler = substr($controller, (int) $handlerStart, ($handlerEnd ?: strlen($controller)) - (int) $handlerStart);
    assertCredentialReset(!str_contains($handler, 'new_password'), 'O endpoint ainda devolve senha em texto claro.');
    assertCredentialReset(str_contains($handler, 'CredentialResetService'), 'O endpoint não usa o serviço consolidado.');
    assertCredentialReset(
        str_contains($handler, "\$_SESSION['recent_auth']")
        && str_contains($handler, "'step_up_required' => true")
        && str_contains($handler, '$confirmed'),
        'O endpoint não exige confirmação e autenticação recente compartilhada.'
    );

    $view = file_get_contents(BASE_PATH . '/views/pages/shz_sindicato_details.php') ?: '';
    $resetStart = strpos($view, "document.querySelectorAll('.js-tenant-user-reset-password')");
    $resetEnd = strpos($view, "document.querySelectorAll('.js-tenant-user-edit-permissions')", $resetStart ?: 0);
    $resetBlock = substr($view, (int) $resetStart, ($resetEnd ?: strlen($view)) - (int) $resetStart);
    assertCredentialReset(!str_contains($resetBlock, 'new_password'), 'O frontend ainda espera senha no reset de usuário.');
    assertCredentialReset(!str_contains($resetBlock, 'tenantUserPasswordModal.show'), 'O frontend ainda abre modal de senha no reset.');
    assertCredentialReset(
        str_contains($view, 'tenantUserResetModal')
        && str_contains($view, 'JSON.stringify({confirmed: true})')
        && str_contains($view, 'SindGRecentAuthentication.request')
        && str_contains($view, 'não reduz nem encerra'),
        'O frontend não confirma impacto nem explica/conduz o step-up.'
    );

    $recentAuthClient = file_get_contents(BASE_PATH . '/public/assets/js/recent_auth.js') ?: '';
    assertCredentialReset(
        str_contains($recentAuthClient, "'/auth/recent-auth/'")
        && str_contains($recentAuthClient, "'/auth/recent-auth/verify/'"),
        'Cliente compartilhado não conduz senha e segundo fator.'
    );

    $openApi = json_decode((string) file_get_contents(BASE_PATH . '/docs/api/openapi.json'), true) ?: [];
    $resetOperation = $openApi['paths']['/admin/shz/api/sindicato/{id}/usuarios/{user_id}/reset-password']['post'] ?? [];
    assertCredentialReset(
        isset($resetOperation['responses']['422'], $resetOperation['responses']['428']),
        'OpenAPI não documenta confirmação 422 e step-up 428.'
    );
    assertCredentialReset(
        in_array('confirmed', $resetOperation['requestBody']['content']['application/json']['schema']['required'] ?? [], true),
        'OpenAPI não exige confirmação explícita.'
    );

    echo "OK: autorização dedicada, convite, revogação, idempotência, rate limit, compensação, frontend e auditoria.\n";
} finally {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    if ($actorId > 0 || $unauthorizedId > 0) {
        $deleteAudits = $pdo->prepare(
            'DELETE FROM audit_logs WHERE id > :baseline AND (user_id = :actor OR user_id = :unauthorized)'
        );
        $deleteAudits->execute([
            'baseline' => $auditBaseline,
            'actor' => $actorId,
            'unauthorized' => $unauthorizedId,
        ]);
    }

    if ($actorId > 0) {
        $rateHashes[] = hash('sha256', "credential_reset:actor:{$actorId}:tenant:{$tenantId}");
    }
    foreach ($targetIds as $targetId) {
        $rateHashes[] = hash('sha256', "credential_reset:target:{$targetId}");
    }
    $deleteRate = $pdo->prepare('DELETE FROM security_rate_limits WHERE bucket_hash = :hash');
    foreach (array_unique($rateHashes) as $hash) {
        $deleteRate->execute(['hash' => $hash]);
    }

    if ($actorId > 0) {
        $pdo->prepare('DELETE FROM user_permission_overrides WHERE user_id = :id')->execute(['id' => $actorId]);
    }
    foreach ($targetIds as $targetId) {
        $pdo->prepare('DELETE FROM users WHERE id = :id')->execute(['id' => $targetId]);
    }
    if ($unauthorizedId > 0) {
        $pdo->prepare('DELETE FROM users WHERE id = :id')->execute(['id' => $unauthorizedId]);
    }
    if ($actorId > 0) {
        $pdo->prepare('DELETE FROM users WHERE id = :id')->execute(['id' => $actorId]);
    }
}
