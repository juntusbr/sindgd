<?php

/**
 * Smoke test dos serviços extraídos do BoletoController na Fase 28C.
 *
 * Uso:
 *   php tasks/test_boleto_generation_services.php --tenant 9 --year 2026
 *
 * O teste valida consultas de elegibilidade, geração local sem itens e
 * pós-registro bancário sem itens. Não chama bancos externos e não deixa
 * lote/boleto persistido.
 */

declare(strict_types=1);

define('BASE_PATH', dirname(__DIR__));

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
    fwrite(STDERR, "vendor/autoload.php nao encontrado.\n");
    exit(1);
}
require $autoload;

use App\Core\Database;
use App\Banking\BankProviderRegistry;
use App\Repositories\BoletoGenerationRepository;
use App\Services\BoletoBankRegistrationService;
use App\Services\BoletoGenerationService;

$tenantId = 9;
$exerciseYear = 2026;

foreach ($argv as $i => $arg) {
    if ($arg === '--tenant' && isset($argv[$i + 1]) && ctype_digit((string) $argv[$i + 1])) {
        $tenantId = (int) $argv[$i + 1];
    }
    if ($arg === '--year' && isset($argv[$i + 1]) && ctype_digit((string) $argv[$i + 1])) {
        $exerciseYear = (int) $argv[$i + 1];
    }
}

function pass(string $message): void
{
    echo '[PASS] ' . $message . PHP_EOL;
}

function fail(string $message): never
{
    fwrite(STDERR, '[FAIL] ' . $message . PHP_EOL);
    exit(1);
}

function assertTrue(bool $condition, string $message): void
{
    if (!$condition) {
        fail($message);
    }

    pass($message);
}

