<?php

declare(strict_types=1);

use App\Core\Database;
use App\Security\DataMasker;
use App\Security\Roles;
use App\Services\TwoFactorCodeService;
use App\Services\TwoFactorVerificationException;
use App\Services\TwoFactorVerificationService;

define('BASE_PATH', dirname(__DIR__));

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
function assertTwoFactor($condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

/** @param callable(): mixed $operation */
function expectTwoFactorFailure(callable $operation, int $status, string $reason): TwoFactorVerificationException
{
    try {
        $operation();
    } catch (TwoFactorVerificationException $exception) {
        assertTwoFactor($exception->statusCode() === $status, "Status inesperado para {$reason}.");
        assertTwoFactor(
            $exception->reasonCode() === $reason,
            "Reason code inesperado para {$reason}: {$exception->reasonCode()}."
        );
        return $exception;
    }

    throw new RuntimeException("A verificação deveria falhar com {$reason}.");
}

function twoFactorUuid(string $seed): string
{
    $hex = hash('sha256', $seed);
    return substr($hex, 0, 8) . '-'
        . substr($hex, 8, 4) . '-4'
        . substr($hex, 13, 3) . '-a'
        . substr($hex, 17, 3) . '-'
        . substr($hex, 20, 12);
}

/** @return array<string, mixed>|null */
function readTwoFactorBucket(PDO $pdo, string $hash): ?array
{
    $statement = $pdo->prepare('SELECT * FROM security_rate_limits WHERE bucket_hash = :hash');
    $statement->execute(['hash' => $hash]);
    return $statement->fetch(PDO::FETCH_ASSOC) ?: null;
}

/** @param array<string, mixed>|null $snapshot */
function restoreTwoFactorBucket(PDO $pdo, string $hash, ?array $snapshot): void
{
    $pdo->prepare('DELETE FROM security_rate_limits WHERE bucket_hash = :hash')->execute(['hash' => $hash]);
    if ($snapshot === null) {
        return;
    }

    $statement = $pdo->prepare(
        'INSERT INTO security_rate_limits
            (bucket_hash, action, actor_id, tenant_id, window_started_at, attempts, created_at, updated_at)
         VALUES
            (:bucket_hash, :action, :actor_id, :tenant_id, :window_started_at, :attempts, :created_at, :updated_at)'
    );
    $statement->execute($snapshot);
}

/** @return PDO */
function freshTwoFactorPdo(): PDO
{
    $config = require BASE_PATH . '/config/database.php';
    return new PDO(
        sprintf(
            'mysql:host=%s;dbname=%s;charset=%s',
            $config['host'],
            $config['database'],
            $config['charset']
        ),
        $config['username'],
        $config['password'],
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]
    );
}

$pdo = Database::getInstance()->getConnection();
$codeService = new TwoFactorCodeService();
$suffix = bin2hex(random_bytes(6));
$tenantId = 0;
$userId = 0;
$auditBaseline = (int) $pdo->query('SELECT COALESCE(MAX(id), 0) FROM audit_logs')->fetchColumn();
$clientIp = '198.51.100.' . random_int(1, 200);
$clientIpHash = hash('sha256', $clientIp);
$globalBucketHash = hash('sha256', 'two_factor_verify:global');
$globalBucketSnapshot = readTwoFactorBucket($pdo, $globalBucketHash);
$rateHashes = [$globalBucketHash, hash('sha256', "two_factor_verify:ip:{$clientIpHash}")];
$workerFiles = [];

