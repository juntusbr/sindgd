<?php

declare(strict_types=1);

use App\Core\Database;
use App\Security\Permissions;
use App\Security\Roles;
use App\Services\PasswordResetCompletionException;
use App\Services\PasswordResetCompletionService;
use App\Services\RecentAuthenticationService;
use App\Services\UserCreationException;
use App\Services\UserCreationService;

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
function assertGlobalCreation($condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

/** @param callable(): mixed $operation */
function expectGlobalCreationFailure(callable $operation, int $status, string $reason): UserCreationException
{
    try {
        $operation();
    } catch (UserCreationException $exception) {
        assertGlobalCreation($exception->statusCode() === $status, "Status inesperado para {$reason}.");
        assertGlobalCreation($exception->reasonCode() === $reason, "Reason code inesperado para {$reason}.");
        return $exception;
    }

    throw new RuntimeException("A operação deveria falhar com {$reason}.");
}

/** @param callable(): mixed $operation */
function expectCompletionFailure(callable $operation, int $status, string $reason): PasswordResetCompletionException
{
    try {
        $operation();
    } catch (PasswordResetCompletionException $exception) {
        assertGlobalCreation($exception->statusCode() === $status, "Status inesperado para {$reason}.");
        assertGlobalCreation($exception->reasonCode() === $reason, "Reason code inesperado para {$reason}.");
        return $exception;
    }

    throw new RuntimeException("A redefinição deveria falhar com {$reason}.");
}

/** @return array<string, mixed>|null */
function readBucket(PDO $pdo, string $hash): ?array
{
    $statement = $pdo->prepare('SELECT * FROM security_rate_limits WHERE bucket_hash = :hash');
    $statement->execute(['hash' => $hash]);
    return $statement->fetch(PDO::FETCH_ASSOC) ?: null;
}

/** @param array<string, mixed>|null $snapshot */
function restoreBucket(PDO $pdo, string $hash, ?array $snapshot): void
{
    $pdo->prepare('DELETE FROM security_rate_limits WHERE bucket_hash = :hash')->execute(['hash' => $hash]);
    if ($snapshot === null) {
        return;
    }

    $statement = $pdo->prepare(
        'INSERT INTO security_rate_limits
            (bucket_hash, action, actor_id, tenant_id, window_started_at, attempts, created_at, updated_at)
         VALUES
            (:bucket_hash, :action, :actor_id, :tenant_id, :window_started_at, :attempts, :created_at, :updated_at)'
    );
    $statement->execute([
        'bucket_hash' => $snapshot['bucket_hash'],
        'action' => $snapshot['action'],
        'actor_id' => $snapshot['actor_id'],
        'tenant_id' => $snapshot['tenant_id'],
        'window_started_at' => $snapshot['window_started_at'],
        'attempts' => $snapshot['attempts'],
        'created_at' => $snapshot['created_at'],
        'updated_at' => $snapshot['updated_at'],
    ]);
}

$pdo = Database::getInstance()->getConnection();
$suffix = bin2hex(random_bytes(6));
$actorEmail = "security.global.actor.{$suffix}@example.test";
$createdEmail = "security.global.created.{$suffix}@example.test";
$failedEmail = "security.global.failed.{$suffix}@example.test";
$tenantIdentityEmail = "security.global.tenant.identity.{$suffix}@example.test";
$actorId = 0;
$createdUserId = 0;
$tenantIdentityId = 0;
$auditBaseline = (int) $pdo->query('SELECT COALESCE(MAX(id), 0) FROM audit_logs')->fetchColumn();
$capturedInvitation = [];
$actorBucketHash = '';
$globalBucketHash = hash('sha256', 'super_admin_create:global');
$globalBucketSnapshot = readBucket($pdo, $globalBucketHash);
$overridePermissionId = 0;

try {
    $insertActor = $pdo->prepare(
        'INSERT INTO users (tenant_id, name, email, password, role, status)
         VALUES (NULL, :name, :email, :password, :role, 1)'
    );
    $insertActor->execute([
        'name' => 'Security Global Actor',
        'email' => $actorEmail,
        'password' => password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT),
        'role' => Roles::SUPER_ADMIN,
    ]);
    $actorId = (int) $pdo->lastInsertId();
    $actorBucketHash = hash('sha256', "super_admin_create:actor:{$actorId}");
    $sessionActor = [
        'id' => $actorId,
        'tenant_id' => null,
        'role' => Roles::SUPER_ADMIN,
        'credential_version' => 1,
    ];
    $recentAuth = RecentAuthenticationService::verifiedState($sessionActor);

    $service = new UserCreationService(
        $pdo,
        static function (string $email, string $name, string $link) use (&$capturedInvitation): void {
            $capturedInvitation = compact('email', 'name', 'link');
        }
    );

    expectGlobalCreationFailure(
        static fn () => $service->createGlobalUser(
            $sessionActor,
            'Confirmation Required',
            $createdEmail,
            false,
            $recentAuth,
            false
        ),
        422,
        'global_creation_confirmation_required'
    );
    expectGlobalCreationFailure(
        static fn () => $service->createGlobalUser(
            $sessionActor,
            'Recent Authentication Required',
            $createdEmail,
            false,
            RecentAuthenticationService::verifiedState($sessionActor, time() - 901),
            true
        ),
        428,
        'recent_authentication_required'
    );

    expectGlobalCreationFailure(
        static fn () => $service->createGlobalUser(
            $sessionActor,
            '<img src=x onerror=alert(1)>',
            $createdEmail,
            false,
            $recentAuth,
            true
        ),
        422,
        'invalid_name'
    );

    $result = $service->createGlobalUser(
        $sessionActor,
        'Titular "onmouseover=alert(1)"',
        strtoupper($createdEmail),
        false,
        $recentAuth,
        true
    );
    $createdUserId = (int) ($result['user']['id'] ?? 0);
    assertGlobalCreation($createdUserId > 0, 'A identidade global pendente não foi criada.');
    assertGlobalCreation(($result['user']['email'] ?? '') === $createdEmail, 'O e-mail global não foi normalizado.');
    assertGlobalCreation(($result['user']['status'] ?? null) === 0, 'A conta global nasceu ativa antes do aceite.');
    assertGlobalCreation(!str_contains(json_encode($result) ?: '', 'password'), 'A resposta expôs material de senha.');
    assertGlobalCreation(($capturedInvitation['email'] ?? '') === $createdEmail, 'O convite não foi enviado ao titular.');

    $link = (string) ($capturedInvitation['link'] ?? '');
    parse_str((string) parse_url($link, PHP_URL_QUERY), $query);
    $plainToken = (string) ($query['token'] ?? '');
    assertGlobalCreation(preg_match('/^[a-f0-9]{64}$/', $plainToken) === 1, 'Token global sem 256 bits.');

    $tokenStatement = $pdo->prepare(
        'SELECT token_hash, purpose, issued_by, expires_at > NOW() AS valid_now, used_at
         FROM user_password_reset_tokens WHERE user_id = :user_id'
    );
    $tokenStatement->execute(['user_id' => $createdUserId]);
    $token = $tokenStatement->fetch(PDO::FETCH_ASSOC);
    assertGlobalCreation(is_array($token), 'Token global não persistido.');
    assertGlobalCreation(($token['purpose'] ?? '') === 'super_admin_invitation', 'Finalidade do convite global incorreta.');
    assertGlobalCreation((int) ($token['issued_by'] ?? 0) === $actorId, 'Emissor do convite não foi registrado.');
    assertGlobalCreation(hash_equals((string) $token['token_hash'], hash('sha256', $plainToken)), 'Hash do convite divergiu.');
    assertGlobalCreation((int) $token['valid_now'] === 1 && $token['used_at'] === null, 'Convite não nasceu válido/uso único.');

    $stored = $pdo->prepare('SELECT tenant_id, role, status, password, credential_version, credential_activated_at FROM users WHERE id = :id');
    $stored->execute(['id' => $createdUserId]);
    $storedUser = $stored->fetch(PDO::FETCH_ASSOC);
    assertGlobalCreation($storedUser['tenant_id'] === null, 'Superadmin pendente recebeu tenant.');
    assertGlobalCreation(($storedUser['role'] ?? '') === Roles::SUPER_ADMIN, 'Papel global divergente.');
    assertGlobalCreation((int) ($storedUser['status'] ?? 1) === 0, 'Conta global foi ativada antes do aceite.');
    assertGlobalCreation(($storedUser['credential_activated_at'] ?? null) === null, 'Conta global nasceu com primeira senha marcada como definida.');
    assertGlobalCreation(!password_verify('Password123!', (string) ($storedUser['password'] ?? '')), 'Senha do cliente foi aceita.');
    $oldVersion = (int) ($storedUser['credential_version'] ?? 1);

    $completion = new PasswordResetCompletionService($pdo);
    expectCompletionFailure(
        static fn () => $completion->complete($plainToken, 'curta123!', 'curta123!'),
        422,
        'password_too_short'
    );
    expectCompletionFailure(
        static fn () => $completion->complete($plainToken, 'Password123!', 'Password123!'),
        422,
        'password_compromised'
    );

    $acceptedPassword = 'Cavalo-Correto 9082 Bateria';
    $completionResult = $completion->complete($plainToken, $acceptedPassword, $acceptedPassword);
    assertGlobalCreation($completionResult['invitation_activated'] === true, 'Aceite não informou ativação.');

    $stored->execute(['id' => $createdUserId]);
    $activated = $stored->fetch(PDO::FETCH_ASSOC);
    assertGlobalCreation((int) ($activated['status'] ?? 0) === 1, 'Aceite não ativou a conta global.');
    assertGlobalCreation(($activated['credential_activated_at'] ?? null) !== null, 'Aceite não marcou a primeira senha da conta global.');
    assertGlobalCreation(password_verify($acceptedPassword, (string) $activated['password']), 'Senha não foi calculada pelo servidor.');
    assertGlobalCreation((int) $activated['credential_version'] === $oldVersion + 1, 'Versão de credencial não foi incrementada.');
    $tokenStatement->execute(['user_id' => $createdUserId]);
    assertGlobalCreation(($tokenStatement->fetch(PDO::FETCH_ASSOC)['used_at'] ?? null) !== null, 'Convite não foi consumido.');
    $historyCount = $pdo->prepare('SELECT COUNT(*) FROM user_password_history WHERE user_id = :user_id');
    $historyCount->execute(['user_id' => $createdUserId]);
    assertGlobalCreation((int) $historyCount->fetchColumn() === 1, 'Histórico da senha definida não foi gravado.');

    $reuseToken = bin2hex(random_bytes(32));
    $pdo->prepare('DELETE FROM user_password_reset_tokens WHERE user_id = :user_id')
        ->execute(['user_id' => $createdUserId]);
    $pdo->prepare(
        "INSERT INTO user_password_reset_tokens (user_id, token_hash, purpose, expires_at)
         VALUES (:user_id, :token_hash, 'password_recovery', DATE_ADD(NOW(), INTERVAL 30 MINUTE))"
    )->execute(['user_id' => $createdUserId, 'token_hash' => hash('sha256', $reuseToken)]);
    expectCompletionFailure(
        static fn () => $completion->complete($reuseToken, $acceptedPassword, $acceptedPassword),
        422,
        'password_recently_used'
    );

    $duplicate = expectGlobalCreationFailure(
        static fn () => $service->createGlobalUser(
            $sessionActor,
            'Duplicate Probe',
            $createdEmail,
            false,
            $recentAuth,
            true
        ),
        422,
        'identity_conflict'
    );
    assertGlobalCreation(
        $duplicate->getMessage() === 'Não foi possível criar usuário com os dados informados.',
        'A duplicidade ainda enumera a identidade global.'
    );

    $tenantId = (int) $pdo->query('SELECT id FROM tenants WHERE status = 1 ORDER BY id LIMIT 1')->fetchColumn();
    assertGlobalCreation($tenantId > 0, 'Nenhum tenant ativo disponível para validar a identidade global de P2.');
    $insertTenantIdentity = $pdo->prepare(
        'INSERT INTO users (tenant_id, name, email, password, role, status)
         VALUES (:tenant_id, :name, :email, :password, :role, 1)'
    );
    $insertTenantIdentity->execute([
        'tenant_id' => $tenantId,
        'name' => 'P2 Tenant Identity',
        'email' => $tenantIdentityEmail,
        'password' => password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT),
        'role' => Roles::OPERADOR_SINDICATO,
    ]);
    $tenantIdentityId = (int) $pdo->lastInsertId();
    $tenantConflict = expectGlobalCreationFailure(
        static fn () => $service->createGlobalUser(
            $sessionActor,
            'Cross Tenant Probe',
            strtoupper($tenantIdentityEmail),
            false,
            $recentAuth,
            true
        ),
        422,
        'identity_conflict'
    );
    assertGlobalCreation(
        $tenantConflict->getMessage() === 'Não foi possível criar usuário com os dados informados.',
        'A colisão com identidade tenant revelou o vínculo existente.'
    );

    expectGlobalCreationFailure(
        static fn () => $service->createGlobalUser(
            $sessionActor,
            'Impersonated Global Attempt',
            "security.global.impersonated.{$suffix}@example.test",
            true,
            $recentAuth,
            true
        ),
        403,
        'global_context_impersonated'
    );

    $permission = $pdo->prepare('SELECT id FROM permissions WHERE slug = :slug');
    $permission->execute(['slug' => Permissions::USERS_CREATE_SUPER_ADMIN]);
    $overridePermissionId = (int) $permission->fetchColumn();
    assertGlobalCreation($overridePermissionId > 0, 'Permissão de criação global ausente.');
    $pdo->prepare(
        'INSERT INTO user_permission_overrides (user_id, permission_id, is_allowed)
         VALUES (:user_id, :permission_id, 0)
         ON DUPLICATE KEY UPDATE is_allowed = 0'
    )->execute(['user_id' => $actorId, 'permission_id' => $overridePermissionId]);
    expectGlobalCreationFailure(
        static fn () => $service->createGlobalUser(
            $sessionActor,
            'Denied By Current Override',
            "security.global.override.{$suffix}@example.test",
            false,
            $recentAuth,
            true
        ),
        403,
        'missing_super_admin_create'
    );
    $pdo->prepare('DELETE FROM user_permission_overrides WHERE user_id = :user_id AND permission_id = :permission_id')
        ->execute(['user_id' => $actorId, 'permission_id' => $overridePermissionId]);
    $overridePermissionId = 0;

    $pdo->prepare('UPDATE users SET status = 0 WHERE id = :id')->execute(['id' => $actorId]);
    expectGlobalCreationFailure(
        static fn () => $service->createGlobalUser(
            $sessionActor,
            'Inactive Actor Attempt',
            "security.global.inactive.{$suffix}@example.test",
            false,
            $recentAuth,
            true
        ),
        403,
        'actor_inactive'
    );
    $pdo->prepare('UPDATE users SET status = 1 WHERE id = :id')->execute(['id' => $actorId]);

    $pdo->prepare(
        "INSERT INTO security_rate_limits
            (bucket_hash, action, actor_id, tenant_id, window_started_at, attempts)
         VALUES (:hash, 'super_admin_create_actor', :actor_id, NULL, NOW(), 5)
         ON DUPLICATE KEY UPDATE window_started_at = NOW(), attempts = 5"
    )->execute(['hash' => $actorBucketHash, 'actor_id' => $actorId]);
    $rateFailure = expectGlobalCreationFailure(
        static fn () => $service->createGlobalUser(
            $sessionActor,
            'Rate Limited Attempt',
            "security.global.rate.{$suffix}@example.test",
            false,
            $recentAuth,
            true
        ),
        429,
        'rate_limit_exceeded'
    );
    assertGlobalCreation(($rateFailure->retryAfter() ?? 0) > 0, '429 sem Retry-After.');
    $pdo->prepare('DELETE FROM security_rate_limits WHERE bucket_hash = :hash')->execute(['hash' => $actorBucketHash]);

    $failingService = new UserCreationService(
        $pdo,
        static function (): void {
            throw new RuntimeException('Falha SMTP simulada.');
        }
    );
    expectGlobalCreationFailure(
        static fn () => $failingService->createGlobalUser(
            $sessionActor,
            'Failed Global Invitation',
            $failedEmail,
            false,
            $recentAuth,
            true
        ),
        503,
        'invitation_delivery_failed'
    );
    $failedLookup = $pdo->prepare('SELECT COUNT(*) FROM users WHERE email = :email');
    $failedLookup->execute(['email' => $failedEmail]);
    assertGlobalCreation((int) $failedLookup->fetchColumn() === 0, 'Falha SMTP deixou conta global órfã.');

    $controller = file_get_contents(BASE_PATH . '/app/Controllers/UserController.php') ?: '';
    $handlerStart = strpos($controller, 'public function masterStore');
    $handlerEnd = strpos($controller, '#[OA\\Put(', $handlerStart ?: 0);
    $handler = substr($controller, (int) $handlerStart, ($handlerEnd ?: strlen($controller)) - (int) $handlerStart);
    assertGlobalCreation(str_contains($handler, 'createGlobalUser'), 'Controller global não delega ao serviço consolidado.');
    assertGlobalCreation(
        str_contains($handler, "\$_SESSION['recent_auth']")
        && str_contains($handler, "(\$payload['confirmed'] ?? null) === true")
        && str_contains($handler, "'step_up_required' => true"),
        'Controller global não exige confirmação e autenticação recente.'
    );
    assertGlobalCreation(!str_contains($handler, "payload['password']"), 'Controller global ainda aceita senha do cliente.');
    assertGlobalCreation(!str_contains($handler, 'new User('), 'Controller global ainda persiste diretamente pelo model.');

    $usersView = file_get_contents(BASE_PATH . '/views/pages/users.php') ?: '';
    assertGlobalCreation(!str_contains($usersView, 'name="password"'), 'Tela compartilhada ainda pede senha ao operador.');
    assertGlobalCreation(str_contains($usersView, 'delete payload.password'), 'Payload compartilhado pode conservar senha.');
    assertGlobalCreation(str_contains($usersView, 'cell.textContent = String(value'), 'Renderização de identidade não usa textContent.');
    assertGlobalCreation(str_contains($usersView, 'convite de uso único e curta duração'), 'Frontend não informa o fluxo de convite.');
    assertGlobalCreation(
        str_contains($usersView, 'globalUserCreationConfirmationModal')
        && str_contains($usersView, 'confirmed: true')
        && str_contains($usersView, 'response.status === 428')
        && str_contains($usersView, 'SindGRecentAuthentication.request'),
        'Frontend global não conduz confirmação e step-up antes da criação.'
    );

    $users_scope = 'master';
    $users_api_base = '/admin/shz/api/users/';
    $can_manage_all_tenants = false;
    $can_create_super_admin = true;
    $can_create_admin_sindicato = false;
    $can_update_users = true;
    $can_toggle_status = true;
    $can_reset_password = true;
    $can_block_users = true;
    $show_license_usage = false;
    ob_start();
    require BASE_PATH . '/views/pages/users.php';
    $masterHtml = (string) ob_get_clean();
    assertGlobalCreation(!str_contains($masterHtml, 'name="password"'), 'Tela master renderizada ainda pede senha ao operador.');
    assertGlobalCreation(str_contains($masterHtml, 'convite de uso único e curta duração'), 'Tela master renderizada não explica o convite.');
    assertGlobalCreation(
        str_contains($masterHtml, 'autoridade global sobre todos os sindicatos')
        && str_contains($masterHtml, 'não reduz nem encerra as 6 horas do login normal'),
        'Confirmação global não explica impacto, step-up e duração da sessão.'
    );

    $openApi = json_decode((string) file_get_contents(BASE_PATH . '/docs/api/openapi.json'), true) ?: [];
    $createOperation = $openApi['paths']['/admin/shz/api/users']['post'] ?? [];
    assertGlobalCreation(
        isset($createOperation['responses']['428'])
        && in_array(
            'confirmed',
            $createOperation['requestBody']['content']['application/json']['schema']['required'] ?? [],
            true
        ),
        'OpenAPI global não exige confirmação nem documenta step-up.'
    );

    $auditActions = $pdo->prepare(
        'SELECT action, new_values FROM audit_logs
         WHERE id > :baseline AND user_id IN (:actor_id, :created_id)'
    );
    $auditActions->execute([
        'baseline' => $auditBaseline,
        'actor_id' => $actorId,
        'created_id' => $createdUserId,
    ]);
    $auditRows = $auditActions->fetchAll(PDO::FETCH_ASSOC) ?: [];
    $actions = array_map(static fn (array $row): string => (string) ($row['action'] ?? ''), $auditRows);
    foreach ([
        'SUPER_ADMIN_CREATE_REQUESTED',
        'SUPER_ADMIN_CREATE_DENIED',
        'SUPER_ADMIN_CREATED',
        'SUPER_ADMIN_INVITATION_DELIVERED',
        'SUPER_ADMIN_INVITATION_ACCEPTED',
        'SUPER_ADMIN_CREATE_FAILED',
    ] as $requiredAction) {
        assertGlobalCreation(in_array($requiredAction, $actions, true), "Evento semântico ausente: {$requiredAction}.");
    }

    $requested = null;
    foreach ($auditRows as $auditRow) {
        if (($auditRow['action'] ?? '') === 'SUPER_ADMIN_CREATE_REQUESTED') {
            $requested = json_decode((string) ($auditRow['new_values'] ?? ''), true) ?: [];
            break;
        }
    }
    assertGlobalCreation(($requested['step_up'] ?? '') === 'password_and_two_factor', 'Step-up global não registrado.');
    assertGlobalCreation(
        strtotime((string) ($requested['authentication_recent'] ?? '')) !== false,
        'Data da autenticação recente global não registrada.'
    );
    assertGlobalCreation(($requested['approver'] ?? '') === 'roadmap_pending', 'Aprovação futura não foi explicitada.');

    echo "OK: criação global com P2, confirmação, step-up, convite, política central, autorização, limites, XSS e auditoria.\n";
} finally {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    if ($overridePermissionId > 0 && $actorId > 0) {
        $pdo->prepare('DELETE FROM user_permission_overrides WHERE user_id = :user_id AND permission_id = :permission_id')
            ->execute(['user_id' => $actorId, 'permission_id' => $overridePermissionId]);
    }
    if ($actorId > 0 || $createdUserId > 0) {
        $pdo->prepare(
            'DELETE FROM audit_logs
             WHERE id > :baseline AND (user_id = :actor_id OR user_id = :created_id)'
        )->execute([
            'baseline' => $auditBaseline,
            'actor_id' => $actorId,
            'created_id' => $createdUserId,
        ]);
    }
    if ($createdUserId > 0) {
        $pdo->prepare('DELETE FROM users WHERE id = :id')->execute(['id' => $createdUserId]);
    }
    if ($tenantIdentityId > 0) {
        $pdo->prepare('DELETE FROM users WHERE id = :id')->execute(['id' => $tenantIdentityId]);
    }
    if ($actorId > 0) {
        $pdo->prepare('DELETE FROM users WHERE id = :id')->execute(['id' => $actorId]);
    }
    if ($actorBucketHash !== '') {
        $pdo->prepare('DELETE FROM security_rate_limits WHERE bucket_hash = :hash')
            ->execute(['hash' => $actorBucketHash]);
    }
    restoreBucket($pdo, $globalBucketHash, $globalBucketSnapshot);
}
