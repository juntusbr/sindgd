<?php

declare(strict_types=1);

$basePath = dirname(__DIR__);
$frontController = file_get_contents($basePath . '/public/index.php') ?: '';
$controller = file_get_contents($basePath . '/app/Controllers/UserController.php') ?: '';
$service = file_get_contents($basePath . '/app/Services/CredentialResetService.php') ?: '';
$view = file_get_contents($basePath . '/views/pages/users.php') ?: '';
$resetClient = file_get_contents($basePath . '/public/assets/js/credential_reset.js') ?: '';

$queryRoute = <<<'PHP'
$router->post('/admin/shz/api/users/reset-password', static fn (): mixed => $userController->masterResetPassword([]));
PHP;

if (!str_contains($frontController, $queryRoute)) {
    throw new RuntimeException('O alias global por query não está registrado no handler consolidado.');
}

if (!str_contains($controller, "path: '/admin/shz/api/users/reset-password'")) {
    throw new RuntimeException('O contrato OpenAPI do alias global por query está ausente.');
}

$handlerStart = strpos($controller, 'public function masterResetPassword');
$handlerEnd = strpos($controller, 'private function resolveUserId', $handlerStart ?: 0);
$handler = substr($controller, (int) $handlerStart, ($handlerEnd ?: strlen($controller)) - (int) $handlerStart);

foreach ([
    'requestGlobalReset',
    'resolveUserId($params)',
    "header('Cache-Control: no-store, private')",
    "\$_SESSION['recent_auth']",
    '$confirmed',
    "'step_up_required' => true",
] as $required) {
    if (!str_contains($handler, $required)) {
        throw new RuntimeException("O alias global não preserva a proteção compartilhada: {$required}.");
    }
}

if (str_contains($handler, 'new_password') || str_contains($handler, 'password_hash(')) {
    throw new RuntimeException('O alias global ainda implementa ou devolve senha provisória.');
}

$resolverStart = strpos($controller, 'private function resolveUserId');
$resolverEnd = strpos($controller, 'private function findUserById', $resolverStart ?: 0);
$resolver = substr($controller, (int) $resolverStart, ($resolverEnd ?: strlen($controller)) - (int) $resolverStart);
if (!str_contains($resolver, "\$_GET['id']")) {
    throw new RuntimeException('O adaptador do alias não resolve o id da query string.');
}

$resetStart = strpos($view, "document.querySelectorAll('.js-action-reset-password')");
$resetEnd = strpos($view, "document.querySelectorAll('.js-action-block')", $resetStart ?: 0);
$resetBlock = substr($view, (int) $resetStart, ($resetEnd ?: strlen($view)) - (int) $resetStart);

if (
    !str_contains($resetBlock, 'SindGCredentialReset.request')
    || !str_contains($resetBlock, '${usersApiBase}${userId}/reset-password/')
) {
    throw new RuntimeException('A tela master não usa a rota canônica e a confirmação compartilhada.');
}

if (str_contains($resetBlock, 'new_password') || str_contains($view, 'passwordResultModal')) {
    throw new RuntimeException('O consumidor global ainda expõe senha no DOM.');
}

foreach ([
    "'global_context_impersonated'",
    "'missing_global_reset_permission'",
    "'GLOBAL_CREDENTIAL_RESET_DENIED'",
    "Logger::write('Credential reset security audit unavailable'",
] as $required) {
    if (!str_contains($service, $required)) {
        throw new RuntimeException("O serviço compartilhado não contém a salvaguarda: {$required}.");
    }
}

foreach (['JSON.stringify({confirmed: true})', 'response.status === 428', 'SindGRecentAuthentication.request'] as $required) {
    if (!str_contains($resetClient, $required)) {
        throw new RuntimeException("O cliente compartilhado não preserva confirmação e step-up: {$required}.");
    }
}

$openApi = json_decode((string) file_get_contents($basePath . '/docs/api/openapi.json'), true) ?: [];
$aliasOperation = $openApi['paths']['/admin/shz/api/users/reset-password']['post'] ?? [];
if (
    !isset($aliasOperation['responses']['422'], $aliasOperation['responses']['428'])
    || !in_array(
        'confirmed',
        $aliasOperation['requestBody']['content']['application/json']['schema']['required'] ?? [],
        true
    )
) {
    throw new RuntimeException('O OpenAPI do alias não exige confirmação nem documenta autorreset/step-up.');
}

require __DIR__ . '/test_security_global_credential_reset.php';

echo "OK: alias global preservado, OpenAPI, no-store, rota canônica e confirmação compartilhada validados.\n";
