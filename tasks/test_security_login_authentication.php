<?php

declare(strict_types=1);

use App\Core\Database;
use App\Security\RequestOrigin;
use App\Security\Roles;
use App\Services\LoginAuthenticationService;
use App\Services\TwoFactorCodeService;

define('BASE_PATH', dirname(__DIR__));

$environment = parse_ini_file(BASE_PATH . '/.env', false, INI_SCANNER_RAW) ?: [];
foreach ($environment as $key => $value) {
    if (getenv((string) $key) === false) {
        putenv((string) $key . '=' . (string) $value);
    }
}

if ((string) getenv('APP_ENV') !== 'development') {
    throw new RuntimeException('Este teste de integração só pode rodar com APP_ENV=development.');
}

require BASE_PATH . '/vendor/autoload.php';

/** @param mixed $condition */
function assertLoginSecurity($condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function loginSecurityUuid(string $seed): string
{
    $hex = hash('sha256', $seed);
    return substr($hex, 0, 8) . '-'
        . substr($hex, 8, 4) . '-4'
        . substr($hex, 13, 3) . '-a'
        . substr($hex, 17, 3) . '-'
        . substr($hex, 20, 12);
}

function loginSecurityHash(string $key, string $context, string $value): string
{
    return hash_hmac('sha256', $context . "\0" . $value, $key);
}

$pdo = Database::getInstance()->getConnection();
$suffix = bin2hex(random_bytes(6));
$tenantId = 0;
$userIds = [];
$rateHashKey = random_bytes(32);
$currentCodeKey = random_bytes(32);
$previousCodeKey = random_bytes(32);
$codeService = new TwoFactorCodeService($currentCodeKey);
$sentCodes = [];
$delays = [];
$sender = static function (string $email, string $name, string $code) use (&$sentCodes): void {
    $sentCodes[] = ['email' => $email, 'name' => $name, 'code' => $code];
};
$sleeper = static function (int $microseconds) use (&$delays): void {
    $delays[] = $microseconds;
};
$service = new LoginAuthenticationService($pdo, $codeService, $sender, $sleeper, $rateHashKey);
$rateBuckets = [loginSecurityHash($rateHashKey, 'login-rate-global', 'global')];
$subjectHashes = [];
$trackAttempt = static function (string $email, string $ip) use (&$rateBuckets, &$subjectHashes, $rateHashKey): void {
    $rateBuckets[] = loginSecurityHash($rateHashKey, 'login-rate-combination', $email . "\0" . $ip);
    $rateBuckets[] = loginSecurityHash($rateHashKey, 'login-rate-ip', $ip);
    $subjectHashes[] = loginSecurityHash($rateHashKey, 'login-subject', $email);
};

try {
    $pdo->prepare(
        'INSERT INTO tenants (uuid, name, cnpj, subdominio, status, features)
         VALUES (:uuid, :name, :cnpj, :subdomain, 1, :features)'
    )->execute([
        'uuid' => loginSecurityUuid($suffix),
        'name' => "Security Login {$suffix}",
        'cnpj' => (string) (96000000000000 + random_int(0, 999999999999)),
        'subdomain' => "security-login-{$suffix}",
        'features' => json_encode(['users'], JSON_THROW_ON_ERROR),
    ]);
    $tenantId = (int) $pdo->lastInsertId();

    $validEmail = "security.login.valid.{$suffix}@example.test";
    $inactiveEmail = "security.login.inactive.{$suffix}@example.test";
    $validPassword = 'Valid-login-' . $suffix . '!Aa1';
    $insertUser = $pdo->prepare(
        'INSERT INTO users (tenant_id, name, email, password, role, status)
         VALUES (:tenant_id, :name, :email, :password, :role, :status)'
    );
    foreach ([
        [$validEmail, $validPassword, 1, 'Security Login Valid'],
        [$inactiveEmail, 'Inactive-login-' . $suffix . '!Aa1', 0, 'Security Login Inactive'],
    ] as [$email, $password, $status, $name]) {
        $insertUser->execute([
            'tenant_id' => $tenantId,
            'name' => $name,
            'email' => $email,
            'password' => password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]),
            'role' => Roles::OPERADOR_SINDICATO,
            'status' => $status,
        ]);
        $userIds[] = (int) $pdo->lastInsertId();
    }

    $nonexistentEmail = "security.login.missing.{$suffix}@example.test";
    $nonexistentIp = '198.51.100.11';
    $inactiveIp = '198.51.100.12';
    $trackAttempt($nonexistentEmail, $nonexistentIp);
    $trackAttempt($inactiveEmail, $inactiveIp);
    $missing = $service->authenticate($nonexistentEmail, 'Wrong-password!123', $nonexistentIp);
    $inactive = $service->authenticate($inactiveEmail, 'Wrong-password!123', $inactiveIp);
    assertLoginSecurity($missing['status_code'] === 401, 'Identidade inexistente não recebeu 401.');
    assertLoginSecurity($inactive['status_code'] === 401, 'Identidade inativa não recebeu 401.');
    assertLoginSecurity($missing['result'] === $inactive['result'], 'Resultado distingue identidade inexistente e inativa.');
    assertLoginSecurity($missing['reason'] === $inactive['reason'], 'Reason distingue identidade inexistente e inativa.');
    assertLoginSecurity($missing['user'] === null && $inactive['user'] === null, 'Recusa expôs identidade.');
    assertLoginSecurity(count($delays) === 2, 'Falhas não aplicaram atraso equivalente.');
    assertLoginSecurity($delays[0] >= 100000 && $delays[0] <= 150000, 'Primeiro atraso fora da progressão.');
    assertLoginSecurity($delays[1] >= 100000 && $delays[1] <= 150000, 'Primeiro atraso da outra combinação divergiu.');

    $successIp = '198.51.100.13';
    $trackAttempt($validEmail, $successIp);
    $success = $service->authenticate($validEmail, $validPassword, $successIp);
    assertLoginSecurity($success['status_code'] === 200, 'Primeiro fator válido não foi aceito.');
    assertLoginSecurity(is_array($success['user']), 'Sucesso não devolveu identidade interna.');
    assertLoginSecurity(!array_key_exists('password', $success['user']), 'Serviço devolveu o hash de senha.');
    assertLoginSecurity(count($sentCodes) === 1, 'Código não foi entregue exatamente uma vez.');
    $issuedCode = (string) $sentCodes[0]['code'];
    assertLoginSecurity(preg_match('/^\d{6}$/', $issuedCode) === 1, 'Código emitido não possui seis dígitos.');

    $challenge = $pdo->prepare('SELECT code_hash FROM user_2fa_codes WHERE user_id = :user_id');
    $challenge->execute(['user_id' => $userIds[0]]);
    $storedDigest = (string) $challenge->fetchColumn();
    assertLoginSecurity($storedDigest === $codeService->digest($issuedCode), 'Banco não armazenou HMAC do OTP.');
    assertLoginSecurity($storedDigest !== hash('sha256', $issuedCode), 'Banco ainda armazena SHA-256 simples do OTP.');
    assertLoginSecurity($codeService->matches($issuedCode, $storedDigest), 'HMAC atual não valida o OTP.');
    assertLoginSecurity(!$codeService->matches('000000', $storedDigest), 'HMAC aceitou OTP incorreto.');

    $oldService = new TwoFactorCodeService($previousCodeKey);
    $oldDigest = $oldService->digest('654321');
    $rotatedService = new TwoFactorCodeService($currentCodeKey, [$previousCodeKey]);
    assertLoginSecurity($rotatedService->matches('654321', $oldDigest), 'Rotação não aceita desafio ainda válido da chave anterior.');
    assertLoginSecurity($rotatedService->digest('654321') !== $oldDigest, 'Rotação não usa a chave atual em novos desafios.');

    $environmentForKeyTest = getenv('APP_ENV');
    $currentKeyBefore = getenv('AUTH_2FA_HMAC_KEY_CURRENT');
    putenv('APP_ENV=production');
    putenv('AUTH_2FA_HMAC_KEY_CURRENT');
    $missingPublishedKeyRejected = false;
    try {
        new TwoFactorCodeService();
    } catch (RuntimeException) {
        $missingPublishedKeyRejected = true;
    }
    assertLoginSecurity($missingPublishedKeyRejected, 'Ambiente publicado aceitou HMAC 2FA sem chave exclusiva.');
    $environmentForKeyTest === false ? putenv('APP_ENV') : putenv('APP_ENV=' . $environmentForKeyTest);
    $currentKeyBefore === false
        ? putenv('AUTH_2FA_HMAC_KEY_CURRENT')
        : putenv('AUTH_2FA_HMAC_KEY_CURRENT=' . $currentKeyBefore);

    $rateEmail = "security.login.rate.{$suffix}@example.test";
    $rateIp = '198.51.100.14';
    $trackAttempt($rateEmail, $rateIp);
    $rateResults = [];
    for ($attempt = 1; $attempt <= 9; $attempt++) {
        $rateResults[] = $service->authenticate($rateEmail, 'Wrong-password!123', $rateIp);
    }
    for ($index = 0; $index < 8; $index++) {
        assertLoginSecurity($rateResults[$index]['status_code'] === 401, 'Limite bloqueou antes das oito falhas permitidas.');
    }
    assertLoginSecurity($rateResults[8]['status_code'] === 429, 'Nona tentativa não recebeu 429.');
    assertLoginSecurity((int) ($rateResults[8]['retry_after'] ?? 0) > 0, '429 não calculou Retry-After.');
    assertLoginSecurity($rateResults[8]['reason'] === 'combination_rate_limit', 'Dimensão combinada não limitou primeiro.');
    assertLoginSecurity(end($delays) >= 1200000 && end($delays) <= 1250000, 'Atraso progressivo máximo não foi aplicado.');

    $successfulCombination = loginSecurityHash(
        $rateHashKey,
        'login-rate-combination',
        $validEmail . "\0" . $successIp
    );
    $eventRead = $pdo->prepare('SELECT COUNT(*) FROM security_rate_limit_events WHERE bucket_hash = :bucket_hash');
    $eventRead->execute(['bucket_hash' => $successfulCombination]);
    assertLoginSecurity((int) $eventRead->fetchColumn() === 0, 'Sucesso permaneceu contabilizado como falha.');

    $auditRead = $pdo->prepare(
        "SELECT result, reason, subject_hash, client_ip_hash, metadata
         FROM anonymous_security_events
         WHERE action = 'LOGIN_FIRST_FACTOR' AND subject_hash IN ("
         . implode(',', array_fill(0, count($subjectHashes), '?')) . ')'
    );
    $auditRead->execute($subjectHashes);
    $auditRows = $auditRead->fetchAll(PDO::FETCH_ASSOC) ?: [];
    $auditResults = array_column($auditRows, 'result');
    assertLoginSecurity(in_array('denied', $auditResults, true), 'Auditoria anônima não registrou recusa.');
    assertLoginSecurity(in_array('rate_limited', $auditResults, true), 'Auditoria anônima não registrou limite.');
    assertLoginSecurity(in_array('challenge_issued', $auditResults, true), 'Auditoria anônima não registrou desafio.');
    $auditJson = json_encode($auditRows, JSON_UNESCAPED_SLASHES) ?: '';
    assertLoginSecurity(!str_contains($auditJson, $validEmail), 'Auditoria armazenou e-mail em claro.');
    assertLoginSecurity(!str_contains($auditJson, $issuedCode), 'Auditoria armazenou OTP.');

    $serverSnapshot = $_SERVER;
    $trustedBefore = getenv('TRUSTED_PROXY_CIDRS');
    $environmentBefore = getenv('APP_ENV');
    $secureBefore = getenv('SESSION_COOKIE_SECURE');
    putenv('TRUSTED_PROXY_CIDRS=10.0.0.0/8,2001:db8:abcd::/48');
    $_SERVER['REMOTE_ADDR'] = '10.0.0.5';
    $_SERVER['HTTP_X_FORWARDED_FOR'] = '198.51.100.77, 10.1.1.9';
    assertLoginSecurity(RequestOrigin::clientIp() === '198.51.100.77', 'Proxy confiável não resolveu o cliente.');
    assertLoginSecurity(RequestOrigin::forwardedForHeader() === '198.51.100.77, 10.1.1.9', 'Cadeia encaminhada não ficou separada.');
    $_SERVER['REMOTE_ADDR'] = '203.0.113.9';
    $_SERVER['HTTP_X_FORWARDED_FOR'] = '192.0.2.123';
    assertLoginSecurity(RequestOrigin::clientIp() === '203.0.113.9', 'Origem direta confiou em X-Forwarded-For falsificado.');

    putenv('APP_ENV=production');
    putenv('SESSION_COOKIE_SECURE=false');
    unset($_SERVER['HTTPS']);
    assertLoginSecurity(RequestOrigin::isSecureRequest(), 'Produção permitiu cookie sem Secure.');
    putenv('APP_ENV=development');
    putenv('SESSION_COOKIE_SECURE=false');
    assertLoginSecurity(!RequestOrigin::isSecureRequest(), 'Desenvolvimento explícito não permitiu HTTP local.');
    $_SERVER = $serverSnapshot;
    $trustedBefore === false ? putenv('TRUSTED_PROXY_CIDRS') : putenv('TRUSTED_PROXY_CIDRS=' . $trustedBefore);
    $environmentBefore === false ? putenv('APP_ENV') : putenv('APP_ENV=' . $environmentBefore);
    $secureBefore === false ? putenv('SESSION_COOKIE_SECURE') : putenv('SESSION_COOKIE_SECURE=' . $secureBefore);

    $controller = (string) file_get_contents(BASE_PATH . '/app/Controllers/AuthController.php');
    $loginStart = strpos($controller, 'public function authenticate(): void');
    $loginEnd = strpos($controller, '#[OA\\Get(', $loginStart ?: 0);
    $loginHandler = substr($controller, (int) $loginStart, ($loginEnd ?: strlen($controller)) - (int) $loginStart);
    assertLoginSecurity(str_contains($loginHandler, "CONTENT_LENGTH"), 'Controller não limita Content-Length.');
    assertLoginSecurity(str_contains($loginHandler, "CONTENT_TYPE"), 'Controller não exige Content-Type.');
    assertLoginSecurity(str_contains($loginHandler, "0, 4097"), 'Leitura do corpo não possui limite efetivo.');
    assertLoginSecurity(str_contains($loginHandler, 'JSON_THROW_ON_ERROR'), 'JSON inválido não é distinguido explicitamente.');
    assertLoginSecurity(str_contains($loginHandler, 'FILTER_VALIDATE_EMAIL'), 'Formato do e-mail não é validado.');
    assertLoginSecurity(str_contains($loginHandler, 'strlen($password) > 72'), 'Senha não possui limite compatível com bcrypt.');
    assertLoginSecurity(str_contains($loginHandler, 'LoginAuthenticationService'), 'Controller não usa o serviço consolidado.');
    assertLoginSecurity(str_contains($loginHandler, "header('Retry-After: '"), '429 não envia Retry-After.');
    assertLoginSecurity(!str_contains($loginHandler, 'SHA2(:code'), 'Controller ainda gera digest simples do OTP.');

    $loginServiceSource = (string) file_get_contents(BASE_PATH . '/app/Services/LoginAuthenticationService.php');
    assertLoginSecurity(str_contains($loginServiceSource, 'DUMMY_PASSWORD_HASH'), 'Hash fictício de custo equivalente ausente.');
    assertLoginSecurity(str_contains($loginServiceSource, '$verificationHash = $eligible'), 'Elegibilidade ainda evita password_verify equivalente.');
    assertLoginSecurity(str_contains($loginServiceSource, 'FOR UPDATE'), 'Buckets não são serializados entre nós.');
    assertLoginSecurity(str_contains($loginServiceSource, 'security_rate_limit_events'), 'Janela deslizante compartilhada ausente.');

    $sessionSource = (string) file_get_contents(BASE_PATH . '/app/Core/Session.php');
    $loggerSource = (string) file_get_contents(BASE_PATH . '/app/Core/Logger.php');
    assertLoginSecurity(str_contains($sessionSource, 'RequestOrigin::isSecureRequest()'), 'Cookie não usa esquema confiável.');
    assertLoginSecurity(str_contains($loggerSource, 'RequestOrigin::clientIp()'), 'Logger ainda resolve IP diretamente do header.');

    $seeder = (string) file_get_contents(BASE_PATH . '/app/Database/Seeds/DatabaseSeeder.php');
    assertLoginSecurity(str_contains($seeder, "\$environment !== 'development' || !\$allowDemoSeeding"), 'Seeder não falha fechado fora de desenvolvimento autorizado.');
    foreach (['Super@123456', 'Admin@123456', 'Operador@123456'] as $historicalPassword) {
        assertLoginSecurity(!str_contains($seeder, "'{$historicalPassword}'"), 'Seeder voltou a versionar senha histórica literal.');
    }

    $envExample = (string) file_get_contents(BASE_PATH . '/.env.example');
    assertLoginSecurity(str_contains($envExample, 'AUTH_2FA_HMAC_KEY_CURRENT='), 'Exemplo não documenta chave HMAC atual.');
    assertLoginSecurity(str_contains($envExample, 'AUTH_2FA_HMAC_KEYS_PREVIOUS='), 'Exemplo não documenta rotação HMAC.');
    assertLoginSecurity(str_contains($envExample, 'TRUSTED_PROXY_CIDRS='), 'Exemplo não documenta proxies confiáveis.');
    assertLoginSecurity(str_contains($envExample, 'SESSION_COOKIE_SECURE=true'), 'Exemplo publicado não exige cookie Secure.');

    echo "OK: login limita tentativas, uniformiza custo, usa HMAC rotacionável, valida payload, cookie e IP confiável.\n";
} finally {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    if ($subjectHashes !== []) {
        $placeholders = implode(',', array_fill(0, count($subjectHashes), '?'));
        $pdo->prepare("DELETE FROM anonymous_security_events WHERE subject_hash IN ({$placeholders})")
            ->execute($subjectHashes);
    }
    if ($userIds !== []) {
        $placeholders = implode(',', array_fill(0, count($userIds), '?'));
        $pdo->prepare("DELETE FROM user_2fa_codes WHERE user_id IN ({$placeholders})")->execute($userIds);
        $pdo->prepare("DELETE FROM users WHERE id IN ({$placeholders})")->execute($userIds);
    }
    if ($tenantId > 0) {
        $pdo->prepare('DELETE FROM tenants WHERE id = :id')->execute(['id' => $tenantId]);
    }
    foreach (array_unique($rateBuckets) as $bucketHash) {
        $pdo->prepare('DELETE FROM security_rate_limit_locks WHERE bucket_hash = :bucket_hash')
            ->execute(['bucket_hash' => $bucketHash]);
    }
}
