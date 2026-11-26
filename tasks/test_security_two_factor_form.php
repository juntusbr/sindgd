<?php

declare(strict_types=1);

define('BASE_PATH', dirname(__DIR__));

/** @param mixed $condition */
function assertTwoFactorForm($condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$title = 'Verificação em dois fatores';
ob_start();
require BASE_PATH . '/views/auth/2fa.php';
$rendered = (string) ob_get_clean();

$view = (string) file_get_contents(BASE_PATH . '/views/auth/2fa.php');
$client = (string) file_get_contents(BASE_PATH . '/public/assets/js/two_factor.js');
$controller = (string) file_get_contents(BASE_PATH . '/app/Controllers/AuthController.php');

assertTwoFactorForm(!str_contains($view, 'cdn.jsdelivr.net'), 'Página ainda carrega o CDN documentado.');
assertTwoFactorForm(
    preg_match('/(?:src|href)="https?:\/\//i', $view) !== 1,
    'Página ainda carrega asset de origem externa.'
);
assertTwoFactorForm(
    preg_match('/<script(?![^>]*\bsrc=)[^>]*>/i', $view) !== 1,
    'Página ainda contém JavaScript inline.'
);
assertTwoFactorForm(!str_contains($view, 'style='), 'Página ainda contém estilo inline incompatível com a CSP.');
assertTwoFactorForm(str_contains($view, 'href="/assets/css/auth_sensitive.css"'), 'CSS local sensível ausente.');
assertTwoFactorForm(str_contains($view, 'src="/assets/js/two_factor.js"'), 'Cliente local do segundo fator ausente.');
assertTwoFactorForm(str_contains($rendered, 'autocomplete="one-time-code"'), 'Renderização perdeu o campo OTP.');

assertTwoFactorForm(str_contains($client, "fetch('/auth/2fa/verificar/'"), 'Verificação perdeu seu endpoint.');
assertTwoFactorForm(str_contains($client, "fetch('/auth/2fa/reenviar/'"), 'Reenvio perdeu seu endpoint.');
assertTwoFactorForm(str_contains($client, 'JSON.stringify({code: code})'), 'Verificação perdeu o contrato JSON.');
assertTwoFactorForm(str_contains($client, 'result.status === 401'), 'Sessão inválida não redireciona ao login.');
assertTwoFactorForm(
    str_contains($client, 'data?.cooldown_seconds || 60')
    && str_contains($client, 'data?.retry_after || 60'),
    'Reenvio não usa cooldown/Retry-After devolvidos pelo servidor.'
);
assertTwoFactorForm(str_contains($client, 'toastBody.textContent'), 'Mensagens não usam saída textual segura.');
assertTwoFactorForm(!str_contains($client, 'innerHTML'), 'Cliente usa sink HTML desnecessário.');
assertTwoFactorForm(!str_contains($client, 'bootstrap.'), 'Cliente ainda depende do JavaScript remoto removido.');

$formStart = strpos($controller, 'public function twoFactorForm(): void');
$formEnd = strpos($controller, '#[OA\\Post(', $formStart ?: 0);
$formHandler = substr($controller, (int) $formStart, ($formEnd ?: strlen($controller)) - (int) $formStart);
assertTwoFactorForm(
    str_contains($formHandler, '$this->authSensitivePageHeaders();'),
    'GET /auth/2fa não aplica o emissor comum de headers sensíveis.'
);
assertTwoFactorForm(str_contains($controller, "default-src 'none'"), 'CSP não fecha a origem padrão.');
assertTwoFactorForm(str_contains($controller, "script-src 'self'"), 'CSP não restringe scripts à origem.');
assertTwoFactorForm(!str_contains($controller, "script-src 'self' 'unsafe-inline'"), 'CSP permite script inline.');
assertTwoFactorForm(str_contains($controller, "frame-ancestors 'none'"), 'CSP não bloqueia framing.');
assertTwoFactorForm(str_contains($controller, "header('X-Frame-Options: DENY')"), 'Header legado anti-framing ausente.');

echo "OK: segundo fator usa assets locais, CSP estrita e bloqueio de framing.\n";
