<?php

declare(strict_types=1);

define('BASE_PATH', dirname(__DIR__));
require BASE_PATH . '/vendor/autoload.php';

/** @param mixed $condition */
function assertTenantPanelCreation($condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$frontController = file_get_contents(BASE_PATH . '/public/index.php') ?: '';
assertTenantPanelCreation(
    str_contains($frontController, '$router->post(\'/api/users\', [$userController, \'store\']);'),
    'A rota POST /api/users não aponta para UserController::store.'
);

$controller = file_get_contents(BASE_PATH . '/app/Controllers/UserController.php') ?: '';
$handlerStart = strpos($controller, 'public function store(): void');
$handlerEnd = strpos($controller, '#[OA\\Put(', $handlerStart ?: 0);
assertTenantPanelCreation($handlerStart !== false && $handlerEnd !== false, 'Handler POST /api/users não localizado.');
$handler = substr($controller, (int) $handlerStart, (int) $handlerEnd - (int) $handlerStart);

assertTenantPanelCreation(
    str_contains($handler, 'new UserCreationService()') && str_contains($handler, 'createTenantUser('),
    'O endpoint não delega ao serviço compartilhado de criação.'
);
assertTenantPanelCreation(
    !str_contains($handler, 'new User(') && !str_contains($handler, 'hasReachedUserLimit('),
    'O endpoint ainda mantém persistência ou verificação de licença duplicada no controller.'
);
assertTenantPanelCreation(
    !str_contains($handler, "['password']") && !str_contains($handler, 'E-mail já cadastrado.'),
    'O endpoint ainda aceita senha do operador ou revela duplicidade de e-mail.'
);
assertTenantPanelCreation(
    !str_contains($handler, 'requirePermission(Permissions::USERS_CREATE'),
    'O preguard de permissão da sessão impede que toda decisão seja revalidada/auditada pelo serviço.'
);
assertTenantPanelCreation(
    !str_contains($handler, "if (\$tenantId <= 0)")
    && str_contains($handler, "\$tenantId <= 0 ? 422"),
    'Tenant ausente ainda é recusado antes da auditoria semântica do serviço.'
);
assertTenantPanelCreation(
    str_contains($handler, "\$_SESSION['impersonation']['tenant_id']")
    && str_contains($handler, '$effectiveTenantId'),
    'O adaptador não preserva a fronteira do tenant durante impersonação.'
);
assertTenantPanelCreation(
    str_contains($handler, "header('Retry-After: '")
    && str_contains($handler, '$exception->statusCode()'),
    'O adaptador não traduz rate limit/status do serviço.'
);

$openApiStart = strrpos(substr($controller, 0, (int) $handlerStart), '#[OA\\Post(');
$openApi = $openApiStart === false
    ? ''
    : substr($controller, $openApiStart, (int) $handlerStart - $openApiStart);
assertTenantPanelCreation(
    str_contains($openApi, "required: ['name', 'email']")
    && !str_contains($openApi, "property: 'password'")
    && str_contains($openApi, "property: 'invitation_expires_at'"),
    'O contrato OpenAPI ainda exige senha ou não documenta o convite.'
);
foreach ([429, 503] as $status) {
    assertTenantPanelCreation(
        str_contains($openApi, "response: {$status}"),
        "Resposta {$status} ausente do contrato OpenAPI."
    );
}

foreach (['views/pages/users.php', 'views/pages/institucional/index.php'] as $relativeView) {
    $view = file_get_contents(BASE_PATH . '/' . $relativeView) ?: '';
    $modalStart = strpos($view, 'id="userModal"');
    $modalEnd = strpos($view, '</form>', $modalStart ?: 0);
    assertTenantPanelCreation($modalStart !== false && $modalEnd !== false, "Modal de usuário ausente em {$relativeView}.");
    $modal = substr($view, (int) $modalStart, (int) $modalEnd - (int) $modalStart);

    assertTenantPanelCreation(
        !str_contains($modal, 'name="password"')
        && str_contains($modal, 'convite de uso único e curta duração'),
        "O formulário {$relativeView} ainda solicita senha ou não orienta sobre o convite."
    );
    assertTenantPanelCreation(
        str_contains($view, 'delete payload.password;'),
        "O consumidor {$relativeView} não remove defensivamente senha do payload."
    );
    assertTenantPanelCreation(
        str_contains($view, "credential_state === 'pending_invitation'")
        && str_contains($view, "credential_state === 'expired_invitation'"),
        "O consumidor {$relativeView} não apresenta os estados duráveis de convite."
    );
}

$pendingState = \App\Security\UserCredentialState::enrich([
    'status' => 1,
    'credential_activated_at' => null,
    'invitation_expires_at' => date('Y-m-d H:i:s', time() + 3600),
]);
assertTenantPanelCreation(
    ($pendingState['credential_state'] ?? '') === 'pending_invitation'
    && ($pendingState['invitation_pending'] ?? false) === true,
    'Conta sem primeira senha não foi classificada como convite pendente.'
);
$expiredState = \App\Security\UserCredentialState::enrich([
    'status' => 1,
    'credential_activated_at' => null,
    'invitation_expires_at' => date('Y-m-d H:i:s', time() - 3600),
]);
assertTenantPanelCreation(
    ($expiredState['credential_state'] ?? '') === 'expired_invitation',
    'Conta sem primeira senha e token vencido não foi classificada como convite expirado.'
);
$activeState = \App\Security\UserCredentialState::enrich([
    'status' => 1,
    'credential_activated_at' => date('Y-m-d H:i:s'),
    'invitation_expires_at' => null,
]);
assertTenantPanelCreation(
    ($activeState['credential_state'] ?? '') === 'active'
    && ($activeState['invitation_pending'] ?? true) === false,
    'Conta que definiu a primeira senha não saiu do estado Convite.'
);

$service = file_get_contents(BASE_PATH . '/app/Services/UserCreationService.php') ?: '';
$tenantMethodStart = strpos($service, 'public function createTenantUser(');
$tenantMethodEnd = strpos($service, 'public function createGlobalUser(', $tenantMethodStart ?: 0);
assertTenantPanelCreation(
    $tenantMethodStart !== false && $tenantMethodEnd !== false,
    'Caso de uso tenant não localizado no serviço compartilhado.'
);
$tenantMethod = substr($service, (int) $tenantMethodStart, (int) $tenantMethodEnd - (int) $tenantMethodStart);
foreach ([
    'beginTransaction()',
    'revalidatedActor(',
    'lockedActiveTenant(',
    'effectivePermissions(',
    'assertTenantScope(',
    'assertLicenseAvailable(',
    "'TENANT_USER_CREATE_REQUESTED'",
    "'TENANT_USER_CREATED'",
    'PasswordResetPurpose::USER_INVITATION',
] as $requiredFragment) {
    assertTenantPanelCreation(
        str_contains($tenantMethod, $requiredFragment),
        "Controle compartilhado ausente no caso de uso: {$requiredFragment}."
    );
}
assertTenantPanelCreation(
    str_contains($service, 'FOR UPDATE')
    && str_contains($service, 'INSERT INTO tenant_limits')
    && str_contains($service, 'ON DUPLICATE KEY UPDATE tenant_id = VALUES(tenant_id)')
    && str_contains($service, '$maxUsers === null')
    && str_contains($service, "'TENANT_LIMITS_DEFAULTED_UNLIMITED'"),
    'A licença não está serializada ou a política P6 não materializa limite ausente como ilimitado.'
);
assertTenantPanelCreation(
    str_contains($service, 'FILTER_VALIDATE_EMAIL')
    && str_contains($service, "preg_match('/[\\x00-\\x1F\\x7F]/', \$email)"),
    'A validação central de e-mail não rejeita sintaxe/controles.'
);
assertTenantPanelCreation(
    str_contains($tenantMethod, 'assertGlobalEmailAvailable($email)')
    && str_contains($service, 'Não foi possível criar usuário com os dados informados.')
    && str_contains($service, "'TENANT_USER_CREATE_DENIED'"),
    'Conflito de identidade ou recusas deixaram de usar resposta/auditoria uniforme.'
);

$smtp = file_get_contents(BASE_PATH . '/app/Services/SmtpMailerService.php') ?: '';
assertTenantPanelCreation(
    str_contains($smtp, 'private function assertEmailAddress(')
    && str_contains($smtp, 'FILTER_VALIDATE_EMAIL')
    && str_contains($smtp, "preg_match('/[\\r\\n\\x00]/', \$value)"),
    'O limite SMTP não repete a validação defensiva de endereço/cabeçalho.'
);

$completion = file_get_contents(BASE_PATH . '/app/Services/PasswordResetCompletionService.php') ?: '';
assertTenantPanelCreation(
    str_contains($completion, 'PasswordResetPurpose::USER_INVITATION')
    && str_contains($completion, '$this->passwordPolicy->assertAcceptable('),
    'O aceite do convite não está ligado à política central P3.'
);

echo "OK: POST /api/users usa criação compartilhada, convite sem senha e contrato/consumidores compatíveis.\n";
