<?php

declare(strict_types=1);

$basePath = dirname(__DIR__);
$frontController = file_get_contents($basePath . '/public/index.php') ?: '';
$controller = file_get_contents($basePath . '/app/Controllers/ShzAdminController.php') ?: '';
$view = file_get_contents($basePath . '/views/pages/shz_sindicato_details.php') ?: '';

$queryRoute = <<<'PHP'
$router->post('/admin/shz/api/sindicato/usuario/reset-password', static fn (): mixed => $shzAdminController->sindicatoResetUserPassword([]));
PHP;

if (!str_contains($frontController, $queryRoute)) {
    throw new RuntimeException('O alias SHZ por query não está registrado no handler consolidado.');
}

if (!str_contains($controller, "path: '/admin/shz/api/sindicato/usuario/reset-password'")) {
    throw new RuntimeException('O contrato OpenAPI do alias SHZ por query está ausente.');
}

$handlerStart = strpos($controller, 'public function sindicatoResetUserPassword');
$handlerEnd = strpos($controller, '#[OA\\Get(', $handlerStart ?: 0);
$handler = substr($controller, (int) $handlerStart, ($handlerEnd ?: strlen($controller)) - (int) $handlerStart);

if (
    !str_contains($handler, 'requestTenantReset')
    || !str_contains($handler, "\$_SESSION['recent_auth']")
    || !str_contains($handler, '$confirmed')
    || str_contains($handler, 'new_password')
) {
    throw new RuntimeException('O alias SHZ não converge no reset seguro sem senha em claro.');
}

$detailsStart = strpos($controller, 'public function sindicatoDetails');
$detailsEnd = strpos($controller, '#[OA\\Get(', $detailsStart ?: 0);
$detailsHandler = substr($controller, (int) $detailsStart, ($detailsEnd ?: strlen($controller)) - (int) $detailsStart);

if (!str_contains($detailsHandler, 'canCurrentlyResetTenantUserPassword')) {
    throw new RuntimeException('A tela não recebe a autorização atual da permissão dedicada.');
}

$permissionHelperStart = strpos($controller, 'private function canCurrentlyResetTenantUserPassword');
$permissionHelperEnd = strpos($controller, 'private function nullablePositiveLimit', $permissionHelperStart ?: 0);
$permissionHelper = substr(
    $controller,
    (int) $permissionHelperStart,
    ($permissionHelperEnd ?: strlen($controller)) - (int) $permissionHelperStart
);

foreach (['SELECT role, status FROM users', 'Roles::SUPER_ADMIN', 'Permissions::SHZ_USERS_RESET_PASSWORD', 'resolvedPermissionSlugs'] as $required) {
    if (!str_contains($permissionHelper, $required)) {
        throw new RuntimeException("A autorização visual atual não verifica: {$required}.");
    }
}

$resetStart = strpos($view, "document.querySelectorAll('.js-tenant-user-reset-password')");
$resetEnd = strpos($view, 'function openTenantUserPermissionsEditor', $resetStart ?: 0);
$resetBlock = substr($view, (int) $resetStart, ($resetEnd ?: strlen($view)) - (int) $resetStart);

if (!str_contains($view, 'const canResetTenantUserPassword =')) {
    throw new RuntimeException('A permissão dedicada não foi serializada de forma explícita na tela.');
}

if (!str_contains($view, "canResetTenantUserPassword ? '<button")) {
    throw new RuntimeException('O botão de reset continua visível sem a permissão dedicada.');
}

if (!str_contains($resetBlock, 'sindicato/${tenantId}/usuarios/${Number(target.id)}/reset-password/')) {
    throw new RuntimeException('A tela de detalhes não consome a rota canônica consolidada.');
}

foreach (['submit.disabled = true', 'JSON.stringify({confirmed: true})', 'SindGRecentAuthentication.request', 'submit.disabled = false'] as $required) {
    if (!str_contains($resetBlock, $required)) {
        throw new RuntimeException("A tela não protege repetição durante a chamada: {$required}.");
    }
}

if (str_contains($resetBlock, 'new_password') || str_contains($resetBlock, 'tenantUserPasswordModal.show')) {
    throw new RuntimeException('O consumidor do alias ainda expõe senha no DOM.');
}

require __DIR__ . '/test_security_tenant_credential_reset.php';

echo "OK: alias SHZ por query preservado no handler consolidado; tela usa rota canônica com confirmação e step-up.\n";
