<?php

declare(strict_types=1);

use App\Core\Database;
use App\Security\Roles;
use App\Services\TwoFactorCodeService;
use App\Services\TwoFactorResendException;
use App\Services\TwoFactorResendService;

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
function assertTwoFactorResend($condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

/** @param callable(): mixed $operation */
function expectTwoFactorResendFailure(
    callable $operation,
    int $status,
    string $reason
): TwoFactorResendException {
    try {
        $operation();
    } catch (TwoFactorResendException $exception) {
        assertTwoFactorResend($exception->statusCode() === $status, "Status inesperado para {$reason}.");
        assertTwoFactorResend($exception->reasonCode() === $reason, "Reason code inesperado para {$reason}.");
        return $exception;
    }

    throw new RuntimeException("A operação deveria falhar com {$reason}.");
}

function twoFactorResendUuid(string $seed): string
{
    $hex = hash('sha256', $seed);
    return substr($hex, 0, 8) . '-'
        . substr($hex, 8, 4) . '-4'
        . substr($hex, 13, 3) . '-a'
        . substr($hex, 17, 3) . '-'
        . substr($hex, 20, 12);
}

function freshTwoFactorResendPdo(): PDO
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

/** @return array<string, mixed>|null */
function readTwoFactorResendBucket(PDO $pdo, string $hash): ?array
{
    $statement = $pdo->prepare('SELECT * FROM security_rate_limits WHERE bucket_hash = :hash');
    $statement->execute(['hash' => $hash]);
    return $statement->fetch(PDO::FETCH_ASSOC) ?: null;
}

/** @param array<string, mixed>|null $snapshot */
function restoreTwoFactorResendBucket(PDO $pdo, string $hash, ?array $snapshot): void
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

/** @return array<string, mixed> */
function readTwoFactorResendChallenge(PDO $pdo, int $userId): array
{
    $statement = $pdo->prepare(
        'SELECT id, code_hash, expires_at, flow_started_at, used_at
         FROM user_2fa_codes WHERE user_id = :user_id'
    );
    $statement->execute(['user_id' => $userId]);
    return $statement->fetch(PDO::FETCH_ASSOC) ?: [];
}

$pdo = Database::getInstance()->getConnection();
$codeService = new TwoFactorCodeService();
$suffix = bin2hex(random_bytes(6));
$tenantId = 0;
$userIds = [];
$workerFiles = [];
$auditBaseline = (int) $pdo->query('SELECT COALESCE(MAX(id), 0) FROM audit_logs')->fetchColumn();
$globalBucketHash = hash('sha256', 'two_factor_resend:global');
$globalBucketSnapshot = readTwoFactorResendBucket($pdo, $globalBucketHash);
$rateHashes = [$globalBucketHash];

try {
    $pdo->prepare(
        'INSERT INTO tenants (uuid, name, cnpj, subdominio, status, features)
         VALUES (:uuid, :name, :cnpj, :subdomain, 1, :features)'
    )->execute([
        'uuid' => twoFactorResendUuid($suffix),
        'name' => "Security Two Factor Resend {$suffix}",
        'cnpj' => (string) (96000000000000 + random_int(0, 999999999999)),
        'subdomain' => "security-two-factor-resend-{$suffix}",
        'features' => json_encode(['users'], JSON_THROW_ON_ERROR),
    ]);
    $tenantId = (int) $pdo->lastInsertId();

    $insertUser = $pdo->prepare(
        'INSERT INTO users (tenant_id, name, email, password, role, status)
         VALUES (:tenant_id, :name, :email, :password, :role, 1)'
    );
    foreach (['main', 'race'] as $label) {
        $insertUser->execute([
            'tenant_id' => $tenantId,
            'name' => "Security 2FA Resend {$label}",
            'email' => "security.2fa.resend.{$label}.{$suffix}@example.test",
            'password' => password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT),
            'role' => Roles::OPERADOR_SINDICATO,
        ]);
        $userIds[$label] = (int) $pdo->lastInsertId();
    }
    $userId = $userIds['main'];

    $insertChallenge = $pdo->prepare(
        'INSERT INTO user_2fa_codes (user_id, code_hash, expires_at, flow_started_at)
         VALUES (:user_id, :code_hash, DATE_ADD(NOW(), INTERVAL 10 MINUTE), DATE_SUB(NOW(), INTERVAL 5 MINUTE))'
    );
    $insertChallenge->execute(['user_id' => $userId, 'code_hash' => $codeService->digest('123456')]);
    $initialChallenge = readTwoFactorResendChallenge($pdo, $userId);
    assertTwoFactorResend((int) ($initialChallenge['id'] ?? 0) > 0, 'Desafio inicial não foi criado.');

    $clientIp = '198.51.100.77';
    $ipHash = hash('sha256', $clientIp);
    $cooldownHash = hash('sha256', "two_factor_resend:cooldown:{$userId}");
    $userBucketHash = hash('sha256', "two_factor_resend:user:{$userId}");
    $ipBucketHash = hash('sha256', "two_factor_resend:ip:{$ipHash}");
    array_push($rateHashes, $cooldownHash, $userBucketHash, $ipBucketHash);

    $deliveries = [];
    $sender = static function (string $email, string $name, string $code) use (&$deliveries): string {
        $deliveries[] = compact('email', 'name', 'code');
        return '<security-resend-' . count($deliveries) . '@example.test>';
    };
    $service = new TwoFactorResendService($pdo, $codeService, $sender);

    $result = $service->resend($userId, 1, $clientIp);
    assertTwoFactorResend($result['cooldown_seconds'] === 60, 'Cooldown de sucesso divergente.');
    assertTwoFactorResend(count($deliveries) === 1, 'Primeiro reenvio não entregou exatamente um e-mail.');
    $firstResend = readTwoFactorResendChallenge($pdo, $userId);
    assertTwoFactorResend((int) $firstResend['id'] !== (int) $initialChallenge['id'], 'Reenvio não criou identificador imutável novo.');
    assertTwoFactorResend($firstResend['flow_started_at'] === $initialChallenge['flow_started_at'], 'Reenvio renovou o início do fluxo pré-autenticado.');
    assertTwoFactorResend(
        $codeService->matches((string) $deliveries[0]['code'], (string) $firstResend['code_hash']),
        'Código entregue não corresponde ao desafio confirmado.'
    );

    $cooldownFailure = expectTwoFactorResendFailure(
        static fn () => $service->resend($userId, 1, $clientIp),
        429,
        'two_factor_resend_cooldown_rate_limit'
    );
    assertTwoFactorResend(($cooldownFailure->retryAfter() ?? 0) > 0, 'Cooldown não informou Retry-After.');
    assertTwoFactorResend(count($deliveries) === 1, 'Chamada em cooldown enviou e-mail.');
    assertTwoFactorResend(readTwoFactorResendChallenge($pdo, $userId) === $firstResend, 'Cooldown alterou o desafio.');

    $ageCooldown = $pdo->prepare(
        'UPDATE security_rate_limits SET window_started_at = DATE_SUB(NOW(), INTERVAL 61 SECOND)
         WHERE bucket_hash = :hash'
    );
    $ageCooldown->execute(['hash' => $cooldownHash]);
    $service->resend($userId, 1, $clientIp);
    assertTwoFactorResend(count($deliveries) === 2, 'Segundo reenvio após cooldown não foi entregue.');

    // Refazer o primeiro fator substitui o desafio, mas não zera a janela compartilhada.
    $pdo->prepare('DELETE FROM user_2fa_codes WHERE user_id = :user_id')->execute(['user_id' => $userId]);
    $pdo->prepare(
        'INSERT INTO user_2fa_codes (user_id, code_hash, expires_at)
         VALUES (:user_id, :code_hash, DATE_ADD(NOW(), INTERVAL 10 MINUTE))'
    )->execute(['user_id' => $userId, 'code_hash' => $codeService->digest('234567')]);
    $ageCooldown->execute(['hash' => $cooldownHash]);
    $service->resend($userId, 1, $clientIp);
    assertTwoFactorResend(count($deliveries) === 3, 'Terceiro reenvio da janela não foi entregue.');

    $pdo->prepare('DELETE FROM user_2fa_codes WHERE user_id = :user_id')->execute(['user_id' => $userId]);
    $pdo->prepare(
        'INSERT INTO user_2fa_codes (user_id, code_hash, expires_at)
         VALUES (:user_id, :code_hash, DATE_ADD(NOW(), INTERVAL 10 MINUTE))'
    )->execute(['user_id' => $userId, 'code_hash' => $codeService->digest('345678')]);
    $beforeUserLimit = readTwoFactorResendChallenge($pdo, $userId);
    $ageCooldown->execute(['hash' => $cooldownHash]);
    $userLimit = expectTwoFactorResendFailure(
        static fn () => $service->resend($userId, 1, $clientIp),
        429,
        'two_factor_resend_user_rate_limit'
    );
    assertTwoFactorResend(($userLimit->retryAfter() ?? 0) > 0, 'Limite por usuário não informou Retry-After.');
    assertTwoFactorResend(count($deliveries) === 3, 'Novo login zerou o limite e permitiu quarto e-mail.');
    assertTwoFactorResend(readTwoFactorResendChallenge($pdo, $userId) === $beforeUserLimit, 'Limite por usuário alterou o desafio.');

    $pdo->prepare(
        'UPDATE security_rate_limits SET window_started_at = DATE_SUB(NOW(), INTERVAL 16 MINUTE)
         WHERE bucket_hash = :hash'
    )->execute(['hash' => $userBucketHash]);
    $ageCooldown->execute(['hash' => $cooldownHash]);
    $service->resend($userId, 1, $clientIp);
    assertTwoFactorResend(count($deliveries) === 4, 'Janela expirada não recuperou o reenvio.');
    assertTwoFactorResend((int) (readTwoFactorResendBucket($pdo, $userBucketHash)['attempts'] ?? 0) === 1, 'Janela não reiniciou o contador em um.');

    $ageCooldown->execute(['hash' => $cooldownHash]);
    $beforeDeliveryFailure = readTwoFactorResendChallenge($pdo, $userId);
    $failingService = new TwoFactorResendService(
        $pdo,
        $codeService,
        static function (): string {
            throw new RuntimeException('Falha SMTP simulada.');
        }
    );
    expectTwoFactorResendFailure(
        static fn () => $failingService->resend($userId, 1, $clientIp),
        503,
        'delivery_failed'
    );
    assertTwoFactorResend(readTwoFactorResendChallenge($pdo, $userId) === $beforeDeliveryFailure, 'Falha SMTP destruiu ou alterou o desafio anterior.');
    assertTwoFactorResend((int) (readTwoFactorResendBucket($pdo, $userBucketHash)['attempts'] ?? 0) === 1, 'Falha SMTP consumiu a cota útil do usuário.');
    assertTwoFactorResend((int) (readTwoFactorResendBucket($pdo, $cooldownHash)['attempts'] ?? -1) === 0, 'Falha SMTP manteve cooldown consumido.');

    $pdo->prepare('UPDATE tenants SET status = 0 WHERE id = :id')->execute(['id' => $tenantId]);
    $challengeBeforeIneligible = readTwoFactorResendChallenge($pdo, $userId);
    $ineligible = expectTwoFactorResendFailure(
        static fn () => $service->resend($userId, 1, $clientIp),
        401,
        'tenant_inactive_or_missing'
    );
    assertTwoFactorResend($ineligible->challengeInvalidated(), 'Tenant inativo não invalidou o fluxo pendente.');
    $challengeAfterIneligible = readTwoFactorResendChallenge($pdo, $userId);
    assertTwoFactorResend(!empty($challengeAfterIneligible['used_at']), 'Desafio de tenant inativo continuou utilizável.');
    assertTwoFactorResend(count($deliveries) === 4, 'Tenant inativo disparou e-mail.');
    assertTwoFactorResend((int) $challengeBeforeIneligible['id'] === (int) $challengeAfterIneligible['id'], 'Inelegibilidade substituiu o desafio em vez de invalidá-lo.');
    $pdo->prepare('UPDATE tenants SET status = 1 WHERE id = :id')->execute(['id' => $tenantId]);

    $pdo->prepare('DELETE FROM user_2fa_codes WHERE user_id = :user_id')->execute(['user_id' => $userId]);
    $pdo->prepare(
        'INSERT INTO user_2fa_codes (user_id, code_hash, expires_at, flow_started_at)
         VALUES (:user_id, :code_hash, DATE_ADD(NOW(), INTERVAL 10 MINUTE), DATE_SUB(NOW(), INTERVAL 31 MINUTE))'
    )->execute(['user_id' => $userId, 'code_hash' => $codeService->digest('456789')]);
    $expiredFlow = expectTwoFactorResendFailure(
        static fn () => $service->resend($userId, 1, $clientIp),
        401,
        'preauthentication_flow_expired'
    );
    assertTwoFactorResend($expiredFlow->challengeInvalidated(), 'Fluxo pré-autenticado longo não foi invalidado.');
    $missingIdentity = expectTwoFactorResendFailure(
        static fn () => $service->resend(2147483647, 1, $clientIp),
        401,
        'identity_or_challenge_unavailable'
    );
    assertTwoFactorResend($missingIdentity->challengeInvalidated(), 'Identidade removida não encerrou o fluxo pendente.');

    // Duas sessões concorrentes: somente a chamada que entrega o desafio confirmado vence.
    $raceUserId = $userIds['race'];
    $pdo->prepare(
        'INSERT INTO user_2fa_codes (user_id, code_hash, expires_at)
         VALUES (:user_id, :code_hash, DATE_ADD(NOW(), INTERVAL 10 MINUTE))'
    )->execute(['user_id' => $raceUserId, 'code_hash' => $codeService->digest('567890')]);
    $raceIp = '203.0.113.88';
    $raceIpHash = hash('sha256', $raceIp);
    array_push(
        $rateHashes,
        hash('sha256', "two_factor_resend:cooldown:{$raceUserId}"),
        hash('sha256', "two_factor_resend:user:{$raceUserId}"),
        hash('sha256', "two_factor_resend:ip:{$raceIpHash}")
    );
    assertTwoFactorResend(function_exists('pcntl_fork'), 'Extensão pcntl necessária para o teste concorrente.');
    $startAt = microtime(true) + 0.4;
    $children = [];
    for ($worker = 0; $worker < 2; $worker++) {
        $resultFile = tempnam(sys_get_temp_dir(), 'sindg-2fa-resend-');
        assertTwoFactorResend(is_string($resultFile), 'Não foi possível criar arquivo do worker.');
        $workerFiles[] = $resultFile;
        $pid = pcntl_fork();
        assertTwoFactorResend($pid >= 0, 'Não foi possível iniciar worker concorrente.');
        if ($pid === 0) {
            while (microtime(true) < $startAt) {
                usleep(1000);
            }
            $sent = false;
            try {
                $workerPdo = freshTwoFactorResendPdo();
                $workerService = new TwoFactorResendService(
                    $workerPdo,
                    null,
                    static function () use (&$sent): string {
                        $sent = true;
                        usleep(150000);
                        return '<race-message@example.test>';
                    }
                );
                $workerService->resend($raceUserId, 1, $raceIp);
                file_put_contents($resultFile, $sent ? 'success:sent' : 'success:not-sent');
            } catch (TwoFactorResendException $exception) {
                file_put_contents($resultFile, 'failure:' . $exception->reasonCode() . ':' . ($sent ? 'sent' : 'not-sent'));
            } catch (Throwable $exception) {
                file_put_contents($resultFile, 'error:' . $exception::class);
            }
            exit(0);
        }
        $children[] = $pid;
    }
    foreach ($children as $pid) {
        pcntl_waitpid($pid, $status);
        assertTwoFactorResend(pcntl_wexitstatus($status) === 0, 'Worker concorrente terminou com erro.');
    }
    $workerResults = array_map(static fn (string $file): string => trim((string) file_get_contents($file)), $workerFiles);
    assertTwoFactorResend(count(array_filter($workerResults, static fn (string $value): bool => $value === 'success:sent')) === 1, 'Concorrência não produziu exatamente um envio confirmado.');
    assertTwoFactorResend(count(array_filter($workerResults, static fn (string $value): bool => str_contains($value, 'cooldown_rate_limit:not-sent'))) === 1, 'Concorrente perdedor enviou e-mail ou não foi limitado.');
    $pdo = freshTwoFactorResendPdo();

    $auditRead = $pdo->prepare(
        'SELECT action, new_values FROM audit_logs
         WHERE id > :baseline AND user_id IN (:main_user, :race_user)
         ORDER BY id'
    );
    $auditRead->execute([
        'baseline' => $auditBaseline,
        'main_user' => $userId,
        'race_user' => $raceUserId,
    ]);
    $auditRows = $auditRead->fetchAll(PDO::FETCH_ASSOC) ?: [];
    $actions = array_map(static fn (array $row): string => (string) ($row['action'] ?? ''), $auditRows);
    foreach ([
        'TWO_FACTOR_RESEND_SUCCEEDED',
        'TWO_FACTOR_RESEND_RATE_LIMITED',
        'TWO_FACTOR_RESEND_ELIGIBILITY_DENIED',
        'TWO_FACTOR_RESEND_DELIVERY_FAILED',
    ] as $requiredAction) {
        assertTwoFactorResend(in_array($requiredAction, $actions, true), "Evento semântico ausente: {$requiredAction}.");
    }
    $auditJson = json_encode($auditRows) ?: '';
    foreach (['123456', '234567', '345678', '456789', '567890', 'code_hash', '@example.test>'] as $secret) {
        assertTwoFactorResend(!str_contains($auditJson, $secret), "Auditoria expôs material sensível: {$secret}.");
    }
    foreach ($auditRows as $auditRow) {
        $values = json_decode((string) ($auditRow['new_values'] ?? ''), true) ?: [];
        assertTwoFactorResend(preg_match('/^[a-f0-9]{32}$/', (string) ($values['correlation_id'] ?? '')) === 1, 'Evento sem correlação válida.');
        assertTwoFactorResend(preg_match('/^[a-f0-9]{64}$/', (string) ($values['client_ip_hash'] ?? '')) === 1, 'Evento sem hash de IP.');
    }

    $controller = file_get_contents(BASE_PATH . '/app/Controllers/AuthController.php') ?: '';
    $client = file_get_contents(BASE_PATH . '/public/assets/js/two_factor.js') ?: '';
    $handlerStart = strpos($controller, 'public function resend2fa');
    $handlerEnd = strpos($controller, 'private function finalizeLogin', $handlerStart ?: 0);
    $handler = substr($controller, (int) $handlerStart, ($handlerEnd ?: strlen($controller)) - (int) $handlerStart);
    assertTwoFactorResend(str_contains($controller, "path: '/auth/2fa/reenviar'"), 'Contrato OpenAPI do reenvio ausente.');
    assertTwoFactorResend(str_contains($handler, 'TwoFactorResendService'), 'Controller não delega ao serviço transacional.');
    assertTwoFactorResend(!str_contains($handler, 'resend_count') && !str_contains($handler, 'DELETE FROM user_2fa_codes'), 'Controller ainda mantém lógica concorrente duplicada.');
    assertTwoFactorResend(str_contains($client, 'result.status === 429') && str_contains($client, 'data?.retry_after'), 'Frontend não respeita Retry-After do servidor.');
    assertTwoFactorResend(str_contains($client, 'result.status === 401'), 'Frontend não encerra fluxo inelegível.');

    echo "OK: reenvio 2FA com janela compartilhada, concorrência serializada, elegibilidade, recuperação, compensação SMTP e auditoria sem OTP.\n";
} finally {
    foreach ($workerFiles as $workerFile) {
        if (is_file($workerFile)) {
            unlink($workerFile);
        }
    }
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    if ($userIds !== []) {
        $placeholders = implode(',', array_fill(0, count($userIds), '?'));
        $ids = array_values($userIds);
        $pdo->prepare("DELETE FROM audit_logs WHERE id > ? AND user_id IN ({$placeholders})")
            ->execute(array_merge([$auditBaseline], $ids));
    }
    foreach (array_unique($rateHashes) as $rateHash) {
        if ($rateHash === $globalBucketHash) {
            continue;
        }
        $pdo->prepare('DELETE FROM security_rate_limits WHERE bucket_hash = :hash')->execute(['hash' => $rateHash]);
    }
    restoreTwoFactorResendBucket($pdo, $globalBucketHash, $globalBucketSnapshot);
    foreach (array_reverse($userIds) as $userId) {
        $pdo->prepare('DELETE FROM users WHERE id = :id')->execute(['id' => $userId]);
    }
    if ($tenantId > 0) {
        $pdo->prepare('DELETE FROM tenants WHERE id = :id')->execute(['id' => $tenantId]);
    }
}
