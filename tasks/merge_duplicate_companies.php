<?php

declare(strict_types=1);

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
$apply = false;
$onlyGroups = [];
$auditUserEmail = 'ellen@shz.com.br';
$source = 'decisions';
$reportPath = $basePath . '/storage/imports/duplicates_report.json';
$quiet = false;
$collisionPolicy = 'strict';
$outFile = $basePath . '/storage/imports/duplicate_merge_dry_run_' . date('Ymd_His') . '.json';

foreach ($argv as $arg) {
    if (str_starts_with($arg, '--tenant=')) {
        $tenantId = (int) substr($arg, 9);
    } elseif ($arg === '--apply') {
        $apply = true;
        $outFile = $basePath . '/storage/imports/duplicate_merge_apply_' . date('Ymd_His') . '.json';
    } elseif (str_starts_with($arg, '--only=')) {
        $onlyGroups = array_values(array_filter(array_map('trim', explode(',', substr($arg, 7)))));
    } elseif (str_starts_with($arg, '--audit-user-email=')) {
        $auditUserEmail = trim(substr($arg, 19));
    } elseif (str_starts_with($arg, '--source=')) {
        $source = trim(substr($arg, 9));
    } elseif (str_starts_with($arg, '--report=')) {
        $reportPath = trim(substr($arg, 9));
    } elseif ($arg === '--quiet') {
        $quiet = true;
    } elseif (str_starts_with($arg, '--collision-policy=')) {
        $collisionPolicy = trim(substr($arg, 19));
    } elseif (str_starts_with($arg, '--out=')) {
        $outFile = substr($arg, 6);
    }
}

if ($tenantId <= 0 || !in_array($source, ['decisions', 'report'], true) || !in_array($collisionPolicy, ['strict', 'paid-paid-only'], true)) {
    fwrite(STDERR, "Uso: php tasks/merge_duplicate_companies.php [--tenant=13] [--source=decisions|report] [--report=storage/imports/duplicates_report.json] [--collision-policy=strict|paid-paid-only] [--apply] [--quiet] [--only=00.000.000/0000-00] [--audit-user-email=ellen@shz.com.br] [--out=arquivo.json]\n");
    exit(1);
}

$pdo = Database::getInstance()->getConnection();
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

$auditUserId = resolveAuditUserId($pdo, $auditUserEmail);
$decisions = $source === 'report'
    ? fetchReportArchiveHighCandidates($reportPath, $tenantId, $onlyGroups)
    : fetchMergeDecisions($pdo, $tenantId, $onlyGroups);

$report = [
    'mode' => $apply ? 'apply' : 'dry-run',
    'source' => $source,
    'collision_policy' => $collisionPolicy,
    'tenant_id' => $tenantId,
    'generated_at' => date('c'),
    'summary' => [
        'input_groups' => count($decisions),
        'audit_user_id' => $auditUserId,
        'audit_user_email' => $auditUserEmail,
        'applicable' => 0,
        'blocked' => 0,
        'skipped_already_merged' => 0,
        'applied' => 0,
        'errors' => 0,
        'moved_boletos' => 0,
        'voided_boletos' => 0,
        'archived_placeholders' => 0,
    ],
    'groups' => [],
];

foreach ($decisions as $decision) {
    $groupReport = analyzeGroup($pdo, $tenantId, $decision, $collisionPolicy);

    if (($groupReport['already_merged'] ?? false) === true) {
        $report['summary']['skipped_already_merged']++;
        $report['groups'][] = $groupReport;
        continue;
    }

    if ($groupReport['applicable']) {
        $report['summary']['applicable']++;
    } else {
        $report['summary']['blocked']++;
    }

    if ($apply && $groupReport['applicable']) {
        try {
            $applied = applyGroup($pdo, $tenantId, $decision, $groupReport, $auditUserId, $collisionPolicy);
            $groupReport = array_replace_recursive($groupReport, $applied);
            $report['summary']['applied']++;
            $report['summary']['moved_boletos'] += $groupReport['applied']['moved_boletos'];
            $report['summary']['voided_boletos'] += $groupReport['applied']['voided_boletos'];
            $report['summary']['archived_placeholders'] += $groupReport['applied']['archived_placeholders'];
        } catch (Throwable $exception) {
            $report['summary']['errors']++;
            $groupReport['applicable'] = false;
            $groupReport['applied'] = false;
            $groupReport['blocks'][] = 'Erro ao aplicar: ' . $exception->getMessage();
        }
    }

    $report['groups'][] = $groupReport;
}

