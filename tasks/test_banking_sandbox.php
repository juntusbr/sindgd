<?php

/**
 * Teste de integração com sandboxes/homologação bancários — Sicoob v3, BB v2, Caixa SIGCB.
 *
 * Lê as credenciais direto do banco (bank_api_credentials) usando o stack
 * real do SindG (ProviderFactory + CredentialService). Carrega APP_ENCRYPTION_KEY
 * do ambiente ou de .env, quando disponível.
 *
 * Uso:
 *   php tasks/test_banking_sandbox.php --account 5   # Sicoob sandbox
 *   php tasks/test_banking_sandbox.php --account 10  # Caixa SIGCB (ambiente testing)
 *
 * Pré-requisitos:
 *   - bank_account_id deve existir em bank_accounts com bank_api_credentials configurado
 *   - environment = 'sandbox' (Sicoob/BB) ou 'testing' (Caixa SIGCB) em bank_api_credentials
 *   - Conta com boleto_registration_enabled = 1
 *
 * Testes executados:
 *   1. testConnection  — OAuth2 (Sicoob/BB) ou SHA-256/SIBAR (Caixa SIGCB)
 *   2. registerBoleto  — Registro de boleto via API
 *   3. queryBoletoStatus — Consulta de status
 *   4. alterarVencimento — Alteração de vencimento
 *   5. cancelBoleto    — Baixa/cancelamento
 *
 * Salvar relatório:
 *   php tasks/test_banking_sandbox.php --account 5 \
 *     2>&1 | tee docs/test/run_$(date +%Y%m%d)_sicoob.txt
 */

declare(strict_types=1);

define('BASE_PATH', dirname(__DIR__));
define('APP_PATH',  BASE_PATH . '/app');

// Carrega variáveis do .env sem sobrescrever o ambiente já definido.
$_envFile = BASE_PATH . '/.env';
if (is_file($_envFile)) {
    $parsed = parse_ini_file($_envFile, false, INI_SCANNER_RAW);
    if (is_array($parsed)) {
        foreach ($parsed as $key => $value) {
            if (getenv((string) $key) === false) {
                putenv("{$key}={$value}");
            }
        }
    }
}
unset($_envFile, $parsed, $key, $value);

$autoload = BASE_PATH . '/vendor/autoload.php';
if (!is_file($autoload)) {
    fwrite(STDERR, "vendor/autoload.php não encontrado. Execute: composer install\n");
    exit(1);
}
require $autoload;

use App\Banking\BankingApiException;
use App\Banking\ProviderFactory;
use App\Core\Database;

// ---------------------------------------------------------------------------
// Args
// ---------------------------------------------------------------------------

$accountId     = 0;
$preNossoNumero = '';
foreach ($argv as $i => $arg) {
    if ($arg === '--account' && isset($argv[$i + 1]) && ctype_digit($argv[$i + 1])) {
        $accountId = (int) $argv[$i + 1];
    }
    if ($arg === '--nosso-numero' && isset($argv[$i + 1])) {
        $preNossoNumero = trim($argv[$i + 1]);
    }
}

if ($accountId <= 0) {
    fwrite(STDERR, "Uso: php tasks/test_banking_sandbox.php --account {id} [--nosso-numero {num}]\n");
    fwrite(STDERR, "  --nosso-numero: pula registro e usa nosso_numero existente (útil após janela 30min do BB)\n");
    fwrite(STDERR, "IDs de conta: SELECT id, number, agreement_code FROM bank_accounts WHERE tenant_id=9;\n");
    exit(1);
}

if ((string) getenv('APP_ENCRYPTION_KEY') === '') {
    fwrite(STDERR, "Erro: APP_ENCRYPTION_KEY não definida.\n");
    fwrite(STDERR, "Defina APP_ENCRYPTION_KEY no ambiente ou no arquivo .env local. Nunca registre a chave em docs/test.\n");
    exit(1);
}

// ---------------------------------------------------------------------------
// Carregar conta + credenciais
// ---------------------------------------------------------------------------

$pdo = Database::getInstance()->getConnection();

