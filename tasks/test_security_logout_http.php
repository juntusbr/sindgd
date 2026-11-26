<?php

declare(strict_types=1);

use App\Core\Database;
use App\Core\Session;

define('BASE_PATH', dirname(__DIR__));

$env = parse_ini_file(BASE_PATH . '/.env', false, INI_SCANNER_RAW) ?: [];
foreach ($env as $key => $value) {
    if (getenv((string) $key) === false) {
        putenv((string) $key . '=' . (string) $value);
    }
}

if ((string) getenv('APP_ENV') !== 'development') {
    throw new RuntimeException('Este teste HTTP só pode rodar com APP_ENV=development.');
}

require BASE_PATH . '/vendor/autoload.php';

/** @param mixed $condition */
function assertLogoutHttp($condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

/** @param array<string, mixed> $user @return array{id: string, csrf: string, file: string, cookie_name: string} */
function createLogoutHttpSession(array $user): array
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }

    // Mesmo comprimento/alfabeto gerado pelo PHP-FPM com strict mode.
    $id = bin2hex(random_bytes(13));
    $csrf = bin2hex(random_bytes(32));
    session_id($id);
    Session::start();
    $_SESSION = [
        'tenant_id' => null,
        'csrf_token' => $csrf,
        'user' => [
            'id' => (int) $user['id'],
            'email' => '',
            'credential_version' => (int) $user['credential_version'],
        ],
    ];
    session_write_close();

    $file = BASE_PATH . '/storage/sessions/sess_' . $id;
    return [
        'id' => $id,
        'csrf' => $csrf,
        'file' => $file,
        'cookie_name' => session_name(),
    ];
}

/** @return array{status: int, headers: string} */
function requestLogoutHttp(string $baseUrl, string $method, array $session, string $csrf): array
{
    $handle = curl_init($baseUrl . '/logout/');
    curl_setopt_array($handle, [
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_POSTFIELDS => $method === 'POST' ? http_build_query(['_csrf_token' => $csrf]) : null,
        CURLOPT_COOKIE => $session['cookie_name'] . '=' . $session['id'],
        CURLOPT_HEADER => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT => 15,
        CURLOPT_PROXY => '',
        CURLOPT_HTTPHEADER => [
            'Content-Type: application/x-www-form-urlencoded',
            'Host: sindgd.shz.com.br',
        ],
    ]);
    $response = curl_exec($handle);
    if (!is_string($response)) {
        $error = curl_error($handle);
        curl_close($handle);
        throw new RuntimeException('Falha HTTP no teste de logout: ' . $error);
    }
    $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
    $headerSize = (int) curl_getinfo($handle, CURLINFO_HEADER_SIZE);
    curl_close($handle);

    return [
        'status' => $status,
        'headers' => substr($response, 0, $headerSize),
    ];
}

$port = random_int(18000, 19999);
$baseUrl = 'http://127.0.0.1:' . $port;
$serverLog = sys_get_temp_dir() . '/sindg-logout-http-' . bin2hex(random_bytes(6)) . '.log';
$server = proc_open(
    [PHP_BINARY, '-S', '127.0.0.1:' . $port, BASE_PATH . '/tasks/security_logout_http_router.php'],
    [1 => ['file', $serverLog, 'a'], 2 => ['file', $serverLog, 'a']],
    $serverPipes,
    BASE_PATH
);
if (!is_resource($server)) {
    throw new RuntimeException('Não foi possível iniciar o servidor HTTP de teste.');
}

$ready = false;
for ($attempt = 0; $attempt < 30; $attempt++) {
    $probe = curl_init($baseUrl . '/logout/');
    curl_setopt_array($probe, [
        CURLOPT_NOBODY => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT_MS => 200,
        CURLOPT_TIMEOUT_MS => 500,
        CURLOPT_PROXY => '',
    ]);
    curl_exec($probe);
    $ready = curl_errno($probe) === 0;
    curl_close($probe);
    if ($ready) {
        break;
    }
    usleep(100000);
}
if (!$ready) {
    proc_terminate($server);
    proc_close($server);
    throw new RuntimeException('Servidor HTTP de teste não ficou disponível.');
}

$pdo = Database::getInstance()->getConnection();
$user = $pdo->query(
    'SELECT id, credential_version
     FROM users WHERE status = 1 ORDER BY id LIMIT 1'
)->fetch(\PDO::FETCH_ASSOC);
assertLogoutHttp(is_array($user), 'Nenhum usuário ativo disponível para o teste HTTP.');

$sessions = [];
try {
    $valid = createLogoutHttpSession($user);
    $sessions[] = $valid;
    assertLogoutHttp(is_file($valid['file']), 'Arquivo da sessão válida não foi criado.');
    $success = requestLogoutHttp($baseUrl, 'POST', $valid, $valid['csrf']);
    $successHeaders = strtolower($success['headers']);
    assertLogoutHttp($success['status'] === 303, 'Logout válido retornou status ' . $success['status'] . ', não 303.');
    assertLogoutHttp(strpos($successHeaders, "location: /login/") !== false, 'Logout válido não redirecionou ao login.');
    assertLogoutHttp(
        strpos($successHeaders, 'set-cookie: ' . strtolower($valid['cookie_name']) . '=deleted;') !== false
        && strpos($successHeaders, 'max-age=0') !== false
        && strpos($successHeaders, 'path=/') !== false
        && strpos($successHeaders, 'secure') !== false
        && strpos($successHeaders, 'httponly') !== false
        && strpos($successHeaders, 'samesite=lax') !== false,
        'Set-Cookie expirado não preservou todos os atributos esperados.'
    );
    clearstatcache(true, $valid['file']);
    assertLogoutHttp(!is_file($valid['file']), 'Sessão server-side sobreviveu ao logout válido.');

    $invalidCsrf = createLogoutHttpSession($user);
    $sessions[] = $invalidCsrf;
    $forbidden = requestLogoutHttp($baseUrl, 'POST', $invalidCsrf, str_repeat('0', 64));
    assertLogoutHttp($forbidden['status'] === 403, 'Logout sem CSRF válido não retornou 403.');
    clearstatcache(true, $invalidCsrf['file']);
    assertLogoutHttp(is_file($invalidCsrf['file']), 'CSRF inválido encerrou a sessão.');

    $getSession = createLogoutHttpSession($user);
    $sessions[] = $getSession;
    $get = requestLogoutHttp($baseUrl, 'GET', $getSession, '');
    assertLogoutHttp($get['status'] === 404, 'GET /logout ainda altera estado ou permanece roteado.');
    clearstatcache(true, $getSession['file']);
    assertLogoutHttp(is_file($getSession['file']), 'GET /logout destruiu a sessão.');

    echo "OK: HTTP real confirmou 303, cookie expirado, CSRF 403 e GET 404 sem encerrar sessão.\n";
} finally {
    foreach ($sessions as $session) {
        if (isset($session['file']) && is_string($session['file'])) {
            clearstatcache(true, $session['file']);
        }
        if (isset($session['file']) && is_string($session['file']) && is_file($session['file'])) {
            unlink($session['file']);
        }
    }
    proc_terminate($server);
    proc_close($server);
    if (is_file($serverLog)) {
        unlink($serverLog);
    }
}
