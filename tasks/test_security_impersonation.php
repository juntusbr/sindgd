<?php

declare(strict_types=1);

use App\Core\Database;
use App\Core\Session;
use App\Security\Permissions;
use App\Security\Roles;
use App\Services\ImpersonationException;
use App\Services\ImpersonationService;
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
function assertImpersonation($condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

/** @param callable(): mixed $operation */
function expectImpersonationFailure(
    callable $operation,
    int $status,
    string $reason
): ImpersonationException {
    try {
        $operation();
    } catch (ImpersonationException $exception) {
        assertImpersonation($exception->statusCode() === $status, "Status inesperado para {$reason}.");
        assertImpersonation($exception->reasonCode() === $reason, "Reason code inesperado para {$reason}.");
        return $exception;
    }

    throw new RuntimeException("A operação deveria falhar com {$reason}.");
}

function testUuid(): string
{
    $hex = bin2hex(random_bytes(16));
    return sprintf(
        '%s-%s-4%s-%s%s-%s',
        substr($hex, 0, 8),
        substr($hex, 8, 4),
        substr($hex, 13, 3),
        dechex((hexdec($hex[16]) & 0x3) | 0x8),
        substr($hex, 17, 3),
        substr($hex, 20, 12)
    );
}

$pdo = Database::getInstance()->getConnection();
$suffix = bin2hex(random_bytes(6));
$auditBaseline = (int) $pdo->query('SELECT COALESCE(MAX(id), 0) FROM audit_logs')->fetchColumn();
$actorId = 0;
$tenantIds = [];
$permissionId = 0;

try {
    $permission = $pdo->prepare(
        'SELECT permissions.id, permissions.scope, permissions.is_assignable, role_permissions.role
         FROM permissions
         LEFT JOIN role_permissions
           ON role_permissions.permission_id = permissions.id
          AND role_permissions.role = :role
         WHERE permissions.slug = :slug
         LIMIT 1'
    );
    $permission->execute([
        'role' => Roles::SUPER_ADMIN,
        'slug' => Permissions::SHZ_TENANTS_IMPERSONATE,
    ]);
    $permissionRow = $permission->fetch(PDO::FETCH_ASSOC) ?: [];
    $permissionId = (int) ($permissionRow['id'] ?? 0);
    assertImpersonation($permissionId > 0, 'Migration não criou a permissão dedicada.');
    assertImpersonation(($permissionRow['scope'] ?? '') === 'shz', 'Escopo da permissão não é SHZ.');
    assertImpersonation((int) ($permissionRow['is_assignable'] ?? 1) === 0, 'Permissão deveria ser não atribuível pela UI.');
    assertImpersonation(($permissionRow['role'] ?? '') === Roles::SUPER_ADMIN, 'Superadmin não recebeu a permissão dedicada.');

    $insertUser = $pdo->prepare(
        'INSERT INTO users (tenant_id, name, email, password, role, status)
         VALUES (NULL, :name, :email, :password, :role, 1)'
    );
    $insertUser->execute([
        'name' => 'Impersonation Security Actor',
        'email' => "security.impersonation.{$suffix}@example.test",
        'password' => password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT),
        'role' => Roles::SUPER_ADMIN,
    ]);
    $actorId = (int) $pdo->lastInsertId();
    $actor = [
        'id' => $actorId,
        'tenant_id' => null,
        'role' => Roles::SUPER_ADMIN,
        'credential_version' => 1,
    ];
    $recentAuth = RecentAuthenticationService::verifiedState($actor);
    $supportPurpose = 'Diagnóstico completo solicitado pelo sindicato.';
    $supportTicket = "SUP-{$suffix}";
    $boundaryNow = time();
    assertImpersonation(
        RecentAuthenticationService::isRecent(
            $actor,
            RecentAuthenticationService::verifiedState($actor, $boundaryNow - 900),
            $boundaryNow
        ),
        'Janela inclusiva de 15 minutos foi recusada.'
    );
    assertImpersonation(
        !RecentAuthenticationService::isRecent(
            $actor,
            RecentAuthenticationService::verifiedState($actor, $boundaryNow - 901),
            $boundaryNow
        ),
        'Autenticação com mais de 15 minutos permaneceu recente.'
    );

    $insertTenant = $pdo->prepare(
        'INSERT INTO tenants (uuid, name, cnpj, subdominio, status, features)
         VALUES (:uuid, :name, :cnpj, :subdominio, :status, :features)'
    );
    foreach ([1, 0] as $index => $status) {
        $digits = str_pad((string) random_int(1, 99999999999999), 14, '0', STR_PAD_LEFT);
        $insertTenant->execute([
            'uuid' => testUuid(),
            'name' => 'Impersonation Tenant ' . $index,
            'cnpj' => $digits,
            'subdominio' => "security-impersonation-{$suffix}-{$index}",
            'status' => $status,
            'features' => json_encode(['security_test' => true]),
        ]);
        $tenantIds[] = (int) $pdo->lastInsertId();
    }
    [$activeTenantId, $inactiveTenantId] = $tenantIds;

    $service = new ImpersonationService($pdo);
    expectImpersonationFailure(
        static fn () => $service->begin(
            $actor,
            $activeTenantId,
            false,
            RecentAuthenticationService::verifiedState($actor, time() - 901),
            $supportPurpose,
            $supportTicket
        ),
        428,
        'recent_authentication_required'
    );
    $context = $service->begin(
        $actor,
        $activeTenantId,
        false,
        $recentAuth,
        $supportPurpose,
        $supportTicket
    );
    assertImpersonation((int) ($context['actor']['id'] ?? 0) === $actorId, 'Ator não foi relido do banco.');
    assertImpersonation((int) ($context['tenant']['id'] ?? 0) === $activeTenantId, 'Tenant efetivo incorreto.');
    assertImpersonation(
        in_array(Permissions::SHZ_TENANTS_IMPERSONATE, $context['permissions'] ?? [], true),
        'Permissão dedicada não integrou o contexto.'
    );
    assertImpersonation(preg_match('/^[a-f0-9]{32}$/', (string) ($context['correlation_id'] ?? '')) === 1, 'Correlação inválida.');
    assertImpersonation(preg_match('/^[a-f0-9]{32}$/', (string) ($context['transition_nonce'] ?? '')) === 1, 'Nonce de transição inválido.');
    assertImpersonation((int) ($context['started_at'] ?? 0) > 0, 'Início da impersonação não foi registrado.');
    assertImpersonation(
        (int) ($context['expires_at'] ?? 0) === (int) ($context['started_at'] ?? 0) + ImpersonationService::TTL_SECONDS,
        'TTL absoluto de 60 minutos não foi aplicado.'
    );
    assertImpersonation(($context['purpose'] ?? '') === $supportPurpose, 'Finalidade não integrou o contexto.');
    assertImpersonation(($context['ticket'] ?? '') === $supportTicket, 'Chamado não integrou o contexto.');

    $startAudit = $pdo->prepare(
        "SELECT tenant_id, user_id, impersonated_by, new_values
         FROM audit_logs
         WHERE id > :baseline AND action = 'IMPERSONATE_START'
         ORDER BY id DESC LIMIT 1"
    );
    $startAudit->execute(['baseline' => $auditBaseline]);
    $startRow = $startAudit->fetch(PDO::FETCH_ASSOC) ?: [];
    $startValues = json_decode((string) ($startRow['new_values'] ?? ''), true) ?: [];
    assertImpersonation((int) ($startRow['tenant_id'] ?? 0) === $activeTenantId, 'Auditoria inicial sem tenant efetivo.');
    assertImpersonation((int) ($startRow['user_id'] ?? 0) === $actorId, 'Auditoria inicial sem ator real.');
    assertImpersonation((int) ($startRow['impersonated_by'] ?? 0) === $actorId, 'Auditoria inicial sem marcador de suporte.');
    assertImpersonation(($startValues['result'] ?? '') === 'started', 'Resultado da auditoria inicial incorreto.');
    assertImpersonation(
        ($startValues['correlation_id'] ?? '') === ($context['correlation_id'] ?? ''),
        'Auditoria inicial perdeu correlação.'
    );
    assertImpersonation(isset($startValues['transition_reference']), 'Auditoria inicial sem referência não reversível.');
    assertImpersonation(!isset($startValues['transition_nonce']), 'Nonce secreto foi persistido em auditoria.');
    assertImpersonation(($startValues['purpose'] ?? '') === $supportPurpose, 'Auditoria perdeu a finalidade do suporte.');
    assertImpersonation(($startValues['ticket'] ?? '') === $supportTicket, 'Auditoria perdeu o chamado do suporte.');
    assertImpersonation(!empty($startValues['authentication_recent']), 'Auditoria não registrou autenticação recente.');

    expectImpersonationFailure(
        static fn () => $service->begin($actor, $activeTenantId, true, $recentAuth, $supportPurpose, $supportTicket),
        409,
        'impersonation_already_active'
    );

    $pdo->prepare(
        'INSERT INTO user_permission_overrides (user_id, permission_id, is_allowed)
         VALUES (:user_id, :permission_id, 0)'
    )->execute(['user_id' => $actorId, 'permission_id' => $permissionId]);
    expectImpersonationFailure(
        static fn () => $service->begin($actor, $activeTenantId, false, $recentAuth, $supportPurpose, $supportTicket),
        403,
        'impersonation_permission_missing'
    );
    $pdo->prepare('DELETE FROM user_permission_overrides WHERE user_id = :user_id AND permission_id = :permission_id')
        ->execute(['user_id' => $actorId, 'permission_id' => $permissionId]);

    $pdo->prepare('UPDATE users SET status = 0 WHERE id = :id')->execute(['id' => $actorId]);
    expectImpersonationFailure(
        static fn () => $service->begin($actor, $activeTenantId, false, $recentAuth, $supportPurpose, $supportTicket),
        403,
        'impersonation_actor_ineligible'
    );
    $pdo->prepare('UPDATE users SET status = 1 WHERE id = :id')->execute(['id' => $actorId]);

    expectImpersonationFailure(
        static fn () => $service->begin($actor, $inactiveTenantId, false, $recentAuth, $supportPurpose, $supportTicket),
        404,
        'impersonation_tenant_ineligible'
    );

    $failingAuditService = new ImpersonationService(
        $pdo,
        static function (): void {
            throw new RuntimeException('Falha de auditoria simulada.');
        }
    );
    expectImpersonationFailure(
        static fn () => $failingAuditService->begin($actor, $activeTenantId, false, $recentAuth, $supportPurpose, $supportTicket),
        500,
        'impersonation_start_failed'
    );
    assertImpersonation(!$pdo->inTransaction(), 'Falha de auditoria deixou a transação aberta.');

    $sessionUser = [
        'id' => $actorId,
        'tenant_id' => $activeTenantId,
        'tenant_name' => (string) ($context['tenant']['name'] ?? ''),
        'name' => (string) ($context['actor']['name'] ?? ''),
        'email' => (string) ($context['actor']['email'] ?? ''),
        'role' => Roles::SUPER_ADMIN,
        'status' => 1,
        'features' => ['security_test' => true],
        'permissions' => $context['permissions'],
        'credential_version' => 1,
    ];
    $sessionContext = [
        'real_actor_id' => $actorId,
        'actor_credential_version' => 1,
        'tenant_id' => $activeTenantId,
        'started_at' => $context['started_at'],
        'expires_at' => $context['expires_at'],
        'correlation_id' => $context['correlation_id'],
        'transition_nonce' => $context['transition_nonce'],
        'purpose' => $context['purpose'],
        'ticket' => $context['ticket'],
    ];
    $valid = $service->validateCurrent($sessionUser, $sessionContext);
    assertImpersonation(($valid['valid'] ?? false) === true, 'Contexto atual válido foi recusado.');

    $expiredContext = $sessionContext;
    $expiredContext['started_at'] = time() - ImpersonationService::TTL_SECONDS - 1;
    $expiredContext['expires_at'] = $expiredContext['started_at'] + ImpersonationService::TTL_SECONDS;
    $expired = $service->validateCurrent($sessionUser, $expiredContext);
    assertImpersonation(($expired['valid'] ?? true) === false, 'TTL vencido permaneceu válido.');
    assertImpersonation(
        ($expired['reason'] ?? '') === 'impersonation_ttl_expired'
        && ($expired['invalidate_session'] ?? true) === false,
        'TTL vencido não restauraria a sessão global.'
    );

    $stopResult = $service->stop($sessionUser, $sessionContext, true);
    assertImpersonation(($stopResult['transitioned'] ?? false) === true, 'Transição active -> stopped não ocorreu.');
    assertImpersonation(($stopResult['invalidate_session'] ?? true) === false, 'Saída válida invalidou a sessão global.');
    assertImpersonation(
        array_key_exists('tenant_id', $stopResult['actor'] ?? [])
        && $stopResult['actor']['tenant_id'] === null,
        'Ator canônico não é global.'
    );
    assertImpersonation(
        in_array(Permissions::SHZ_TENANTS_IMPERSONATE, $stopResult['permissions'] ?? [], true),
        'Saída não reconstruiu permissões atuais.'
    );

    $stopAudit = $pdo->prepare(
        "SELECT new_values FROM audit_logs
         WHERE id > :baseline AND action = 'IMPERSONATE_STOP'
         ORDER BY id DESC LIMIT 1"
    );
    $stopAudit->execute(['baseline' => $auditBaseline]);
    $stopValues = json_decode((string) $stopAudit->fetchColumn(), true) ?: [];
    assertImpersonation(($stopValues['correlation_id'] ?? '') === ($context['correlation_id'] ?? ''), 'Término sem correlação.');
    assertImpersonation(($stopValues['reason'] ?? '') === 'manual_stop', 'Motivo do término incorreto.');
    assertImpersonation(isset($stopValues['duration_seconds']), 'Término sem duração mensurável.');
    assertImpersonation(!isset($stopValues['transition_nonce']), 'Nonce secreto vazou na auditoria de término.');

    $stopCount = (int) $pdo->query(
        "SELECT COUNT(*) FROM audit_logs WHERE id > {$auditBaseline} AND action = 'IMPERSONATE_STOP'"
    )->fetchColumn();
    $alreadyStopped = $service->stop($sessionUser, $sessionContext, false);
    assertImpersonation(($alreadyStopped['reason'] ?? '') === 'already_stopped', 'Estado ausente não foi idempotente.');
    $replayedStop = $service->stop($sessionUser, $sessionContext, true);
    assertImpersonation(($replayedStop['reason'] ?? '') === 'already_stopped', 'Replay não foi idempotente.');
    assertImpersonation(($replayedStop['invalidate_session'] ?? true) === false, 'Replay válido forçou logout desnecessário.');
    assertImpersonation(is_array($replayedStop['actor'] ?? null), 'Replay válido não reconstruiu identidade canônica.');
    $stopCountAfterReplay = (int) $pdo->query(
        "SELECT COUNT(*) FROM audit_logs WHERE id > {$auditBaseline} AND action = 'IMPERSONATE_STOP'"
    )->fetchColumn();
    assertImpersonation($stopCountAfterReplay === $stopCount, 'Chamada idempotente criou auditoria falsa.');

    $corruptedContext = $sessionContext;
    $corruptedContext['transition_nonce'] = 'corrompido';
    $corruptedStop = $service->stop($sessionUser, $corruptedContext, true);
    assertImpersonation(
        ($corruptedStop['reason'] ?? '') === 'impersonation_context_invalid'
        && ($corruptedStop['invalidate_session'] ?? false) === true,
        'Contexto corrompido não forçou logout seguro.'
    );

    $revokedStopContext = $service->begin($actor, $activeTenantId, false, $recentAuth, $supportPurpose, $supportTicket);
    $revokedSessionContext = $sessionContext;
    $revokedSessionContext['started_at'] = $revokedStopContext['started_at'];
    $revokedSessionContext['expires_at'] = $revokedStopContext['expires_at'];
    $revokedSessionContext['correlation_id'] = $revokedStopContext['correlation_id'];
    $revokedSessionContext['transition_nonce'] = $revokedStopContext['transition_nonce'];
    $pdo->prepare('UPDATE users SET status = 0 WHERE id = :id')->execute(['id' => $actorId]);
    $revokedStop = $service->stop($sessionUser, $revokedSessionContext, true);
    assertImpersonation(($revokedStop['transitioned'] ?? false) === true, 'Ator revogado não conseguiu sair com segurança.');
    assertImpersonation(($revokedStop['invalidate_session'] ?? false) === true, 'Ator revogado recuperou autoridade global.');
    $pdo->prepare('UPDATE users SET status = 1 WHERE id = :id')->execute(['id' => $actorId]);

    $auditFailureContext = $service->begin($actor, $activeTenantId, false, $recentAuth, $supportPurpose, $supportTicket);
    $auditFailureSessionContext = $sessionContext;
    $auditFailureSessionContext['started_at'] = $auditFailureContext['started_at'];
    $auditFailureSessionContext['expires_at'] = $auditFailureContext['expires_at'];
    $auditFailureSessionContext['correlation_id'] = $auditFailureContext['correlation_id'];
    $auditFailureSessionContext['transition_nonce'] = $auditFailureContext['transition_nonce'];
    $emergencyEvents = [];
    $stopWithFailedAudit = new ImpersonationService(
        $pdo,
        static function (): void {
            throw new RuntimeException('Falha de auditoria de término simulada.');
        },
        static function (array $event) use (&$emergencyEvents): void {
            $emergencyEvents[] = $event;
        }
    );
    $failedAuditStop = $stopWithFailedAudit->stop($sessionUser, $auditFailureSessionContext, true);
    assertImpersonation(($failedAuditStop['invalidate_session'] ?? false) === true, 'Falha de auditoria restaurou autoridade global.');
    assertImpersonation(($failedAuditStop['transitioned'] ?? false) === true, 'Falha de auditoria perdeu a transição validada.');
    assertImpersonation(count($emergencyEvents) === 1, 'Falha de auditoria não acionou buffer de emergência.');
    assertImpersonation(
        ($emergencyEvents[0]['values']['correlation_id'] ?? '') === ($auditFailureContext['correlation_id'] ?? ''),
        'Buffer de emergência perdeu correlação.'
    );

    $pdo->prepare(
        'INSERT INTO user_permission_overrides (user_id, permission_id, is_allowed)
         VALUES (:user_id, :permission_id, 0)'
    )->execute(['user_id' => $actorId, 'permission_id' => $permissionId]);
    $permissionRevoked = $service->validateCurrent($sessionUser, $sessionContext);
    assertImpersonation(($permissionRevoked['valid'] ?? true) === false, 'Permissão revogada continuou válida.');
    assertImpersonation(($permissionRevoked['invalidate_session'] ?? true) === false, 'Revogação de permissão destruiu a identidade global.');
    assertImpersonation(
        ($permissionRevoked['reason'] ?? '') === 'impersonation_permission_revoked',
        'Motivo de revogação de permissão incorreto.'
    );
    $pdo->prepare('DELETE FROM user_permission_overrides WHERE user_id = :user_id AND permission_id = :permission_id')
        ->execute(['user_id' => $actorId, 'permission_id' => $permissionId]);

    $pdo->prepare('UPDATE users SET credential_version = credential_version + 1 WHERE id = :id')
        ->execute(['id' => $actorId]);
    $actorInvalidated = $service->validateCurrent($sessionUser, $sessionContext);
    assertImpersonation(($actorInvalidated['valid'] ?? true) === false, 'Versão revogada continuou válida.');
    assertImpersonation(($actorInvalidated['invalidate_session'] ?? false) === true, 'Revogação do ator não invalidou toda a sessão.');
    assertImpersonation(($actorInvalidated['reason'] ?? '') === 'impersonation_actor_ineligible', 'Motivo de revogação do ator incorreto.');
    $pdo->prepare('UPDATE users SET credential_version = 1 WHERE id = :id')->execute(['id' => $actorId]);

    $runtimeContext = $service->begin($actor, $activeTenantId, false, $recentAuth, $supportPurpose, $supportTicket);
    $sessionUser['name'] = (string) ($runtimeContext['actor']['name'] ?? '');
    $sessionUser['email'] = (string) ($runtimeContext['actor']['email'] ?? '');
    $sessionUser['permissions'] = $runtimeContext['permissions'];
    $sessionContext['started_at'] = $runtimeContext['started_at'];
    $sessionContext['expires_at'] = $runtimeContext['expires_at'];
    $sessionContext['correlation_id'] = $runtimeContext['correlation_id'];
    $sessionContext['transition_nonce'] = $runtimeContext['transition_nonce'];

    session_id('security-impersonation-' . $suffix);
    session_start();
    $_SESSION = [
        'csrf_token' => bin2hex(random_bytes(32)),
        'tenant_id' => $activeTenantId,
        'user' => $sessionUser,
        'is_impersonating' => true,
        'impersonation' => $sessionContext,
        'impersonation_original' => ['tenant_id' => null],
    ];
    $pdo->prepare('UPDATE tenants SET status = 0 WHERE id = :id')->execute(['id' => $activeTenantId]);
    Session::start();
    assertImpersonation(session_status() === PHP_SESSION_ACTIVE, 'Suspensão do tenant destruiu a sessão global válida.');
    assertImpersonation(empty($_SESSION['is_impersonating']), 'Suspensão não encerrou o modo suporte.');
    assertImpersonation(!isset($_SESSION['impersonation'], $_SESSION['impersonation_original']), 'Marcadores de suporte sobreviveram.');
    assertImpersonation(
        array_key_exists('tenant_id', $_SESSION) && $_SESSION['tenant_id'] === null,
        'Sessão não voltou ao escopo global.'
    );
    assertImpersonation(
        array_key_exists('tenant_id', $_SESSION['user']) && $_SESSION['user']['tenant_id'] === null,
        'Identidade efetiva não voltou ao escopo global.'
    );
    assertImpersonation(($_SESSION['user']['features'] ?? null) === [], 'Features tenant-scoped sobreviveram ao encerramento.');
    assertImpersonation(
        in_array(Permissions::SHZ_TENANTS_IMPERSONATE, $_SESSION['user']['permissions'] ?? [], true),
        'Restauração canônica perdeu permissões atuais do ator.'
    );
    session_destroy();
    $pdo->prepare('UPDATE tenants SET status = 1 WHERE id = :id')->execute(['id' => $activeTenantId]);

    assertImpersonation(Session::regenerate() === false, 'Rotação sem sessão ativa deveria falhar fechada.');
    session_id('security-rotation-' . $suffix);
    session_start();
    $previousSessionId = session_id();
    assertImpersonation(Session::regenerate() === true, 'Rotação de sessão ativa falhou.');
    assertImpersonation(session_id() !== $previousSessionId, 'Rotação manteve o identificador anterior.');
    session_destroy();

    $autoStop = $pdo->prepare(
        "SELECT new_values FROM audit_logs
         WHERE id > :baseline AND action = 'IMPERSONATE_AUTO_STOP'
         ORDER BY id DESC LIMIT 1"
    );
    $autoStop->execute(['baseline' => $auditBaseline]);
    $autoStopValues = json_decode((string) $autoStop->fetchColumn(), true) ?: [];
    assertImpersonation(($autoStopValues['reason'] ?? '') === 'impersonation_tenant_inactive', 'Auto-stop sem motivo correto.');
    assertImpersonation(
        ($autoStopValues['correlation_id'] ?? '') === ($runtimeContext['correlation_id'] ?? ''),
        'Auto-stop perdeu correlação com o início.'
    );

    $denied = $pdo->prepare(
        "SELECT COUNT(*) FROM audit_logs
         WHERE id > :baseline AND action = 'IMPERSONATE_DENIED'"
    );
    $denied->execute(['baseline' => $auditBaseline]);
    assertImpersonation((int) $denied->fetchColumn() >= 4, 'Recusas sem eventos duráveis suficientes.');

    $controllerSource = (string) file_get_contents(BASE_PATH . '/app/Controllers/ShzAdminController.php');
    assertImpersonation(
        substr_count($controllerSource, '$this->activateImpersonation(') >= 2,
        'Endpoint dedicado e quick-action não compartilham a implementação.'
    );
    assertImpersonation(
        strpos($controllerSource, "!empty(\$_SESSION['is_impersonating'])") !== false,
        'Handler não rejeita transição aninhada.'
    );
    assertImpersonation(
        strpos($controllerSource, "\$_SESSION['impersonation_original'] ?? []") === false,
        'Encerramento ainda confia no snapshot de origem.'
    );
    assertImpersonation(
        strpos($controllerSource, '|| !Session::regenerate()') !== false,
        'Encerramento promove identidade global sem confirmar rotação.'
    );
    $layoutSource = (string) file_get_contents(BASE_PATH . '/views/layouts/main.php');
    assertImpersonation(
        strpos($layoutSource, 'if (status === 401)') !== false
        && strpos($layoutSource, "payload.data?.redirect || '/login/'") !== false,
        'Frontend não encaminha ao login quando a revalidação central encerra a sessão.'
    );
    $tenantView = (string) file_get_contents(BASE_PATH . '/views/pages/shz_tenants.php');
    assertImpersonation(
        strpos($tenantView, 'SindGSupportMode.open') !== false,
        'Lista de tenants não abre a confirmação compartilhada de suporte.'
    );
    $supportModeSource = (string) file_get_contents(BASE_PATH . '/public/assets/js/support_mode.js');
    assertImpersonation(
        strpos($supportModeSource, "result.status === 428") !== false
        && strpos($supportModeSource, "'/auth/recent-auth/'") !== false
        && strpos($supportModeSource, "'/auth/recent-auth/verify/'") !== false,
        'Modal não conduz step-up de senha e segundo fator antes do suporte.'
    );
    assertImpersonation(
        strpos($layoutSource, 'mais de 15 minutos') !== false
        && strpos($layoutSource, '60 minutos') !== false
        && strpos($layoutSource, 'não reduz as 6 horas') !== false,
        'Interface não explica autenticação recente, TTL e preservação do login.'
    );
    $authControllerSource = (string) file_get_contents(BASE_PATH . '/app/Controllers/AuthController.php');
    $routesSource = (string) file_get_contents(BASE_PATH . '/public/index.php');
    assertImpersonation(
        strpos($authControllerSource, "\$_SESSION['pending_recent_auth']") !== false
        && strpos($authControllerSource, "\$_SESSION['recent_auth'] = RecentAuthenticationService::verifiedState") !== false
        && strpos($routesSource, "'/auth/recent-auth'") !== false
        && strpos($routesSource, "'/auth/recent-auth/verify'") !== false,
        'Endpoints de senha/2FA não consolidam a autenticação recente na sessão atual.'
    );
    $openApi = json_decode((string) file_get_contents(BASE_PATH . '/docs/api/openapi.json'), true) ?: [];
    $responses = $openApi['paths']['/admin/shz/impersonate']['post']['responses'] ?? [];
    assertImpersonation(isset($responses['409']), 'OpenAPI não documenta a recusa de nesting com 409.');
    assertImpersonation(isset($responses['428']), 'OpenAPI não documenta a exigência de autenticação recente.');
    assertImpersonation(
        isset($openApi['paths']['/auth/recent-auth']['post'], $openApi['paths']['/auth/recent-auth/verify']['post']),
        'OpenAPI não publica as duas etapas da autenticação recente.'
    );
    $stopDescription = (string) ($openApi['paths']['/admin/shz/stop-impersonate']['post']['responses']['200']['description'] ?? '');
    assertImpersonation(
        strpos($stopDescription, 'já inativo') !== false && strpos($stopDescription, 'novo login') !== false,
        'OpenAPI não documenta idempotência e fallback de login do encerramento.'
    );

    echo "OK: impersonação inicia e encerra por transições canônicas, rotacionadas e auditadas.\n";
} finally {
    if (session_status() === PHP_SESSION_ACTIVE) {
        $_SESSION = [];
        session_destroy();
    }
    if ($actorId > 0) {
        $pdo->prepare('DELETE FROM audit_logs WHERE id > :baseline')->execute(['baseline' => $auditBaseline]);
        $pdo->prepare('DELETE FROM user_permission_overrides WHERE user_id = :id')->execute(['id' => $actorId]);
        $pdo->prepare('DELETE FROM users WHERE id = :id')->execute(['id' => $actorId]);
    }
    if ($tenantIds !== []) {
        $placeholders = implode(',', array_fill(0, count($tenantIds), '?'));
        $pdo->prepare("DELETE FROM tenants WHERE id IN ({$placeholders})")->execute($tenantIds);
    }
}