$json = json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
if ($json === false) {
    fwrite(STDERR, "Falha ao serializar relatório.\n");
    exit(1);
}

if (!is_dir(dirname($outFile))) {
    mkdir(dirname($outFile), 0775, true);
}
file_put_contents($outFile, $json . PHP_EOL);

if (!$quiet) {
    echo $json . PHP_EOL;
} else {
    echo json_encode($report['summary'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;
}
echo "Relatório salvo em: {$outFile}\n";

if ($report['summary']['errors'] > 0) {
    exit(1);
}

function resolveAuditUserId(PDO $pdo, string $email): int
{
    if ($email === '') {
        throw new RuntimeException('Informe --audit-user-email para registrar a auditoria.');
    }

    $stmt = $pdo->prepare('SELECT id FROM users WHERE email = :email ORDER BY id LIMIT 1');
    $stmt->execute(['email' => $email]);
    $userId = (int) ($stmt->fetchColumn() ?: 0);

    if ($userId <= 0) {
        throw new RuntimeException("Usuário de auditoria não encontrado: {$email}");
    }

    return $userId;
}

/**
 * @return list<array<string, mixed>>
 */
function fetchMergeDecisions(PDO $pdo, int $tenantId, array $onlyGroups): array
{
    $sql = 'SELECT group_cnpj, canonical_id, placeholder_ids, decision, decided_by, decided_at
              FROM duplicate_merge_decisions
             WHERE tenant_id = :tenant_id
               AND decision = "merge"';
    $params = ['tenant_id' => $tenantId];

    if ($onlyGroups !== []) {
        $placeholders = [];
        foreach ($onlyGroups as $idx => $group) {
            $key = 'group_' . $idx;
            $placeholders[] = ':' . $key;
            $params[$key] = $group;
        }
        $sql .= ' AND group_cnpj IN (' . implode(',', $placeholders) . ')';
    }

    $sql .= ' ORDER BY group_cnpj ASC';

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/**
 * @return list<array<string, mixed>>
 */
function fetchReportArchiveHighCandidates(string $reportPath, int $tenantId, array $onlyGroups): array
{
    if (!is_file($reportPath)) {
        throw new RuntimeException("Relatório de duplicatas não encontrado: {$reportPath}");
    }

    $payload = json_decode((string) file_get_contents($reportPath), true);
    if (!is_array($payload) || !isset($payload['groups']) || !is_array($payload['groups'])) {
        throw new RuntimeException("Relatório de duplicatas inválido: {$reportPath}");
    }

    $reportTenant = (int) ($payload['tenant_id'] ?? 0);
    if ($reportTenant > 0 && $reportTenant !== $tenantId) {
        throw new RuntimeException("Relatório pertence ao tenant {$reportTenant}, mas foi solicitado tenant {$tenantId}.");
    }

    $only = $onlyGroups === [] ? null : array_flip($onlyGroups);
    $decisions = [];

    foreach ($payload['groups'] as $group) {
        if (!is_array($group)) {
            continue;
        }

        $groupCnpj = (string) ($group['cnpj'] ?? '');
        if ($only !== null && !isset($only[$groupCnpj])) {
            continue;
        }

        if (($group['action'] ?? '') !== 'archive' || ($group['confidence'] ?? '') !== 'high') {
            continue;
        }

        $canonical = is_array($group['canonical'] ?? null) ? $group['canonical'] : [];
        $canonicalId = (int) ($canonical['id'] ?? 0);
        $placeholderIds = [];
        foreach (($group['placeholders'] ?? []) as $placeholder) {
            if (is_array($placeholder) && (int) ($placeholder['id'] ?? 0) > 0) {
                $placeholderIds[] = (int) $placeholder['id'];
            }
        }

        $decisions[] = [
            'group_cnpj' => $groupCnpj,
            'canonical_id' => $canonicalId,
            'placeholder_ids' => json_encode(array_values(array_unique($placeholderIds)), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'decision' => 'report_archive_high',
            'decided_by' => 0,
            'decided_at' => null,
        ];
    }

    usort($decisions, static fn (array $a, array $b): int => strcmp((string) $a['group_cnpj'], (string) $b['group_cnpj']));

    return $decisions;
}

/**
 * @return array<string, mixed>
 */
function analyzeGroup(PDO $pdo, int $tenantId, array $decision, string $collisionPolicy = 'strict'): array
{
    $canonicalId = (int) $decision['canonical_id'];
    $placeholderIds = decodeIds($decision['placeholder_ids'] ?? '[]');
    $ids = array_values(array_unique(array_merge([$canonicalId], $placeholderIds)));

    $companies = fetchCompanies($pdo, $tenantId, $ids);
    $canonical = $companies[$canonicalId] ?? null;

    $report = [
        'group_cnpj' => (string) $decision['group_cnpj'],
        'canonical_id' => $canonicalId,
        'placeholder_ids' => $placeholderIds,
        'canonical' => summarizeCompany($canonical),
        'placeholders' => [],
        'applicable' => true,
        'already_merged' => false,
        'blocks' => [],
        'warnings' => [],
        'planned' => [
            'move_boleto_ids' => [],
            'void_boleto_ids' => [],
            'move_repis_ids' => [],
            'keep_repis_ids' => [],
            'merge_contribution_types' => [],
            'merge_activities' => [],
            'archive_placeholder_ids' => [],
            'clear_canonical_duplicate_flags' => false,
        ],
        'collisions' => [],
        'dependencies' => [],
    ];

    if ($canonical === null) {
        $report['applicable'] = false;
        $report['blocks'][] = 'Canônico não encontrado.';
        return $report;
    }

    $existingPlaceholderCount = 0;
    $archivedPlaceholderCount = 0;
    foreach ($placeholderIds as $placeholderId) {
        $placeholder = $companies[$placeholderId] ?? null;
        $report['placeholders'][] = summarizeCompany($placeholder);

        if ($placeholder === null) {
            $report['applicable'] = false;
            $report['blocks'][] = "Placeholder {$placeholderId} não encontrado.";
            continue;
        }

        $existingPlaceholderCount++;
        if ($placeholder['deleted_at'] !== null) {
            $archivedPlaceholderCount++;
            $report['warnings'][] = "Placeholder {$placeholderId} já está arquivado.";
        }

        if ((int) $canonical['status'] === 0 && (int) $placeholder['status'] === 1) {
            $report['applicable'] = false;
            $report['blocks'][] = "Canônico inativo e placeholder {$placeholderId} ativo; grupo segurado para revisão de status.";
        }
    }

    if ($placeholderIds !== [] && $existingPlaceholderCount > 0 && $existingPlaceholderCount === $archivedPlaceholderCount) {
        $report['applicable'] = false;
        $report['already_merged'] = true;
        $report['warnings'][] = 'Todos os placeholders já estão arquivados; grupo tratado anteriormente.';
        return $report;
    }

    $dependencyCounts = fetchDependencyCounts($pdo, $ids);
    $report['dependencies'] = $dependencyCounts;
    foreach (['boleto_generation_job_items', 'mailing_email_logs', 'mailing_email_queue', 'mailing_opt_outs'] as $unsupportedTable) {
        if (($dependencyCounts[$unsupportedTable]['total'] ?? 0) > 0) {
            $report['applicable'] = false;
            $report['blocks'][] = "Dependência em {$unsupportedTable} exige tratamento manual nesta versão.";
        }
    }

    $boletos = fetchBoletos($pdo, $tenantId, $ids);
    $byKey = [];
    foreach ($boletos as $boleto) {
        $byKey[boletoKey($boleto)][] = $boleto;
    }

    foreach ($byKey as $key => $items) {
        $canonicalItems = array_values(array_filter($items, static fn (array $boleto): bool => (int) $boleto['company_id'] === $canonicalId));
        $placeholderItems = array_values(array_filter($items, static fn (array $boleto): bool => (int) $boleto['company_id'] !== $canonicalId));

        if ($placeholderItems === []) {
            continue;
        }

        if ($canonicalItems === []) {
            foreach ($placeholderItems as $boleto) {
                $report['planned']['move_boleto_ids'][] = (int) $boleto['id'];
            }
            continue;
        }

        $statuses = array_values(array_unique(array_map(static fn (array $boleto): string => (string) $boleto['status'], $items)));
        $hasFinancialPayment = array_filter($items, static fn (array $boleto): bool => in_array((string) $boleto['status'], ['paid', 'partial'], true));
        $allOpen = $statuses === ['open'];

        $collision = [
            'key' => $key,
            'statuses' => $statuses,
            'canonical_boleto_ids' => array_map(static fn (array $boleto): int => (int) $boleto['id'], $canonicalItems),
            'placeholder_boleto_ids' => array_map(static fn (array $boleto): int => (int) $boleto['id'], $placeholderItems),
        ];

        if ($collisionPolicy === 'paid-paid-only') {
            applyPaidPaidOnlyCollisionPolicy($canonicalItems, $placeholderItems, $key, $collision, $report);
        } elseif ($hasFinancialPayment !== []) {
            $report['applicable'] = false;
            $collision['action'] = 'blocked_financial_payment';
            $report['blocks'][] = "Colisão {$key} envolve boleto pago/parcial.";
        } elseif ($allOpen) {
            $collision['action'] = 'void_placeholder_open';
            foreach ($placeholderItems as $boleto) {
                $report['planned']['void_boleto_ids'][] = (int) $boleto['id'];
            }
        } else {
            $report['applicable'] = false;
            $collision['action'] = 'blocked_mixed_status';
            $report['blocks'][] = "Colisão {$key} não é aberto x aberto.";
        }

        $report['collisions'][] = $collision;
    }

    $report['planned']['merge_contribution_types'] = planRelationMerge($pdo, 'company_contribution_types', 'contribution_type_id', $canonicalId, $placeholderIds);
    $report['planned']['merge_activities'] = planRelationMerge($pdo, 'company_activities', 'activity_id', $canonicalId, $placeholderIds);
    $report['planned']['archive_placeholder_ids'] = array_values(array_filter($placeholderIds, static fn (int $id): bool => isset($companies[$id]) && $companies[$id]['deleted_at'] === null));
    $report['planned']['clear_canonical_duplicate_flags'] = shouldClearCanonicalDuplicateFlags($companies, $canonicalId, $placeholderIds);
    planRepisMerge($pdo, $tenantId, $canonicalId, $placeholderIds, $report);

    $report['planned']['move_boleto_ids'] = array_values(array_unique($report['planned']['move_boleto_ids']));
    $report['planned']['void_boleto_ids'] = array_values(array_unique($report['planned']['void_boleto_ids']));

    return $report;
}

/**
 * @param list<array<string, mixed>> $canonicalItems
 * @param list<array<string, mixed>> $placeholderItems
 * @param array<string, mixed> $collision
 * @param array<string, mixed> $report
 */
function applyPaidPaidOnlyCollisionPolicy(array $canonicalItems, array $placeholderItems, string $key, array &$collision, array &$report): void
{
    $canonicalPaid = array_values(array_filter($canonicalItems, static fn (array $boleto): bool => isPaidStatus((string) $boleto['status'])));
    $placeholderPaid = array_values(array_filter($placeholderItems, static fn (array $boleto): bool => isPaidStatus((string) $boleto['status'])));

    if ($canonicalPaid !== [] && $placeholderPaid !== []) {
        $report['applicable'] = false;
        $collision['action'] = 'blocked_paid_paid';
        $report['blocks'][] = "Colisão {$key} envolve boleto pago/parcial dos dois lados.";
        return;
    }

    if ($placeholderPaid !== []) {
        $collision['action'] = 'preserve_placeholder_paid';
        foreach ($placeholderPaid as $boleto) {
            $report['planned']['move_boleto_ids'][] = (int) $boleto['id'];
        }
        foreach (array_merge($canonicalItems, $placeholderItems) as $boleto) {
            if ((string) $boleto['status'] === 'open') {
                $report['planned']['void_boleto_ids'][] = (int) $boleto['id'];
            }
        }
        return;
    }

    $collision['action'] = $canonicalPaid !== [] ? 'preserve_canonical_paid' : 'preserve_canonical_non_paid';
    foreach ($placeholderItems as $boleto) {
        if ((string) $boleto['status'] === 'open') {
            $report['planned']['void_boleto_ids'][] = (int) $boleto['id'];
        }
    }
}

function isPaidStatus(string $status): bool
{
    return in_array($status, ['paid', 'partial'], true);
}

/**
 * @return array<int, array<string, mixed>>
 */
function fetchCompanies(PDO $pdo, int $tenantId, array $ids, bool $forUpdate = false): array
{
    if ($ids === []) {
        return [];
    }

    $in = implode(',', array_fill(0, count($ids), '?'));
    $sql = "SELECT id, external_code, tenant_id, cnpj, razao_social, status, deleted_at, quality_flags, cnpj_duplicate_group
              FROM companies
             WHERE tenant_id = ?
               AND id IN ({$in})";
    if ($forUpdate) {
        $sql .= ' FOR UPDATE';
    }

    $stmt = $pdo->prepare($sql);
    $stmt->execute(array_merge([$tenantId], $ids));

    $companies = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $companies[(int) $row['id']] = $row;
    }

    return $companies;
}

/**
 * @return list<array<string, mixed>>
 */
function fetchBoletos(PDO $pdo, int $tenantId, array $companyIds, bool $forUpdate = false): array
{
    if ($companyIds === []) {
        return [];
    }

    $in = implode(',', array_fill(0, count($companyIds), '?'));
    $sql = "SELECT id, tenant_id, company_id, contribution_type_id, exercise_year, contribution_rate_id,
                   status, protocol, nosso_numero, total_due_amount, amount_paid, paid_at
              FROM boletos
             WHERE tenant_id = ?
               AND company_id IN ({$in})";
    if ($forUpdate) {
        $sql .= ' FOR UPDATE';
    }

    $stmt = $pdo->prepare($sql);
    $stmt->execute(array_merge([$tenantId], $companyIds));

    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/**
 * @return array<string, array<string, int>>
 */
function fetchDependencyCounts(PDO $pdo, array $companyIds): array
{
    $tables = [
        'boletos',
        'boleto_generation_job_items',
        'company_activities',
        'company_contribution_types',
        'mailing_email_logs',
        'mailing_email_queue',
        'mailing_opt_outs',
        'repis_authorizations',
    ];

    $result = [];
    if ($companyIds === []) {
        return $result;
    }

    $in = implode(',', array_fill(0, count($companyIds), '?'));
    foreach ($tables as $table) {
        $stmt = $pdo->prepare("SELECT company_id, COUNT(*) AS total FROM {$table} WHERE company_id IN ({$in}) GROUP BY company_id");
        $stmt->execute($companyIds);
        $result[$table] = ['total' => 0];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $count = (int) $row['total'];
            $result[$table][(string) $row['company_id']] = $count;
            $result[$table]['total'] += $count;
        }
    }

    return $result;
}

/**
 * @return list<array<string, mixed>>
 */
function planRelationMerge(PDO $pdo, string $table, string $keyColumn, int $canonicalId, array $placeholderIds): array
{
    if ($placeholderIds === []) {
        return [];
    }

    $in = implode(',', array_fill(0, count($placeholderIds) + 1, '?'));
    $stmt = $pdo->prepare("SELECT company_id, {$keyColumn} AS relation_id FROM {$table} WHERE company_id IN ({$in}) ORDER BY company_id, {$keyColumn}");
    $stmt->execute(array_merge([$canonicalId], $placeholderIds));
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $canonicalRelations = [];
    foreach ($rows as $row) {
        if ((int) $row['company_id'] === $canonicalId) {
            $canonicalRelations[(int) $row['relation_id']] = true;
        }
    }

    $plan = [];
    foreach ($rows as $row) {
        $companyId = (int) $row['company_id'];
        if ($companyId === $canonicalId) {
            continue;
        }

        $relationId = (int) $row['relation_id'];
        $plan[] = [
            'placeholder_id' => $companyId,
            'relation_id' => $relationId,
            'action' => isset($canonicalRelations[$relationId]) ? 'delete_duplicate' : 'move_to_canonical',
        ];
    }

    return $plan;
}

function planRepisMerge(PDO $pdo, int $tenantId, int $canonicalId, array $placeholderIds, array &$report): void
{
    if ($placeholderIds === []) {
        return;
    }

    $ids = array_merge([$canonicalId], $placeholderIds);
    $in = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $pdo->prepare("SELECT id, company_id, exercise_year, status FROM repis_authorizations WHERE tenant_id = ? AND company_id IN ({$in}) ORDER BY exercise_year, company_id");
    $stmt->execute(array_merge([$tenantId], $ids));

    $canonicalYears = [];
    $placeholderRows = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        if ((int) $row['company_id'] === $canonicalId) {
            $canonicalYears[(int) $row['exercise_year']] = true;
        } else {
            $placeholderRows[] = $row;
        }
    }

    foreach ($placeholderRows as $row) {
        if (isset($canonicalYears[(int) $row['exercise_year']])) {
            $report['planned']['keep_repis_ids'][] = (int) $row['id'];
            continue;
        }
        $report['planned']['move_repis_ids'][] = (int) $row['id'];
    }
}

/**
 * @return array<string, mixed>
 */
function applyGroup(PDO $pdo, int $tenantId, array $decision, array $analysis, int $auditUserId, string $collisionPolicy = 'strict'): array
{
    $canonicalId = (int) $decision['canonical_id'];
    $placeholderIds = decodeIds($decision['placeholder_ids'] ?? '[]');
    $ids = array_values(array_unique(array_merge([$canonicalId], $placeholderIds)));

    $pdo->beginTransaction();

    try {
        $lockedCompanies = fetchCompanies($pdo, $tenantId, $ids, true);
        fetchBoletos($pdo, $tenantId, $ids, true);

        $freshAnalysis = analyzeGroup($pdo, $tenantId, $decision, $collisionPolicy);
        if (!$freshAnalysis['applicable']) {
            throw new RuntimeException('Grupo deixou de ser aplicável na revalidação: ' . implode('; ', $freshAnalysis['blocks']));
        }

        $movedBoletos = moveBoletos($pdo, $tenantId, $canonicalId, $freshAnalysis['planned']['move_boleto_ids']);
        $voidedBoletos = voidBoletos($pdo, $tenantId, $freshAnalysis['planned']['void_boleto_ids']);
        mergeRelation($pdo, 'company_contribution_types', 'contribution_type_id', $tenantId, $canonicalId, $placeholderIds);
        mergeRelation($pdo, 'company_activities', 'activity_id', $tenantId, $canonicalId, $placeholderIds);
        $movedRepis = moveRepis($pdo, $tenantId, $canonicalId, $freshAnalysis['planned']['move_repis_ids']);
        $archived = archivePlaceholders($pdo, $tenantId, $freshAnalysis['planned']['archive_placeholder_ids']);

        if ($freshAnalysis['planned']['clear_canonical_duplicate_flags']) {
            clearCanonicalDuplicateFlags($pdo, $tenantId, $canonicalId);
        }

        insertMergeAudit($pdo, $tenantId, $canonicalId, $lockedCompanies, [
            'audit_user_id' => $auditUserId,
            'decided_by' => (int) ($decision['decided_by'] ?? 0),
            'group_cnpj' => (string) $decision['group_cnpj'],
            'placeholder_ids' => $placeholderIds,
            'moved_boleto_ids' => $freshAnalysis['planned']['move_boleto_ids'],
            'voided_boleto_ids' => $freshAnalysis['planned']['void_boleto_ids'],
            'moved_repis_ids' => $freshAnalysis['planned']['move_repis_ids'],
            'kept_repis_ids' => $freshAnalysis['planned']['keep_repis_ids'],
            'archived_placeholder_ids' => $freshAnalysis['planned']['archive_placeholder_ids'],
            'cleared_duplicate_flags' => (bool) $freshAnalysis['planned']['clear_canonical_duplicate_flags'],
        ]);

        $pdo->commit();

        return [
            'applied' => [
                'success' => true,
                'moved_boletos' => $movedBoletos,
                'voided_boletos' => $voidedBoletos,
                'moved_repis' => $movedRepis,
                'archived_placeholders' => $archived,
            ],
        ];
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $exception;
    }
}

function moveBoletos(PDO $pdo, int $tenantId, int $canonicalId, array $boletoIds): int
{
    if ($boletoIds === []) {
        return 0;
    }

    $in = implode(',', array_fill(0, count($boletoIds), '?'));
    $stmt = $pdo->prepare("UPDATE boletos SET company_id = ?, updated_at = NOW() WHERE tenant_id = ? AND id IN ({$in})");
    $stmt->execute(array_merge([$canonicalId, $tenantId], $boletoIds));

    return $stmt->rowCount();
}

function voidBoletos(PDO $pdo, int $tenantId, array $boletoIds): int
{
    if ($boletoIds === []) {
        return 0;
    }

    $in = implode(',', array_fill(0, count($boletoIds), '?'));
    $stmt = $pdo->prepare(
        "UPDATE boletos
            SET status = 'voided',
                voided_at = NOW(),
                voided_by = NULL,
                void_reason = 'Duplicata de contribuinte mesclada; boleto aberto mantido no cadastro canônico.',
                voided_original_status = 'open',
                updated_at = NOW()
          WHERE tenant_id = ?
            AND id IN ({$in})
            AND status = 'open'"
    );
    $stmt->execute(array_merge([$tenantId], $boletoIds));

    return $stmt->rowCount();
}

function mergeRelation(PDO $pdo, string $table, string $keyColumn, int $tenantId, int $canonicalId, array $placeholderIds): void
{
    if ($placeholderIds === []) {
        return;
    }

    foreach ($placeholderIds as $placeholderId) {
        $stmt = $pdo->prepare("SELECT {$keyColumn} AS relation_id FROM {$table} WHERE company_id = ? AND tenant_id = ?");
        $stmt->execute([$placeholderId, $tenantId]);
        $relations = array_map('intval', array_column($stmt->fetchAll(PDO::FETCH_ASSOC), 'relation_id'));

        foreach ($relations as $relationId) {
            if ($table === 'company_contribution_types') {
                $pdo->prepare(
                    "INSERT IGNORE INTO {$table} (company_id, {$keyColumn}, tenant_id, status, created_at, updated_at)
                     SELECT ?, {$keyColumn}, tenant_id, status, created_at, NOW()
                       FROM {$table}
                      WHERE company_id = ?
                        AND tenant_id = ?
                        AND {$keyColumn} = ?"
                )->execute([$canonicalId, $placeholderId, $tenantId, $relationId]);
            } else {
                $pdo->prepare(
                    "INSERT IGNORE INTO {$table} (company_id, {$keyColumn}, tenant_id, created_at)
                     SELECT ?, {$keyColumn}, tenant_id, created_at
                       FROM {$table}
                      WHERE company_id = ?
                        AND tenant_id = ?
                        AND {$keyColumn} = ?"
                )->execute([$canonicalId, $placeholderId, $tenantId, $relationId]);
            }
        }

        $pdo->prepare("DELETE FROM {$table} WHERE company_id = ? AND tenant_id = ?")->execute([$placeholderId, $tenantId]);
    }
}

function moveRepis(PDO $pdo, int $tenantId, int $canonicalId, array $repisIds): int
{
    if ($repisIds === []) {
        return 0;
    }

    $in = implode(',', array_fill(0, count($repisIds), '?'));
    $stmt = $pdo->prepare("UPDATE repis_authorizations SET company_id = ?, updated_at = NOW() WHERE tenant_id = ? AND id IN ({$in})");
    $stmt->execute(array_merge([$canonicalId, $tenantId], $repisIds));

    return $stmt->rowCount();
}

function archivePlaceholders(PDO $pdo, int $tenantId, array $placeholderIds): int
{
    if ($placeholderIds === []) {
        return 0;
    }

    $in = implode(',', array_fill(0, count($placeholderIds), '?'));
    $stmt = $pdo->prepare("UPDATE companies SET deleted_at = NOW(), updated_at = NOW() WHERE tenant_id = ? AND id IN ({$in}) AND deleted_at IS NULL");
    $stmt->execute(array_merge([$tenantId], $placeholderIds));

    return $stmt->rowCount();
}

function clearCanonicalDuplicateFlags(PDO $pdo, int $tenantId, int $canonicalId): void
{
    $stmt = $pdo->prepare('SELECT quality_flags FROM companies WHERE tenant_id = ? AND id = ?');
    $stmt->execute([$tenantId, $canonicalId]);
    $flags = decodeFlags((string) ($stmt->fetchColumn() ?: '[]'));
    $flags = array_values(array_filter($flags, static fn (string $flag): bool => !in_array($flag, ['cnpj_duplicate', 'legacy_inactive_duplicate'], true)));

    $pdo->prepare('UPDATE companies SET quality_flags = ?, cnpj_duplicate_group = NULL, updated_at = NOW() WHERE tenant_id = ? AND id = ?')
        ->execute([json_encode($flags, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $tenantId, $canonicalId]);
}

/**
 * @param array<int, array<string, mixed>> $oldCompanies
 */
function insertMergeAudit(PDO $pdo, int $tenantId, int $canonicalId, array $oldCompanies, array $newValues): void
{
    $userId = (int) ($newValues['decided_by'] ?? 0);
    $userId = (int) ($newValues['audit_user_id'] ?? $userId);
    if ($userId <= 0) {
        throw new RuntimeException('Não foi possível registrar auditoria: decisão sem usuário responsável.');
    }

    $stmt = $pdo->prepare(
        'INSERT INTO audit_logs (tenant_id, user_id, action, entity_type, entity_id, old_values, new_values)
         VALUES (:tenant_id, :user_id, :action, :entity_type, :entity_id, :old_values, :new_values)'
    );
    $stmt->execute([
        'tenant_id' => $tenantId,
        'user_id' => $userId,
        'action' => 'DUPLICATE_COMPANY_MERGE',
        'entity_type' => 'companies',
        'entity_id' => $canonicalId,
        'old_values' => json_encode(['companies' => array_values($oldCompanies)], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        'new_values' => json_encode($newValues, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
    ]);
}

function shouldClearCanonicalDuplicateFlags(array $companies, int $canonicalId, array $placeholderIds): bool
{
    if (!isset($companies[$canonicalId])) {
        return false;
    }

    foreach ($placeholderIds as $placeholderId) {
        if (isset($companies[$placeholderId]) && $companies[$placeholderId]['deleted_at'] === null) {
            continue;
        }
    }

    return true;
}

/**
 * @return array<string, mixed>|null
 */
function summarizeCompany(?array $company): ?array
{
    if ($company === null) {
        return null;
    }

    return [
        'id' => (int) $company['id'],
        'external_code' => $company['external_code'],
        'razao_social' => $company['razao_social'],
        'cnpj' => $company['cnpj'],
        'status' => (int) $company['status'],
        'deleted_at' => $company['deleted_at'],
        'quality_flags' => decodeFlags((string) ($company['quality_flags'] ?? '[]')),
        'cnpj_duplicate_group' => $company['cnpj_duplicate_group'],
    ];
}

function boletoKey(array $boleto): string
{
    return implode('|', [
        (int) $boleto['contribution_type_id'],
        (int) $boleto['exercise_year'],
        (int) ($boleto['contribution_rate_id'] ?? 0),
    ]);
}

/**
 * @return list<int>
 */
function decodeIds(mixed $value): array
{
    $decoded = is_string($value) ? json_decode($value, true) : $value;
    if (!is_array($decoded)) {
        return [];
    }

    return array_values(array_filter(array_map('intval', $decoded), static fn (int $id): bool => $id > 0));
}

/**
 * @return list<string>
 */
function decodeFlags(string $value): array
{
    $decoded = json_decode($value, true);
    if (!is_array($decoded)) {
        return [];
    }

    return array_values(array_filter(array_map('strval', $decoded)));
}
