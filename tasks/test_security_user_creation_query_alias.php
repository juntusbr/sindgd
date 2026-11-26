<?php

declare(strict_types=1);

$basePath = dirname(__DIR__);
$frontController = file_get_contents($basePath . '/public/index.php') ?: '';
$controller = file_get_contents($basePath . '/app/Controllers/ShzAdminController.php') ?: '';
$view = file_get_contents($basePath . '/views/pages/shz_sindicato_details.php') ?: '';

$route = <<<'PHP'
$router->post('/admin/shz/api/sindicato/usuarios', static fn (): mixed => $shzAdminController->sindicatoCreateUser([]));
PHP;

if (!str_contains($frontController, $route)) {
    throw new RuntimeException('O alias por query não está registrado no handler consolidado.');
}

if (!str_contains($controller, "path: '/admin/shz/api/sindicato/usuarios'")) {
    throw new RuntimeException('O contrato OpenAPI do alias por query está ausente.');
}

$submitStart = strpos($view, "document.getElementById('tenantUserForm').addEventListener");
$submitEnd = strpos($view, "document.querySelectorAll('.js-quick-action')", $submitStart ?: 0);
$submitBlock = substr($view, (int) $submitStart, ($submitEnd ?: strlen($view)) - (int) $submitStart);

if (!str_contains($submitBlock, '/admin/shz/api/sindicato/usuarios/?id=${tenantId}')) {
    throw new RuntimeException('O frontend não consome o alias por query esperado.');
}

if (str_contains($submitBlock, 'new_password') || str_contains($submitBlock, 'tenantUserPasswordModal.show')) {
    throw new RuntimeException('O fluxo de criação pelo alias ainda expõe senha no DOM.');
}

if (!str_contains($view, 'o titular recebe um convite de uso único')) {
    throw new RuntimeException('A interface ainda orienta o operador a compartilhar senha provisória.');
}

if (!str_contains($view, "tenantGeneratedPasswordField.value = '';")) {
    throw new RuntimeException('O modal compartilhado não limpa o segredo ao fechar.');
}

require __DIR__ . '/test_security_user_creation.php';

echo "OK: alias por query, frontend de convite e limpeza do DOM ligados ao serviço consolidado.\n";