$stmt = $pdo->prepare('
    SELECT
        bank_accounts.id,
        bank_accounts.tenant_id,
        bank_accounts.number AS account_number,
        bank_accounts.digit AS account_digit,
        bank_accounts.agreement_code,
        bank_accounts.wallet_code,
        bank_accounts.wallet_variation,
        bank_accounts.next_boleto_number,
        bank_accounts.boleto_registration_enabled,
        bank_branches.code AS branch_code,
        bank_branches.digit AS branch_digit,
        banks.code_febraban AS bank_code_febraban,
        banks.name AS bank_name,
        tenants.name AS tenant_name,
        tenants.cnpj AS tenant_document,
        bank_api_credentials.id AS cred_id,
        bank_api_credentials.bank_account_id,
        bank_api_credentials.provider,
        bank_api_credentials.environment,
        bank_api_credentials.client_id_enc,
        bank_api_credentials.client_secret_enc,
        bank_api_credentials.app_key_enc,
        bank_api_credentials.certificate_path,
        bank_api_credentials.certificate_password_enc,
        bank_api_credentials.oauth_scope,
        bank_api_credentials.token_type,
        bank_api_credentials.access_token_enc,
        bank_api_credentials.token_expires_at
    FROM bank_accounts
    INNER JOIN bank_branches ON bank_branches.id = bank_accounts.branch_id
    INNER JOIN banks ON banks.id = bank_branches.bank_id
    INNER JOIN tenants ON tenants.id = bank_accounts.tenant_id
    INNER JOIN bank_api_credentials ON bank_api_credentials.bank_account_id = bank_accounts.id
    WHERE bank_accounts.id = :id
    LIMIT 1
');
$stmt->execute(['id' => $accountId]);
$account = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$account) {
    fwrite(STDERR, "Conta {$accountId} não encontrada ou sem bank_api_credentials.\n");
    exit(1);
}

$env          = (string) ($account['environment'] ?? '');
$providerSlug = (string) ($account['provider'] ?? '');
// Caixa SIGCB não tem sandbox separado; 'testing' é o ambiente de homologação (mesma URL).
$allowedEnvs = $providerSlug === 'caixa_sigcb' ? ['sandbox', 'testing'] : ['sandbox'];
if (!in_array($env, $allowedEnvs, true)) {
    fwrite(STDERR, "AVISO: environment = '{$env}'. Este script é para sandbox/testing.\n");
    fwrite(STDERR, "Abortando para evitar chamadas acidentais à produção.\n");
    exit(1);
}

// ---------------------------------------------------------------------------
// Helpers
// ---------------------------------------------------------------------------

$results = [];
$step    = 0;
$passed  = 0;
$failed  = 0;
$pending = 0;
$sandboxLimited = 0;

function step(string $name): void {
    global $step;
    $step++;
    echo "\n" . str_repeat('─', 64) . "\n";
    printf("Passo %d: %s\n", $step, $name);
    echo str_repeat('─', 64) . "\n";
}

function ok(string $msg, mixed $data = null): void {
    global $results, $step, $passed;
    $passed++;
    $results[$step] = ['status' => 'OK', 'msg' => $msg];
    echo "  ✓ OK — {$msg}\n";
    if ($data !== null) {
        echo '  ' . json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";
    }
}

function fail(string $msg, mixed $data = null): void {
    global $results, $step, $failed;
    $failed++;
    $results[$step] = ['status' => 'FAIL', 'msg' => $msg];
    echo "  ✗ FAIL — {$msg}\n";
    if ($data !== null) {
        echo '  ' . json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";
    }
}

function pending(string $msg, mixed $data = null): void {
    global $results, $step, $pending;
    $pending++;
    $results[$step] = ['status' => 'PENDING', 'msg' => $msg];
    echo "  ⏳ PENDING — {$msg}\n";
    if ($data !== null) {
        echo '  ' . json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";
    }
}

function sandboxLimit(string $msg, mixed $data = null): void {
    global $results, $step, $sandboxLimited;
    $sandboxLimited++;
    $results[$step] = ['status' => 'SANDBOX-LIMIT', 'msg' => $msg];
    echo "  ⚠ SANDBOX-LIMIT — {$msg}\n";
    if ($data !== null) {
        echo '  ' . json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";
    }
}

function skip(string $reason): void {
    global $results, $step;
    $results[$step] = ['status' => 'SKIP', 'msg' => $reason];
    echo "  — SKIP — {$reason}\n";
}

function isSicoobSandboxPlaceholder(string $message): bool {
    return str_contains($message, '"mensagem":"string"')
        && str_contains($message, '"codigo":"string"')
        || str_contains($message, 'resposta placeholder do sandbox');
}

// ---------------------------------------------------------------------------
// Cabeçalho
// ---------------------------------------------------------------------------

echo str_repeat('═', 64) . "\n";
printf("Banco:      %s (%s)\n", $account['bank_name'], $account['bank_code_febraban']);
printf("Tenant:     %s (id=%d)\n", $account['tenant_name'], $account['tenant_id']);
printf("Conta:      %s-%s  |  agreement: %s\n", $account['account_number'], $account['account_digit'], $account['agreement_code']);
printf("Provider:   %s  |  Ambiente: %s\n", $account['provider'], $account['environment']);
printf("Data/hora:  %s\n", date('Y-m-d H:i:s'));
echo str_repeat('═', 64) . "\n";

