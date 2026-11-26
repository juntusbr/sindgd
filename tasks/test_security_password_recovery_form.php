<?php

declare(strict_types=1);

define('BASE_PATH', dirname(__DIR__));

/** @param mixed $condition */
function assertPasswordRecoveryForm($condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$title = 'Recuperar senha';
ob_start();
require BASE_PATH . '/views/auth/recuperar_senha.php';
$rendered = (string) ob_get_clean();
$view = (string) file_get_contents(BASE_PATH . '/views/auth/recuperar_senha.php');
$client = (string) file_get_contents(BASE_PATH . '/public/assets/js/password_recovery.js');
$controller = (string) file_get_contents(BASE_PATH . '/app/Controllers/AuthController.php');

assertPasswordRecoveryForm(!str_contains($view, 'cdn.jsdelivr.net'), 'Página ainda carrega o CDN documentado.');
assertPasswordRecoveryForm(!preg_match('/https?:\/\//i', $view), 'Página ainda referencia origem externa.');
assertPasswordRecoveryForm(
    preg_match('/<script(?![^>]*\bsrc=)[^>]*>/i', $view) !== 1,
    'Página ainda contém JavaScript inline.'
);
assertPasswordRecoveryForm(!str_contains($view, 'style='), 'Página ainda contém estilo inline incompatível com a CSP.');
assertPasswordRecoveryForm(
    str_contains($view, 'src="/assets/js/password_recovery.js"'),
    'Página não carrega o cliente local.'
);
assertPasswordRecoveryForm(
    str_contains($view, 'href="/assets/css/auth_sensitive.css"'),
    'Página não carrega o CSS local sensível.'
);
assertPasswordRecoveryForm(
    str_contains($view, '<form class="login-clean-card" id="passwordRecoveryForm"'),
    'Coleta de e-mail não usa formulário semântico.'
);
assertPasswordRecoveryForm(str_contains($view, 'name="email"'), 'Campo não possui nome semântico.');
assertPasswordRecoveryForm(
    str_contains($view, 'autocomplete="username"'),
    'Campo não declara a identidade para autofill.'
);
assertPasswordRecoveryForm(str_contains($view, 'type="submit"'), 'Formulário não possui submit semântico.');
assertPasswordRecoveryForm(str_contains($rendered, 'passwordRecoveryForm'), 'Renderização perdeu o formulário.');

assertPasswordRecoveryForm(
    str_contains($client, "form.addEventListener('submit'"),
    'Cliente não trata o submit do formulário.'
);
assertPasswordRecoveryForm(str_contains($client, "emailInput.value = ''"), 'Cliente não limpa o e-mail.');
assertPasswordRecoveryForm(str_contains($client, 'form.remove()'), 'Nó com e-mail não é removido do DOM.');
assertPasswordRecoveryForm(!str_contains($client, 'innerHTML'), 'Cliente usa sink HTML desnecessário.');
assertPasswordRecoveryForm(!str_contains($client, 'localStorage'), 'Cliente persiste e-mail em localStorage.');
assertPasswordRecoveryForm(!str_contains($client, 'sessionStorage'), 'Cliente persiste e-mail em sessionStorage.');
assertPasswordRecoveryForm(str_contains($client, 'response.status === 429'), 'Cliente perdeu o cooldown do POST.');
assertPasswordRecoveryForm(
    str_contains($client, "response.headers.get('Retry-After')"),
    'Cliente não respeita Retry-After.'
);

$forgotStart = strpos($controller, 'public function forgotPasswordForm');
$forgotEnd = strpos($controller, '#[OA\\Post(', $forgotStart ?: 0);
$forgotHandler = substr($controller, (int) $forgotStart, ($forgotEnd ?: strlen($controller)) - (int) $forgotStart);
assertPasswordRecoveryForm(
    str_contains($forgotHandler, '$this->authSensitivePageHeaders();'),
    'GET não aplica o emissor comum de headers sensíveis.'
);
assertPasswordRecoveryForm(str_contains($controller, "default-src 'none'"), 'CSP não fecha a origem padrão.');
assertPasswordRecoveryForm(str_contains($controller, "script-src 'self'"), 'CSP não restringe scripts à origem.');
assertPasswordRecoveryForm(!str_contains($controller, "script-src 'self' 'unsafe-inline'"), 'CSP permite script inline.');
assertPasswordRecoveryForm(str_contains($controller, "frame-ancestors 'none'"), 'CSP não bloqueia framing.');
assertPasswordRecoveryForm(str_contains($controller, "header('X-Frame-Options: DENY')"), 'Header legado anti-framing ausente.');

echo "OK: recuperação usa assets locais, CSP/anti-framing, formulário semântico e remove o e-mail do DOM.\n";
