<?php

declare(strict_types=1);

use App\Controllers\RelatoriosController;
use App\Core\Database;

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

$tenantId = 13;
$pdo = Database::getInstance()->getConnection();

$city = $pdo->prepare("SELECT id, name, uf FROM cities WHERE tenant_id = ? AND UPPER(name) = 'ARARAQUARA' LIMIT 1");
$city->execute([$tenantId]);
$cityRow = $city->fetch(PDO::FETCH_ASSOC);

if (!$cityRow) {
    fwrite(STDERR, "ARARAQUARA city not found for tenant {$tenantId}\n");
    exit(1);
}

$filters = [
    'exercise_year' => 0,
    'contribution_type_id' => 0,
    'status' => '',
    'due_from' => '',
    'due_to' => '',
    'paid_from' => '',
    'paid_to' => '',
    'city_id' => 0,
    'accountant_city' => '',
    'activity_id' => 0,
    'regime_id' => 0,
    'company_size_id' => 0,
    'accountant_id' => 0,
    'company_id' => 0,
    'registration_status' => '',
    'status_repis' => '',
    'direct_mail_enabled' => '',
    'registered_from' => '',
    'registered_to' => '',
    'company_order' => '',
    'payment_mode' => 'analytic',
    'open_mode' => 'analytic',
];

$controller = new RelatoriosController();
$dataset = new ReflectionMethod(RelatoriosController::class, 'reportDataset');
$dataset->setAccessible(true);

$accountantCityOptions = new ReflectionMethod(RelatoriosController::class, 'accountantCityOptions');
$accountantCityOptions->setAccessible(true);

/**
 * @return array{0:array<int,string>,1:list<array<int,mixed>>}
 */
function reportDataset(ReflectionMethod $method, RelatoriosController $controller, string $report, int $tenantId, array $filters): array
{
    /** @var array{0:array<int,string>,1:list<array<int,mixed>>} $result */
    $result = $method->invoke($controller, $report, $tenantId, $filters);

    return $result;
}

$cityId = (int) $cityRow['id'];
$accountantCityKey = 'ARARAQUARA-SP';

[$headersContribuintes, $rowsContribuintes] = reportDataset(
    $dataset,
    $controller,
    'contribuintes',
    $tenantId,
    array_merge($filters, ['city_id' => $cityId, 'registration_status' => '1'])
);

$badContribuintes = array_values(array_filter(
    $rowsContribuintes,
    static fn (array $row): bool => strtoupper((string) ($row[array_search('Cidade', $headersContribuintes, true)] ?? '')) !== 'ARARAQUARA'
        || strtoupper((string) ($row[array_search('UF', $headersContribuintes, true)] ?? '')) !== 'SP'
));

[$headersEscritoriosByContributorCity, $rowsEscritoriosByContributorCity] = reportDataset(
    $dataset,
    $controller,
    'escritorios',
    $tenantId,
    array_merge($filters, ['city_id' => $cityId, 'registration_status' => '1'])
);

[$headersEscritoriosByOwnCity, $rowsEscritoriosByOwnCity] = reportDataset(
    $dataset,
    $controller,
    'escritorios',
    $tenantId,
    array_merge($filters, ['accountant_city' => $accountantCityKey, 'registration_status' => '1'])
);

$badOwnCity = array_values(array_filter(
    $rowsEscritoriosByOwnCity,
    static fn (array $row): bool => strtoupper((string) ($row[array_search('Cidade', $headersEscritoriosByOwnCity, true)] ?? '')) !== 'ARARAQUARA'
        || strtoupper((string) ($row[array_search('UF', $headersEscritoriosByOwnCity, true)] ?? '')) !== 'SP'
));

[$headersEscritoriosCombined, $rowsEscritoriosCombined] = reportDataset(
    $dataset,
    $controller,
    'escritorios',
    $tenantId,
    array_merge($filters, [
        'city_id' => $cityId,
        'accountant_city' => $accountantCityKey,
        'registration_status' => '1',
        'status_repis' => '1',
        'direct_mail_enabled' => '1',
    ])
);

$badCombinedOwnCity = array_values(array_filter(
    $rowsEscritoriosCombined,
    static fn (array $row): bool => strtoupper((string) ($row[array_search('Cidade', $headersEscritoriosCombined, true)] ?? '')) !== 'ARARAQUARA'
        || strtoupper((string) ($row[array_search('UF', $headersEscritoriosCombined, true)] ?? '')) !== 'SP'
));

[$headersFinancial, $rowsFinancial] = reportDataset(
    $dataset,
    $controller,
    'financial',
    $tenantId,
    array_merge($filters, ['city_id' => $cityId, 'exercise_year' => 2026])
);

[$headersPayments, $rowsPayments] = reportDataset(
    $dataset,
    $controller,
    'payments',
    $tenantId,
    array_merge($filters, ['city_id' => $cityId, 'exercise_year' => 2026])
);

[$headersOpen, $rowsOpen] = reportDataset(
    $dataset,
    $controller,
    'open',
    $tenantId,
    array_merge($filters, ['city_id' => $cityId, 'exercise_year' => 2026])
);

$accountantCities = $accountantCityOptions->invoke($controller, $tenantId);

$checks = [
    'tenant_id' => $tenantId,
    'city_filter' => [
        'id' => $cityId,
        'label' => $cityRow['name'] . '/' . $cityRow['uf'],
    ],
    'accountant_city_options' => count($accountantCities),
    'contribuintes_city_filter' => [
        'headers' => $headersContribuintes,
        'rows' => count($rowsContribuintes),
        'bad_rows' => count($badContribuintes),
    ],
    'escritorios_by_contributor_city' => [
        'headers' => $headersEscritoriosByContributorCity,
        'rows' => count($rowsEscritoriosByContributorCity),
    ],
    'escritorios_by_own_city' => [
        'headers' => $headersEscritoriosByOwnCity,
        'rows' => count($rowsEscritoriosByOwnCity),
        'bad_rows' => count($badOwnCity),
    ],
    'escritorios_combined_filters' => [
        'headers' => $headersEscritoriosCombined,
        'rows' => count($rowsEscritoriosCombined),
        'bad_own_city_rows' => count($badCombinedOwnCity),
    ],
    'financial_city_year' => [
        'headers' => $headersFinancial,
        'rows' => count($rowsFinancial),
    ],
    'payments_city_year' => [
        'headers' => $headersPayments,
        'rows' => count($rowsPayments),
    ],
    'open_city_year' => [
        'headers' => $headersOpen,
        'rows' => count($rowsOpen),
    ],
];

$failed = [];
if (count($badContribuintes) > 0) {
    $failed[] = 'contribuintes_city_filter';
}
if (count($badOwnCity) > 0) {
    $failed[] = 'escritorios_by_own_city';
}
if (count($badCombinedOwnCity) > 0) {
    $failed[] = 'escritorios_combined_filters';
}
if (count($rowsEscritoriosByContributorCity) === 0) {
    $failed[] = 'escritorios_by_contributor_city_empty';
}
if (count($accountantCities) === 0) {
    $failed[] = 'accountant_city_options_empty';
}

echo json_encode($checks, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;

if ($failed !== []) {
    fwrite(STDERR, 'Failed checks: ' . implode(', ', $failed) . PHP_EOL);
    exit(1);
}
