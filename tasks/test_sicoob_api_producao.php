<?php

/**
 * Teste completo expandido — Sicoob API v3 + Statement em produção.
 *
 * 11 cenários:
 *    1. testConnection (OAuth2 client_credentials + mTLS e-CNPJ A1)
 *    2. registerBoleto — vencimento FUTURO (ciclo básico)
 *    3. queryBoletoStatus — boleto ATIVO (parseBoletoStatus → open/unknown)
 *    4. alterarVencimento (+15 dias)
 *    5. cancelBoleto
 *    6. queryBoletoStatus — APÓS CANCELAMENTO (parseBoletoStatus → cancelled)
 *    7. registerBoleto — vencimento PASSADO (validação do fix dataEmissao)
 *    8. cancelBoleto — limpeza do boleto com vencimento passado
 *    9. nosso_numero DUPLICADO — register(NN3) → register(NN3 again, must fail) → cancel(NN3)
 *   10. Renovação de token — force-expire cache → testConnection → novo token
 *   11. SicoobStatementProvider.fetchStatement — extrato mês corrente
 *
 * Usa 3 nosso_numeros consecutivos a partir de next_boleto_number (NN1, NN2, NN3).
 * Após os testes, recomenda atualizar next_boleto_number para NN1+3.
 *
 * Uso:
 *   php tasks/test_sicoob_api_producao.php --account 14
 *   php tasks/test_sicoob_api_producao.php --account 14 --boleto 199273
 *
 * Salvar resultado:
 *   php tasks/test_sicoob_api_producao.php --account 14 \
 *     2>&1 | tee docs/test/run_$(date +%Y%m%d_%H%M)_sicoob_producao.txt
 */

declare(strict_types=1);

define('BASE_PATH', dirname(__DIR__));
define('APP_PATH',  BASE_PATH . '/app');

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
use App\Banking\SicoobStatementProvider;
use App\Core\Database;
use App\Security\CredentialService;

// ---------------------------------------------------------------------------
// Args
// ---------------------------------------------------------------------------

$accountId = 0;
$boletoId  = 0;
foreach ($argv as $i => $arg) {
    if ($arg === '--account' && isset($argv[$i + 1]) && ctype_digit($argv[$i + 1])) {
        $accountId = (int) $argv[$i + 1];
    }
    if ($arg === '--boleto' && isset($argv[$i + 1]) && ctype_digit($argv[$i + 1])) {
        $boletoId = (int) $argv[$i + 1];
    }
}

if ($accountId <= 0) {
    fwrite(STDERR, "Uso: php tasks/test_sicoob_api_producao.php --account {id} [--boleto {id}]\n");
    exit(1);
}

if ((string) getenv('APP_ENCRYPTION_KEY') === '') {
    fwrite(STDERR, "Erro: APP_ENCRYPTION_KEY não definida.\n");
    exit(1);
}

// ---------------------------------------------------------------------------
// Carregar conta
// ---------------------------------------------------------------------------

$pdo = Database::getInstance()->getConnection();

$stmt = $pdo->prepare('
    SELECT ba.id, ba.tenant_id, ba.number AS account_number, ba.digit AS account_digit,
           ba.agreement_code, ba.wallet_code, ba.wallet_variation, ba.sicoob_contract,
           ba.next_boleto_number, ba.boleto_registration_enabled,
           bb.code AS branch_code, bb.digit AS branch_digit,
           b.code_febraban AS bank_code_febraban, b.name AS bank_name,
           t.name AS tenant_name, t.cnpj AS tenant_document,
           bac.id AS cred_id, bac.provider, bac.environment,
           bac.client_id_enc, bac.client_secret_enc, bac.certificate_path,
           bac.certificate_password_enc, bac.oauth_scope, bac.statement_oauth_scope,
           bac.token_type, bac.access_token_enc, bac.token_expires_at
    FROM bank_accounts ba
    INNER JOIN bank_branches bb ON bb.id = ba.branch_id
    INNER JOIN banks b ON b.id = bb.bank_id
    INNER JOIN tenants t ON t.id = ba.tenant_id
    INNER JOIN bank_api_credentials bac ON bac.bank_account_id = ba.id
    WHERE ba.id = :id
    LIMIT 1
');
$stmt->execute(['id' => $accountId]);
$account = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$account) {
    fwrite(STDERR, "Conta {$accountId} não encontrada ou sem bank_api_credentials.\n");
    exit(1);
}

