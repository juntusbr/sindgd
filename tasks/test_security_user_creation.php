<?php

declare(strict_types=1);

use App\Core\Database;
use App\Security\Roles;
use App\Services\SmtpMailerService;
use App\Services\UserCreationException;
use App\Services\UserCreationService;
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
function assertSecurityTest($condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

/** @param callable(): mixed $operation */
function expectCreationFailure(callable $operation, int $status, string $reason): UserCreationException
{
    try {
        $operation();
    } catch (UserCreationException $exception) {
        assertSecurityTest($exception->statusCode() === $status, "Status inesperado para {$reason}.");
        assertSecurityTest($exception->reasonCode() === $reason, "Reason code inesperado para {$reason}.");
        return $exception;
    }

    throw new RuntimeException("A operação deveria falhar com {$reason}.");
}

function freshUserCreationPdo(): PDO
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

/**
 * @param array<string, mixed> $sessionActor
 * @param list<string> $emails
 * @return list<string>
 */
function runConcurrentUserCreations(array $sessionActor, int $tenantId, array $emails): array
{
    assertSecurityTest(function_exists('proc_open'), 'proc_open é necessário para o teste concorrente de licença.');
    $startAt = microtime(true) + 0.5;
    $workers = [];

    foreach ($emails as $index => $email) {
        $payload = base64_encode(json_encode([
            'start_at' => $startAt,
            'session_actor' => $sessionActor,
            'tenant_id' => $tenantId,
            'email' => $email,
            'name' => 'Concurrent License Worker ' . ($index + 1),
        ], JSON_THROW_ON_ERROR));
        $pipes = [];
        $process = proc_open(
            [PHP_BINARY, __FILE__, '--license-worker', $payload],
            [
                1 => ['pipe', 'w'],
                2 => ['pipe', 'w'],
            ],
            $pipes,
            BASE_PATH
        );
        assertSecurityTest(is_resource($process), 'Não foi possível iniciar worker concorrente de licença.');
        $workers[] = ['process' => $process, 'pipes' => $pipes];
    }

    $results = [];
    foreach ($workers as $worker) {
        $stdout = trim((string) stream_get_contents($worker['pipes'][1]));
        $stderr = trim((string) stream_get_contents($worker['pipes'][2]));
        fclose($worker['pipes'][1]);
        fclose($worker['pipes'][2]);
        $status = proc_close($worker['process']);
        assertSecurityTest($status === 0, 'Worker concorrente falhou: ' . ($stderr !== '' ? $stderr : $stdout));
        $results[] = $stdout;
    }

    return $results;
}

if (($argv[1] ?? '') === '--license-worker') {
    try {
        $encoded = (string) ($argv[2] ?? '');
        $decoded = base64_decode($encoded, true);
        $payload = is_string($decoded) ? json_decode($decoded, true, 16, JSON_THROW_ON_ERROR) : null;
        if (!is_array($payload)) {
            throw new RuntimeException('Payload do worker inválido.');
        }

        while (microtime(true) < (float) ($payload['start_at'] ?? 0)) {
            usleep(1000);
        }

        $workerService = new UserCreationService(
            freshUserCreationPdo(),
            static function (): void {
            }
        );
        $result = $workerService->createTenantUser(
            (array) ($payload['session_actor'] ?? []),
            (int) ($payload['tenant_id'] ?? 0),
            (string) ($payload['name'] ?? ''),
            (string) ($payload['email'] ?? ''),
            Roles::OPERADOR_SINDICATO,
            false,
            null
        );
        echo 'success:' . (int) ($result['user']['id'] ?? 0);
    } catch (UserCreationException $exception) {
        echo 'failure:' . $exception->reasonCode();
    } catch (Throwable $exception) {
        fwrite(STDERR, get_class($exception) . ': ' . $exception->getMessage());
        exit(1);
    }
    exit(0);
}

$pdo = Database::getInstance()->getConnection();
$suffix = bin2hex(random_bytes(6));
$actorEmail = "security.actor.{$suffix}@example.test";
$createdEmail = "security.created.{$suffix}@example.test";
$failedEmail = "security.failed.{$suffix}@example.test";
$limitEmail = "security.limit.{$suffix}@example.test";
$missingLimitEmails = [
    "security.missing-limit-a.{$suffix}@example.test",
    "security.missing-limit-b.{$suffix}@example.test",
];
$finiteRaceEmails = [
    "security.finite-race-a.{$suffix}@example.test",
    "security.finite-race-b.{$suffix}@example.test",
];
$actorId = 0;
$createdUserId = 0;
$tenantId = 0;
$otherTenantId = 0;
$originalLimits = null;
$auditBaseline = (int) $pdo->query('SELECT COALESCE(MAX(id), 0) FROM audit_logs')->fetchColumn();
$capturedInvitation = [];
$tenantBucketHash = '';
$tenantBucketSnapshot = null;
$superAdminId = 0;

try {
    $tenant = $pdo->query(
        'SELECT tenants.id, tenant_limits.max_users, tenant_limits.max_companies,
                tenant_limits.subscription_expires_at
         FROM tenants
         INNER JOIN tenant_limits ON tenant_limits.tenant_id = tenants.id
         WHERE tenants.status = 1
         ORDER BY tenants.id
         LIMIT 1'
    )->fetch(PDO::FETCH_ASSOC);
    assertSecurityTest(is_array($tenant), 'Nenhum tenant ativo com limites foi encontrado.');
    $tenantId = (int) $tenant['id'];
    $originalLimits = [
        'max_users' => $tenant['max_users'] === null ? null : (int) $tenant['max_users'],
        'max_companies' => $tenant['max_companies'] === null ? null : (int) $tenant['max_companies'],
        'subscription_expires_at' => $tenant['subscription_expires_at'],
    ];
    $tenantBucketHash = hash('sha256', "tenant_user_create:tenant:{$tenantId}");
    $tenantBucketRead = $pdo->prepare('SELECT * FROM security_rate_limits WHERE bucket_hash = :hash');
    $tenantBucketRead->execute(['hash' => $tenantBucketHash]);
    $tenantBucketSnapshot = $tenantBucketRead->fetch(PDO::FETCH_ASSOC) ?: null;

    $other = $pdo->prepare('SELECT id FROM tenants WHERE status = 1 AND id <> :id ORDER BY id LIMIT 1');
    $other->execute(['id' => $tenantId]);
    $otherTenantId = (int) $other->fetchColumn();
    assertSecurityTest($otherTenantId > 0, 'É necessário um segundo tenant ativo para testar impersonação.');

    $pdo->prepare('UPDATE tenant_limits SET max_users = NULL WHERE tenant_id = :id')
        ->execute(['id' => $tenantId]);

    $insertActor = $pdo->prepare(
        'INSERT INTO users (tenant_id, name, email, password, role, status)
         VALUES (:tenant_id, :name, :email, :password, :role, 1)'
    );
    $insertActor->execute([
        'tenant_id' => $tenantId,
        'name' => 'Security Integration Actor',
        'email' => $actorEmail,
        'password' => password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT),
        'role' => Roles::ADMIN_SINDICATO,
    ]);
    $actorId = (int) $pdo->lastInsertId();
    $sessionActor = ['id' => $actorId, 'tenant_id' => $tenantId, 'role' => Roles::ADMIN_SINDICATO];

    $service = new UserCreationService(
        $pdo,
        static function (string $email, string $name, string $link) use (&$capturedInvitation): void {
            $capturedInvitation = compact('email', 'name', 'link');
        }
    );

    expectCreationFailure(
        static fn () => $service->createTenantUser(
            $sessionActor,
            $tenantId,
            '<img src=x onerror=alert(1)>',
            $createdEmail,
            Roles::OPERADOR_SINDICATO,
            false,
            null
        ),
        422,
        'invalid_name'
    );

    $result = $service->createTenantUser(
        $sessionActor,
        $tenantId,
        'Pessoa "onmouseover=alert(1)"',
        strtoupper($createdEmail),
        Roles::OPERADOR_SINDICATO,
        false,
        null
    );
    $createdUserId = (int) ($result['user']['id'] ?? 0);
    assertSecurityTest($createdUserId > 0, 'O usuário principal não foi criado.');
    assertSecurityTest(($result['user']['email'] ?? '') === $createdEmail, 'O e-mail não foi normalizado.');
    assertSecurityTest(!array_key_exists('new_password', $result), 'A resposta expôs new_password.');
    assertSecurityTest(!str_contains(json_encode($result) ?: '', 'password'), 'A resposta expôs material de senha.');
    assertSecurityTest(($capturedInvitation['email'] ?? '') === $createdEmail, 'O convite não foi endereçado ao titular.');

    $link = (string) ($capturedInvitation['link'] ?? '');
    parse_str((string) parse_url($link, PHP_URL_QUERY), $linkQuery);
    $plainToken = (string) ($linkQuery['token'] ?? '');
    assertSecurityTest(preg_match('/^[a-f0-9]{64}$/', $plainToken) === 1, 'Token de convite sem 256 bits.');

    $tokenStatement = $pdo->prepare(
        'SELECT token_hash, expires_at > NOW() AS valid_now, used_at
         FROM user_password_reset_tokens WHERE user_id = :user_id'
    );
    $tokenStatement->execute(['user_id' => $createdUserId]);
    $tokenRow = $tokenStatement->fetch(PDO::FETCH_ASSOC);
    assertSecurityTest(is_array($tokenRow), 'Token de convite não persistido.');
    assertSecurityTest(hash_equals((string) $tokenRow['token_hash'], hash('sha256', $plainToken)), 'Hash do token divergente.');
    assertSecurityTest((int) $tokenRow['valid_now'] === 1 && $tokenRow['used_at'] === null, 'Convite não nasceu válido e de uso único.');

    $userRow = $pdo->prepare('SELECT tenant_id, password, credential_activated_at FROM users WHERE id = :id');
    $userRow->execute(['id' => $createdUserId]);
    $storedUser = $userRow->fetch(PDO::FETCH_ASSOC);
    assertSecurityTest((int) ($storedUser['tenant_id'] ?? 0) === $tenantId, 'Tenant persistido divergiu do solicitado.');
    assertSecurityTest(!password_verify('SgABCD!123', (string) ($storedUser['password'] ?? '')), 'Senha provisória histórica ainda funciona.');
    assertSecurityTest(($storedUser['credential_activated_at'] ?? null) === null, 'Conta criada por convite nasceu como credencial ativada.');

    $duplicate = expectCreationFailure(
        static fn () => $service->createTenantUser(
            $sessionActor,
            $tenantId,
            'Duplicate Probe',
            $createdEmail,
            Roles::OPERADOR_SINDICATO,
            false,
            null
        ),
        422,
        'identity_conflict'
    );
    assertSecurityTest(
        $duplicate->getMessage() === 'Não foi possível criar usuário com os dados informados.',
        'A duplicidade ainda revela que o e-mail está cadastrado.'
    );

    $superAdminId = (int) $pdo->query(
        "SELECT id FROM users WHERE role = 'super_admin' AND status = 1 ORDER BY id LIMIT 1"
    )->fetchColumn();
    assertSecurityTest($superAdminId > 0, 'Nenhum superadmin ativo para teste de impersonação.');
    $superSession = ['id' => $superAdminId, 'role' => Roles::SUPER_ADMIN, 'tenant_id' => $tenantId];
    expectCreationFailure(
        static fn () => $service->createTenantUser(
            $superSession,
            $otherTenantId,
            'Impersonation Mismatch',
            "security.impersonation.{$suffix}@example.test",
            Roles::OPERADOR_SINDICATO,
            true,
            $tenantId
        ),
        403,
        'impersonation_tenant_mismatch'
    );

    $pdo->prepare('UPDATE users SET status = 0 WHERE id = :id')->execute(['id' => $actorId]);
    expectCreationFailure(
        static fn () => $service->createTenantUser(
            $sessionActor,
            $tenantId,
            'Inactive Actor Attempt',
            "security.inactive.{$suffix}@example.test",
            Roles::OPERADOR_SINDICATO,
            false,
            null
        ),
        403,
        'actor_inactive'
    );
    $pdo->prepare('UPDATE users SET status = 1 WHERE id = :id')->execute(['id' => $actorId]);

    $pdo->prepare('DELETE FROM users WHERE id = :id')->execute(['id' => $createdUserId]);
    $createdUserId = 0;
    $activeCount = $pdo->prepare(
        "SELECT COUNT(*) FROM users WHERE tenant_id = :tenant_id AND status = 1 AND role <> 'super_admin'"
    );
    $activeCount->execute(['tenant_id' => $tenantId]);
    $pdo->prepare('UPDATE tenant_limits SET max_users = :max_users WHERE tenant_id = :tenant_id')
        ->execute(['max_users' => (int) $activeCount->fetchColumn(), 'tenant_id' => $tenantId]);
    expectCreationFailure(
        static fn () => $service->createTenantUser(
            $sessionActor,
            $tenantId,
            'License Limit Attempt',
            $limitEmail,
            Roles::OPERADOR_SINDICATO,
            false,
            null
        ),
        403,
        'license_limit_reached'
    );
    assertSecurityTest(
        (int) $pdo->query("SELECT COUNT(*) FROM users WHERE email = " . $pdo->quote($limitEmail))->fetchColumn() === 0,
        'Uma conta foi criada além do limite de licenças.'
    );

    $actorBucket = hash('sha256', "tenant_user_create:actor:{$actorId}:tenant:{$tenantId}");
    foreach ([$actorBucket, $tenantBucketHash] as $bucketHash) {
        $pdo->prepare('DELETE FROM security_rate_limits WHERE bucket_hash = :hash')->execute(['hash' => $bucketHash]);
    }
    $pdo->prepare('DELETE FROM tenant_limits WHERE tenant_id = :tenant_id')->execute(['tenant_id' => $tenantId]);

    $missingLimitResults = runConcurrentUserCreations($sessionActor, $tenantId, $missingLimitEmails);
    assertSecurityTest(
        count(array_filter($missingLimitResults, static fn (string $result): bool => str_starts_with($result, 'success:'))) === 2,
        'Criações concorrentes não concluíram após materializar o limite ilimitado: ' . implode(', ', $missingLimitResults)
    );

    $materializedLimits = $pdo->prepare(
        'SELECT max_users, max_companies, subscription_expires_at
         FROM tenant_limits WHERE tenant_id = :tenant_id'
    );
    $materializedLimits->execute(['tenant_id' => $tenantId]);
    $materialized = $materializedLimits->fetch(PDO::FETCH_ASSOC);
    assertSecurityTest(is_array($materialized), 'Linha de limites ausente não foi materializada.');
    assertSecurityTest(
        $materialized['max_users'] === null
        && $materialized['max_companies'] === null
        && $materialized['subscription_expires_at'] === null,
        'Linha materializada não representa plano explicitamente ilimitado.'
    );
    $limitRowCount = $pdo->prepare('SELECT COUNT(*) FROM tenant_limits WHERE tenant_id = :tenant_id');
    $limitRowCount->execute(['tenant_id' => $tenantId]);
    assertSecurityTest((int) $limitRowCount->fetchColumn() === 1, 'Concorrência criou configuração de limites duplicada.');
    $defaultAudit = $pdo->prepare(
        "SELECT COUNT(*) FROM audit_logs
         WHERE id > :baseline
           AND user_id = :actor_id
           AND tenant_id = :tenant_id
           AND action = 'TENANT_LIMITS_DEFAULTED_UNLIMITED'
           AND JSON_UNQUOTE(JSON_EXTRACT(new_values, '$.reason')) = 'missing_tenant_limits'
           AND JSON_UNQUOTE(JSON_EXTRACT(new_values, '$.max_users')) = 'unlimited'
           AND JSON_UNQUOTE(JSON_EXTRACT(new_values, '$.max_companies')) = 'unlimited'"
    );
    $defaultAudit->execute([
        'baseline' => $auditBaseline,
        'actor_id' => $actorId,
        'tenant_id' => $tenantId,
    ]);
    assertSecurityTest((int) $defaultAudit->fetchColumn() === 1, 'Autocorreção concorrente não gerou exatamente um evento seguro.');

    $activeCount->execute(['tenant_id' => $tenantId]);
    $pdo->prepare('UPDATE tenant_limits SET max_users = :max_users WHERE tenant_id = :tenant_id')
        ->execute(['max_users' => (int) $activeCount->fetchColumn(), 'tenant_id' => $tenantId]);
    foreach ([$actorBucket, $tenantBucketHash] as $bucketHash) {
        $pdo->prepare('DELETE FROM security_rate_limits WHERE bucket_hash = :hash')->execute(['hash' => $bucketHash]);
    }
    $finiteRaceResults = runConcurrentUserCreations($sessionActor, $tenantId, $finiteRaceEmails);
    assertSecurityTest(
        count(array_filter($finiteRaceResults, static fn (string $result): bool => $result === 'failure:license_limit_reached')) === 2,
        'Limite finito foi ultrapassado por concorrência: ' . implode(', ', $finiteRaceResults)
    );
    $finiteRaceLookup = $pdo->prepare(
        'SELECT COUNT(*) FROM users WHERE email IN (:email_a, :email_b)'
    );
    $finiteRaceLookup->execute([
        'email_a' => $finiteRaceEmails[0],
        'email_b' => $finiteRaceEmails[1],
    ]);
    assertSecurityTest((int) $finiteRaceLookup->fetchColumn() === 0, 'Concorrência persistiu usuário além do limite finito.');

    $pdo->prepare('UPDATE tenant_limits SET max_users = NULL WHERE tenant_id = :id')->execute(['id' => $tenantId]);
    $bucket = $pdo->prepare(
        "INSERT INTO security_rate_limits
            (bucket_hash, action, actor_id, tenant_id, window_started_at, attempts)
         VALUES (:hash, 'tenant_user_create_actor', :actor_id, :tenant_id, NOW(), 10)
         ON DUPLICATE KEY UPDATE window_started_at = NOW(), attempts = 10"
    );
    $bucket->execute(['hash' => $actorBucket, 'actor_id' => $actorId, 'tenant_id' => $tenantId]);
    $rateFailure = expectCreationFailure(
        static fn () => $service->createTenantUser(
            $sessionActor,
            $tenantId,
            'Rate Limited Attempt',
            "security.rate.{$suffix}@example.test",
            Roles::OPERADOR_SINDICATO,
            false,
            null
        ),
        429,
        'rate_limit_exceeded'
    );
    assertSecurityTest(($rateFailure->retryAfter() ?? 0) > 0, '429 sem Retry-After calculado.');
    $attempts = $pdo->prepare('SELECT attempts FROM security_rate_limits WHERE bucket_hash = :hash');
    $attempts->execute(['hash' => $actorBucket]);
    assertSecurityTest((int) $attempts->fetchColumn() === 11, 'Tentativa limitada não foi contabilizada de forma durável.');
    $pdo->prepare('DELETE FROM security_rate_limits WHERE bucket_hash = :hash')->execute(['hash' => $actorBucket]);

    $failingService = new UserCreationService(
        $pdo,
        static function (): void {
            throw new RuntimeException('Falha SMTP simulada.');
        }
    );
    expectCreationFailure(
        static fn () => $failingService->createTenantUser(
            $sessionActor,
            $tenantId,
            'Failed Invitation',
            $failedEmail,
            Roles::OPERADOR_SINDICATO,
            false,
            null
        ),
        503,
        'invitation_delivery_failed'
    );
    $failedLookup = $pdo->prepare('SELECT COUNT(*) FROM users WHERE email = :email');
    $failedLookup->execute(['email' => $failedEmail]);
    assertSecurityTest((int) $failedLookup->fetchColumn() === 0, 'Falha de SMTP deixou conta órfã ativa.');

    try {
        (new SmtpMailerService([]))->send("victim@example.test\r\nRCPT TO:<attacker@example.test>", '', 'Teste', '<p>Teste</p>');
        throw new RuntimeException('Destinatário SMTP com CRLF não foi rejeitado.');
    } catch (RuntimeException $exception) {
        assertSecurityTest(str_contains($exception->getMessage(), 'e-mail inválido'), 'A validação SMTP não falhou antes da conexão.');
    }

    $usersView = file_get_contents(BASE_PATH . '/views/pages/users.php') ?: '';
    $renderStart = strpos($usersView, 'function renderUsers');
    $renderEnd = strpos($usersView, 'function applyFilters', $renderStart ?: 0);
    $renderBlock = substr($usersView, (int) $renderStart, ($renderEnd ?: strlen($usersView)) - (int) $renderStart);
    assertSecurityTest(!str_contains($renderBlock, '${user.name}'), 'A listagem ainda interpola user.name em HTML.');
    assertSecurityTest(!str_contains($renderBlock, '${user.email}'), 'A listagem ainda interpola user.email em HTML.');
    assertSecurityTest(str_contains($renderBlock, 'cell.textContent = String(value'), 'A listagem não usa textContent para identidade.');

    $controller = file_get_contents(BASE_PATH . '/app/Controllers/ShzAdminController.php') ?: '';
    $handlerStart = strpos($controller, 'public function sindicatoCreateUser');
    $handlerEnd = strpos($controller, '#[OA\\Put(', $handlerStart ?: 0);
    $handler = substr($controller, (int) $handlerStart, ($handlerEnd ?: strlen($controller)) - (int) $handlerStart);
    assertSecurityTest(!str_contains($handler, 'new_password'), 'O endpoint ainda devolve senha em texto claro.');

    $auditActions = $pdo->prepare(
        'SELECT action FROM audit_logs
         WHERE id > :baseline AND user_id IN (:actor_id, :super_id)'
    );
    $auditActions->execute([
        'baseline' => $auditBaseline,
        'actor_id' => $actorId,
        'super_id' => $superAdminId,
    ]);
    $actions = array_map('strval', $auditActions->fetchAll(PDO::FETCH_COLUMN) ?: []);
    foreach (['TENANT_USER_CREATE_REQUESTED', 'TENANT_USER_CREATED', 'TENANT_USER_CREATE_DENIED', 'TENANT_USER_CREATE_FAILED', 'TENANT_LIMITS_DEFAULTED_UNLIMITED'] as $requiredAction) {
        assertSecurityTest(in_array($requiredAction, $actions, true), "Evento semântico ausente: {$requiredAction}.");
    }

    echo "OK: criação consolidada, convite, validação, autorização, licença explícita/concorrente, rate limit, compensação, XSS e auditoria.\n";
} finally {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    if ($actorId > 0) {
        $pdo->prepare('DELETE FROM audit_logs WHERE id > :baseline AND user_id = :actor_id')
            ->execute(['baseline' => $auditBaseline, 'actor_id' => $actorId]);
    }
    if ($superAdminId > 0) {
        $pdo->prepare(
            "DELETE FROM audit_logs
             WHERE id > :baseline
               AND user_id = :super_id
               AND action = 'TENANT_USER_CREATE_DENIED'
               AND JSON_UNQUOTE(JSON_EXTRACT(new_values, '$.reason')) = 'impersonation_tenant_mismatch'"
        )->execute(['baseline' => $auditBaseline, 'super_id' => $superAdminId]);
    }

    if ($createdUserId > 0) {
        $pdo->prepare('DELETE FROM users WHERE id = :id')->execute(['id' => $createdUserId]);
    }
    if ($actorId > 0) {
        $pdo->prepare('DELETE FROM users WHERE id = :id')->execute(['id' => $actorId]);
    }

    if ($tenantId > 0) {
        $cleanupEmails = [
            $actorEmail,
            $createdEmail,
            $failedEmail,
            $limitEmail,
            "security.impersonation.{$suffix}@example.test",
            "security.inactive.{$suffix}@example.test",
            "security.rate.{$suffix}@example.test",
            ...$missingLimitEmails,
            ...$finiteRaceEmails,
        ];
        $placeholders = implode(',', array_fill(0, count($cleanupEmails), '?'));
        $cleanupUsers = $pdo->prepare("DELETE FROM users WHERE tenant_id = ? AND email IN ({$placeholders})");
        $cleanupUsers->execute(array_merge([$tenantId], $cleanupEmails));

        $actorBucketHash = hash('sha256', "tenant_user_create:actor:{$actorId}:tenant:{$tenantId}");
        $pdo->prepare('DELETE FROM security_rate_limits WHERE bucket_hash = :hash')
            ->execute(['hash' => $actorBucketHash]);

        if (is_array($tenantBucketSnapshot)) {
            $restoreBucket = $pdo->prepare(
                'INSERT INTO security_rate_limits
                    (bucket_hash, action, actor_id, tenant_id, window_started_at, attempts, created_at, updated_at)
                 VALUES
                    (:bucket_hash, :action, :actor_id, :tenant_id, :window_started_at, :attempts, :created_at, :updated_at)
                 ON DUPLICATE KEY UPDATE
                    action = VALUES(action), actor_id = VALUES(actor_id), tenant_id = VALUES(tenant_id),
                    window_started_at = VALUES(window_started_at), attempts = VALUES(attempts),
                    created_at = VALUES(created_at), updated_at = VALUES(updated_at)'
            );
            $restoreBucket->execute($tenantBucketSnapshot);
        } elseif ($tenantBucketHash !== '') {
            $pdo->prepare('DELETE FROM security_rate_limits WHERE bucket_hash = :hash')
                ->execute(['hash' => $tenantBucketHash]);
        }
    }

    if (is_array($originalLimits) && $tenantId > 0) {
        $restore = $pdo->prepare(
            'INSERT INTO tenant_limits
                (tenant_id, max_users, max_companies, subscription_expires_at)
             VALUES
                (:tenant_id, :max_users, :max_companies, :subscription_expires_at)
             ON DUPLICATE KEY UPDATE
                max_users = VALUES(max_users),
                max_companies = VALUES(max_companies),
                subscription_expires_at = VALUES(subscription_expires_at)'
        );
        $restore->bindValue(':max_users', $originalLimits['max_users'], $originalLimits['max_users'] === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
        $restore->bindValue(':max_companies', $originalLimits['max_companies'], $originalLimits['max_companies'] === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
        $restore->bindValue(':subscription_expires_at', $originalLimits['subscription_expires_at']);
        $restore->bindValue(':tenant_id', $tenantId, PDO::PARAM_INT);
        $restore->execute();
    }
}
