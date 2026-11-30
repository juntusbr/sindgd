<?php

declare(strict_types=1);

use App\Core\Database;
use App\Repositories\BoletoListRepository;

$basePath = dirname(__DIR__);
require $basePath . '/vendor/autoload.php';

$envFile = $basePath . '/.env';
if (is_file($envFile)) {
    $env = parse_ini_file($envFile, false, INI_SCANNER_RAW);
    if (is_array($env)) {
        foreach ($env as $key => $value) {
            if (getenv((string) $key) === false) {
                putenv($key . '=' . $value);
            }
        }
    }
}

$failures = 0;
$assert = static function (bool $condition, string $message) use (&$failures): void {
    if ($condition) {
        echo "ok: {$message}\n";
        return;
    }
    $failures++;
    fwrite(STDERR, "falhou: {$message}\n");
};

$repository = new BoletoListRepository();
$assert($repository->sitcsGuiasDeleteScopeValid(['status' => 'open', 'overdue' => true]) === false, 'status ou vencida não liberam o escopo');
$assert($repository->sitcsGuiasDeleteScopeValid(['exercise_year' => 2026]) === true, 'exercício libera o escopo');
$assert($repository->sitcsGuiasDeleteScopeValid(['contribution_type_id' => 3]) === true, 'tipo libera o escopo');
$assert($repository->sitcsGuiasDeleteScopeValid(['billing_batch_id' => 9]) === true, 'lote libera o escopo');
$assert($repository->sitcsGuiasDeleteScopeValid(['accountant_id' => 4]) === true, 'escritório libera o escopo');
$assert($repository->sitcsGuiasDeleteScopeValid(['company_id' => 8]) === true, 'contribuinte libera o escopo');

$filters = [
    'status' => 'open',
    'overdue' => true,
    'exercise_year' => 2026,
    'contribution_type_id' => 1,
    'company_id' => 2,
    'accountant_id' => 3,
    'billing_batch_id' => 4,
    'created_date' => '',
    'bank_febraban' => '001',
    'include_caixa' => true,
];
[$sql, $params] = $repository->sitcsGuiasDeleteFromSql(0, $filters);
$assert(!str_contains($sql, 'LIMIT'), 'o conjunto não tem LIMIT');
$assert(str_contains($sql, 'boletos.deleted_at IS NULL'), 'reusa o filtro de não apagados');
$assert(str_contains($sql, 'bank_accounts.caixa_sitcs_enabled = 1'), 'exige conta SITCS');
$assert(str_contains($sql, 'contribution_types.category <> "patronal"'), 'exclui patronal');
$assert(str_contains($sql, 'boletos.bank_registration_method IS NULL'), 'restringe o meio de registro');
$assert(($params['febraban_filter'] ?? '') === '104', 'força Febraban 104 mesmo se o cliente enviar outro');
$assert(isset($params['exercise_year'], $params['contribution_type_id'], $params['company_id'], $params['accountant_id'], $params['billing_batch_id'], $params['status']), 'repassa os filtros da listagem');

$pdo = Database::getInstance()->getConnection();
$pdo->beginTransaction();
try {
    $count = $pdo->prepare('SELECT COUNT(*)' . $sql);
    $count->execute($params);
    $assert((int) $count->fetchColumn() === 0, 'consulta do conjunto com tenant 0 não lê guias reais');

    $rows = $repository->sitcsGuiasDeleteRows($pdo, 0, $filters, true);
    $assert($rows === [], 'SELECT FOR UPDATE do conjunto não retorna guias do tenant 0');

    $missingId = 2147483647;
    foreach ([
        ['cnab_return_items', 'boleto_id'],
        ['cnab_return_items', 'resolved_boleto_id'],
        ['cnab_instruction_items', 'boleto_id'],
        ['bank_reconciliation_items', 'boleto_id'],
        ['api_retry_queue', 'boleto_id'],
        ['bank_api_logs', 'boleto_id'],
    ] as [$table, $column]) {
        $related = $repository->relatedBoletoIds($pdo, $table, $column, 0, [$missingId]);
        $assert($related === [], "bloqueio {$table}.{$column} não encontra id inexistente");
    }

    $assert($repository->remittanceLinksForBoletos($pdo, 0, [$missingId]) === [], 'itens de remessa por guia inexistente');
    $assert($repository->remittanceLinksForFiles($pdo, 0, [$missingId]) === [], 'itens de remessa por arquivo inexistente');
    $assert($repository->remittanceFilesByIds($pdo, 0, [$missingId]) === [], 'arquivo de remessa inexistente');
    $repository->lockSitcsRemittanceRows($pdo, 'cnab_remittance_files', 0, [$missingId]);
    $repository->lockSitcsRemittanceRows($pdo, 'cnab_remittance_items', 0, [$missingId]);
    $assert(true, 'trava de remessa aceita o SQL real');

    foreach (['cnab_remittance_items', 'boleto_public_tokens', 'boletos'] as $table) {
        $deleted = $repository->deleteRowsForSitcsGuias($pdo, $table, 0, [$missingId]);
        $assert($deleted === 0, "DELETE em {$table} com id inexistente não apaga linha");
    }
    $assert($repository->remittanceFileItemCount($pdo, 0, $missingId) === 0, 'contagem de itens de remessa inexistente');
    $assert($repository->deleteRemittanceFile($pdo, 0, $missingId) === 0, 'DELETE de arquivo de remessa inexistente');
    $assert($repository->recalculateBillingBatchTotals($pdo, 0, $missingId) === false, 'lote inexistente não é recalculado');

    $threw = false;
    try {
        $repository->deleteRowsForSitcsGuias($pdo, 'audit_logs', 0, [$missingId]);
    } catch (InvalidArgumentException) {
        $threw = true;
    }
    $assert($threw, 'tabela fora da exclusão de guias é recusada');
} finally {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
}
$assert(!$pdo->inTransaction(), 'o teste desfaz a transação e não grava dados');

echo $failures === 0 ? "todos os testes passaram\n" : "{$failures} teste(s) falharam\n";
exit($failures === 0 ? 0 : 1);
