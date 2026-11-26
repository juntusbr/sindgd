<?php

declare(strict_types=1);

use App\Core\Database;
use App\Controllers\AuthController;
use App\Core\Session;
use App\Security\CredentialService;
use App\Security\Roles;
use App\Services\AuthEmailOutboxDispatcher;
use App\Services\AuthEmailOutboxService;
use App\Services\PasswordRecoveryRequestService;

define('BASE_PATH', dirname(__DIR__));
define('VIEW_PATH', BASE_PATH . '/views');

$env = parse_ini_file(BASE_PATH . '/.env', false, INI_SCANNER_RAW) ?: [];
foreach ($env as $key => $value) {
    if (getenv((string) $key) === false) {
        putenv((string) $key . '=' . (string) $value);
    }
}

if ((string) getenv('APP_ENV') !== 'development') {
    throw new RuntimeException('Este teste de integração só pode rodar com APP_ENV=development.');
}

require BASE_PATH . '/vendor/autoload.php';

/** @param mixed $condition */
function assertPasswordRecovery($condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function passwordRecoveryUuid(string $seed): string
{
    $hex = hash('sha256', $seed);
    return substr($hex, 0, 8) . '-'
        . substr($hex, 8, 4) . '-4'
        . substr($hex, 13, 3) . '-a'
        . substr($hex, 17, 3) . '-'
        . substr($hex, 20, 12);
}

function passwordRecoveryHmac(string $key, string $context, string $value): string
{
    return hash_hmac('sha256', $context . "\0" . $value, $key);
}

$pdo = Database::getInstance()->getConnection();
$suffix = bin2hex(random_bytes(6));
$tenantId = 0;
$userId = 0;
$secondUserId = 0;
$crossPurposeUserId = 0;
$eventBaseline = (int) $pdo->query('SELECT COALESCE(MAX(id), 0) FROM anonymous_security_events')->fetchColumn();
$originalEncryptionKey = (string) getenv('APP_ENCRYPTION_KEY');
$originalBaseUrl = (string) getenv('APP_BASE_URL');
$testEncryptionKey = bin2hex(random_bytes(32));
putenv('APP_ENCRYPTION_KEY=' . $testEncryptionKey);
$baseUrl = rtrim((string) getenv('APP_BASE_URL'), '/');
$email = "security.recovery.{$suffix}@example.test";
$secondEmail = "security.recovery.failure.{$suffix}@example.test";
$clientIp = '198.51.100.' . random_int(1, 180);
$limitIp = '203.0.113.' . random_int(1, 180);
$rateBucketHashes = [
    passwordRecoveryHmac($testEncryptionKey, 'password-recovery-rate-global', 'global'),
    passwordRecoveryHmac($testEncryptionKey, 'password-recovery-rate-ip', $clientIp),
    passwordRecoveryHmac($testEncryptionKey, 'password-recovery-rate-ip', $limitIp),
    passwordRecoveryHmac($testEncryptionKey, 'password-recovery-rate-email', $email),
    passwordRecoveryHmac($testEncryptionKey, 'password-recovery-rate-email', $secondEmail),
];
$subjectHashes = [
    passwordRecoveryHmac($testEncryptionKey, 'password-recovery-email', $email),
    passwordRecoveryHmac($testEncryptionKey, 'password-recovery-email', $secondEmail),
];

try {
    assertPasswordRecovery(str_starts_with($baseUrl, 'https://'), 'APP_BASE_URL de teste não usa HTTPS.');

    $pdo->prepare(
        'INSERT INTO tenants (uuid, name, cnpj, subdominio, status, features)
         VALUES (:uuid, :name, :cnpj, :subdomain, 1, :features)'
    )->execute([
        'uuid' => passwordRecoveryUuid($suffix),
        'name' => "Security Password Recovery {$suffix}",
        'cnpj' => (string) (96000000000000 + random_int(0, 999999999999)),
        'subdomain' => "security-password-recovery-{$suffix}",
        'features' => json_encode(['users'], JSON_THROW_ON_ERROR),
    ]);
    $tenantId = (int) $pdo->lastInsertId();

    $insertUser = $pdo->prepare(
        'INSERT INTO users (tenant_id, name, email, password, role, status)
         VALUES (:tenant_id, :name, :email, :password, :role, 1)'
    );
    $insertUser->execute([
        'tenant_id' => $tenantId,
        'name' => 'Security Recovery User',
        'email' => $email,
        'password' => password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT),
        'role' => Roles::OPERADOR_SINDICATO,
    ]);
    $userId = (int) $pdo->lastInsertId();
    $insertUser->execute([
        'tenant_id' => $tenantId,
        'name' => 'Security Recovery Failure User',
        'email' => $secondEmail,
        'password' => password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT),
        'role' => Roles::OPERADOR_SINDICATO,
    ]);
    $secondUserId = (int) $pdo->lastInsertId();

    $oldToken = bin2hex(random_bytes(32));
    $insertOldToken = $pdo->prepare(
        "INSERT INTO user_password_reset_tokens (user_id, token_hash, purpose, expires_at)
         VALUES (:user_id, :token_hash, 'password_recovery', DATE_ADD(NOW(), INTERVAL 30 MINUTE))"
    );
    $insertOldToken->execute(['user_id' => $userId, 'token_hash' => hash('sha256', $oldToken)]);

    $_SERVER['HTTP_HOST'] = 'host-controlado.example';
    $service = new PasswordRecoveryRequestService($pdo, new CredentialService());
    $activeStarted = microtime(true);
    $first = $service->request(strtoupper($email), $clientIp);
    $activeElapsed = microtime(true) - $activeStarted;
    assertPasswordRecovery($first['status_code'] === 200 && $first['result'] === 'queued', 'Pedido elegível não entrou na outbox.');
    assertPasswordRecovery((int) ($first['queue_id'] ?? 0) > 0, 'Pedido elegível não retornou queue ID interno.');

    $tokenRead = $pdo->prepare(
        'SELECT id, token_hash, purpose, expires_at > NOW() AS usable
         FROM user_password_reset_tokens WHERE user_id = :user_id'
    );
    $tokenRead->execute(['user_id' => $userId]);
    $newTokenRow = $tokenRead->fetch(PDO::FETCH_ASSOC) ?: [];
    assertPasswordRecovery(($newTokenRow['purpose'] ?? '') === 'password_recovery', 'Finalidade do token divergente.');
    assertPasswordRecovery((int) ($newTokenRow['usable'] ?? 0) === 1, 'Token novo não nasceu utilizável.');
    assertPasswordRecovery(!hash_equals(hash('sha256', $oldToken), (string) ($newTokenRow['token_hash'] ?? '')), 'Token anterior não foi substituído após aceite da outbox.');

    $queueRead = $pdo->prepare('SELECT * FROM auth_email_outbox WHERE id = :id');
    $queueRead->execute(['id' => (int) $first['queue_id']]);
    $queue = $queueRead->fetch(PDO::FETCH_ASSOC) ?: [];
    assertPasswordRecovery(($queue['status'] ?? '') === 'pending', 'Outbox não ficou pendente.');
    assertPasswordRecovery(!str_contains((string) ($queue['payload_enc'] ?? ''), $email), 'Outbox expôs e-mail em claro no payload.');
    $decodedPayload = json_decode(
        (new CredentialService())->decrypt((string) $queue['payload_enc']),
        true,
        8,
        JSON_THROW_ON_ERROR
    );
    $queuedToken = (string) ($decodedPayload['token'] ?? '');
    assertPasswordRecovery(hash_equals((string) $newTokenRow['token_hash'], hash('sha256', $queuedToken)), 'Bearer criptografado não corresponde ao hash persistido.');
    assertPasswordRecovery(!str_contains((string) $queue['payload_enc'], $queuedToken), 'Bearer apareceu em claro na outbox.');

    $dispatchedCommand = '';
    $dispatcher = new AuthEmailOutboxDispatcher(
        static function (string $command) use (&$dispatchedCommand): int {
            $dispatchedCommand = $command;
            return 0;
        }
    );
    assertPasswordRecovery($dispatcher->dispatch((int) $first['queue_id']), 'Despacho assíncrono do item aceito falhou.');
    assertPasswordRecovery(str_contains($dispatchedCommand, 'process_auth_email_outbox.php'), 'Despacho não usa o worker dedicado de autenticação.');
    assertPasswordRecovery(str_contains($dispatchedCommand, '--id ' . (int) $first['queue_id']), 'Despacho não restringe o worker ao item aceito.');
    foreach ([$email, $queuedToken] as $secret) {
        assertPasswordRecovery(!str_contains($dispatchedCommand, $secret), 'Comando do worker expôs identidade ou bearer.');
    }

    Session::start();
    $sessionIdBeforeLanding = session_id();
    $_GET = ['token' => $queuedToken];
    ob_start();
    (new AuthController())->resetForm();
    $landingBody = (string) ob_get_clean();
    $landingGrant = $_SESSION['password_reset_grant'] ?? null;
    assertPasswordRecovery($landingBody === '', 'Landing com bearer renderizou conteúdo antes do redirecionamento.');
    assertPasswordRecovery(session_id() !== $sessionIdBeforeLanding, 'Landing não regenerou o identificador da sessão.');
    assertPasswordRecovery(is_array($landingGrant) && ($landingGrant['token'] ?? '') === $queuedToken, 'Landing não transferiu o bearer para a sessão.');
    assertPasswordRecovery(preg_match('/^[a-f0-9]{64}$/', (string) ($landingGrant['exchange'] ?? '')) === 1, 'Landing não criou troca aleatória vinculada à sessão.');
    $_GET = [];
    ob_start();
    (new AuthController())->resetForm();
    $cleanPage = (string) ob_get_clean();
    assertPasswordRecovery(!str_contains($cleanPage, $queuedToken), 'URL limpa voltou a expor o bearer no HTML.');
    assertPasswordRecovery(str_contains($cleanPage, (string) $landingGrant['exchange']), 'Formulário limpo não recebeu a troca de sessão.');
    $_GET = ['cancel' => '1'];
    ob_start();
    (new AuthController())->resetForm();
    $cancelBody = (string) ob_get_clean();
    assertPasswordRecovery($cancelBody === '', 'Cancelamento renderizou conteúdo antes do redirecionamento.');
    assertPasswordRecovery(!isset($_SESSION['password_reset_grant']), 'Cancelamento não invalidou o grant da sessão.');
    $_GET = [];

    $nonexistent = "security.recovery.none.{$suffix}@example.test";
    $rateBucketHashes[] = passwordRecoveryHmac($testEncryptionKey, 'password-recovery-rate-email', $nonexistent);
    $subjectHashes[] = passwordRecoveryHmac($testEncryptionKey, 'password-recovery-email', $nonexistent);
    $missingStarted = microtime(true);
    $missing = $service->request($nonexistent, $clientIp);
    $missingElapsed = microtime(true) - $missingStarted;
    assertPasswordRecovery($missing['status_code'] === 200 && $missing['result'] === 'not_eligible', 'Conta inexistente não seguiu resposta interna esperada.');
    assertPasswordRecovery($activeElapsed >= 0.08 && $missingElapsed >= 0.08, 'Piso temporal equivalente não foi aplicado.');
    assertPasswordRecovery(abs($activeElapsed - $missingElapsed) < 0.15, 'Diferença temporal controlada excedeu o limite do teste.');

    $tokenBeforeIdempotency = (string) $newTokenRow['token_hash'];
    $second = $service->request($email, $clientIp);
    $third = $service->request($email, $clientIp);
    $fourth = $service->request($email, $clientIp);
    assertPasswordRecovery($second['result'] === 'idempotent' && $third['result'] === 'idempotent', 'Pedidos repetidos não foram idempotentes.');
    assertPasswordRecovery($fourth['status_code'] === 200 && $fourth['result'] === 'suppressed', 'Limite por e-mail deveria suprimir sem bloquear a conta.');
    $tokenRead->execute(['user_id' => $userId]);
    assertPasswordRecovery(hash_equals($tokenBeforeIdempotency, (string) (($tokenRead->fetch(PDO::FETCH_ASSOC) ?: [])['token_hash'] ?? '')), 'Pedido repetido invalidou o link utilizável.');
    $outboxCount = $pdo->prepare("SELECT COUNT(*) FROM auth_email_outbox WHERE user_id = :user_id AND kind = 'password_recovery'");
    $outboxCount->execute(['user_id' => $userId]);
    assertPasswordRecovery((int) $outboxCount->fetchColumn() === 1, 'Idempotência criou mais de uma mensagem.');

    $captured = [];
    $worker = new AuthEmailOutboxService(
        $pdo,
        new CredentialService(),
        static function (string $toEmail, string $toName, string $link) use (&$captured): void {
            $captured = compact('toEmail', 'toName', 'link');
        }
    );
    $processed = $worker->processId((int) $first['queue_id']);
    assertPasswordRecovery($processed['sent'] === 1, 'Worker não enviou a mensagem pendente.');
    assertPasswordRecovery(($captured['toEmail'] ?? '') === $email, 'Worker enviaria para destinatário divergente.');
    assertPasswordRecovery(str_starts_with((string) ($captured['link'] ?? ''), $baseUrl . '/senha/redefinir/?token='), 'Link não usa a origem HTTPS configurada.');
    assertPasswordRecovery(!str_contains((string) ($captured['link'] ?? ''), 'host-controlado.example'), 'Header Host contaminou o link.');
    $queueRead->execute(['id' => (int) $first['queue_id']]);
    $sentQueue = $queueRead->fetch(PDO::FETCH_ASSOC) ?: [];
    assertPasswordRecovery(($sentQueue['status'] ?? '') === 'sent' && $sentQueue['payload_enc'] === null, 'Worker não apagou o bearer após o envio.');

    $oldSecondToken = bin2hex(random_bytes(32));
    $insertOldToken->execute(['user_id' => $secondUserId, 'token_hash' => hash('sha256', $oldSecondToken)]);
    putenv('APP_BASE_URL=http://inseguro.example');
    $failed = $service->request($secondEmail, $clientIp);
    putenv('APP_BASE_URL=' . $originalBaseUrl);
    assertPasswordRecovery($failed['status_code'] === 200 && $failed['result'] === 'internal_failure', 'Falha interna alterou o contrato público uniforme.');
    $tokenRead->execute(['user_id' => $secondUserId]);
    assertPasswordRecovery(hash_equals(hash('sha256', $oldSecondToken), (string) (($tokenRead->fetch(PDO::FETCH_ASSOC) ?: [])['token_hash'] ?? '')), 'Falha antes do aceite da outbox invalidou token anterior.');

    $failureQueueRequest = $service->request($secondEmail, $clientIp);
    $failureQueueId = (int) ($failureQueueRequest['queue_id'] ?? 0);
    assertPasswordRecovery($failureQueueRequest['result'] === 'queued' && $failureQueueId > 0, 'Fila de retentativa não foi criada.');
    $failingWorker = new AuthEmailOutboxService(
        $pdo,
        new CredentialService(),
        static function (string $toEmail, string $toName, string $link): void {
            throw new RuntimeException('synthetic_delivery_failure');
        }
    );
    for ($deliveryAttempt = 1; $deliveryAttempt <= 3; $deliveryAttempt++) {
        $deliveryResult = $failingWorker->processId($failureQueueId);
        assertPasswordRecovery($deliveryResult['failed'] === 1, 'Falha sintética não foi registrada pela outbox.');
        if ($deliveryAttempt < 3) {
            $pdo->prepare('UPDATE auth_email_outbox SET available_at = NOW() WHERE id = :id')
                ->execute(['id' => $failureQueueId]);
        }
    }
    $queueRead->execute(['id' => $failureQueueId]);
    $failedQueue = $queueRead->fetch(PDO::FETCH_ASSOC) ?: [];
    assertPasswordRecovery((int) ($failedQueue['attempts'] ?? 0) === 3, 'Outbox não limitou retentativas a três.');
    assertPasswordRecovery(($failedQueue['status'] ?? '') === 'failed' && $failedQueue['payload_enc'] === null, 'Outbox não descartou o bearer após falha final.');
    $replacement = $service->request($secondEmail, $clientIp);
    assertPasswordRecovery($replacement['result'] === 'queued' && (int) $replacement['queue_id'] !== $failureQueueId, 'Falha final impediu nova solicitação segura.');

    // Bug fix: user_password_reset_tokens tem UNIQUE KEY uq_uprt_user(user_id)
    // cobrindo qualquer purpose. Um token administrativo pré-existente (ex.
    // emitido por CredentialResetService::requestReset) não pode bloquear
    // silenciosamente o autoatendimento de "esqueci senha" do próprio titular.
    $crossPurposeEmail = "security.recovery.crosspurpose.{$suffix}@example.test";
    $rateBucketHashes[] = passwordRecoveryHmac($testEncryptionKey, 'password-recovery-rate-email', $crossPurposeEmail);
    $subjectHashes[] = passwordRecoveryHmac($testEncryptionKey, 'password-recovery-email', $crossPurposeEmail);
    $insertUser->execute([
        'tenant_id' => $tenantId,
        'name' => 'Security Recovery Cross Purpose User',
        'email' => $crossPurposeEmail,
        'password' => password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT),
        'role' => Roles::OPERADOR_SINDICATO,
    ]);
    $crossPurposeUserId = (int) $pdo->lastInsertId();
    $adminToken = bin2hex(random_bytes(32));
    $pdo->prepare(
        "INSERT INTO user_password_reset_tokens (user_id, token_hash, purpose, issued_by, expires_at)
         VALUES (:user_id, :token_hash, 'administrative_reset', NULL, DATE_ADD(NOW(), INTERVAL 30 MINUTE))"
    )->execute(['user_id' => $crossPurposeUserId, 'token_hash' => hash('sha256', $adminToken)]);

    $crossPurposeResult = $service->request($crossPurposeEmail, $clientIp);
    assertPasswordRecovery(
        $crossPurposeResult['status_code'] === 200 && $crossPurposeResult['result'] === 'queued',
        'Token administrativo pré-existente bloqueou o pedido de esqueci senha (colisão silenciosa na UNIQUE KEY).'
    );
    $crossPurposeTokenRead = $pdo->prepare(
        'SELECT purpose, used_at FROM user_password_reset_tokens WHERE user_id = :user_id'
    );
    $crossPurposeTokenRead->execute(['user_id' => $crossPurposeUserId]);
    $crossPurposeToken = $crossPurposeTokenRead->fetch(PDO::FETCH_ASSOC) ?: [];
    assertPasswordRecovery(
        (string) ($crossPurposeToken['purpose'] ?? '') === 'password_recovery',
        'Token administrativo não foi substituído pelo novo pedido de esqueci senha.'
    );
    $crossPurposeQueueCount = $pdo->prepare(
        "SELECT COUNT(*) FROM auth_email_outbox WHERE user_id = :user_id AND kind = 'password_recovery'"
    );
    $crossPurposeQueueCount->execute(['user_id' => $crossPurposeUserId]);
    assertPasswordRecovery(
        (int) $crossPurposeQueueCount->fetchColumn() === 1,
        'Pedido de esqueci senha não foi enfileirado após substituir token administrativo.'
    );

    $rateLimited = null;
    for ($attempt = 1; $attempt <= 21; $attempt++) {
        $probeEmail = "security.recovery.rate.{$suffix}.{$attempt}@example.test";
        $rateBucketHashes[] = passwordRecoveryHmac($testEncryptionKey, 'password-recovery-rate-email', $probeEmail);
        $subjectHashes[] = passwordRecoveryHmac($testEncryptionKey, 'password-recovery-email', $probeEmail);
        $rateLimited = $service->request($probeEmail, $limitIp);
    }
    assertPasswordRecovery(($rateLimited['status_code'] ?? 0) === 429, 'Limite compartilhado por IP não retornou 429.');
    assertPasswordRecovery((int) ($rateLimited['retry_after'] ?? 0) > 0, 'Limite por IP não calculou Retry-After.');

    $events = $pdo->prepare(
        'SELECT correlation_id, subject_hash, client_ip_hash, result, reason, queue_id, metadata
         FROM anonymous_security_events WHERE id > :baseline ORDER BY id'
    );
    $events->execute(['baseline' => $eventBaseline]);
    $eventRows = $events->fetchAll(PDO::FETCH_ASSOC) ?: [];
    $results = array_map(static fn (array $event): string => (string) $event['result'], $eventRows);
    foreach (['queued', 'not_eligible', 'idempotent', 'suppressed', 'rate_limited'] as $expected) {
        assertPasswordRecovery(in_array($expected, $results, true), "Evento anônimo ausente para {$expected}.");
    }
    $eventJson = json_encode($eventRows, JSON_UNESCAPED_SLASHES) ?: '';
    foreach ([$email, $nonexistent, $clientIp, $limitIp, $queuedToken] as $secret) {
        assertPasswordRecovery(!str_contains($eventJson, $secret), 'Auditoria anônima expôs identificador ou bearer em claro.');
    }
    foreach ($eventRows as $event) {
        assertPasswordRecovery(preg_match('/^[a-f0-9]{32}$/', (string) $event['correlation_id']) === 1, 'Evento sem correlação válida.');
        assertPasswordRecovery(preg_match('/^[a-f0-9]{64}$/', (string) $event['subject_hash']) === 1, 'Evento sem HMAC do sujeito.');
        assertPasswordRecovery(preg_match('/^[a-f0-9]{64}$/', (string) $event['client_ip_hash']) === 1, 'Evento sem HMAC do IP.');
    }

    $controller = file_get_contents(BASE_PATH . '/app/Controllers/AuthController.php') ?: '';
    $requestStart = strpos($controller, 'public function requestReset');
    $requestEnd = strpos($controller, 'public function resetForm', $requestStart ?: 0);
    $requestHandler = substr($controller, (int) $requestStart, ($requestEnd ?: strlen($controller)) - (int) $requestStart);
    $resetView = file_get_contents(BASE_PATH . '/views/auth/redefinir_senha.php') ?: '';
    $resetScript = file_get_contents(BASE_PATH . '/public/assets/js/password_reset.js') ?: '';
    $requestView = file_get_contents(BASE_PATH . '/views/auth/recuperar_senha.php') ?: '';
    $requestScript = file_get_contents(BASE_PATH . '/public/assets/js/password_recovery.js') ?: '';
    $mailingQueueTask = file_get_contents(BASE_PATH . '/tasks/process_mailing_queue.php') ?: '';
    $authQueueTask = file_get_contents(BASE_PATH . '/tasks/process_auth_email_outbox.php') ?: '';
    assertPasswordRecovery(str_contains($controller, "path: '/auth/senha/recuperar'"), 'Contrato OpenAPI de recuperação ausente.');
    assertPasswordRecovery(str_contains($requestHandler, 'PasswordRecoveryRequestService'), 'Controller não delega ao serviço transacional.');
    assertPasswordRecovery(!str_contains($requestHandler, 'HTTP_HOST'), 'Controller ainda confia no Host para montar links.');
    assertPasswordRecovery(!str_contains($requestHandler, 'sendPasswordReset'), 'SMTP ainda ocorre durante a requisição HTTP.');
    assertPasswordRecovery(str_contains($controller, "header('Referrer-Policy: no-referrer')"), 'Página do token não define Referrer-Policy.');
    assertPasswordRecovery(str_contains($controller, "header('X-Frame-Options: DENY')"), 'Página do token não bloqueia framing legado.');
    assertPasswordRecovery(str_contains($controller, "frame-ancestors 'none'"), 'CSP não bloqueia framing.');
    assertPasswordRecovery(str_contains($controller, "script-src 'self'"), 'CSP não restringe scripts à origem local.');
    assertPasswordRecovery(!str_contains($controller, "script-src 'self' 'unsafe-inline'"), 'CSP ainda permite JavaScript inline.');
    assertPasswordRecovery(str_contains($controller, "header('Location: /senha/redefinir/', true, 303)"), 'Landing não redireciona para URL limpa.');
    assertPasswordRecovery(str_contains($controller, "header('Location: /login/', true, 303)"), 'Cancelamento não redireciona ao login.');
    assertPasswordRecovery(str_contains($resetView, 'resetExchange'), 'Formulário não usa troca vinculada à sessão.');
    assertPasswordRecovery(!str_contains($resetView, 'resetToken'), 'Bearer continua embutido no DOM.');
    assertPasswordRecovery(!str_contains($resetView, 'cdn.jsdelivr.net'), 'Página sensível ainda carrega terceiro.');
    assertPasswordRecovery(str_contains($resetView, '<form id="passwordResetForm"'), 'Campos não estão em formulário semântico.');
    assertPasswordRecovery(str_contains($resetView, 'name="password"'), 'Nova senha não possui nome semântico.');
    assertPasswordRecovery(str_contains($resetView, 'name="password_confirm"'), 'Confirmação não possui nome semântico.');
    assertPasswordRecovery(substr_count($resetView, 'autocomplete="new-password"') === 2, 'Campos não declaram new-password.');
    assertPasswordRecovery(str_contains($resetView, 'src="/assets/js/password_reset.js"'), 'Página não usa o JavaScript local revisável.');
    assertPasswordRecovery(preg_match('/<script(?![^>]*\bsrc=)[^>]*>/i', $resetView) !== 1, 'Página ainda contém JavaScript inline.');
    assertPasswordRecovery(str_contains($resetScript, "form.addEventListener('submit'"), 'Script local não preserva o envio do formulário.');
    assertPasswordRecovery(str_contains($resetScript, 'JSON.stringify({exchange, password'), 'Script local não envia a troca da sessão.');
    assertPasswordRecovery(!str_contains($resetScript, 'innerHTML'), 'Script local usa sink HTML desnecessário.');
    assertPasswordRecovery(str_contains($requestView, 'src="/assets/js/password_recovery.js"'), 'View não carrega o cliente local de recuperação.');
    assertPasswordRecovery(str_contains($requestScript, 'response.status === 429'), 'Frontend não trata o novo status 429.');
    assertPasswordRecovery(str_contains($requestScript, "response.headers.get('Retry-After')"), 'Frontend ignora Retry-After.');
    assertPasswordRecovery(str_contains($requestHandler, 'fastcgi_finish_request'), 'Resposta FPM não é encerrada antes do despacho do worker.');
    assertPasswordRecovery(str_contains($requestHandler, 'AuthEmailOutboxDispatcher'), 'Handler não dispara o envio após aceitar a outbox.');
    assertPasswordRecovery(str_contains($mailingQueueTask, 'MailingEmailQueueService'), 'Executor de mala direta foi alterado indevidamente.');
    assertPasswordRecovery(!str_contains($mailingQueueTask, 'AuthEmailOutboxService'), 'Autenticação continua acoplada à fila de campanha tenant.');
    assertPasswordRecovery(str_contains($authQueueTask, 'processId($queueId)'), 'Worker de autenticação não restringe o processamento ao item disparado.');

    echo "OK: origem fixa, outbox criptografada/idempotente, limites deslizantes, resposta temporal uniforme, landing limpa e auditoria anônima.\n";
} finally {
    putenv('APP_ENCRYPTION_KEY=' . $originalEncryptionKey);
    putenv('APP_BASE_URL=' . $originalBaseUrl);
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    if (session_status() === PHP_SESSION_ACTIVE) {
        $_SESSION = [];
        session_destroy();
    }
    if ($subjectHashes !== []) {
        $placeholders = implode(',', array_fill(0, count($subjectHashes), '?'));
        $deleteEvents = $pdo->prepare(
            "DELETE FROM anonymous_security_events WHERE id > ? AND subject_hash IN ({$placeholders})"
        );
        $deleteEvents->execute(array_merge([$eventBaseline], array_values(array_unique($subjectHashes))));
    }
    foreach (array_unique($rateBucketHashes) as $bucketHash) {
        $pdo->prepare('DELETE FROM security_rate_limit_locks WHERE bucket_hash = :bucket_hash')
            ->execute(['bucket_hash' => $bucketHash]);
    }
    if ($userId > 0 || $secondUserId > 0 || $crossPurposeUserId > 0) {
        $ids = array_values(array_filter([$userId, $secondUserId, $crossPurposeUserId]));
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $pdo->prepare("DELETE FROM users WHERE id IN ({$placeholders})")->execute($ids);
    }
    if ($tenantId > 0) {
        $pdo->prepare('DELETE FROM tenants WHERE id = :id')->execute(['id' => $tenantId]);
    }
}