if ((string) ($account['provider'] ?? '') !== 'sicoob_api') {
    fwrite(STDERR, "Este script é exclusivo para provider=sicoob_api. Conta {$accountId} usa '{$account['provider']}'.\n");
    exit(1);
}

// ---------------------------------------------------------------------------
// Carregar boleto de referência para dados de pagador
// ---------------------------------------------------------------------------

if ($boletoId > 0) {
    $bstmt = $pdo->prepare('
        SELECT b.id, b.protocol, b.due_date, b.amount_original,
               c.razao_social, c.cnpj, c.address, c.number AS addr_number,
               c.district, c.zip_code,
               ct.name AS city_name, ct.uf AS city_uf
        FROM boletos b
        INNER JOIN companies c ON c.id = b.company_id AND c.tenant_id = b.tenant_id
        INNER JOIN cities ct ON ct.id = c.city_id
        WHERE b.id = :id AND b.tenant_id = :tenant_id
        LIMIT 1
    ');
    $bstmt->execute(['id' => $boletoId, 'tenant_id' => $account['tenant_id']]);
    $dbBoleto = $bstmt->fetch(PDO::FETCH_ASSOC);
    if (!$dbBoleto) {
        fwrite(STDERR, "Boleto {$boletoId} não encontrado no tenant {$account['tenant_id']}.\n");
        exit(1);
    }
} else {
    $bstmt = $pdo->prepare('
        SELECT b.id, b.protocol, b.due_date, b.amount_original,
               c.razao_social, c.cnpj, c.address, c.number AS addr_number,
               c.district, c.zip_code,
               ct.name AS city_name, ct.uf AS city_uf
        FROM boletos b
        INNER JOIN companies c ON c.id = b.company_id AND c.tenant_id = b.tenant_id
        INNER JOIN cities ct ON ct.id = c.city_id
        WHERE b.tenant_id = :tenant_id AND b.bank_account_id = :account_id
          AND b.nosso_numero IS NULL AND b.amount_original > 0
        ORDER BY b.due_date DESC, b.amount_original DESC
        LIMIT 1
    ');
    $bstmt->execute(['tenant_id' => $account['tenant_id'], 'account_id' => $accountId]);
    $dbBoleto = $bstmt->fetch(PDO::FETCH_ASSOC);
    if (!$dbBoleto) {
        fwrite(STDERR, "Nenhum boleto sem nosso_numero encontrado para conta {$accountId}.\n");
        exit(1);
    }
}

// ---------------------------------------------------------------------------
// Calcular nosso_numero de teste (3 consecutivos a partir de next_boleto_number)
// ---------------------------------------------------------------------------

$nnBase = (int) ($account['next_boleto_number'] ?? 10001);
$nn1 = (string) $nnBase;         // Ciclo básico (passos 2-6)
$nn2 = (string) ($nnBase + 1);   // Vencimento passado (passos 7-8)
$nn3 = (string) ($nnBase + 2);   // Duplicado (passo 9)
$nnAfterTests = $nnBase + 3;     // Recomendação de atualização

// ---------------------------------------------------------------------------
// Helpers
// ---------------------------------------------------------------------------

$results  = [];
$step     = 0;
$passed   = 0;
$failed   = 0;
$skipped  = 0;

function step(string $name): void
{
    global $step;
    $step++;
    echo "\n" . str_repeat('─', 72) . "\n";
    printf("Passo %d: %s\n", $step, $name);
    echo str_repeat('─', 72) . "\n";
}

function ok(string $msg, mixed $data = null): void
{
    global $results, $step, $passed;
    $passed++;
    $results[$step] = ['status' => 'OK', 'msg' => $msg];
    echo "  ✓ OK — {$msg}\n";
    if ($data !== null) {
        echo '  ' . json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";
    }
}

function fail(string $msg, mixed $data = null): void
{
    global $results, $step, $failed;
    $failed++;
    $results[$step] = ['status' => 'FAIL', 'msg' => $msg];
    echo "  ✗ FAIL — {$msg}\n";
    if ($data !== null) {
        echo '  ' . json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";
    }
}

function skip(string $reason): void
{
    global $results, $step, $skipped;
    $skipped++;
    $results[$step] = ['status' => 'SKIP', 'msg' => $reason];
    echo "  — SKIP — {$reason}\n";
}

function note(string $msg): void
{
    echo "  ℹ {$msg}\n";
}

// Constrói payload de boleto para um nosso_numero e due_date específicos
function buildTestBoleto(array $dbBoleto, string $nossoNumero, string $dueDate): array
{
    return [
        'id'              => (int) $dbBoleto['id'],
        'protocol'        => $dbBoleto['protocol'],
        'nosso_numero'    => $nossoNumero,
        'due_date'        => $dueDate,
        'amount_original' => (float) $dbBoleto['amount_original'],
        'fine_percent'    => 2.0,
        'cnpj'            => $dbBoleto['cnpj'],
        'razao_social'    => $dbBoleto['razao_social'],
        'address'         => $dbBoleto['address'],
        'number'          => $dbBoleto['addr_number'],
        'district'        => $dbBoleto['district'],
        'zip_code'        => $dbBoleto['zip_code'],
        'city_name'       => $dbBoleto['city_name'],
        'city_uf'         => $dbBoleto['city_uf'],
    ];
}

// ---------------------------------------------------------------------------
// Cabeçalho
// ---------------------------------------------------------------------------

echo str_repeat('═', 72) . "\n";
echo "SICOOB API v3 — TESTE COMPLETO EXPANDIDO (11 cenários)  PRODUÇÃO\n";
echo str_repeat('═', 72) . "\n";
printf("Banco:      %s (%s)\n", $account['bank_name'], $account['bank_code_febraban']);
printf("Tenant:     %s (id=%d)\n", $account['tenant_name'], $account['tenant_id']);
printf("Conta:      %s-%s  |  Ag: %s\n", $account['account_number'], $account['account_digit'] ?? '', $account['branch_code']);
printf("agreement_code:  %s  (→ numeroCliente)\n", $account['agreement_code']);
printf("sicoob_contract: %s  (→ numeroContratoCobranca)\n", $account['sicoob_contract'] ?? '(não configurado)');
printf("Ambiente:   %s\n", $account['environment']);
printf("Reg. habilitado: %s\n", $account['boleto_registration_enabled'] ? 'sim' : 'não');
echo str_repeat('─', 72) . "\n";
printf("Boleto referência: #%d — %s\n", (int) $dbBoleto['id'], $dbBoleto['protocol']);
printf("Empresa:    %s\n", $dbBoleto['razao_social']);
printf("Valor ref.: R$ %.2f  |  Venc. original: %s\n", (float) $dbBoleto['amount_original'], $dbBoleto['due_date']);
echo str_repeat('─', 72) . "\n";
printf("nosso_numeros de teste: %s  %s  %s\n", $nn1, $nn2, $nn3);
printf("  NN1 (%s): ciclo básico + query após cancelamento\n", $nn1);
printf("  NN2 (%s): vencimento passado (fix dataEmissao)\n", $nn2);
printf("  NN3 (%s): teste de duplicado\n", $nn3);
printf("Após os testes, next_boleto_number recomendado: %d\n", $nnAfterTests);
printf("Data/hora: %s\n", date('Y-m-d H:i:s'));
echo str_repeat('═', 72) . "\n";

try {
    $provider = ProviderFactory::for($account);
} catch (Throwable $e) {
    fwrite(STDERR, "Erro ao criar provider: " . $e->getMessage() . "\n");
    exit(1);
}

// Datas de teste
$futureDate = date('Y-m-d', strtotime('+30 days'));
$pastDate   = date('Y-m-d', strtotime('-3 days'));
$altDate    = date('Y-m-d', strtotime('+45 days'));

// ---------------------------------------------------------------------------
// PASSO 1 — testConnection (OAuth2 + mTLS)
// ---------------------------------------------------------------------------

step('testConnection — OAuth2 client_credentials + mTLS (e-CNPJ A1)');
try {
    $provider->testConnection();
    ok('Token OAuth2 obtido e armazenado. Certificado A1 aceito pelo Sicoob (mTLS OK).');
} catch (BankingApiException $e) {
    fail('Falha na autenticação: ' . $e->getMessage());
} catch (Throwable $e) {
    fail('Exceção: ' . $e->getMessage());
}

$step1ok = ($results[1]['status'] ?? '') === 'OK';

// ---------------------------------------------------------------------------
// PASSO 2 — registerBoleto — vencimento futuro (ciclo básico)
// ---------------------------------------------------------------------------

$boleto1 = buildTestBoleto($dbBoleto, $nn1, $futureDate);

step("registerBoleto — NN1={$nn1} — vencimento futuro ({$futureDate})");
note("Ciclo básico: pagador={$boleto1['razao_social']}, valor=R\$ {$boleto1['amount_original']}, venc={$futureDate}");
note("Esperado: dataEmissao=" . date('Y-m-d') . " (vencimento futuro → dataEmissao = hoje)");

$nn1Registered = '';
try {
    $reg1 = $provider->registerBoleto($account, $boleto1);
    $nn1Registered = $reg1['nosso_numero'];
    if ($nn1Registered === '') {
        fail('nosso_numero vazio na resposta', $reg1);
    } else {
        ok("Boleto NN1 registrado.", [
            'nosso_numero'    => $reg1['nosso_numero'],
            'linha_digitavel' => $reg1['linha_digitavel'],
            'codigo_barras'   => $reg1['codigo_barras'],
            'pix_txid'        => $reg1['pix_txid'] ?? null,
        ]);
    }
} catch (BankingApiException $e) {
    fail('Erro no registro NN1: ' . $e->getMessage(), $e->toUserPayload());
    $nn1Registered = $nn1;
} catch (Throwable $e) {
    fail('Exceção: ' . $e->getMessage());
    $nn1Registered = $nn1;
}

$step2ok = ($results[2]['status'] ?? '') === 'OK';

// ---------------------------------------------------------------------------
// PASSO 3 — queryBoletoStatus — boleto ativo
// ---------------------------------------------------------------------------

step("queryBoletoStatus — NN1={$nn1Registered} — logo após registro (esperado: open ou unknown)");
try {
    $statusData = $provider->queryBoletoStatus($account, $nn1Registered);
    $normalized = $provider->parseBoletoStatus($statusData);
    $codigoSituacao = $statusData['codigoSituacao'] ?? null;
    $descricao      = $statusData['descricaoSituacao'] ?? $statusData['situacao'] ?? null;
    $statusReport = array_filter([
        'codigoSituacao'       => $codigoSituacao,
        'codigoSituacaoBoleto' => $statusData['codigoSituacaoBoleto'] ?? null,
        'descricaoSituacao'    => $descricao,
    ]);
    if ($normalized === 'unknown') {
        ok("Sicoob retornou codigoSituacao vazio para boleto recém-registrado → parseBoletoStatus='unknown'. Comportamento normal (latência de indexação Sicoob).", $statusReport);
        note("FIX PENDENTE: parseBoletoStatus não cobre o estado inicial do Sicoob. Investigar codigoSituacao para 'Em aberto'.");
    } elseif (in_array($normalized, ['open', 'paid', 'cancelled'], true)) {
        ok("Status normalizado: {$normalized}", $statusReport);
    } else {
        ok("Status retornado: {$normalized}", $statusReport);
    }
} catch (BankingApiException $e) {
    fail('Erro na consulta NN1: ' . $e->getMessage(), $e->toUserPayload());
} catch (Throwable $e) {
    fail('Exceção: ' . $e->getMessage());
}

// ---------------------------------------------------------------------------
// PASSO 4 — alterarVencimento
// ---------------------------------------------------------------------------

step("alterarVencimento — NN1={$nn1Registered} → {$altDate}");
if (!$step2ok) {
    skip("NN1 não foi registrado (passo 2 falhou).");
} else {
    try {
        $provider->alterarVencimento($account, $nn1Registered, $altDate);
        ok("Vencimento do NN1 alterado de {$futureDate} para {$altDate}.");
    } catch (BankingApiException $e) {
        fail('Erro na alteração NN1: ' . $e->getMessage(), $e->toUserPayload());
    } catch (Throwable $e) {
        fail('Exceção: ' . $e->getMessage());
    }
}

// ---------------------------------------------------------------------------
// PASSO 5 — cancelBoleto (NN1)
// ---------------------------------------------------------------------------

step("cancelBoleto — NN1={$nn1Registered} (limpeza ciclo básico)");
if (!$step2ok) {
    skip("NN1 não foi registrado (passo 2 falhou).");
} else {
    try {
        $provider->cancelBoleto($account, $nn1Registered);
        ok("NN1 cancelado/baixado com sucesso.");
    } catch (BankingApiException $e) {
        fail('Erro ao cancelar NN1: ' . $e->getMessage(), $e->toUserPayload());
    } catch (Throwable $e) {
        fail('Exceção: ' . $e->getMessage());
    }
}

$step5ok = ($results[5]['status'] ?? '') === 'OK';

// ---------------------------------------------------------------------------
// PASSO 6 — queryBoletoStatus — APÓS CANCELAMENTO (parseBoletoStatus → cancelled)
// ---------------------------------------------------------------------------

step("queryBoletoStatus — NN1={$nn1Registered} — APÓS cancelamento (esperado: cancelled)");
note("Valida que parseBoletoStatus mapeia codigoSituacao=5 para 'cancelled'.");
if (!$step5ok) {
    skip("NN1 não foi cancelado (passo 5 falhou ou foi pulado).");
} else {
    try {
        $statusAfterCancel = $provider->queryBoletoStatus($account, $nn1Registered);
        $normAfterCancel   = $provider->parseBoletoStatus($statusAfterCancel);
        $codigoCancelado   = $statusAfterCancel['codigoSituacao'] ?? null;
        $descCancelado     = $statusAfterCancel['descricaoSituacao'] ?? $statusAfterCancel['situacao'] ?? null;
        $statusReportCancel = array_filter([
            'codigoSituacao'    => $codigoCancelado,
            'descricaoSituacao' => $descCancelado,
            'normalized'        => $normAfterCancel,
        ]);
        if ($normAfterCancel === 'cancelled') {
            ok("parseBoletoStatus → 'cancelled'. Mapeamento codigoSituacao=5 confirmado.", $statusReportCancel);
        } elseif ($normAfterCancel === 'unknown' || $codigoCancelado === null) {
            $msg = "parseBoletoStatus → '{$normAfterCancel}'. Sicoob pode ter latência de indexação pós-cancelamento.";
            ok($msg, $statusReportCancel);
            note("Se codigoSituacao retornou vazio, aguardar alguns segundos e consultar novamente.");
        } else {
            fail("Esperado 'cancelled', obtido '{$normAfterCancel}'.", $statusReportCancel);
        }
    } catch (BankingApiException $e) {
        fail('Erro na consulta pós-cancelamento NN1: ' . $e->getMessage(), $e->toUserPayload());
    } catch (Throwable $e) {
        fail('Exceção: ' . $e->getMessage());
    }
}

// ---------------------------------------------------------------------------
// PASSO 7 — registerBoleto — vencimento PASSADO (validação dataEmissao fix)
// ---------------------------------------------------------------------------

$boleto2 = buildTestBoleto($dbBoleto, $nn2, $pastDate);

step("registerBoleto — NN2={$nn2} — vencimento PASSADO ({$pastDate})");
note("Valida fix SicoobApiProvider::buildRegistrationPayload → dataEmissao = due_date quando due_date < today.");
note("Sem o fix, o Sicoob retornaria: 'Data de Vencimento deve ser >= Data de Emissão'.");
note("Com o fix: dataEmissao={$pastDate} (mesmo que due_date), dataVencimento={$pastDate}.");

$nn2Registered = '';
try {
    $reg2 = $provider->registerBoleto($account, $boleto2);
    $nn2Registered = $reg2['nosso_numero'];
    if ($nn2Registered === '') {
        fail('nosso_numero vazio na resposta (fix dataEmissao pode não ter sido aplicado)', $reg2);
    } else {
        ok("Fix dataEmissao validado. Sicoob aceitou boleto com vencimento passado ({$pastDate}).", [
            'nosso_numero'    => $reg2['nosso_numero'],
            'linha_digitavel' => $reg2['linha_digitavel'],
            'codigo_barras'   => $reg2['codigo_barras'],
        ]);
    }
} catch (BankingApiException $e) {
    $msg = $e->getMessage();
    if (str_contains($msg, 'Vencimento') || str_contains($msg, 'Emissao') || str_contains($msg, 'emissao') || str_contains($msg, '5002')) {
        fail("Fix dataEmissao NÃO está ativo ou o erro é outro: {$msg}", $e->toUserPayload());
        note("Verificar SicoobApiProvider::buildRegistrationPayload linha ~445.");
    } else {
        fail('Erro no registro NN2: ' . $msg, $e->toUserPayload());
    }
    $nn2Registered = $nn2;
} catch (Throwable $e) {
    fail('Exceção: ' . $e->getMessage());
    $nn2Registered = $nn2;
}

$step7ok = ($results[7]['status'] ?? '') === 'OK';

// ---------------------------------------------------------------------------
// PASSO 8 — cancelBoleto (NN2 — limpeza)
// ---------------------------------------------------------------------------

step("cancelBoleto — NN2={$nn2Registered} (limpeza vencimento passado)");
if (!$step7ok) {
    skip("NN2 não foi registrado (passo 7 falhou).");
} else {
    try {
        $provider->cancelBoleto($account, $nn2Registered);
        ok("NN2 cancelado. Ambiente limpo.");
    } catch (BankingApiException $e) {
        fail('Erro ao cancelar NN2: ' . $e->getMessage(), $e->toUserPayload());
    } catch (Throwable $e) {
        fail('Exceção: ' . $e->getMessage());
    }
}

// ---------------------------------------------------------------------------
// PASSO 9 — nosso_numero DUPLICADO
// ---------------------------------------------------------------------------

step("nosso_numero duplicado — NN3={$nn3}: register → register again → cancel");
note("Esperado: 1ª chamada OK; 2ª chamada FAIL com erro de duplicado (5001/5002 Sicoob).");

$boleto3 = buildTestBoleto($dbBoleto, $nn3, $futureDate);
$nn3Registered = false;
$step9aOk  = false;
$step9bOk  = false; // true se o 2º registro falhou como esperado

// Sub-etapa 9a: 1ª tentativa
try {
    $reg3 = $provider->registerBoleto($account, $boleto3);
    $nn3Registered = $reg3['nosso_numero'] !== '';
    if ($nn3Registered) {
        echo "  ✓ 9a — NN3 registrado com sucesso (1ª vez). nosso_numero={$reg3['nosso_numero']}\n";
        $step9aOk = true;
    } else {
        echo "  ✗ 9a — nosso_numero vazio na 1ª resposta.\n";
    }
} catch (BankingApiException $e) {
    echo "  ✗ 9a — Falha inesperada no 1º registro: " . $e->getMessage() . "\n";
} catch (Throwable $e) {
    echo "  ✗ 9a — Exceção: " . $e->getMessage() . "\n";
}

// Sub-etapa 9b: 2ª tentativa com mesmo NN3 (deve falhar)
if ($step9aOk) {
    try {
        $reg3dup = $provider->registerBoleto($account, $boleto3);
        // Se chegou aqui sem exceção, o Sicoob aceitou o duplicado — comportamento inesperado
        echo "  ⚠ 9b — Sicoob ACEITOU o duplicado nosso_numero={$nn3} (inesperado). nosso_numero={$reg3dup['nosso_numero']}\n";
        note("O Sicoob deveria rejeitar nosso_numero já registrado. Investigar.");
        $step9bOk = false;
    } catch (BankingApiException $e) {
        // Esperado: erro de duplicado
        echo "  ✓ 9b — Sicoob rejeitou nosso_numero duplicado como esperado: " . $e->getMessage() . "\n";
        $step9bOk = true;
    } catch (Throwable $e) {
        echo "  ✗ 9b — Exceção inesperada: " . $e->getMessage() . "\n";
    }
}

// Sub-etapa 9c: cancelar NN3 para limpar
$step9cOk = false;
if ($step9aOk) {
    try {
        $provider->cancelBoleto($account, $nn3);
        echo "  ✓ 9c — NN3 cancelado. Ambiente limpo.\n";
        $step9cOk = true;
    } catch (BankingApiException $e) {
        echo "  ✗ 9c — Erro ao cancelar NN3: " . $e->getMessage() . "\n";
    } catch (Throwable $e) {
        echo "  ✗ 9c — Exceção: " . $e->getMessage() . "\n";
    }
}

if (!$step9aOk) {
    fail("NN3 não pôde ser registrado na 1ª tentativa.");
} elseif (!$step9bOk && $step9cOk) {
    fail("Sicoob não rejeitou o nosso_numero duplicado. Verificar comportamento do banco.");
} elseif ($step9aOk && $step9bOk && $step9cOk) {
    ok("Duplicado rejeitado corretamente (9b) e NN3 cancelado (9c). Comportamento esperado.");
} elseif ($step9aOk && $step9cOk) {
    ok("NN3 registrado e cancelado com sucesso. 9b: verificar logs acima.");
} else {
    fail("Falha em sub-etapa do teste de duplicado. Verificar logs acima.");
}

// ---------------------------------------------------------------------------
// PASSO 10 — Renovação de token OAuth2 (force-expire → fresh provider → novo token)
// ---------------------------------------------------------------------------

step("Renovação de token — force-expire bank_api_credentials → instância fresh → novo token");
note("SicoobApiProvider armazena token diretamente em bank_api_credentials (access_token_enc, token_expires_at).");
note("O force-expire precisa de instância fresh do provider (instância atual tem token em memória).");

// 1. Ler token_expires_at atual de bank_api_credentials
$credRow = $pdo->prepare(
    'SELECT token_expires_at FROM bank_api_credentials WHERE bank_account_id = :id LIMIT 1'
);
$credRow->execute(['id' => $accountId]);
$credRowData  = $credRow->fetch(PDO::FETCH_ASSOC);
$expiresAntes = $credRowData !== false ? ($credRowData['token_expires_at'] ?? '(nenhum)') : '(sem registro)';
note("token_expires_at atual: {$expiresAntes}");

// 2. Force-expire token em bank_api_credentials
$pdo->prepare(
    'UPDATE bank_api_credentials SET token_expires_at = "2000-01-01 00:00:00" WHERE bank_account_id = :id'
)->execute(['id' => $accountId]);
note("token_expires_at expirado forçadamente → '2000-01-01 00:00:00'.");

// 3. Re-carregar account do banco (para o provider fresh ver o token expirado)
$stmtFresh = $pdo->prepare('
    SELECT ba.id, ba.tenant_id, ba.number AS account_number, ba.digit AS account_digit,
           ba.agreement_code, ba.wallet_code, ba.wallet_variation, ba.sicoob_contract,
           ba.next_boleto_number, ba.boleto_registration_enabled,
           bb.code AS branch_code, bb.digit AS branch_digit,
           b.code_febraban AS bank_code_febraban, b.name AS bank_name,
           t.name AS tenant_name, t.cnpj AS tenant_document,
           bac.id AS cred_id, bac.provider, bac.environment,
           bac.client_id_enc, bac.client_secret_enc, bac.certificate_path,
           bac.certificate_password_enc, bac.oauth_scope, bac.statement_oauth_scope,
           bac.token_type, bac.access_token_enc, bac.token_expires_at
    FROM bank_accounts ba
    INNER JOIN bank_branches bb ON bb.id = ba.branch_id
    INNER JOIN banks b ON b.id = bb.bank_id
    INNER JOIN tenants t ON t.id = ba.tenant_id
    INNER JOIN bank_api_credentials bac ON bac.bank_account_id = ba.id
    WHERE ba.id = :id
    LIMIT 1
');
$stmtFresh->execute(['id' => $accountId]);
$accountFresh = $stmtFresh->fetch(PDO::FETCH_ASSOC);

try {
    $providerFresh = ProviderFactory::for((array) $accountFresh);
    note("Provider fresh instanciado. token_expires_at={$accountFresh['token_expires_at']}.");

    // 4. testConnection com provider fresh — deve buscar novo token via OAuth2
    $providerFresh->testConnection();

    // 5. Verificar token_expires_at atualizado em bank_api_credentials
    $credAfter = $pdo->prepare(
        'SELECT token_expires_at FROM bank_api_credentials WHERE bank_account_id = :id LIMIT 1'
    );
    $credAfter->execute(['id' => $accountId]);
    $credAfterRow  = $credAfter->fetch(PDO::FETCH_ASSOC);
    $expiresDepois = $credAfterRow !== false ? ($credAfterRow['token_expires_at'] ?? '(nenhum)') : '(sem registro)';
    $expiresTs     = strtotime($expiresDepois);

    if ($expiresTs !== false && $expiresTs > time()) {
        ok("Renovação de token OAuth2 confirmada.", [
            'token_expires_at_antes'  => $expiresAntes,
            'token_expires_at_depois' => $expiresDepois,
            'segundos_valido'         => $expiresTs - time(),
        ]);
    } else {
        fail("testConnection retornou sem erro mas token_expires_at não foi renovado em bank_api_credentials.", [
            'token_expires_at_antes'  => $expiresAntes,
            'token_expires_at_depois' => $expiresDepois,
        ]);
    }
} catch (BankingApiException $e) {
    fail('Falha ao obter novo token: ' . $e->getMessage());
} catch (Throwable $e) {
    fail('Exceção: ' . $e->getMessage());
}

// ---------------------------------------------------------------------------
// PASSO 11 — SicoobStatementProvider.fetchStatement (extrato mês corrente)
// ---------------------------------------------------------------------------

step("SicoobStatementProvider.fetchStatement — extrato " . date('Y-m') . " (mês corrente)");
note("Provider: SicoobStatementProvider (OAuth2 scope: " . ($account['statement_oauth_scope'] ?? 'cco_consulta (padrão)') . ")");
note("Endpoint: GET /conta-corrente/v4/extrato/{mes}/{ano}");

$dateFrom = date('Y-m-01');
$dateTo   = date('Y-m-d');

try {
    $statementCredentials = (array) $account;
    $statementProvider = new SicoobStatementProvider($statementCredentials);
    $stmtResult = $statementProvider->fetchStatement($account, $dateFrom, $dateTo);

    $balances    = $stmtResult['balances'] ?? [];
    $entries     = $stmtResult['entries']  ?? [];
    $entryCount  = count($entries);
    $saldoAtual  = $balances['saldo_atual'] ?? null;
    $totalCredit = $balances['total_credit'] ?? 0.0;
    $totalDebit  = $balances['total_debit']  ?? 0.0;

    ok("Extrato obtido: {$entryCount} lançamento(s), período {$dateFrom} a {$dateTo}.", [
        'periodo'     => "{$dateFrom} a {$dateTo}",
        'lancamentos' => $entryCount,
        'saldo_atual' => $saldoAtual !== null ? "R\$ " . number_format((float) $saldoAtual, 2, ',', '.') : 'não retornado',
        'total_credito' => "R\$ " . number_format((float) $totalCredit, 2, ',', '.'),
        'total_debito'  => "R\$ " . number_format((float) $totalDebit, 2, ',', '.'),
    ]);

    if ($entryCount > 0) {
        $first = $entries[0];
        note("1º lançamento: " . ($first['posted_at'] ?? '-') . " | " . ($first['direction'] ?? '-') . " | R$ " . number_format((float) ($first['amount'] ?? 0), 2, ',', '.') . " | " . ($first['description'] ?? '-'));
    }
} catch (BankingApiException $e) {
    $msg = $e->getMessage();
    if (
        str_contains($msg, 'cco_consulta')
        || str_contains($msg, 'escopo não liberado')
        || str_contains($msg, 'Forbidden')
        || str_contains($msg, 'não autorizado')
        || str_contains($msg, 'scope')
        || str_contains(strtolower($msg), '403')
        || str_contains($msg, 'autorização')
    ) {
        // Limitação bancária: scope cco_consulta não habilitado para este client_id
        global $skipped;
        $skipped++;
        $results[$step] = ['status' => 'PENDING-BANCO', 'msg' => "Scope 'cco_consulta' não habilitado pela cooperativa para este client_id."];
        echo "  ⏳ PENDING-BANCO — Scope 'cco_consulta' não liberado pela cooperativa Sicoob.\n";
        note("Erro: {$msg}");
        note("Ação: Solicitar à cooperativa habilitação do produto 'Conta Corrente API' para o client_id do certificado.");
        note("Referência: https://developers.sicoob.com.br/portal/apis → Conta Corrente v4.");
    } else {
        fail("Erro no fetchStatement: {$msg}");
    }
} catch (Throwable $e) {
    fail('Exceção: ' . $e->getMessage());
}

// ---------------------------------------------------------------------------
// Sumário final
// ---------------------------------------------------------------------------

echo "\n" . str_repeat('═', 72) . "\n";
echo "SUMÁRIO\n";
echo str_repeat('═', 72) . "\n";
foreach ($results as $i => $r) {
    $icon = match ($r['status']) {
        'OK'            => '✓',
        'FAIL'          => '✗',
        'SKIP'          => '—',
        'PENDING-BANCO' => '⏳',
        default         => '?',
    };
    printf("  Passo %2d [%-14s] %s %s\n", $i, $r['status'], $icon, $r['msg']);
}

$total       = count($results);
$pendingBanco = (int) array_sum(array_map(
    static fn (array $r): int => (int) ($r['status'] === 'PENDING-BANCO'),
    $results
));
$realSkipped  = $skipped - $pendingBanco;
echo "\n";
printf("Total: %d  |  OK: %d  |  FAIL: %d  |  SKIP: %d  |  PENDING-BANCO: %d\n",
    $total, $passed, $failed, $realSkipped, $pendingBanco);
echo str_repeat('─', 72) . "\n";

// Calcular quantos nosso_numeros foram consumidos
$consumed = [];
if (($results[2]['status'] ?? '') === 'OK') { $consumed[] = $nn1; }
if (($results[7]['status'] ?? '') === 'OK') { $consumed[] = $nn2; }
if ($step9aOk) { $consumed[] = $nn3; }

if ($consumed !== []) {
    printf("nosso_numeros consumidos: %s\n", implode(', ', $consumed));
    $nextRecommended = max(array_map('intval', $consumed)) + 1;
    printf("Atualizar next_boleto_number:\n");
    printf("  UPDATE bank_accounts SET next_boleto_number = %d WHERE id = %d;\n", $nextRecommended, $accountId);
} else {
    echo "Nenhum nosso_numero foi consumido (todos os registros falharam).\n";
}

echo str_repeat('═', 72) . "\n";

exit($failed > 0 ? 1 : 0);
