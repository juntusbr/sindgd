<?php

declare(strict_types=1);

use App\Core\Database;
use App\Repositories\TenantSecuritySettingsRepository;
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
function assertTenantPanelReset($condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

/** @param callable(): mixed $operation */
function expectTenantPanelResetFailure(callable $operation, int $status, string $reason): CredentialResetException
{
    try {
        $operation();
    } catch (CredentialResetException $exception) {
        assertTenantPanelReset($exception->statusCode() === $status, "Status inesperado para {$reason}.");
        assertTenantPanelReset($exception->reasonCode() === $reason, "Reason code inesperado para {$reason}.");
        return $exception;
    }

    throw new RuntimeException("A operação deveria falhar com {$reason}.");
}

function securityTestUuid(string $suffix): string
{
    $hex = str_pad(substr(hash('sha256', $suffix), 0, 32), 32, '0');

    return substr($hex, 0, 8) . '-'
        . substr($hex, 8, 4) . '-4'
        . substr($hex, 13, 3) . '-a'
        . substr($hex, 17, 3) . '-'
        . substr($hex, 20, 12);
}

$pdo = Database::getInstance()->getConnection();
$suffix = bin2hex(random_bytes(6));
$auditBaseline = (int) $pdo->query('SELECT COALESCE(MAX(id), 0) FROM audit_logs')->fetchColumn();
$tenantIds = [];
$userIds = [];
$actorIds = [];
$targetIds = [];

try {
    $insertTenant = $pdo->prepare(
        'INSERT INTO tenants (uuid, name, cnpj, subdominio, status, features)
         VALUES (:uuid, :name, :cnpj, :subdomain, 1, :features)'
    );
    foreach (['A', 'B'] as $index => $label) {
        $insertTenant->execute([
            'uuid' => securityTestUuid($suffix . $label),
            'name' => "Security Reset Tenant {$label} {$suffix}",
            'cnpj' => (string) (98000000000000 + random_int(0, 999999999999)),
            'subdomain' => "security-reset-" . strtolower($label) . "-{$suffix}",
            'features' => json_encode(['users'], JSON_THROW_ON_ERROR),
        ]);
        $tenantIds[] = (int) $pdo->lastInsertId();
    }
    [$tenantA, $tenantB] = $tenantIds;

    $insertUser = $pdo->prepare(
        'INSERT INTO users (tenant_id, name, email, password, role, status)
         VALUES (:tenant_id, :name, :email, :password, :role, 1)'
    );
    $createUser = static function (
        ?int $tenantId,
        string $label,
        string $role
    ) use ($insertUser, $suffix, $pdo, &$userIds): array {
        $knownPassword = 'Known-' . bin2hex(random_bytes(12));
        $insertUser->execute([
            'tenant_id' => $tenantId,
            'name' => "Tenant Panel Reset {$label}",
            'email' => 'security.panel.reset.' . strtolower($label) . ".{$suffix}@example.test",
            'password' => password_hash($knownPassword, PASSWORD_DEFAULT),
            'role' => $role,
        ]);
        $id = (int) $pdo->lastInsertId();
        $userIds[] = $id;

        return [
            'id' => $id,
            'password' => $knownPassword,
            'tenant_id' => $tenantId,
            'role' => $role,
            'credential_version' => 1,
        ];
    };

    $adminActor = $createUser($tenantA, 'AdminActor', Roles::ADMIN_SINDICATO);
    $operatorActor = $createUser($tenantA, 'OperatorActor', Roles::OPERADOR_SINDICATO);
    $supportActor = $createUser(null, 'SupportActor', Roles::SUPER_ADMIN);
    $mainTarget = $createUser($tenantA, 'MainTarget', Roles::OPERADOR_SINDICATO);
    $operatorTarget = $createUser($tenantA, 'OperatorTarget', Roles::OPERADOR_SINDICATO);
    $supportTarget = $createUser($tenantA, 'SupportTarget', Roles::OPERADOR_SINDICATO);
    $adminTarget = $createUser($tenantA, 'AdminTarget', Roles::ADMIN_SINDICATO);
    $crossTenantTarget = $createUser($tenantB, 'CrossTenantTarget', Roles::OPERADOR_SINDICATO);
    $rateTarget = $createUser($tenantA, 'RateTarget', Roles::OPERADOR_SINDICATO);
    $failureTarget = $createUser($tenantA, 'FailureTarget', Roles::OPERADOR_SINDICATO);
    $actorIds = [$adminActor['id'], $operatorActor['id'], $supportActor['id']];
    $targetIds = [
        $mainTarget['id'],
        $operatorTarget['id'],
        $supportTarget['id'],
        $adminTarget['id'],
        $crossTenantTarget['id'],
        $rateTarget['id'],
        $failureTarget['id'],
    ];

    $pdo->prepare(
        "INSERT INTO user_password_reset_tokens
            (user_id, token_hash, purpose, issued_by, expires_at)
         VALUES (:user_id, :token_hash, 'password_recovery', NULL, DATE_ADD(NOW(), INTERVAL 1 HOUR))"
    )->execute(['user_id' => $mainTarget['id'], 'token_hash' => hash('sha256', 'old-panel-token-' . $suffix)]);
    $pdo->prepare(
        "INSERT INTO user_2fa_codes (user_id, code_hash, expires_at)
         VALUES (:user_id, :code_hash, DATE_ADD(NOW(), INTERVAL 10 MINUTE))"
    )->execute(['user_id' => $mainTarget['id'], 'code_hash' => hash('sha256', '123456')]);

    $sent = [];
    $service = new CredentialResetService(
        $pdo,
        static function (string $email, string $name, string $link) use (&$sent): void {
            $sent[] = compact('email', 'name', 'link');
        }
    );
    $adminSession = [
        'id' => $adminActor['id'],
        'tenant_id' => $tenantA,
        'role' => Roles::ADMIN_SINDICATO,
        'credential_version' => 1,
    ];
    $operatorSession = [
        'id' => $operatorActor['id'],
        'tenant_id' => $tenantA,
        'role' => Roles::OPERADOR_SINDICATO,
        'credential_version' => 1,
    ];
    $adminRecent = RecentAuthenticationService::verifiedState($adminSession);
    $operatorRecent = RecentAuthenticationService::verifiedState($operatorSession);
    $guard = new CredentialSessionGuard($pdo);
    $legacyTargetSession = ['id' => $mainTarget['id']];
    assertTenantPanelReset($guard->isCurrent($legacyTargetSession), 'A sessão legada deveria iniciar válida.');

    expectTenantPanelResetFailure(
        static fn () => $service->requestPanelReset(
            $adminSession,
            $tenantA,
            $mainTarget['id'],
            false,
            $adminRecent,
            false
        ),
        422,
        'reset_confirmation_required'
    );
    expectTenantPanelResetFailure(
        static fn () => $service->requestPanelReset(
            $adminSession,
            $tenantA,
            $mainTarget['id'],
            false,
            RecentAuthenticationService::verifiedState($adminSession, time() - 901),
            true
        ),
        428,
        'recent_authentication_required'
    );
    expectTenantPanelResetFailure(
        static fn () => $service->requestPanelReset(
            $adminSession,
            $tenantA,
            $adminActor['id'],
            false,
            $adminRecent,
            true
        ),
        422,
        'administrative_self_reset_forbidden'
    );

    $result = $service->requestPanelReset(
        $adminSession,
        $tenantA,
        $mainTarget['id'],
        false,
        $adminRecent,
        true
    );
    assertTenantPanelReset(!array_key_exists('new_password', $result), 'A resposta expôs new_password.');
    assertTenantPanelReset(count($sent) === 1, 'O convite principal não foi enviado exatamente uma vez.');
    parse_str((string) parse_url((string) $sent[0]['link'], PHP_URL_QUERY), $linkQuery);
    $plainToken = (string) ($linkQuery['token'] ?? '');
    assertTenantPanelReset(preg_match('/^[a-f0-9]{64}$/', $plainToken) === 1, 'O convite não possui 256 bits.');

    $targetRead = $pdo->prepare('SELECT password, credential_version FROM users WHERE id = :id');
    $targetRead->execute(['id' => $mainTarget['id']]);
    $mainRow = $targetRead->fetch(PDO::FETCH_ASSOC) ?: [];
    assertTenantPanelReset(!password_verify($mainTarget['password'], (string) ($mainRow['password'] ?? '')), 'A credencial anterior permaneceu válida.');
    assertTenantPanelReset((int) ($mainRow['credential_version'] ?? 0) === 2, 'A versão de credencial não foi incrementada.');
    assertTenantPanelReset(!$guard->isCurrent($legacyTargetSession), 'A sessão anterior do alvo não foi revogada.');
    assertTenantPanelReset($guard->isCurrent(['id' => $mainTarget['id'], 'credential_version' => 2]), 'Uma sessão nova do alvo não foi aceita.');
    assertTenantPanelReset($guard->isCurrent(['id' => $adminActor['id'], 'credential_version' => 1]), 'A sessão do administrador foi invalidada indevidamente.');

    $tokenRead = $pdo->prepare(
        'SELECT token_hash, purpose, issued_by, expires_at > NOW() AS valid_now, used_at,
                expires_at < DATE_ADD(NOW(), INTERVAL 1 DAY) AS short_ttl
         FROM user_password_reset_tokens WHERE user_id = :user_id'
    );
    $tokenRead->execute(['user_id' => $mainTarget['id']]);
    $token = $tokenRead->fetch(PDO::FETCH_ASSOC) ?: [];
    assertTenantPanelReset((string) ($token['purpose'] ?? '') === 'administrative_reset', 'A finalidade do convite está incorreta.');
    assertTenantPanelReset(hash_equals((string) ($token['token_hash'] ?? ''), hash('sha256', $plainToken)), 'O hash do convite diverge.');
    assertTenantPanelReset((int) ($token['issued_by'] ?? 0) === $adminActor['id'], 'O emissor do convite não foi persistido.');
    assertTenantPanelReset((int) ($token['valid_now'] ?? 0) === 1 && $token['used_at'] === null, 'O convite não nasceu válido e de uso único.');
    assertTenantPanelReset((int) ($token['short_ttl'] ?? 0) === 1, 'A redefinição de um usuário já ativo não usou o TTL curto de 30 minutos.');
    $twoFactorRead = $pdo->prepare('SELECT COUNT(*) FROM user_2fa_codes WHERE user_id = :id');
    $twoFactorRead->execute(['id' => $mainTarget['id']]);
    assertTenantPanelReset((int) $twoFactorRead->fetchColumn() === 0, 'O desafio 2FA anterior não foi revogado.');

    $idempotent = $service->requestPanelReset(
        $adminSession,
        $tenantA,
        $mainTarget['id'],
        false,
        $adminRecent,
        true
    );
    assertTenantPanelReset(($idempotent['already_pending'] ?? false) === true, 'A repetição não foi idempotente.');
    assertTenantPanelReset(count($sent) === 1, 'A repetição idempotente reenviou e-mail.');

    $uniformFailures = [];
    foreach ([$crossTenantTarget['id'], $supportActor['id'], $adminTarget['id'], 2147483647] as $hiddenTargetId) {
        $failure = expectTenantPanelResetFailure(
            static fn () => $service->requestPanelReset(
                $adminSession,
                $tenantA,
                $hiddenTargetId,
                false,
                $adminRecent,
                true
            ),
            404,
            'target_not_found'
        );
        $uniformFailures[] = $failure->getMessage();
    }
    assertTenantPanelReset(count(array_unique($uniformFailures)) === 1, 'Escopo, papel e inexistência ainda produzem mensagens distinguíveis.');

    // Admin_sindicato pode reenviar convite a outro admin_sindicato do MESMO tenant
    // enquanto o convite dele ainda não foi aceito.
    $pendingAdminTarget = $createUser($tenantA, 'PendingAdminTarget', Roles::ADMIN_SINDICATO);
    $pdo->prepare('UPDATE users SET credential_activated_at = NULL WHERE id = :id')
        ->execute(['id' => $pendingAdminTarget['id']]);
    $pdo->prepare(
        "INSERT INTO user_password_reset_tokens
            (user_id, token_hash, purpose, issued_by, expires_at)
         VALUES (:user_id, :token_hash, 'user_invitation', :issued_by, DATE_ADD(NOW(), INTERVAL 7 DAY))"
    )->execute([
        'user_id' => $pendingAdminTarget['id'],
        'token_hash' => hash('sha256', 'pending-invite-token-' . $suffix),
        'issued_by' => $adminActor['id'],
    ]);
    (new TenantSecuritySettingsRepository())->save($tenantA, 2880, $supportActor['id']);

    $sentBeforePendingResend = count($sent);
    $pendingResult = $service->requestPanelReset(
        $adminSession,
        $tenantA,
        $pendingAdminTarget['id'],
        false,
        $adminRecent,
        true
    );
    assertTenantPanelReset(!array_key_exists('new_password', $pendingResult), 'A resposta expôs new_password no reenvio ao peer pendente.');
    assertTenantPanelReset(count($sent) === $sentBeforePendingResend + 1, 'O reenvio ao admin_sindicato peer pendente não disparou e-mail.');

    $pendingTokenRead = $pdo->prepare(
        'SELECT purpose, used_at,
                expires_at > DATE_ADD(NOW(), INTERVAL 1 DAY) AS long_ttl,
                TIMESTAMPDIFF(MINUTE, NOW(), expires_at) AS ttl_minutes
         FROM user_password_reset_tokens WHERE user_id = :user_id'
    );
    $pendingTokenRead->execute(['user_id' => $pendingAdminTarget['id']]);
    $pendingToken = $pendingTokenRead->fetch(PDO::FETCH_ASSOC) ?: [];
    assertTenantPanelReset((string) ($pendingToken['purpose'] ?? '') === 'user_invitation', 'O reenvio ao peer pendente não preservou a finalidade de convite.');
    assertTenantPanelReset($pendingToken['used_at'] === null, 'O token de reenvio ao peer pendente já nasceu usado.');
    assertTenantPanelReset((int) ($pendingToken['long_ttl'] ?? 0) === 1, 'O reenvio ao peer pendente não usou o TTL longo de convite.');
    assertTenantPanelReset(
        (int) ($pendingToken['ttl_minutes'] ?? 0) >= 2878
        && (int) ($pendingToken['ttl_minutes'] ?? 0) <= 2880,
        'O reenvio não respeitou o TTL de 2 dias configurado para o tenant.'
    );

    // Controle negativo: uma vez aceito (used_at preenchido), o mesmo peer NÃO pode mais
    // ser alvo de reenvio pelo admin_sindicato sem USERS_CREATE_ADMIN_SINDICATO.
    $pdo->prepare('UPDATE user_password_reset_tokens SET used_at = NOW() WHERE user_id = :user_id')
        ->execute(['user_id' => $pendingAdminTarget['id']]);
    $pdo->prepare('UPDATE users SET credential_activated_at = NOW() WHERE id = :id')
        ->execute(['id' => $pendingAdminTarget['id']]);
    expectTenantPanelResetFailure(
        static fn () => $service->requestPanelReset(
            $adminSession,
            $tenantA,
            $pendingAdminTarget['id'],
            false,
            $adminRecent,
            true
        ),
        404,
        'target_not_found'
    );

    $permissionIds = $pdo->query(
        "SELECT slug, id FROM permissions WHERE slug IN ('users.reset_password', 'users.create.admin_sindicato')"
    )->fetchAll(PDO::FETCH_KEY_PAIR) ?: [];
    $resetPermissionId = (int) ($permissionIds[Permissions::USERS_RESET_PASSWORD] ?? 0);
    assertTenantPanelReset($resetPermissionId > 0, 'Permissão users.reset_password ausente.');

    $pdo->prepare(
        'INSERT INTO user_permission_overrides (user_id, permission_id, is_allowed)
         VALUES (:user_id, :permission_id, 0)'
    )->execute(['user_id' => $adminActor['id'], 'permission_id' => $resetPermissionId]);
    expectTenantPanelResetFailure(
        static fn () => $service->requestPanelReset(
            $adminSession,
            $tenantA,
            $mainTarget['id'],
            false,
            $adminRecent,
            true
        ),
        403,
        'missing_tenant_reset_permission'
    );
    $pdo->prepare('DELETE FROM user_permission_overrides WHERE user_id = :user_id AND permission_id = :permission_id')
        ->execute(['user_id' => $adminActor['id'], 'permission_id' => $resetPermissionId]);

    expectTenantPanelResetFailure(
        static fn () => $service->requestPanelReset(
            $operatorSession,
            $tenantA,
            $mainTarget['id'],
            false,
            $operatorRecent,
            true
        ),
        403,
        'missing_tenant_reset_permission'
    );
    $pdo->prepare(
        'INSERT INTO user_permission_overrides (user_id, permission_id, is_allowed)
         VALUES (:user_id, :permission_id, 1)'
    )->execute(['user_id' => $operatorActor['id'], 'permission_id' => $resetPermissionId]);
    $service->requestPanelReset(
        $operatorSession,
        $tenantA,
        $operatorTarget['id'],
        false,
        $operatorRecent,
        true
    );
    assertTenantPanelReset(count($sent) === 3, 'O operador com grant explícito não conseguiu resetar no próprio tenant.');

    $pdo->prepare('UPDATE users SET status = 0 WHERE id = :id')->execute(['id' => $adminActor['id']]);
    expectTenantPanelResetFailure(
        static fn () => $service->requestPanelReset(
            $adminSession,
            $tenantA,
            $mainTarget['id'],
            false,
            $adminRecent,
            true
        ),
        403,
        'actor_inactive'
    );
    $pdo->prepare('UPDATE users SET status = 1 WHERE id = :id')->execute(['id' => $adminActor['id']]);

    $pdo->prepare('UPDATE tenants SET status = 0 WHERE id = :id')->execute(['id' => $tenantA]);
    expectTenantPanelResetFailure(
        static fn () => $service->requestPanelReset(
            $adminSession,
            $tenantA,
            $mainTarget['id'],
            false,
            $adminRecent,
            true
        ),
        403,
        'tenant_inactive'
    );
    $pdo->prepare('UPDATE tenants SET status = 1 WHERE id = :id')->execute(['id' => $tenantA]);

    $supportSession = [
        'id' => $supportActor['id'],
        'tenant_id' => $tenantA,
        'role' => Roles::SUPER_ADMIN,
        'credential_version' => 1,
    ];
    $supportRecent = RecentAuthenticationService::verifiedState($supportSession);
    $service->requestPanelReset($supportSession, $tenantA, $supportTarget['id'], true, $supportRecent, true);
    assertTenantPanelReset(count($sent) === 4, 'O suporte impersonado não conseguiu operar no tenant selecionado.');

    // Reset administrativo de conta já ativada nunca a reclassifica como convite pendente,
    // mesmo se o token continuar sem uso ou expirar. Isso também não abre a exceção peer.
    $service->requestPanelReset($supportSession, $tenantA, $adminTarget['id'], true, $supportRecent, true);
    assertTenantPanelReset(count($sent) === 5, 'O suporte não conseguiu resetar a conta admin já ativada.');
    $tokenRead->execute(['user_id' => $adminTarget['id']]);
    $activeAdminReset = $tokenRead->fetch(PDO::FETCH_ASSOC) ?: [];
    assertTenantPanelReset((string) ($activeAdminReset['purpose'] ?? '') === 'administrative_reset', 'Conta ativada foi reclassificada como convite.');
    assertTenantPanelReset((int) ($activeAdminReset['short_ttl'] ?? 0) === 1, 'Reset de conta ativada não manteve TTL curto.');
    expectTenantPanelResetFailure(
        static fn () => $service->requestPanelReset(
            $adminSession,
            $tenantA,
            $adminTarget['id'],
            false,
            $adminRecent,
            true
        ),
        404,
        'target_not_found'
    );
    $pdo->prepare('UPDATE user_password_reset_tokens SET expires_at = DATE_SUB(NOW(), INTERVAL 1 MINUTE) WHERE user_id = :user_id')
        ->execute(['user_id' => $adminTarget['id']]);
    expectTenantPanelResetFailure(
        static fn () => $service->requestPanelReset(
            $adminSession,
            $tenantA,
            $adminTarget['id'],
            false,
            $adminRecent,
            true
        ),
        404,
        'target_not_found'
    );
    $service->requestPanelReset($supportSession, $tenantA, $adminTarget['id'], true, $supportRecent, true);
    assertTenantPanelReset(count($sent) === 6, 'O suporte não conseguiu reemitir o reset expirado da conta ativada.');
    $tokenRead->execute(['user_id' => $adminTarget['id']]);
    $reissuedActiveAdminReset = $tokenRead->fetch(PDO::FETCH_ASSOC) ?: [];
    assertTenantPanelReset((string) ($reissuedActiveAdminReset['purpose'] ?? '') === 'administrative_reset', 'Reemissão de conta ativada virou convite após expiração.');
    assertTenantPanelReset((int) ($reissuedActiveAdminReset['short_ttl'] ?? 0) === 1, 'Reemissão de reset não manteve TTL curto.');

    $crossBefore = $pdo->prepare('SELECT password, credential_version FROM users WHERE id = :id');
    $crossBefore->execute(['id' => $crossTenantTarget['id']]);
    $crossSnapshot = $crossBefore->fetch(PDO::FETCH_ASSOC) ?: [];
    expectTenantPanelResetFailure(
        static fn () => $service->requestPanelReset(
            $supportSession,
            $tenantA,
            $crossTenantTarget['id'],
            true,
            $supportRecent,
            true
        ),
        404,
        'target_not_found'
    );
    $crossBefore->execute(['id' => $crossTenantTarget['id']]);
    assertTenantPanelReset($crossBefore->fetch(PDO::FETCH_ASSOC) === $crossSnapshot, 'A impersonação alterou alvo de outro tenant.');
    expectTenantPanelResetFailure(
        static fn () => $service->requestPanelReset(
            $supportSession,
            $tenantA,
            $supportTarget['id'],
            false,
            $supportRecent,
            true
        ),
        403,
        'actor_role_not_allowed'
    );

    $targetRateHash = hash('sha256', "credential_reset:target:{$rateTarget['id']}");
    $pdo->prepare(
        "INSERT INTO security_rate_limits
            (bucket_hash, action, actor_id, tenant_id, window_started_at, attempts)
         VALUES (:hash, 'credential_reset_target', :actor_id, :tenant_id, NOW(), 3)"
    )->execute(['hash' => $targetRateHash, 'actor_id' => $adminActor['id'], 'tenant_id' => $tenantA]);
    $rateFailure = expectTenantPanelResetFailure(
        static fn () => $service->requestPanelReset(
            $adminSession,
            $tenantA,
            $rateTarget['id'],
            false,
            $adminRecent,
            true
        ),
        429,
        'rate_limit_exceeded'
    );
    assertTenantPanelReset(($rateFailure->retryAfter() ?? 0) > 0, 'O rate limit não calculou Retry-After.');
    $targetRead->execute(['id' => $rateTarget['id']]);
    $rateRow = $targetRead->fetch(PDO::FETCH_ASSOC) ?: [];
    assertTenantPanelReset(password_verify($rateTarget['password'], (string) ($rateRow['password'] ?? '')), 'O rate limit alterou a senha do alvo.');
    assertTenantPanelReset((int) ($rateRow['credential_version'] ?? 0) === 1, 'O rate limit alterou a versão do alvo.');

    $oldFailureToken = hash('sha256', 'panel-failure-token-' . $suffix);
    $pdo->prepare(
        "INSERT INTO user_password_reset_tokens
            (user_id, token_hash, purpose, issued_by, expires_at)
         VALUES (:user_id, :token_hash, 'password_recovery', NULL, DATE_ADD(NOW(), INTERVAL 1 HOUR))"
    )->execute(['user_id' => $failureTarget['id'], 'token_hash' => $oldFailureToken]);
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
    expectTenantPanelResetFailure(
        static fn () => $failingService->requestPanelReset(
            $adminSession,
            $tenantA,
            $failureTarget['id'],
            false,
            $adminRecent,
            true
        ),
        503,
        'invitation_delivery_failed'
    );
    $targetRead->execute(['id' => $failureTarget['id']]);
    $failureRow = $targetRead->fetch(PDO::FETCH_ASSOC) ?: [];
    assertTenantPanelReset(password_verify($failureTarget['password'], (string) ($failureRow['password'] ?? '')), 'Falha SMTP descartou a credencial anterior.');
    assertTenantPanelReset((int) ($failureRow['credential_version'] ?? 0) === 1, 'Falha SMTP alterou a versão de credencial.');
    $tokenRead->execute(['user_id' => $failureTarget['id']]);
    assertTenantPanelReset((string) ($tokenRead->fetch(PDO::FETCH_ASSOC)['token_hash'] ?? '') === $oldFailureToken, 'Falha SMTP descartou o token anterior.');
    $twoFactorRead->execute(['id' => $failureTarget['id']]);
    assertTenantPanelReset((int) $twoFactorRead->fetchColumn() === 1, 'Falha SMTP descartou o desafio 2FA anterior.');

    $auditPlaceholders = implode(',', array_fill(0, count($actorIds), '?'));
    $audit = $pdo->prepare("SELECT action, new_values FROM audit_logs WHERE id > ? AND user_id IN ({$auditPlaceholders})");
    $audit->execute(array_merge([$auditBaseline], $actorIds));
    $auditRows = $audit->fetchAll(PDO::FETCH_ASSOC) ?: [];
    $actions = array_map(static fn (array $row): string => (string) ($row['action'] ?? ''), $auditRows);
    foreach ([
        'TENANT_CREDENTIAL_RESET_REQUESTED',
        'TENANT_CREDENTIAL_RESET_INVITATION_ISSUED',
        'TENANT_CREDENTIAL_RESET_IDEMPOTENT',
        'TENANT_CREDENTIAL_RESET_DENIED',
    ] as $requiredAction) {
        assertTenantPanelReset(in_array($requiredAction, $actions, true), "Evento semântico ausente: {$requiredAction}.");
    }
    $requestedAudit = null;
    foreach ($auditRows as $auditRow) {
        if (($auditRow['action'] ?? '') !== 'TENANT_CREDENTIAL_RESET_REQUESTED') {
            continue;
        }
        $values = json_decode((string) ($auditRow['new_values'] ?? ''), true) ?: [];
        if (($values['request_context'] ?? '') === 'tenant_panel') {
            $requestedAudit = $values;
            break;
        }
    }
    assertTenantPanelReset(is_array($requestedAudit), 'Auditoria não registrou o contexto tenant_panel.');
    assertTenantPanelReset(($requestedAudit['step_up'] ?? '') === 'password_and_two_factor', 'Auditoria não registrou o step-up aplicado.');
    assertTenantPanelReset(strtotime((string) ($requestedAudit['authentication_recent'] ?? '')) !== false, 'Auditoria não registrou autenticação recente válida.');

    $frontController = file_get_contents(BASE_PATH . '/public/index.php') ?: '';
    $pathRoute = <<<'PHP'
$router->post('/api/users/{id}/reset-password', static fn (array $params): mixed => $userController->resetPassword($params));
PHP;
    assertTenantPanelReset(
        str_contains($frontController, $pathRoute),
        'A rota por path não está ligada ao handler consolidado.'
    );

    $controller = file_get_contents(BASE_PATH . '/app/Controllers/UserController.php') ?: '';
    assertTenantPanelReset(
        str_contains($controller, "path: '/api/users/{id}/reset-password'"),
        'O contrato OpenAPI da rota por path está ausente.'
    );
    $handlerStart = strpos($controller, 'public function resetPassword');
    $handlerEnd = strpos($controller, '#[OA\\Get(', $handlerStart ?: 0);
    $handler = substr($controller, (int) $handlerStart, ($handlerEnd ?: strlen($controller)) - (int) $handlerStart);
    assertTenantPanelReset(!str_contains($handler, 'new_password'), 'O endpoint ainda devolve senha em texto claro.');
    assertTenantPanelReset(
        str_contains($handler, 'requestPanelReset')
        && str_contains($handler, "\$_SESSION['recent_auth']")
        && str_contains($handler, "'step_up_required' => true")
        && str_contains($handler, '$confirmed'),
        'O endpoint não exige confirmação e autenticação recente no serviço consolidado.'
    );

    $shzController = file_get_contents(BASE_PATH . '/app/Controllers/ShzAdminController.php') ?: '';
    $limitsStart = strpos($shzController, 'public function sindicatoSaveLimitsFeatures');
    $limitsEnd = strpos($shzController, '#[OA\\Get(', $limitsStart ?: 0);
    $limitsHandler = substr($shzController, (int) $limitsStart, ($limitsEnd ?: strlen($shzController)) - (int) $limitsStart);
    assertTenantPanelReset(
        str_contains($limitsHandler, 'requireRole([Roles::SUPER_ADMIN]')
        && str_contains($limitsHandler, 'isCurrentGlobalSuperAdmin('),
        'Alteração do TTL não revalida super_admin global no banco.'
    );
    assertTenantPanelReset(
        str_contains($limitsHandler, "!is_int(\$payload['invitation_ttl_days'])")
        && str_contains($limitsHandler, "\$payload['invitation_ttl_days'] < 1")
        && str_contains($limitsHandler, "\$payload['invitation_ttl_days'] > 30"),
        'Endpoint de TTL não aplica contrato inteiro estrito de 1 a 30 dias.'
    );

    $usersView = file_get_contents(BASE_PATH . '/views/pages/users.php') ?: '';
    $usersResetStart = strpos($usersView, "document.querySelectorAll('.js-action-reset-password')");
    $usersResetEnd = strpos($usersView, "document.querySelectorAll('.js-action-block')", $usersResetStart ?: 0);
    $usersResetBlock = substr($usersView, (int) $usersResetStart, ($usersResetEnd ?: strlen($usersView)) - (int) $usersResetStart);
    assertTenantPanelReset(!str_contains($usersResetBlock, 'new_password'), 'A tela compartilhada ainda espera senha provisória.');
    assertTenantPanelReset(
        str_contains($usersResetBlock, 'SindGCredentialReset.request')
        && str_contains($usersResetBlock, '${usersApiBase}${userId}/reset-password/')
        && str_contains($usersResetBlock, 'Convite seguro de redefinição enviado.'),
        'A tela tenant não usa a confirmação compartilhada na rota canônica.'
    );

    $institutionalView = file_get_contents(BASE_PATH . '/views/pages/institucional/index.php') ?: '';
    $institutionalStart = strpos($institutionalView, "document.querySelectorAll('.js-action-reset-password')");
    $institutionalEnd = strpos($institutionalView, "document.querySelectorAll('.js-action-block')", $institutionalStart ?: 0);
    $institutionalBlock = substr($institutionalView, (int) $institutionalStart, ($institutionalEnd ?: strlen($institutionalView)) - (int) $institutionalStart);
    assertTenantPanelReset(!str_contains($institutionalBlock, 'new_password'), 'A tela institucional ainda espera senha no reset.');
    assertTenantPanelReset(!str_contains($institutionalBlock, 'passwordResultModal.show'), 'A tela institucional ainda abre o modal de senha.');
    assertTenantPanelReset(
        str_contains($institutionalBlock, 'SindGCredentialReset.request')
        && str_contains($institutionalBlock, '${usersApiBase}${userId}/reset-password/'),
        'A tela institucional não usa a confirmação compartilhada na rota canônica.'
    );

    $resetClient = file_get_contents(BASE_PATH . '/public/assets/js/credential_reset.js') ?: '';
    assertTenantPanelReset(
        str_contains($resetClient, 'JSON.stringify({confirmed: true})')
        && str_contains($resetClient, 'response.status === 428')
        && str_contains($resetClient, 'SindGRecentAuthentication.request'),
        'O cliente compartilhado não confirma impacto nem conduz o step-up.'
    );

    $layout = file_get_contents(BASE_PATH . '/views/layouts/main.php') ?: '';
    assertTenantPanelReset(
        str_contains($layout, 'credentialResetConfirmationModal')
        && str_contains($layout, 'não reduz nem encerra')
        && str_contains($layout, 'as 6 horas do login normal'),
        'O modal compartilhado não explica a autenticação recente ao usuário.'
    );

    $openApi = json_decode((string) file_get_contents(BASE_PATH . '/docs/api/openapi.json'), true) ?: [];
    $resetOperation = $openApi['paths']['/api/users/{id}/reset-password']['post'] ?? [];
    assertTenantPanelReset(
        isset($resetOperation['responses']['422'], $resetOperation['responses']['428']),
        'OpenAPI não documenta confirmação/autorreset 422 e step-up 428.'
    );
    assertTenantPanelReset(
        in_array('confirmed', $resetOperation['requestBody']['content']['application/json']['schema']['required'] ?? [], true),
        'OpenAPI não exige confirmação explícita.'
    );

    echo "OK: confirmação, step-up, autorreset, escopo tenant/impersonação, convite, revogação, limites, frontend e auditoria.\n";
} finally {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    if ($actorIds !== []) {
        $placeholders = implode(',', array_fill(0, count($actorIds), '?'));
        $pdo->prepare("DELETE FROM audit_logs WHERE id > ? AND user_id IN ({$placeholders})")
            ->execute(array_merge([$auditBaseline], $actorIds));
        $pdo->prepare("DELETE FROM security_rate_limits WHERE actor_id IN ({$placeholders})")
            ->execute($actorIds);
    }

    foreach ($userIds as $userId) {
        $pdo->prepare('DELETE FROM user_permission_overrides WHERE user_id = :id')->execute(['id' => $userId]);
    }
    foreach (array_reverse($userIds) as $userId) {
        $pdo->prepare('DELETE FROM users WHERE id = :id')->execute(['id' => $userId]);
    }
    foreach (array_reverse($tenantIds) as $tenantId) {
        $pdo->prepare('DELETE FROM tenants WHERE id = :id')->execute(['id' => $tenantId]);
    }
}
