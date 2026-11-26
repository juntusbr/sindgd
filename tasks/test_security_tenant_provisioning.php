<?php

declare(strict_types=1);

use App\Core\Database;
use App\Security\CredentialService;
use App\Security\Permissions;
use App\Security\Roles;
use App\Services\AuthEmailOutboxService;
use App\Services\PasswordResetCompletionService;
use App\Services\PrivacyNoticeService;
use App\Services\RecentAuthenticationService;
use App\Services\TenantProvisioningException;
use App\Services\TenantProvisioningService;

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
function assertTenantProvision($condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

/** @param callable(): mixed $operation */
function expectTenantProvisionFailure(
    callable $operation,
    int $status,
    string $reason
): TenantProvisioningException {
    try {
        $operation();
    } catch (TenantProvisioningException $exception) {
        assertTenantProvision($exception->statusCode() === $status, "Status inesperado para {$reason}.");
        assertTenantProvision($exception->reasonCode() === $reason, "Reason code inesperado para {$reason}.");
        return $exception;
    }

    throw new RuntimeException("A operação deveria falhar com {$reason}.");
}

function validProvisioningCnpj(string $seed): string
{
    $base = str_pad(substr(preg_replace('/\D/', '', $seed) ?: '1', 0, 12), 12, '0', STR_PAD_LEFT);
    if (preg_match('/^(.)\1{11}$/', $base) === 1) {
        $base = '123456789012';
    }
    $digit = static function (string $value, array $weights): int {
        $sum = 0;
        foreach ($weights as $index => $weight) {
            $sum += ((int) $value[$index]) * $weight;
        }
        $remainder = $sum % 11;
        return $remainder < 2 ? 0 : 11 - $remainder;
    };
    $first = $digit($base, [5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2]);
    $second = $digit($base . $first, [6, 5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2]);
    return $base . $first . $second;
}

$pdo = Database::getInstance()->getConnection();
$suffix = bin2hex(random_bytes(6));
$auditBaseline = (int) $pdo->query('SELECT COALESCE(MAX(id), 0) FROM audit_logs')->fetchColumn();
$anonymousBaseline = (int) $pdo->query('SELECT COALESCE(MAX(id), 0) FROM anonymous_security_events')->fetchColumn();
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
         WHERE permissions.slug = :slug LIMIT 1'
    );
    $permission->execute([
        'role' => Roles::SUPER_ADMIN,
        'slug' => Permissions::SHZ_TENANTS_CREATE,
    ]);
    $permissionRow = $permission->fetch(PDO::FETCH_ASSOC) ?: [];
    $permissionId = (int) ($permissionRow['id'] ?? 0);
    assertTenantProvision($permissionId > 0, 'Migration não criou shz.tenants.create.');
    assertTenantProvision(($permissionRow['scope'] ?? '') === 'shz', 'Permissão sem escopo SHZ.');
    assertTenantProvision((int) ($permissionRow['is_assignable'] ?? 1) === 0, 'Permissão deveria ser não atribuível pela UI.');
    assertTenantProvision(($permissionRow['role'] ?? '') === Roles::SUPER_ADMIN, 'Superadmin sem grant dedicado.');

    $insertActor = $pdo->prepare(
        'INSERT INTO users (tenant_id, name, email, password, role, status)
         VALUES (NULL, :name, :email, :password, :role, 1)'
    );
    $insertActor->execute([
        'name' => 'Tenant Provision Actor',
        'email' => "security.tenant.provision.actor.{$suffix}@example.test",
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

    $service = new TenantProvisioningService($pdo);
    $cnpj = validProvisioningCnpj((string) random_int(100000000000, 999999999999));
    $subdomain = "security-provision-{$suffix}";
    $adminEmail = "security.tenant.admin.{$suffix}@example.test";
    expectTenantProvisionFailure(
        static fn () => $service->provision(
            $actor,
            'Sindicato Sem Confirmação',
            $cnpj,
            $subdomain,
            'Titular Administrador',
            $adminEmail,
            10,
            100,
            [],
            false,
            $recentAuth,
            false
        ),
        422,
        'provisioning_confirmation_required'
    );
    expectTenantProvisionFailure(
        static fn () => $service->provision(
            $actor,
            'Sindicato Autenticação Antiga',
            $cnpj,
            $subdomain,
            'Titular Administrador',
            $adminEmail,
            10,
            100,
            [],
            false,
            RecentAuthenticationService::verifiedState($actor, time() - 901),
            true
        ),
        428,
        'recent_authentication_required'
    );
    $result = $service->provision(
        $actor,
        '  Sindicato Seguro de Teste  ',
        $cnpj,
        $subdomain,
        '  Titular Administrador  ',
        strtoupper($adminEmail),
        10,
        100,
        ['empresas', 'master_data'],
        false,
        $recentAuth,
        true
    );
    $tenantId = (int) $result['tenant_id'];
    $adminUserId = (int) $result['admin_user_id'];
    $queueId = (int) $result['invitation_queue_id'];
    $tenantIds[] = $tenantId;
    assertTenantProvision($tenantId > 0 && $adminUserId > 0 && $queueId > 0, 'Provisionamento não retornou IDs internos válidos.');
    assertTenantProvision(!array_key_exists('password', $result), 'Resultado interno expôs senha.');

    $tenantRead = $pdo->prepare('SELECT name, cnpj, subdominio, status, features FROM tenants WHERE id = :id');
    $tenantRead->execute(['id' => $tenantId]);
    $tenant = $tenantRead->fetch(PDO::FETCH_ASSOC) ?: [];
    assertTenantProvision(($tenant['name'] ?? '') === 'Sindicato Seguro de Teste', 'Nome do tenant não foi normalizado.');
    assertTenantProvision(($tenant['cnpj'] ?? '') === $cnpj, 'CNPJ persistido incorretamente.');
    assertTenantProvision(($tenant['subdominio'] ?? '') === $subdomain, 'Subdomínio persistido incorretamente.');
    assertTenantProvision((int) ($tenant['status'] ?? 0) === 1, 'Tenant deixou de nascer ativo sob a política aprovada nesta etapa.');

    $adminRead = $pdo->prepare(
        'SELECT tenant_id, name, email, password, role, status, credential_version FROM users WHERE id = :id'
    );
    $adminRead->execute(['id' => $adminUserId]);
    $admin = $adminRead->fetch(PDO::FETCH_ASSOC) ?: [];
    assertTenantProvision((int) ($admin['tenant_id'] ?? 0) === $tenantId, 'Admin sem vínculo ao novo tenant.');
    assertTenantProvision(($admin['name'] ?? '') === 'Titular Administrador', 'Nome do admin não foi normalizado.');
    assertTenantProvision(($admin['email'] ?? '') === $adminEmail, 'E-mail do admin não foi normalizado.');
    assertTenantProvision(($admin['role'] ?? '') === Roles::ADMIN_SINDICATO, 'Papel do admin incorreto.');
    assertTenantProvision((int) ($admin['status'] ?? 1) === 0, 'Admin não nasceu pendente.');

    $tokenRead = $pdo->prepare(
        'SELECT id, token_hash, purpose, issued_by, expires_at > NOW() AS usable, used_at
         FROM user_password_reset_tokens WHERE user_id = :user_id ORDER BY id DESC LIMIT 1'
    );
    $tokenRead->execute(['user_id' => $adminUserId]);
    $token = $tokenRead->fetch(PDO::FETCH_ASSOC) ?: [];
    assertTenantProvision(($token['purpose'] ?? '') === 'tenant_admin_invitation', 'Finalidade do convite incorreta.');
    assertTenantProvision((int) ($token['issued_by'] ?? 0) === $actorId, 'Emissor do convite não registrado.');
    assertTenantProvision((int) ($token['usable'] ?? 0) === 1 && $token['used_at'] === null, 'Convite não nasceu válido/uso único.');

    $queueRead = $pdo->prepare('SELECT * FROM auth_email_outbox WHERE id = :id');
    $queueRead->execute(['id' => $queueId]);
    $queue = $queueRead->fetch(PDO::FETCH_ASSOC) ?: [];
    assertTenantProvision(($queue['kind'] ?? '') === 'tenant_admin_invitation', 'Fila de autenticação com tipo incorreto.');
    assertTenantProvision(($queue['status'] ?? '') === 'pending', 'Convite não foi aceito na fila.');
    assertTenantProvision(strpos((string) ($queue['payload_enc'] ?? ''), $adminEmail) === false, 'Outbox expôs e-mail em claro.');
    $payload = json_decode((new CredentialService())->decrypt((string) $queue['payload_enc']), true) ?: [];
    $plainToken = (string) ($payload['token'] ?? '');
    assertTenantProvision(preg_match('/^[a-f0-9]{64}$/', $plainToken) === 1, 'Convite sem 256 bits.');
    assertTenantProvision(hash_equals((string) ($token['token_hash'] ?? ''), hash('sha256', $plainToken)), 'Hash do convite divergiu.');
    assertTenantProvision(($payload['email'] ?? '') === $adminEmail, 'Destinatário criptografado incorreto.');

    $sent = [];
    $outbox = new AuthEmailOutboxService(
        $pdo,
        new CredentialService(),
        null,
        null,
        static function (string $email, string $name, string $link) use (&$sent): void {
            $sent[] = compact('email', 'name', 'link');
        }
    );
    $delivery = $outbox->processId($queueId);
    assertTenantProvision(($delivery['sent'] ?? 0) === 1 && count($sent) === 1, 'Worker não entregou exatamente um convite.');
    assertTenantProvision(($sent[0]['email'] ?? '') === $adminEmail, 'Worker entregou ao destinatário errado.');
    parse_str((string) parse_url((string) ($sent[0]['link'] ?? ''), PHP_URL_QUERY), $linkQuery);
    assertTenantProvision(($linkQuery['token'] ?? '') === $plainToken, 'Link entregue perdeu o bearer original.');
    $queueRead->execute(['id' => $queueId]);
    $sentQueue = $queueRead->fetch(PDO::FETCH_ASSOC) ?: [];
    assertTenantProvision(($sentQueue['status'] ?? '') === 'sent', 'Outbox não marcou o convite enviado.');
    assertTenantProvision($sentQueue['payload_enc'] === null, 'Outbox não apagou o bearer após envio.');

    $weakFailure = null;
    try {
        (new PasswordResetCompletionService($pdo))->complete($plainToken, 'password1234', 'password1234');
    } catch (Throwable $exception) {
        $weakFailure = $exception;
    }
    assertTenantProvision($weakFailure !== null, 'Política P3 aceitou senha comprometida/fraca.');
    $tokenRead->execute(['user_id' => $adminUserId]);
    $tokenAfterWeakPassword = $tokenRead->fetch(PDO::FETCH_ASSOC) ?: [];
    assertTenantProvision(
        array_key_exists('used_at', $tokenAfterWeakPassword) && $tokenAfterWeakPassword['used_at'] === null,
        'Falha de política consumiu o convite.'
    );
    $adminRead->execute(['id' => $adminUserId]);
    assertTenantProvision((int) (($adminRead->fetch(PDO::FETCH_ASSOC)['status'] ?? 1)) === 0, 'Falha de política ativou a conta.');

    $strongPassword = 'Tn#' . $suffix . 'Aa9!Security';
    $completion = (new PasswordResetCompletionService($pdo))->complete(
        $plainToken,
        $strongPassword,
        $strongPassword
    );
    assertTenantProvision(($completion['invitation_activated'] ?? false) === true, 'Aceite não sinalizou ativação.');
    $adminRead->execute(['id' => $adminUserId]);
    $activated = $adminRead->fetch(PDO::FETCH_ASSOC) ?: [];
    assertTenantProvision((int) ($activated['status'] ?? 0) === 1, 'Titular não ativou a conta.');
    assertTenantProvision(password_verify($strongPassword, (string) ($activated['password'] ?? '')) , 'Senha definida pelo titular não foi persistida.');
    assertTenantProvision((int) ($activated['credential_version'] ?? 0) === 2, 'Ativação não avançou a versão de credencial.');

    $limits = $pdo->prepare('SELECT max_users, max_companies FROM tenant_limits WHERE tenant_id = :id');
    $limits->execute(['id' => $tenantId]);
    $limitRow = $limits->fetch(PDO::FETCH_ASSOC) ?: [];
    assertTenantProvision((int) ($limitRow['max_users'] ?? 0) === 10, 'Limite de usuários não foi provisionado.');
    assertTenantProvision((int) ($limitRow['max_companies'] ?? 0) === 100, 'Limite de empresas não foi provisionado.');
    foreach (['regimes' => 2, 'company_sizes' => 5, 'banks' => 2] as $table => $expected) {
        $count = $pdo->prepare("SELECT COUNT(*) FROM {$table} WHERE tenant_id = :id");
        $count->execute(['id' => $tenantId]);
        assertTenantProvision((int) $count->fetchColumn() === $expected, "Defaults incompletos em {$table}.");
    }

    $unlimitedResult = $service->provision(
        $actor,
        'Sindicato Ilimitado de Teste',
        validProvisioningCnpj((string) random_int(100000000000, 999999999999)),
        "unlimited-{$suffix}",
        'Administrador Ilimitado',
        "unlimited.{$suffix}@example.test",
        null,
        null,
        ['master_data'],
        false,
        $recentAuth,
        true
    );
    $unlimitedTenantId = (int) ($unlimitedResult['tenant_id'] ?? 0);
    $tenantIds[] = $unlimitedTenantId;
    $limits->execute(['id' => $unlimitedTenantId]);
    $unlimitedLimits = $limits->fetch(PDO::FETCH_ASSOC) ?: [];
    assertTenantProvision(
        array_key_exists('max_users', $unlimitedLimits)
        && $unlimitedLimits['max_users'] === null
        && array_key_exists('max_companies', $unlimitedLimits)
        && $unlimitedLimits['max_companies'] === null,
        'P6 deixou de persistir limites NULL como ilimitados.'
    );

    $auditActions = $pdo->prepare('SELECT action, new_values FROM audit_logs WHERE id > :baseline ORDER BY id');
    $auditActions->execute(['baseline' => $auditBaseline]);
    $audits = $auditActions->fetchAll(PDO::FETCH_ASSOC) ?: [];
    $actions = array_column($audits, 'action');
    foreach (['TENANT_PROVISION_REQUESTED', 'TENANT_PROVISION_CREATED', 'TENANT_ADMIN_INVITED'] as $action) {
        assertTenantProvision(in_array($action, $actions, true), "Auditoria obrigatória ausente: {$action}.");
    }
    $serializedAudits = json_encode($audits, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '';
    assertTenantProvision(strpos($serializedAudits, $plainToken) === false, 'Auditoria expôs bearer.');
    assertTenantProvision(strpos($serializedAudits, $strongPassword) === false, 'Auditoria expôs senha.');
    $requestedAudit = null;
    foreach ($audits as $audit) {
        if (($audit['action'] ?? '') === 'TENANT_PROVISION_REQUESTED') {
            $requestedAudit = json_decode((string) ($audit['new_values'] ?? ''), true) ?: [];
            break;
        }
    }
    assertTenantProvision(
        ($requestedAudit['step_up'] ?? '') === 'password_and_two_factor',
        'Auditoria não registrou o step-up efetivo.'
    );
    assertTenantProvision(
        strtotime((string) ($requestedAudit['authentication_recent'] ?? '')) !== false,
        'Auditoria não registrou a autenticação recente efetiva.'
    );
    assertTenantProvision(
        ($requestedAudit['contract_policy'] ?? '') === 'limits_null_unlimited_no_trial'
        && ($requestedAudit['ticket'] ?? '') === 'not_required_current_policy'
        && ($requestedAudit['approver'] ?? '') === 'roadmap_pending',
        'Auditoria não explicita as decisões atuais de P4/P6 e o roadmap.'
    );

    expectTenantProvisionFailure(
        static fn () => $service->provision(
            $actor,
            '<img src=x onerror=alert(1)>',
            validProvisioningCnpj((string) random_int(100000000000, 999999999999)),
            "xss-{$suffix}",
            'Admin Seguro',
            "xss.{$suffix}@example.test",
            10,
            100,
            [],
            false,
            $recentAuth,
            true
        ),
        422,
        'invalid_tenant_name'
    );
    expectTenantProvisionFailure(
        static fn () => $service->provision(
            $actor,
            'Sindicato Subdomínio Inválido',
            validProvisioningCnpj((string) random_int(100000000000, 999999999999)),
            'unsafe"><script',
            'Admin Seguro',
            "subdomain.{$suffix}@example.test",
            10,
            100,
            [],
            false,
            $recentAuth,
            true
        ),
        422,
        'invalid_subdomain'
    );
    expectTenantProvisionFailure(
        static fn () => $service->provision(
            $actor,
            'Sindicato E-mail Inválido',
            validProvisioningCnpj((string) random_int(100000000000, 999999999999)),
            "email-{$suffix}",
            'Admin Seguro',
            "victim@example.test\r\nRCPT TO:<other@example.test>",
            10,
            100,
            [],
            false,
            $recentAuth,
            true
        ),
        422,
        'invalid_admin_email'
    );
    expectTenantProvisionFailure(
        static fn () => $service->provision(
            $actor,
            'Sindicato Impersonado',
            validProvisioningCnpj((string) random_int(100000000000, 999999999999)),
            "impersonated-{$suffix}",
            'Admin Seguro',
            "impersonated.{$suffix}@example.test",
            10,
            100,
            [],
            true,
            $recentAuth,
            true
        ),
        403,
        'provisioning_context_impersonated'
    );

    $pdo->prepare(
        'INSERT INTO user_permission_overrides (user_id, permission_id, is_allowed)
         VALUES (:user_id, :permission_id, 0)'
    )->execute(['user_id' => $actorId, 'permission_id' => $permissionId]);
    expectTenantProvisionFailure(
        static fn () => $service->provision(
            $actor,
            'Sindicato Sem Permissão',
            validProvisioningCnpj((string) random_int(100000000000, 999999999999)),
            "denied-{$suffix}",
            'Admin Seguro',
            "denied.{$suffix}@example.test",
            10,
            100,
            [],
            false,
            $recentAuth,
            true
        ),
        403,
        'provisioning_permission_missing'
    );
    $pdo->prepare('DELETE FROM user_permission_overrides WHERE user_id = :user_id AND permission_id = :permission_id')
        ->execute(['user_id' => $actorId, 'permission_id' => $permissionId]);

    $pdo->prepare('UPDATE users SET status = 0 WHERE id = :id')->execute(['id' => $actorId]);
    expectTenantProvisionFailure(
        static fn () => $service->provision(
            $actor,
            'Sindicato Ator Inativo',
            validProvisioningCnpj((string) random_int(100000000000, 999999999999)),
            "inactive-{$suffix}",
            'Admin Seguro',
            "inactive.{$suffix}@example.test",
            10,
            100,
            [],
            false,
            $recentAuth,
            true
        ),
        403,
        'provisioning_actor_ineligible'
    );
    $pdo->prepare('UPDATE users SET status = 1 WHERE id = :id')->execute(['id' => $actorId]);

    $staleActor = $actor;
    $staleActor['credential_version'] = 999;
    expectTenantProvisionFailure(
        static fn () => $service->provision(
            $staleActor,
            'Sindicato Sessão Antiga',
            validProvisioningCnpj((string) random_int(100000000000, 999999999999)),
            "stale-{$suffix}",
            'Admin Seguro',
            "stale.{$suffix}@example.test",
            10,
            100,
            [],
            false,
            $recentAuth,
            true
        ),
        403,
        'provisioning_actor_ineligible'
    );

    $failedCnpj = validProvisioningCnpj((string) random_int(100000000000, 999999999999));
    $failedSubdomain = "audit-failure-{$suffix}";
    $auditCalls = [];
    $failingAudit = new TenantProvisioningService(
        $pdo,
        null,
        null,
        static function (string $action) use (&$auditCalls): void {
            $auditCalls[] = $action;
            if ($action === 'TENANT_PROVISION_CREATED') {
                throw new RuntimeException('Falha de auditoria simulada.');
            }
        }
    );
    expectTenantProvisionFailure(
        static fn () => $failingAudit->provision(
            $actor,
            'Sindicato Rollback Auditoria',
            $failedCnpj,
            $failedSubdomain,
            'Admin Rollback',
            "audit.failure.{$suffix}@example.test",
            10,
            100,
            [],
            false,
            $recentAuth,
            true
        ),
        500,
        'provisioning_failed'
    );
    assertTenantProvision(in_array('TENANT_PROVISION_CREATED', $auditCalls, true), 'Simulação não alcançou auditoria final.');
    $failedTenant = $pdo->prepare('SELECT COUNT(*) FROM tenants WHERE cnpj = :cnpj OR subdominio = :subdomain');
    $failedTenant->execute(['cnpj' => $failedCnpj, 'subdomain' => $failedSubdomain]);
    assertTenantProvision((int) $failedTenant->fetchColumn() === 0, 'Falha de auditoria deixou tenant parcial.');

    $privacy = new PrivacyNoticeService();
    $rendered = $privacy->renderBody(
        '<p>{tenant_name}</p><a href="jav&#x61;script:alert(2)" onclick="alert(3)">link</a><script>alert(4)</script>',
        ['name' => '<img src=x onerror=alert(1)>'],
        'privacy@example.test',
        'https://example.test/privacidade/'
    );
    assertTenantProvision(strpos($rendered, '<img') === false, 'Token histórico virou HTML no aviso público.');
    assertTenantProvision(strpos($rendered, 'javascript:') === false, 'Sanitizador manteve protocolo executável.');
    assertTenantProvision(strpos($rendered, 'onclick') === false, 'Sanitizador manteve event handler.');
    assertTenantProvision(strpos($rendered, '<script') === false, 'Sanitizador manteve script.');
    assertTenantProvision(strpos($rendered, '&lt;img') !== false, 'Token não foi escapado como texto.');

    $view = (string) file_get_contents(BASE_PATH . '/views/pages/shz_tenants.php');
    assertTenantProvision(strpos($view, 'admin_password') === false, 'Frontend ainda solicita senha do operador.');
    assertTenantProvision(strpos($view, 'tenantsTableBody.innerHTML') === false, 'Tabela ainda usa innerHTML no sink documentado.');
    assertTenantProvision(strpos($view, 'name.textContent = String(tenant.name') !== false, 'Nome do tenant não usa textContent.');
    assertTenantProvision(strpos($view, 'subdomainCell.textContent') !== false, 'Subdomínio não usa textContent.');
    assertTenantProvision(
        strpos($view, 'tenantProvisionConfirmationModal') !== false
        && strpos($view, 'confirmed: true') !== false
        && strpos($view, 'response.status === 428') !== false
        && strpos($view, 'SindGRecentAuthentication.request') !== false
        && strpos($view, 'não reduz nem encerra as 6 horas do login normal') !== false,
        'Frontend não conduz ou explica confirmação e step-up do provisionamento.'
    );

    $controller = (string) file_get_contents(BASE_PATH . '/app/Controllers/ShzAdminController.php');
    assertTenantProvision(strpos($controller, 'new TenantProvisioningService()') !== false, 'Controller não delega ao serviço transacional.');
    assertTenantProvision(strpos($controller, "!empty(\$_SESSION['is_impersonating'])") !== false, 'Controller não encaminha estado de impersonação.');
    assertTenantProvision(
        strpos($controller, "\$_SESSION['recent_auth']") !== false
        && strpos($controller, "(\$payload['confirmed'] ?? null) === true") !== false
        && strpos($controller, "'step_up_required' => true") !== false,
        'Controller não exige confirmação e autenticação recente.'
    );
    assertTenantProvision(
        strpos($controller, '(new AuthEmailOutboxDispatcher())->dispatch($queueId)') !== false,
        'Controller não dispara o worker dedicado após responder.'
    );

    $publicController = (string) file_get_contents(BASE_PATH . '/app/Controllers/PublicController.php');
    assertTenantProvision(strpos($publicController, "script-src 'self' https://cdn.jsdelivr.net") !== false, 'Página pública sem CSP restritiva para scripts inline.');
    $openApi = json_decode((string) file_get_contents(BASE_PATH . '/docs/api/openapi.json'), true) ?: [];
    $schema = $openApi['paths']['/admin/shz/api/sindicatos']['post']['requestBody']['content']['application/json']['schema'] ?? [];
    $required = $schema['required'] ?? [];
    $properties = $schema['properties'] ?? [];
    assertTenantProvision(!in_array('admin_password', $required, true), 'OpenAPI ainda exige admin_password.');
    assertTenantProvision(!array_key_exists('admin_password', $properties), 'OpenAPI ainda publica admin_password.');
    assertTenantProvision(in_array('confirmed', $required, true), 'OpenAPI não exige confirmação explícita.');
    assertTenantProvision(
        isset($openApi['paths']['/admin/shz/api/sindicatos']['post']['responses']['428']),
        'OpenAPI não documenta autenticação recente obrigatória.'
    );

    echo "OK: provisionamento com confirmação, step-up, P6, convite, P3, autorização, XSS, SMTP e auditoria durável.\n";
} finally {
    $pdo->prepare('DELETE FROM audit_logs WHERE id > :baseline')->execute(['baseline' => $auditBaseline]);
    $pdo->prepare('DELETE FROM anonymous_security_events WHERE id > :baseline')->execute(['baseline' => $anonymousBaseline]);
    if ($actorId > 0) {
        $pdo->prepare('DELETE FROM user_permission_overrides WHERE user_id = :id')->execute(['id' => $actorId]);
    }
    foreach ($tenantIds as $tenantId) {
        $pdo->prepare('DELETE FROM users WHERE tenant_id = :tenant_id')->execute(['tenant_id' => $tenantId]);
        $pdo->prepare('DELETE FROM tenants WHERE id = :id')->execute(['id' => $tenantId]);
    }
    if ($actorId > 0) {
        $pdo->prepare('DELETE FROM users WHERE id = :id')->execute(['id' => $actorId]);
    }
}
