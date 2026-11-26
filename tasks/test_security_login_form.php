<?php

declare(strict_types=1);

define('BASE_PATH', dirname(__DIR__));

/** @param mixed $condition */
function assertLoginForm($condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$originalGet = $_GET;
$originalHost = $_SERVER['HTTP_HOST'] ?? null;
$_GET = [];
$_SERVER['HTTP_HOST'] = 'localhost';
$title = 'Entrar';
ob_start();
require BASE_PATH . '/views/auth/login.php';
$rendered = (string) ob_get_clean();
$_GET = $originalGet;
if ($originalHost === null) {
    unset($_SERVER['HTTP_HOST']);
} else {
    $_SERVER['HTTP_HOST'] = $originalHost;
}

$view = (string) file_get_contents(BASE_PATH . '/views/auth/login.php');
$client = (string) file_get_contents(BASE_PATH . '/public/assets/js/login.js');
$controller = (string) file_get_contents(BASE_PATH . '/app/Controllers/AuthController.php');
$sharedStyle = (string) file_get_contents(BASE_PATH . '/public/assets/css/style.css');

assertLoginForm(!str_contains($view, 'cdn.jsdelivr.net'), 'Página ainda carrega o CDN documentado.');
assertLoginForm(
    preg_match('/(?:src|href)="https?:\/\//i', $view) !== 1,
    'Página ainda carrega asset de origem externa.'
);
assertLoginForm(
    preg_match('/<script(?![^>]*\bsrc=)[^>]*>/i', $view) !== 1,
    'Página ainda contém JavaScript inline.'
);
assertLoginForm(!str_contains($view, 'style='), 'Página ainda contém estilo inline incompatível com a CSP.');
assertLoginForm(str_contains($view, 'href="/assets/css/auth_sensitive.css"'), 'CSS local sensível ausente.');
assertLoginForm(str_contains($view, 'src="/assets/js/login.js"'), 'Cliente local do login ausente.');
assertLoginForm(
    preg_match('/html\[data-bs-theme="dark"\]\s+\.login-clean-brand\s+\.sindg-brand-logo\s+\.sindg-brand-logo-light\s*\{\s*display:\s*none;/s', $sharedStyle) === 1,
    'Card escuro ainda exibe a variante de logo para fundo claro.'
);
assertLoginForm(
    preg_match('/html\[data-bs-theme="dark"\]\s+\.login-clean-brand\s+\.sindg-brand-logo\s+\.sindg-brand-logo-dark\s*\{\s*display:\s*block;/s', $sharedStyle) === 1,
    'Card escuro não exibe a variante de logo apropriada.'
);

assertLoginForm(
    str_contains($view, '<form class="login-clean-card" id="loginForm" action="/auth/login/" method="post">'),
    'Login não usa formulário com action e método semânticos.'
);
assertLoginForm(!str_contains($view, 'autocomplete="off"'), 'Autofill continua desabilitado no login.');
assertLoginForm(
    preg_match('/<input[^>]+name="email"[^>]+autocomplete="username"/i', $view) === 1,
    'Identidade não declara autocomplete=username.'
);
assertLoginForm(
    preg_match('/<input[^>]+name="password"[^>]+autocomplete="current-password"/i', $view) === 1,
    'Senha não declara autocomplete=current-password.'
);
assertLoginForm(!preg_match('/onpaste\s*=|addEventListener\([\'\"]paste/i', $view . $client), 'Cliente bloqueia colagem.');
assertLoginForm(str_contains($rendered, 'autocomplete="username"'), 'Renderização perdeu a semântica de autofill.');

assertLoginForm(str_contains($client, "form.addEventListener('submit'"), 'Cliente não trata o submit semântico.');
assertLoginForm(str_contains($client, "credentials: 'same-origin'"), 'Requisição não explicita credenciais same-origin.');
assertLoginForm(str_contains($client, 'JSON.stringify'), 'Contrato JSON do POST foi perdido.');
assertLoginForm(str_contains($client, 'response.status === 429'), 'Cliente não trata o rate limit do login.');
assertLoginForm(str_contains($client, "response.headers.get('Retry-After')"), 'Cliente não respeita Retry-After.');
assertLoginForm(str_contains($client, 'toastBody.textContent'), 'Toast não usa saída textual segura.');
assertLoginForm(!str_contains($client, 'innerHTML'), 'Cliente usa sink HTML desnecessário.');
assertLoginForm(!str_contains($client, 'bootstrap.'), 'Cliente ainda depende do JavaScript remoto removido.');

$loginStart = strpos($controller, 'public function login(): void');
$loginEnd = strpos($controller, '#[OA\\Post(', $loginStart ?: 0);
$loginHandler = substr($controller, (int) $loginStart, ($loginEnd ?: strlen($controller)) - (int) $loginStart);
assertLoginForm(
    str_contains($loginHandler, '$this->authSensitivePageHeaders();'),
    'GET /login não aplica o emissor comum de headers sensíveis.'
);
assertLoginForm(str_contains($controller, "default-src 'none'"), 'CSP não fecha a origem padrão.');
assertLoginForm(str_contains($controller, "script-src 'self'"), 'CSP não restringe scripts à própria origem.');
assertLoginForm(!str_contains($controller, "script-src 'self' 'unsafe-inline'"), 'CSP permite script inline.');
assertLoginForm(str_contains($controller, "form-action 'self'"), 'CSP não restringe o destino do formulário.');
assertLoginForm(str_contains($controller, "frame-ancestors 'none'"), 'CSP não bloqueia framing.');
assertLoginForm(str_contains($controller, "header('X-Frame-Options: DENY')"), 'Header legado anti-framing ausente.');

echo "OK: login usa assets locais, CSP/anti-framing e autofill semântico.\n";
