<?php

declare(strict_types=1);

use App\Controllers\Controller;
use App\Core\Session;

define('BASE_PATH', dirname(__DIR__));
require BASE_PATH . '/vendor/autoload.php';

/** @param mixed $condition */
function assertLogoutSecurity($condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$routes = (string) file_get_contents(BASE_PATH . '/public/index.php');
$controller = (string) file_get_contents(BASE_PATH . '/app/Controllers/AuthController.php');
$controllerBase = (string) file_get_contents(BASE_PATH . '/app/Controllers/Controller.php');
$sessionSource = (string) file_get_contents(BASE_PATH . '/app/Core/Session.php');
$layout = (string) file_get_contents(BASE_PATH . '/views/layouts/main.php');

assertLogoutSecurity(
    strpos($routes, "\$router->post('/logout', [\$authController, 'logout']);") !== false,
    'Logout não está registrado como POST.'
);
assertLogoutSecurity(
    strpos($routes, "\$router->get('/logout', [\$authController, 'logout']);") === false,
    'Rota GET de logout continua ativa.'
);
assertLogoutSecurity(
    strpos($routes, "rtrim(\$requestPath, '/') === '/logout'") !== false,
    'Logger operacional ainda pode registrar o corpo com token CSRF do logout.'
);
assertLogoutSecurity(
    strpos($controller, "#[OA\\Post(\n        path: '/logout'") !== false,
    'Contrato OpenAPI em atributo não declara POST /logout.'
);
assertLogoutSecurity(
    strpos($controller, '$user = $this->requireUser();') !== false,
    'Logout não exige sessão autenticada e CSRF.'
);
assertLogoutSecurity(
    strpos($controller, 'Session::destroy(true)') !== false
    && strpos($controller, 'http_response_code(303)') !== false,
    'Logout não expira o cookie ou não usa redirect pós-POST.'
);
assertLogoutSecurity(
    strpos($controllerBase, "\$_POST['_csrf_token']") !== false,
    'Validador CSRF não aceita token de formulário.'
);
assertLogoutSecurity(
    strpos($layout, '<form method="post" action="<?= htmlspecialchars($url(\'/logout/\')) ?>"') !== false
    && strpos($layout, 'name="_csrf_token"') !== false
    && strpos($layout, 'type="submit"') !== false,
    'Controle de logout não é formulário POST com token CSRF.'
);
assertLogoutSecurity(
    strpos($layout, '<a class="dropdown-item text-danger d-flex align-items-center gap-2" href="<?= htmlspecialchars($url(\'/logout/\')) ?>"') === false,
    'Link GET navegável de logout ainda existe.'
);
foreach (['session_get_cookie_params()', 'session_name()', "'expires' => time() - 42000", "'path' =>", "'domain' =>", "'secure' =>", "'httponly' =>", "'samesite' =>"] as $required) {
    assertLogoutSecurity(strpos($sessionSource, $required) !== false, "Expiração de cookie incompleta: {$required}.");
}

$csrfController = new class extends Controller {
};
$csrfMethod = new ReflectionMethod(Controller::class, 'csrfTokenValid');
$csrfMethod->setAccessible(true);

session_save_path(sys_get_temp_dir());
session_id('logout-csrf-' . bin2hex(random_bytes(6)));
session_start();
$_SESSION['csrf_token'] = bin2hex(random_bytes(32));
$_SERVER['REQUEST_METHOD'] = 'POST';
unset($_SERVER['HTTP_X_CSRF_TOKEN']);
$_POST = ['_csrf_token' => $_SESSION['csrf_token']];
assertLogoutSecurity($csrfMethod->invoke($csrfController) === true, 'Token CSRF válido do formulário foi recusado.');
$_POST['_csrf_token'] = str_repeat('0', 64);
assertLogoutSecurity($csrfMethod->invoke($csrfController) === false, 'Token CSRF inválido do formulário foi aceito.');
$_SERVER['HTTP_X_CSRF_TOKEN'] = str_repeat('1', 64);
$_POST['_csrf_token'] = $_SESSION['csrf_token'];
assertLogoutSecurity($csrfMethod->invoke($csrfController) === false, 'Header CSRF inválido foi sobreposto pelo formulário.');
$_SESSION = [];
session_destroy();

unset($_SERVER['HTTP_X_CSRF_TOKEN']);
$_POST = [];
session_name('SINDGLOGOUTTEST');
session_set_cookie_params([
    'lifetime' => 3600,
    'path' => '/',
    'domain' => '',
    'secure' => true,
    'httponly' => true,
    'samesite' => 'Lax',
]);
$sessionId = 'logout-destroy-' . bin2hex(random_bytes(6));
session_id($sessionId);
session_start();
$_SESSION = [
    'tenant_id' => 13,
    'user' => ['id' => 999999],
    'csrf_token' => bin2hex(random_bytes(32)),
];
$paramsBeforeDestroy = session_get_cookie_params();
assertLogoutSecurity(Session::destroy(true) === true, 'Remoção do cookie ou destruição da sessão retornou falha.');
assertLogoutSecurity(session_status() === PHP_SESSION_NONE, 'Sessão permaneceu ativa após logout.');
assertLogoutSecurity($_SESSION === [], 'Dados autenticados sobreviveram ao logout.');
assertLogoutSecurity(
    $paramsBeforeDestroy['path'] === '/'
    && $paramsBeforeDestroy['domain'] === ''
    && $paramsBeforeDestroy['secure'] === true
    && $paramsBeforeDestroy['httponly'] === true
    && $paramsBeforeDestroy['samesite'] === 'Lax',
    'Parâmetros usados no teste não reproduzem os atributos do cookie.'
);

$openApi = json_decode((string) file_get_contents(BASE_PATH . '/docs/api/openapi.json'), true) ?: [];
$logoutPath = $openApi['paths']['/logout'] ?? [];
assertLogoutSecurity(isset($logoutPath['post']) && !isset($logoutPath['get']), 'OpenAPI não contém exclusivamente POST /logout.');
assertLogoutSecurity(isset($logoutPath['post']['responses']['303']), 'OpenAPI não documenta redirect 303 do logout.');
assertLogoutSecurity(isset($logoutPath['post']['responses']['403']), 'OpenAPI não documenta recusa CSRF do logout.');

echo "OK: logout exige POST/CSRF, expira cookie com atributos equivalentes e destrói a sessão.\n";