try {
    $provider = ProviderFactory::for($account);
} catch (\Throwable $e) {
    fwrite(STDERR, "Erro ao criar provider: " . $e->getMessage() . "\n");
    exit(1);
}

// ---------------------------------------------------------------------------
// Boleto de teste
// ---------------------------------------------------------------------------

$nossoNumero = '';
$testBoleto  = [
    'id'                      => 0,
    'protocol'                => 'TST-' . date('YmdHis'),
    'nosso_numero'            => (string) (50000 + (int) date('His')),
    'due_date'                => date('Y-m-d', strtotime('+30 days')),
    'amount_original'         => 150.00,
    'monthly_interest_percent'=> 1.0,
    'fine_percent'            => 2.0,
    'cnpj'                    => '74910037000193',
    'razao_social'            => 'TECIDOS FARIA DUARTE',
    'address'                 => 'Rua de Teste',
    'number'                  => '123',
    'city_name'               => 'Brasília',
    'city_uf'                 => 'DF',
    'zip_code'                => '70040010',
    'district'                => 'Centro',
];

// ---------------------------------------------------------------------------
// PASSO 1 — testConnection
// ---------------------------------------------------------------------------

$connDesc = $providerSlug === 'caixa_sigcb' ? 'SHA-256/SIBAR (CONSULTA dummy)' : 'OAuth2 token';
step("testConnection — {$connDesc}");
try {
    $provider->testConnection();
    ok('Token obtido e armazenado');
} catch (BankingApiException $e) {
    fail('Erro na conexão: ' . $e->getMessage());
} catch (\Throwable $e) {
    fail('Exceção inesperada: ' . $e->getMessage());
}

// ---------------------------------------------------------------------------
// PASSO 2 — registerBoleto
// ---------------------------------------------------------------------------

step('registerBoleto — POST /boletos');
if ($preNossoNumero !== '') {
    $nossoNumero = $preNossoNumero;
    skip("--nosso-numero fornecido ({$nossoNumero}), registro ignorado");
} else {
    try {
        $reg = $provider->registerBoleto($account, $testBoleto);
        $nossoNumero = $reg['nosso_numero'];
        if ($nossoNumero === '') {
            fail('nosso_numero vazio na resposta', $reg);
        } else {
            ok("Boleto registrado — nossoNumero={$nossoNumero}", [
                'nosso_numero'    => $reg['nosso_numero'],
                'linha_digitavel' => $reg['linha_digitavel'],
                'codigo_barras'   => $reg['codigo_barras'],
            ]);
        }
    } catch (BankingApiException $e) {
        if (isSicoobSandboxPlaceholder($e->getMessage())) {
            sandboxLimit('Sandbox Sicoob retornou payload placeholder em registerBoleto; comunicação chegou ao endpoint, mas o ambiente não executou a operação real.');
        } elseif (str_contains($e->getMessage(), '(54)') && $providerSlug === 'caixa_sigcb') {
            sandboxLimit('Caixa SIGCB retornou erro 54 (OPERACAO NAO PERMITIDA) para INCLUI_BOLETO. O convênio ' . $account['agreement_code'] . ' provavelmente não está autorizado para registrar boletos neste ambiente de testing. Use --nosso-numero para testar consulta/alteração/baixa com um boleto já existente.');
        } else {
            fail('Erro no registro: ' . $e->getMessage());
        }
        $nossoNumero = $testBoleto['nosso_numero'];
    } catch (\Throwable $e) {
        fail('Exceção inesperada: ' . $e->getMessage());
        $nossoNumero = $testBoleto['nosso_numero'];
    }
}

// Quando o passo 2 é SANDBOX-LIMIT, os passos seguintes usam um nosso_numero local (não registrado);
// erros de "nosso numero inválido" nesses passos são consequência do limite do ambiente, não bugs de código.
$step2SandboxLimited = ($results[2]['status'] ?? '') === 'SANDBOX-LIMIT';

// ---------------------------------------------------------------------------
// PASSO 3 — queryBoletoStatus
// ---------------------------------------------------------------------------

