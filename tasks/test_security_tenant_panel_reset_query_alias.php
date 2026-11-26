<?php

declare(strict_types=1);

$basePath = dirname(__DIR__);
$frontController = file_get_contents($basePath . '/public/index.php') ?: '';
$controller = file_get_contents($basePath . '/app/Controllers/UserController.php') ?: '';
$usersView = file_get_contents($basePath . '/views/pages/users.php') ?: '';
$institutionalView = file_get_contents($basePath . '/views/pages/institucional/index.php') ?: '';

$queryRoute = <<<'PHP'
$router->post('/api/users/reset-password', static fn (): mixed => $userController->resetPassword([]));
PHP;

if (!str_contains($frontController, $queryRoute)) {
    throw new RuntimeException('O alias por query não está registrado no handler consolidado.');
}

if (!str_contains($controller, "path: '/api/users/reset-password'")) {
    throw new RuntimeException('O contrato OpenAPI do alias por query está ausente.');
}

$handlerStart = strpos($controller, 'public function resetPassword');
$handlerEnd = strpos($controller, '#[OA\\Get(', $handlerStart ?: 0);
$handler = substr($controller, (int) $handlerStart, ($handlerEnd ?: strlen($controller)) - (int) $handlerStart);

if (
    !str_contains($handler, 'requestPanelReset')
    || !str_contains($handler, "\$_SESSION['recent_auth']")
    || !str_contains($handler, '$confirmed')
    || str_contains($handler, 'new_password')
) {
    throw new RuntimeException('O alias não converge no reset seguro sem senha em claro.');
}

$usersResetStart = strpos($usersView, "document.querySelectorAll('.js-action-reset-password')");
$usersResetEnd = strpos($usersView, "document.querySelectorAll('.js-action-block')", $usersResetStart ?: 0);
$usersResetBlock = substr($usersView, (int) $usersResetStart, ($usersResetEnd ?: strlen($usersView)) - (int) $usersResetStart);

if (!str_contains($usersResetBlock, '${usersApiBase}${userId}/reset-password/')) {
    throw new RuntimeException('A tela de usuários não consome a rota canônica consolidada.');
}

if (str_contains($usersResetBlock, 'new_password')) {
    throw new RuntimeException('A tela compartilhada ainda mantém compatibilidade com senha provisória.');
}

$institutionalStart = strpos($institutionalView, "document.querySelectorAll('.js-action-reset-password')");
$institutionalEnd = strpos($institutionalView, "document.querySelectorAll('.js-action-block')", $institutionalStart ?: 0);
$institutionalBlock = substr(
    $institutionalView,
    (int) $institutionalStart,
    ($institutionalEnd ?: strlen($institutionalView)) - (int) $institutionalStart
);

if (!str_contains($institutionalBlock, '${usersApiBase}${userId}/reset-password/')) {
    throw new RuntimeException('A tela institucional não consome a rota canônica consolidada.');
}

if (!str_contains($usersResetBlock, 'SindGCredentialReset.request')) {
    throw new RuntimeException('A tela de usuários não usa a confirmação compartilhada.');
}

if (!str_contains($institutionalBlock, 'SindGCredentialReset.request')) {
    throw new RuntimeException('A tela institucional não usa a confirmação compartilhada.');
}

if (str_contains($institutionalBlock, 'new_password') || str_contains($institutionalBlock, 'passwordResultModal.show')) {
    throw new RuntimeException('O consumidor tenant do alias ainda expõe senha no DOM.');
}

$openApi = json_decode((string) file_get_contents($basePath . '/docs/api/openapi.json'), true) ?: [];
$aliasOperation = $openApi['paths']['/api/users/reset-password']['post'] ?? [];
if (
    !isset($aliasOperation['responses']['422'], $aliasOperation['responses']['428'])
    || !in_array(
        'confirmed',
        $aliasOperation['requestBody']['content']['application/json']['schema']['required'] ?? [],
        true
    )
) {
    throw new RuntimeException('O contrato do alias não exige confirmação nem documenta o step-up.');
}

require __DIR__ . '/test_security_tenant_panel_reset.php';

echo "OK: alias preservado no handler; consumidores tenant usam rota canônica, confirmação e step-up compartilhados.\n";
