<?php

declare(strict_types=1);

// Uso: php tasks/seed_scva_bank_accounts.php --tenant-id=13 [--apply]
// Cria os 3 bancos (BB/Caixa/Sicoob), 3 agências e 5 contas bancárias do legado SCVA,
// via BankInfraController (mesma validação/regras de negócio da tela).

$basePath = dirname(__DIR__);
require $basePath . '/vendor/autoload.php';

define('BASE_PATH', $basePath);

use App\Controllers\BankInfraController;
use App\Core\Database;

class ScvaPhpInputOverrideStream
{
    private static string $body = '';
    private int $position = 0;
    public $context;

    public static function setBody(string $body): void
    {
        self::$body = $body;
    }

    public function stream_open($path, $mode, $options, &$opened_path): bool
    {
        $this->position = 0;
        return $path === 'php://input';
    }

    public function stream_read($count)
    {
        $ret = substr(self::$body, $this->position, $count);
        $this->position += strlen($ret);
        return $ret;
    }

    public function stream_eof(): bool
    {
        return $this->position >= strlen(self::$body);
    }

    public function stream_stat()
    {
        return [];
    }
}

stream_wrapper_unregister('php');
stream_wrapper_register('php', ScvaPhpInputOverrideStream::class);

$options = getopt('', ['tenant-id:', 'apply']);
$tenantId = (int) ($options['tenant-id'] ?? 0);
$apply = isset($options['apply']);

if ($tenantId <= 0) {
    fwrite(STDERR, "Informe --tenant-id=N\n");
    exit(1);
}

session_start();
$_SESSION['user'] = [
    'id' => 1,
    'role' => 'super_admin',
    'tenant_id' => $tenantId,
    'features' => ['master_data'],
];
$_SESSION['is_impersonating'] = true;

function call(BankInfraController $controller, string $method, array $payload): array
{
    ScvaPhpInputOverrideStream::setBody(json_encode($payload));
    ob_start();
    $controller->$method();
    $json = ob_get_clean();
    $decoded = json_decode($json, true);
    if (!is_array($decoded)) {
        fwrite(STDERR, "Resposta inesperada de {$method}: {$json}\n");
        exit(1);
    }
    return $decoded;
}

$controller = new BankInfraController();

$banks = [
    '001' => 'Banco do Brasil S.A.',
    '104' => 'Caixa Econômica Federal',
    '756' => 'Sicoob',
];

$branchesSpec = [
    // chave => [bank_code, code, digit]
    'bb' => ['001', '0082', '5'],
    'caixa' => ['104', '0282', '8'],
    'sicoob' => ['756', '4493', '8'],
];

$accountsSpec = [
    // [branch_key, number, digit, wallet_code, wallet_variation, agreement_code, purpose, next_batch_number, next_boleto_number]
    ['bb', '3291', '3', '18', '0', '924987', 'Assistencial', 1, 1],
    ['caixa', '404522', '9', '2', '000', '000000', 'Sindical', 1, 1],
    ['caixa', '3716', '7', '2', '000', '425356', 'Assistencial', 1, 1],
    ['sicoob', '44632', '7', '1', '01', '784656', 'Assistencial', 1830, 1],
    ['caixa', '404522', '9', '1', '4', '099096', 'Sindical (Regularização)', 61, 1],
];

if (!$apply) {
    echo "Dry-run — nada será criado. Resumo do que seria feito:\n";
    echo "Bancos: " . implode(', ', array_map(static fn ($c, $n) => "{$c} {$n}", array_keys($banks), $banks)) . "\n";
    foreach ($branchesSpec as $key => [$bankCode, $code, $digit]) {
        echo "Agência [{$key}]: banco {$bankCode}, agência {$code}-{$digit}\n";
    }
    foreach ($accountsSpec as [$branchKey, $number, $digit, $wallet, $variation, $agreement, $purpose, $batch, $boleto]) {
        echo "Conta: agência [{$branchKey}], conta {$number}-{$digit}, carteira {$wallet}/{$variation}, convênio {$agreement}, finalidade '{$purpose}', próx. lote {$batch}, próx. boleto {$boleto}\n";
    }
    echo "\nRode com --apply para criar de fato.\n";
    exit(0);
}

$bankIds = [];
$existingBanks = Database::getInstance()->getConnection()
    ->prepare('SELECT id, code_febraban FROM banks WHERE tenant_id = :tenant_id');
$existingBanks->execute(['tenant_id' => $tenantId]);
foreach ($existingBanks->fetchAll(PDO::FETCH_ASSOC) as $row) {
    $bankIds[$row['code_febraban']] = (int) $row['id'];
}

foreach ($banks as $code => $name) {
    if (isset($bankIds[$code])) {
        echo "Banco já existente, reaproveitando: {$code} {$name} (id={$bankIds[$code]})\n";
        continue;
    }
    $result = call($controller, 'banksStore', ['code_febraban' => $code, 'name' => $name]);
    if (!($result['success'] ?? false)) {
        fwrite(STDERR, "Falha ao criar banco {$code}: " . ($result['message'] ?? '') . "\n");
        exit(1);
    }
    $bankIds[$code] = (int) $result['data']['id'];
    echo "Banco criado: {$code} {$name} (id={$bankIds[$code]})\n";
}

$branchIds = [];
foreach ($branchesSpec as $key => [$bankCode, $code, $digit]) {
    $result = call($controller, 'branchesStore', [
        'bank_id' => $bankIds[$bankCode],
        'code' => $code,
        'digit' => $digit,
        'name' => "Agência {$code}",
    ]);
    if (!($result['success'] ?? false)) {
        fwrite(STDERR, "Falha ao criar agência {$key}: " . ($result['message'] ?? '') . "\n");
        exit(1);
    }
    $branchIds[$key] = (int) $result['data']['id'];
    echo "Agência criada: [{$key}] {$code}-{$digit} (id={$branchIds[$key]})\n";
}

foreach ($accountsSpec as [$branchKey, $number, $digit, $wallet, $variation, $agreement, $purpose, $batch, $boleto]) {
    $result = call($controller, 'accountsStore', [
        'branch_id' => $branchIds[$branchKey],
        'number' => $number,
        'digit' => $digit,
        'account_type' => 'checking',
        'agreement_code' => $agreement,
        'wallet_code' => $wallet,
        'wallet_variation' => $variation,
        'purpose' => $purpose,
        'next_batch_number' => $batch,
        'next_boleto_number' => $boleto,
    ]);
    if (!($result['success'] ?? false)) {
        fwrite(STDERR, "Falha ao criar conta {$number}-{$digit}: " . ($result['message'] ?? '') . "\n");
        exit(1);
    }
    echo "Conta criada: {$number}-{$digit} ({$purpose}) id=" . $result['data']['id'] . "\n";
}

echo "\nConcluído.\n";