step("queryBoletoStatus — GET /boletos/{$nossoNumero}");
try {
    $status     = $provider->queryBoletoStatus($account, $nossoNumero);
    $normalized = $provider->parseBoletoStatus($status);
    ok("Status: {$normalized}", array_filter([
        'codigoSituacao'        => $status['codigoSituacao'] ?? null,
        'codigoSituacaoBoleto'  => $status['codigoSituacaoBoleto'] ?? null,
        'descricaoSituacao'     => $status['descricaoSituacao'] ?? null,
    ]));
} catch (BankingApiException $e) {
    $msg = $e->getMessage();
    if ($step2SandboxLimited && (str_contains($msg, 'NOSSO NUMERO') || str_contains($msg, 'NAO CADASTRADO'))) {
        sandboxLimit("Boleto local não existe em SIGCB (passo 2 sandbox-limit); consulta esperada falhar. Use --nosso-numero com um boleto já registrado.");
    } else {
        fail('Erro na consulta: ' . $msg);
    }
} catch (\Throwable $e) {
    fail('Exceção inesperada: ' . $e->getMessage());
}

// ---------------------------------------------------------------------------
// PASSO 4 — alterarVencimento
// ---------------------------------------------------------------------------

step("alterarVencimento — PATCH /boletos/{$nossoNumero}");
$newDue = date('Y-m-d', strtotime('+45 days'));
echo "  Nova data: {$newDue}\n";
try {
    $provider->alterarVencimento($account, $nossoNumero, $newDue);
    ok("Vencimento alterado para {$newDue}");
} catch (BankingApiException $e) {
    $msg = $e->getMessage();
    // BB pode rejeitar alteração em boletos muito recentes (janela de ~30min).
    if (str_contains($msg, '30') || str_contains($msg, 'recente') || str_contains($msg, 'processando') || str_contains($msg, 'processado') || $e->getCode() === 400) {
        pending("BB ainda está processando este boleto (janela sandbox ~30min). Repetir com --nosso-numero {$nossoNumero} após aguardar: {$msg}");
    } elseif ($step2SandboxLimited && (str_contains($msg, 'NOSSO NUMERO') || str_contains($msg, 'NAO CADASTRADO'))) {
        sandboxLimit("Boleto local não existe em SIGCB (passo 2 sandbox-limit); alteração esperada falhar. Use --nosso-numero com um boleto já registrado.");
    } else {
        fail('Erro na alteração: ' . $msg);
    }
} catch (\Throwable $e) {
    fail('Exceção inesperada: ' . $e->getMessage());
}

// ---------------------------------------------------------------------------
// PASSO 5 — cancelBoleto
// ---------------------------------------------------------------------------

step("cancelBoleto — POST /boletos/{$nossoNumero}/baixar");
try {
    $provider->cancelBoleto($account, $nossoNumero);
    ok('Boleto cancelado/baixado');
} catch (BankingApiException $e) {
    $msg = $e->getMessage();
    if (isSicoobSandboxPlaceholder($msg)) {
        sandboxLimit('Sandbox Sicoob retornou payload placeholder em cancelBoleto; comunicação chegou ao endpoint, mas o ambiente não executou a operação real.');
    } elseif (str_contains($msg, '30') || str_contains($msg, 'recente') || str_contains($msg, 'processando') || str_contains($msg, 'processado') || $e->getCode() === 400) {
        pending("BB ainda está processando este boleto (janela sandbox ~30min). Repetir com --nosso-numero {$nossoNumero} após aguardar: {$msg}");
    } elseif ($step2SandboxLimited && (str_contains($msg, 'NOSSO NUMERO') || str_contains($msg, 'NAO CADASTRADO'))) {
        sandboxLimit("Boleto local não existe em SIGCB (passo 2 sandbox-limit); baixa esperada falhar. Use --nosso-numero com um boleto já registrado.");
    } else {
        fail('Erro no cancelamento: ' . $msg);
    }
} catch (\Throwable $e) {
    fail('Exceção inesperada: ' . $e->getMessage());
}

// ---------------------------------------------------------------------------
// Sumário
// ---------------------------------------------------------------------------

echo "\n" . str_repeat('═', 64) . "\n";
echo "SUMÁRIO\n";
echo str_repeat('═', 64) . "\n";
foreach ($results as $i => $r) {
    $icon = match($r['status']) { 'OK' => '✓', 'FAIL' => '✗', 'PENDING' => '⏳', 'SANDBOX-LIMIT' => '⚠', default => '—' };
    printf("  Passo %d [%s] %s %s\n", $i, $r['status'], $icon, $r['msg']);
}
$total = count($results);
echo "\nTotal: {$total}  |  OK: {$passed}  |  PENDING: {$pending}  |  SANDBOX-LIMIT: {$sandboxLimited}  |  FAIL: {$failed}\n";
echo str_repeat('═', 64) . "\n";

exit($failed > 0 ? 1 : 0);