try {
    $pdo->prepare(
        'INSERT INTO tenants (uuid, name, cnpj, subdominio, status, features)
         VALUES (:uuid, :name, :cnpj, :subdomain, 1, :features)'
    )->execute([
        'uuid' => twoFactorUuid($suffix),
        'name' => "Security Two Factor {$suffix}",
        'cnpj' => (string) (97000000000000 + random_int(0, 999999999999)),
        'subdomain' => "security-two-factor-{$suffix}",
        'features' => json_encode(['users'], JSON_THROW_ON_ERROR),
    ]);
    $tenantId = (int) $pdo->lastInsertId();

    $pdo->prepare(
        'INSERT INTO users (tenant_id, name, email, password, role, status)
         VALUES (:tenant_id, :name, :email, :password, :role, 1)'
    )->execute([
        'tenant_id' => $tenantId,
        'name' => 'Security Two Factor User',
        'email' => "security.two.factor.{$suffix}@example.test",
        'password' => password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT),
        'role' => Roles::OPERADOR_SINDICATO,
    ]);
    $userId = (int) $pdo->lastInsertId();
    $userBucketHash = hash('sha256', "two_factor_verify:user:{$userId}");
    $rateHashes[] = $userBucketHash;

    $insertChallenge = $pdo->prepare(
        'INSERT INTO user_2fa_codes (user_id, code_hash, expires_at)
         VALUES (:user_id, :code_hash, DATE_ADD(NOW(), INTERVAL 10 MINUTE))'
    );
    $insertChallenge->execute(['user_id' => $userId, 'code_hash' => $codeService->digest('246810')]);

    for ($attempt = 1; $attempt <= 5; $attempt++) {
        $reason = $attempt === 1
            ? 'invalid_code_format'
            : ($attempt === 5 ? 'challenge_attempt_limit' : 'invalid_code');
        $status = $attempt === 5 ? 401 : 422;
        $candidate = $attempt === 1 ? 'abc' : str_pad((string) $attempt, 6, '0', STR_PAD_LEFT);
        $failure = expectTwoFactorFailure(
            static fn () => (new TwoFactorVerificationService($pdo))->verify(
                $userId,
                1,
                $candidate,
                $clientIp
            ),
            $status,
            $reason
        );
        assertTwoFactor($failure->challengeInvalidated() === ($attempt === 5), 'Estado de invalidação do desafio incorreto.');

        if ($attempt < 5) {
            $pdo->prepare(
                'UPDATE user_2fa_codes SET attempt_blocked_until = DATE_SUB(NOW(), INTERVAL 1 SECOND)
                 WHERE user_id = :user_id'
            )->execute(['user_id' => $userId]);
        }
    }

    $challengeRead = $pdo->prepare(
        'SELECT id, attempt_count, used_at FROM user_2fa_codes WHERE user_id = :user_id'
    );
    $challengeRead->execute(['user_id' => $userId]);
    $blockedChallenge = $challengeRead->fetch(PDO::FETCH_ASSOC) ?: [];
    assertTwoFactor((int) ($blockedChallenge['attempt_count'] ?? 0) === 5, 'Tentativas não foram agregadas no desafio compartilhado.');
    assertTwoFactor(!empty($blockedChallenge['used_at']), 'Desafio não foi invalidado no limite agregado.');

    $pdo->prepare('DELETE FROM user_2fa_codes WHERE user_id = :user_id')->execute(['user_id' => $userId]);
    $insertChallenge->execute(['user_id' => $userId, 'code_hash' => $codeService->digest('246810')]);

    assertTwoFactor(function_exists('pcntl_fork'), 'Extensão pcntl necessária para o teste concorrente.');
    $startAt = microtime(true) + 0.4;
    $children = [];
    for ($worker = 0; $worker < 2; $worker++) {
        $resultFile = tempnam(sys_get_temp_dir(), 'sindg-2fa-');
        assertTwoFactor(is_string($resultFile), 'Não foi possível criar arquivo temporário do worker.');
        $workerFiles[] = $resultFile;
        $pid = pcntl_fork();
        assertTwoFactor($pid >= 0, 'Não foi possível iniciar worker concorrente.');

        if ($pid === 0) {
            while (microtime(true) < $startAt) {
                usleep(1000);
            }
            try {
                $workerPdo = freshTwoFactorPdo();
                (new TwoFactorVerificationService($workerPdo))->verify($userId, 1, '246810', $clientIp);
                file_put_contents($resultFile, 'success');
            } catch (TwoFactorVerificationException $exception) {
                file_put_contents($resultFile, 'failure:' . $exception->reasonCode());
            } catch (Throwable $exception) {
                file_put_contents($resultFile, 'error:' . get_class($exception));
            }
            exit(0);
        }

        $children[] = $pid;
    }
    foreach ($children as $pid) {
        pcntl_waitpid($pid, $status);
        assertTwoFactor(pcntl_wexitstatus($status) === 0, 'Worker concorrente terminou com erro.');
    }
    // Os filhos herdam o descritor do PDO original; o pai abre uma conexão nova
    // antes de continuar para não reutilizar um socket encerrado no fork.
    $pdo = freshTwoFactorPdo();
    $insertChallenge = $pdo->prepare(
        'INSERT INTO user_2fa_codes (user_id, code_hash, expires_at)
         VALUES (:user_id, :code_hash, DATE_ADD(NOW(), INTERVAL 10 MINUTE))'
    );
    $challengeRead = $pdo->prepare(
        'SELECT id, attempt_count, used_at FROM user_2fa_codes WHERE user_id = :user_id'
    );
    $workerResults = array_map(
        static fn (string $file): string => trim((string) file_get_contents($file)),
        $workerFiles
    );
    assertTwoFactor(count(array_filter($workerResults, static fn (string $result): bool => $result === 'success')) === 1, 'OTP concorrente autenticou quantidade diferente de uma sessão.');
    assertTwoFactor(count(array_filter($workerResults, static fn (string $result): bool => str_starts_with($result, 'failure:'))) === 1, 'Replay concorrente não foi recusado semanticamente.');

    $pdo->prepare('DELETE FROM user_2fa_codes WHERE user_id = :user_id')->execute(['user_id' => $userId]);
    $insertChallenge->execute(['user_id' => $userId, 'code_hash' => $codeService->digest('135790')]);
    $pdo->prepare('UPDATE tenants SET status = 0 WHERE id = :id')->execute(['id' => $tenantId]);
    $eligibilityFailure = expectTwoFactorFailure(
        static fn () => (new TwoFactorVerificationService($pdo))->verify($userId, 1, '135790', $clientIp),
        401,
        'tenant_inactive_or_missing'
    );
    assertTwoFactor($eligibilityFailure->challengeInvalidated(), 'Inelegibilidade não invalidou o desafio.');
    $challengeRead->execute(['user_id' => $userId]);
    assertTwoFactor(!empty(($challengeRead->fetch(PDO::FETCH_ASSOC) ?: [])['used_at']), 'Desafio inelegível continuou utilizável.');
    $pdo->prepare('UPDATE tenants SET status = 1 WHERE id = :id')->execute(['id' => $tenantId]);

    $pdo->prepare('DELETE FROM user_2fa_codes WHERE user_id = :user_id')->execute(['user_id' => $userId]);
    $insertChallenge->execute(['user_id' => $userId, 'code_hash' => $codeService->digest('112233')]);
    $pdo->prepare('DELETE FROM security_rate_limits WHERE bucket_hash = :hash')->execute(['hash' => $userBucketHash]);
    $pdo->prepare(
        "INSERT INTO security_rate_limits
            (bucket_hash, action, actor_id, tenant_id, window_started_at, attempts)
         VALUES (:hash, 'two_factor_verify_user', :actor_id, :tenant_id, NOW(), 10)"
    )->execute(['hash' => $userBucketHash, 'actor_id' => $userId, 'tenant_id' => $tenantId]);
    $rateFailure = expectTwoFactorFailure(
        static fn () => (new TwoFactorVerificationService($pdo))->verify($userId, 1, '112233', $clientIp),
        429,
        'two_factor_verify_user_rate_limit'
    );
    assertTwoFactor(($rateFailure->retryAfter() ?? 0) > 0, 'Limite compartilhado não informou Retry-After.');
    $userBucket = readTwoFactorBucket($pdo, $userBucketHash) ?: [];
    assertTwoFactor((int) ($userBucket['attempts'] ?? 0) === 11, 'Incremento do limite foi revertido ao negar a tentativa.');

    $auditRead = $pdo->prepare(
        'SELECT action, new_values FROM audit_logs
         WHERE id > :baseline AND user_id = :user_id ORDER BY id'
    );
    $auditRead->execute(['baseline' => $auditBaseline, 'user_id' => $userId]);
    $auditRows = $auditRead->fetchAll(PDO::FETCH_ASSOC) ?: [];
    $actions = array_map(static fn (array $row): string => (string) ($row['action'] ?? ''), $auditRows);
    foreach ([
        'TWO_FACTOR_ATTEMPT_DENIED',
        'TWO_FACTOR_CHALLENGE_BLOCKED',
        'TWO_FACTOR_VERIFIED',
        'TWO_FACTOR_ELIGIBILITY_DENIED',
        'TWO_FACTOR_RATE_LIMITED',
    ] as $action) {
        assertTwoFactor(in_array($action, $actions, true), "Evento semântico ausente: {$action}.");
    }
    $auditJson = json_encode($auditRows) ?: '';
    foreach (['246810', '135790', '112233', 'code_hash'] as $secret) {
        assertTwoFactor(!str_contains($auditJson, $secret), "Auditoria expôs material 2FA: {$secret}.");
    }
    foreach ($auditRows as $auditRow) {
        $values = json_decode((string) ($auditRow['new_values'] ?? ''), true) ?: [];
        assertTwoFactor(preg_match('/^[a-f0-9]{32}$/', (string) ($values['correlation_id'] ?? '')) === 1, 'Evento sem correlação válida.');
        assertTwoFactor(preg_match('/^[a-f0-9]{64}$/', (string) ($values['client_ip_hash'] ?? '')) === 1, 'Evento sem hash de IP.');
    }

    $masked = DataMasker::maskArray([
        'code' => '246810',
        'otp' => '135790',
        'one_time_code' => '112233',
        'reason_code' => 'invalid_code',
    ]);
    assertTwoFactor(($masked['code'] ?? '') === '********', 'Campo code não foi mascarado.');
    assertTwoFactor(($masked['otp'] ?? '') === '********', 'Campo otp não foi mascarado.');
    assertTwoFactor(($masked['one_time_code'] ?? '') === '********', 'Campo one_time_code não foi mascarado.');
    assertTwoFactor(($masked['reason_code'] ?? '') === 'invalid_code', 'Mascaramento ocultou reason_code legítimo.');

    $controller = file_get_contents(BASE_PATH . '/app/Controllers/AuthController.php') ?: '';
    $frontController = file_get_contents(BASE_PATH . '/public/index.php') ?: '';
    $client = file_get_contents(BASE_PATH . '/public/assets/js/two_factor.js') ?: '';
    $verifyStart = strpos($controller, 'public function verify2fa');
    $verifyEnd = strpos($controller, 'public function resend2fa', $verifyStart ?: 0);
    $verifyHandler = substr($controller, (int) $verifyStart, ($verifyEnd ?: strlen($controller)) - (int) $verifyStart);
    assertTwoFactor(str_contains($controller, "path: '/auth/2fa/verificar'"), 'Contrato OpenAPI 2FA ausente.');
    assertTwoFactor(str_contains($verifyHandler, 'TwoFactorVerificationService'), 'Controller não usa verificação transacional.');
    assertTwoFactor(!str_contains($verifyHandler, "pending_2fa']['attempts'"), 'Controller ainda limita por sessão.');
    assertTwoFactor(!str_contains($verifyHandler, 'SELECT id FROM user_2fa_codes'), 'Controller ainda separa validação e consumo.');
    assertTwoFactor(
        str_contains($frontController, "str_starts_with(\$requestPath, '/auth/')"),
        'Front controller ainda não exclui corpo de rotas de autenticação.'
    );
    assertTwoFactor(str_contains($client, "fetch('/auth/2fa/verificar/'"), 'Frontend não consome o endpoint esperado.');
    assertTwoFactor(str_contains($client, 'result.status === 401'), 'Frontend não redireciona desafios invalidados pelo status HTTP.');
    assertTwoFactor(!str_contains($client, "message.includes('Muitas tentativas')"), 'Frontend ainda depende de texto de erro para redirecionar.');

    echo "OK: tentativas 2FA agregadas, consumo concorrente único, elegibilidade, limites compartilhados, sigilo de logs e eventos semânticos.\n";
} finally {
    foreach ($workerFiles as $workerFile) {
        if (is_file($workerFile)) {
            unlink($workerFile);
        }
    }
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    if ($userId > 0) {
        $pdo->prepare('DELETE FROM audit_logs WHERE id > :baseline AND user_id = :user_id')
            ->execute(['baseline' => $auditBaseline, 'user_id' => $userId]);
    }
    foreach (array_unique($rateHashes) as $rateHash) {
        if ($rateHash === $globalBucketHash) {
            continue;
        }
        $pdo->prepare('DELETE FROM security_rate_limits WHERE bucket_hash = :hash')->execute(['hash' => $rateHash]);
    }
    restoreTwoFactorBucket($pdo, $globalBucketHash, $globalBucketSnapshot);
    if ($userId > 0) {
        $pdo->prepare('DELETE FROM users WHERE id = :id')->execute(['id' => $userId]);
    }
    if ($tenantId > 0) {
        $pdo->prepare('DELETE FROM tenants WHERE id = :id')->execute(['id' => $tenantId]);
    }
}