try {
    $pdo = Database::getInstance()->getConnection();
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    $typeStatement = $pdo->prepare(
        'SELECT contribution_types.id,
                contribution_types.description,
                contribution_types.bank_account_id,
                contribution_rates.exercise_year
         FROM contribution_types
         INNER JOIN contribution_rates
            ON contribution_rates.contribution_type_id = contribution_types.id
           AND contribution_rates.tenant_id = contribution_types.tenant_id
           AND contribution_rates.status = 1
         WHERE contribution_types.tenant_id = :tenant_id
           AND contribution_types.status = 1
           AND contribution_rates.exercise_year = :exercise_year
         GROUP BY contribution_types.id,
                  contribution_types.description,
                  contribution_types.bank_account_id,
                  contribution_rates.exercise_year
         ORDER BY contribution_types.id ASC
         LIMIT 1'
    );
    $typeStatement->execute([
        'tenant_id' => $tenantId,
        'exercise_year' => $exerciseYear,
    ]);
    $type = $typeStatement->fetch(PDO::FETCH_ASSOC);

    if ($type === false) {
        fail("Nenhum tipo de contribuição ativo com CCT ativa encontrado para tenant {$tenantId} e exercício {$exerciseYear}.");
    }

    $contributionTypeId = (int) $type['id'];
    $bankAccountId = (int) ($type['bank_account_id'] ?? 0);
    $repository = new BoletoGenerationRepository();

    assertTrue(
        $repository->hasActiveRateForTypeYear($tenantId, $contributionTypeId, $exerciseYear),
        "CCT ativa encontrada para o tipo {$contributionTypeId}/{$exerciseYear}"
    );

    $companies = $repository->companiesForDiagnostics($tenantId, $contributionTypeId);
    assertTrue(
        count($companies) > 0,
        "Diagnóstico encontrou contribuintes vinculados ao tipo {$contributionTypeId}"
    );

    $sampleAccountantId = 0;
    foreach ($companies as $companyRow) {
        $candidate = (int) ($companyRow['id_contador'] ?? 0);
        if ($candidate > 0) {
            $sampleAccountantId = $candidate;
            break;
        }
    }
    if ($sampleAccountantId > 0) {
        $byAccountant = $repository->companiesForDiagnostics($tenantId, $contributionTypeId, [$sampleAccountantId]);
        assertTrue(
            count($byAccountant) <= count($companies),
            'Filtro por accountant_ids não pode ampliar o universo de contribuintes'
        );
        foreach ($byAccountant as $filteredRow) {
            assertTrue(
                (int) ($filteredRow['id_contador'] ?? 0) === $sampleAccountantId,
                'companiesForDiagnostics respeita accountant_ids informado'
            );
        }
    }

    $sampleCompanyIds = array_map(
        static fn (array $company): int => (int) $company['id'],
        array_slice($companies, 0, 10)
    );
    $existing = $repository->existingBoletosByCompany($tenantId, $contributionTypeId, $exerciseYear, $sampleCompanyIds);
    assertTrue(is_array($existing), 'Consulta de boletos existentes retornou estrutura válida');

    $batchCountBefore = (int) $pdo->query(
        'SELECT COUNT(*) FROM billing_batches WHERE tenant_id = ' . (int) $tenantId
    )->fetchColumn();

    $generationResult = (new BoletoGenerationService())->generateLocalBatch(
        $tenantId,
        $type,
        $contributionTypeId,
        $exerciseYear,
        $exerciseYear . '-06-30',
        [],
        null
    );

    assertTrue((int) $generationResult['batch_id'] === 0, 'Geração sem contribuintes não persiste lote');
    assertTrue($generationResult['generated'] === [], 'Geração sem contribuintes retorna lista gerada vazia');
    assertTrue((float) $generationResult['total'] === 0.0, 'Geração sem contribuintes retorna total zerado');

    $batchCountAfter = (int) $pdo->query(
        'SELECT COUNT(*) FROM billing_batches WHERE tenant_id = ' . (int) $tenantId
    )->fetchColumn();
    assertTrue($batchCountAfter === $batchCountBefore, 'Geração sem contribuintes não alterou quantidade de lotes');

    $registrationResult = (new BoletoBankRegistrationService())->registerGeneratedBoletos(
        $tenantId,
        $bankAccountId,
        $contributionTypeId,
        []
    );

    assertTrue($registrationResult['generated'] === [], 'Pós-registro sem boletos mantém lista vazia');
    assertTrue((int) $registrationResult['api_attempted'] === 0, 'Pós-registro sem boletos não tenta API bancária');
    assertTrue((int) $registrationResult['api_registered'] === 0, 'Pós-registro sem boletos não registra via API');
    assertTrue($registrationResult['api_errors'] === [], 'Pós-registro sem boletos não produz erros');

    $sicoobStatement = $pdo->prepare(
        'SELECT bank_accounts.id, bank_api_credentials.id AS credential_id
         FROM bank_accounts
         INNER JOIN bank_branches
            ON bank_branches.id = bank_accounts.branch_id
           AND bank_branches.tenant_id = bank_accounts.tenant_id
         INNER JOIN banks
            ON banks.id = bank_branches.bank_id
           AND banks.tenant_id = bank_accounts.tenant_id
         INNER JOIN bank_api_credentials
            ON bank_api_credentials.bank_account_id = bank_accounts.id
         WHERE bank_accounts.tenant_id = :tenant_id
           AND bank_accounts.status = 1
           AND bank_branches.status = 1
           AND banks.status = 1
           AND banks.code_febraban = :febraban
           AND bank_api_credentials.provider = :provider
           AND bank_api_credentials.status IN ("configured", "testing", "active", "error")
         ORDER BY bank_accounts.id ASC
         LIMIT 1'
    );
    $sicoobStatement->execute([
        'tenant_id' => $tenantId,
        'febraban' => BankProviderRegistry::FEBRABAN_SICOOB,
        'provider' => BankProviderRegistry::PROVIDER_SICOOB_API,
    ]);
    $sicoobAccount = $sicoobStatement->fetch(PDO::FETCH_ASSOC);

    if ($sicoobAccount === false) {
        pass('Cenário API indisponível ignorado: nenhuma conta Sicoob API ativa encontrada');
        pass('Cenário credencial incompatível ignorado: nenhuma conta Sicoob API ativa encontrada');
    } else {
        $pdo->beginTransaction();

        try {
            $pdo->prepare(
                'UPDATE bank_api_credentials
                 SET provider = :provider,
                     status = "testing"
                 WHERE id = :id'
            )->execute([
                'id' => (int) $sicoobAccount['credential_id'],
                'provider' => BankProviderRegistry::PROVIDER_BB_API,
            ]);

            $mismatchResult = (new BoletoBankRegistrationService())->registerGeneratedBoletos(
                $tenantId,
                (int) $sicoobAccount['id'],
                $contributionTypeId,
                []
            );

            assertTrue((int) $mismatchResult['api_attempted'] === 0, 'Credencial incompatível falha antes de tentar API');
            assertTrue(count($mismatchResult['api_errors']) === 1, 'Credencial incompatível retorna erro estruturado');
            assertTrue((bool) ($mismatchResult['api_errors'][0]['retryable'] ?? true) === false, 'Credencial incompatível não é retryable');
        } finally {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
        }

        putenv('SICOOB_AUTH_URL_SANDBOX=http://127.0.0.1:9/token');
        $pdo->beginTransaction();

        try {
            $pdo->prepare(
                'UPDATE bank_api_credentials
                 SET environment = "sandbox",
                     token_type = "oauth2",
                     access_token_enc = NULL,
                     token_expires_at = NULL,
                     status = "testing"
                 WHERE id = :id'
            )->execute(['id' => (int) $sicoobAccount['credential_id']]);

            $company = $companies[0];
            $protocol = 'TEST-F28-' . date('YmdHis');
            $pdo->prepare(
                'INSERT INTO boletos
                    (tenant_id, company_id, contribution_type_id, bank_account_id, exercise_year,
                     protocol, due_date, amount_original, total_due_amount, status)
                 VALUES
                    (:tenant_id, :company_id, :type_id, :bank_account_id, :exercise_year,
                     :protocol, DATE_ADD(CURDATE(), INTERVAL 30 DAY), 10.00, 10.00, "open")'
            )->execute([
                'tenant_id' => $tenantId,
                'company_id' => (int) $company['id'],
                'type_id' => $contributionTypeId,
                'bank_account_id' => (int) $sicoobAccount['id'],
                'exercise_year' => $exerciseYear,
                'protocol' => $protocol,
            ]);
            $transientBoletoId = (int) $pdo->lastInsertId();

            $retryableResult = (new BoletoBankRegistrationService())->registerGeneratedBoletos(
                $tenantId,
                (int) $sicoobAccount['id'],
                $contributionTypeId,
                [[
                    'id' => $transientBoletoId,
                    'company_id' => (int) $company['id'],
                    'protocol' => $protocol,
                    'amount_original' => 10.00,
                    'due_date' => date('Y-m-d', strtotime('+30 days')),
                    'razao_social' => (string) ($company['razao_social'] ?? 'Contribuinte teste'),
                    'cnpj' => (string) ($company['cnpj'] ?? ''),
                    'address' => '',
                    'number' => '',
                    'district' => '',
                    'zip_code' => '',
                    'city_name' => '',
                    'city_uf' => '',
                    'email_1' => '',
                ]]
            );

            assertTrue((int) $retryableResult['api_attempted'] === 1, 'API indisponível contabiliza uma tentativa');
            assertTrue((int) $retryableResult['api_registered'] === 0, 'API indisponível não registra boleto');
            assertTrue(count($retryableResult['api_errors']) === 1, 'API indisponível retorna erro estruturado');
            assertTrue((bool) ($retryableResult['api_errors'][0]['retryable'] ?? false), 'API indisponível marca erro como retryable');

            $queueCount = (int) $pdo->query(
                'SELECT COUNT(*) FROM api_retry_queue WHERE boleto_id = ' . (int) $transientBoletoId
            )->fetchColumn();
            assertTrue($queueCount === 1, 'API indisponível enfileira retry transacional');
        } finally {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
        }
    }

    $sicoobCnabStatement = $pdo->prepare(
        'SELECT bank_accounts.id
         FROM bank_accounts
         INNER JOIN bank_branches
            ON bank_branches.id = bank_accounts.branch_id
           AND bank_branches.tenant_id = bank_accounts.tenant_id
         INNER JOIN banks
            ON banks.id = bank_branches.bank_id
           AND banks.tenant_id = bank_accounts.tenant_id
         LEFT JOIN bank_api_credentials
            ON bank_api_credentials.bank_account_id = bank_accounts.id
           AND bank_api_credentials.status IN ("configured", "testing", "active", "error")
         WHERE bank_accounts.tenant_id = :tenant_id
           AND bank_accounts.status = 1
           AND bank_branches.status = 1
           AND banks.status = 1
           AND banks.code_febraban = :febraban
           AND bank_api_credentials.id IS NULL
         ORDER BY bank_accounts.id ASC
         LIMIT 1'
    );
    $sicoobCnabStatement->execute([
        'tenant_id' => $tenantId,
        'febraban' => BankProviderRegistry::FEBRABAN_SICOOB,
    ]);
    $sicoobCnabAccountId = (int) ($sicoobCnabStatement->fetchColumn() ?: 0);

    if ($sicoobCnabAccountId <= 0) {
        pass('Cenário provider sem API ignorado: nenhuma conta Sicoob CNAB ativa encontrada');
    } else {
        $cnabResult = (new BoletoBankRegistrationService())->registerGeneratedBoletos(
            $tenantId,
            $sicoobCnabAccountId,
            $contributionTypeId,
            [[
                'id' => 0,
                'company_id' => (int) $companies[0]['id'],
                'protocol' => 'TEST-CNAB-NOAPI',
                'amount_original' => 10.00,
                'due_date' => date('Y-m-d', strtotime('+30 days')),
            ]]
        );

        assertTrue((int) $cnabResult['api_attempted'] === 0, 'Provider sem API não tenta registro bancário');
        assertTrue((int) $cnabResult['api_registered'] === 0, 'Provider sem API não registra via API');
        assertTrue($cnabResult['api_errors'] === [], 'Provider sem API não gera erro de API');
    }

    echo PHP_EOL;
    echo 'Smoke test concluido para tenant ' . $tenantId
        . ', tipo ' . $contributionTypeId
        . ' (' . (string) $type['description'] . ')'
        . ', exercicio ' . $exerciseYear . '.' . PHP_EOL;
    exit(0);
} catch (Throwable $exception) {
    fail($exception->getMessage());
}
