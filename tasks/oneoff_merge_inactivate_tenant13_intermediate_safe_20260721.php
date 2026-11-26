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

$apply = in_array('--apply', $argv, true);
$tenantId = 13;
$auditUserId = 28;
$confirmFile = $basePath . '/storage/imports/brasilapi_confirm_intermediate_merge_20260721.json';
$confirmations = json_decode((string) file_get_contents($confirmFile), true);
if (!is_array($confirmations)) {
    throw new RuntimeException('Arquivo de confirmação BrasilAPI inválido.');
}

$mergeGroups = [
    '00.781.539/0001-25' => ['survivor_id' => 1423, 'placeholder_ids' => [12141]],
    '04.220.736/0001-26' => ['survivor_id' => 1311, 'placeholder_ids' => [11732]],
    '05.514.876/0001-70' => ['survivor_id' => 1669, 'placeholder_ids' => [6708]],
    '07.780.979/0001-07' => ['survivor_id' => 2781, 'placeholder_ids' => [13434]],
    '08.945.316/0001-68' => ['survivor_id' => 1471, 'placeholder_ids' => [14279]],
    '11.394.379/0001-88' => ['survivor_id' => 1732, 'placeholder_ids' => [1733]],
    '17.042.043/0001-32' => ['survivor_id' => 3844, 'placeholder_ids' => [20968]],
    '18.920.053/0001-96' => ['survivor_id' => 2219, 'placeholder_ids' => [20366]],
    '19.949.121/0001-02' => ['survivor_id' => 2754, 'placeholder_ids' => [17345]],
    '22.010.421/0001-36' => ['survivor_id' => 3005, 'placeholder_ids' => [20901]],
    '22.282.988/0001-61' => ['survivor_id' => 3392, 'placeholder_ids' => [18313]],
    '23.449.933/0001-66' => ['survivor_id' => 2597, 'placeholder_ids' => [20073]],
    '38.928.172/0001-00' => ['survivor_id' => 344, 'placeholder_ids' => [20377]],
    '50.964.824/0001-50' => ['survivor_id' => 96, 'placeholder_ids' => [10449]],
    '56.449.747/0001-86' => ['survivor_id' => 1126, 'placeholder_ids' => [9505]],
    '60.740.247/0001-76' => ['survivor_id' => 5533, 'placeholder_ids' => [22410]],
    '65.941.874/0001-99' => ['survivor_id' => 695, 'placeholder_ids' => [10176]],
    '72.924.384/0001-40' => ['survivor_id' => 4393, 'placeholder_ids' => [8360]],
];

$inactivateOnly = [
    '04.646.930/0001-78' => ['survivor_id' => 872, 'placeholder_ids' => [15906, 15907]],
];

$pdo = Database::getInstance()->getConnection();
$report = [
    'mode' => $apply ? 'apply' : 'dry-run',
    'tenant_id' => $tenantId,
    'audit_user_id' => $auditUserId,
    'confirmation_file' => str_replace($basePath . '/', '', $confirmFile),
    'generated_at' => date('Y-m-d H:i:s'),
    'merge_groups' => [],
    'inactivate_only' => [],
    'summary' => [
        'merged_groups' => 0,
        'inactivate_only_groups' => 0,
        'moved_boletos' => 0,
        'voided_boletos' => 0,
        'archived_placeholders' => 0,
        'inactivated_survivors' => 0,
        'errors' => 0,
    ],
];

foreach ($mergeGroups as $cnpj => $config) {
    $plan = planMerge($pdo, $tenantId, $cnpj, $config, $confirmations);
    if ($apply) {
        try {
            $result = applyMerge($pdo, $tenantId, $auditUserId, $cnpj, $config, $plan);
            $plan['applied'] = $result;
            $report['summary']['merged_groups']++;
            $report['summary']['moved_boletos'] += $result['moved_boletos'];
            $report['summary']['voided_boletos'] += $result['voided_boletos'];
            $report['summary']['archived_placeholders'] += $result['archived_placeholders'];
            $report['summary']['inactivated_survivors'] += $result['inactivated_survivors'];
        } catch (Throwable $exception) {
            $plan['error'] = $exception->getMessage();
            $report['summary']['errors']++;
        }
    }
    $report['merge_groups'][$cnpj] = $plan;
}

foreach ($inactivateOnly as $cnpj => $config) {
    $plan = planInactivateOnly($pdo, $tenantId, $cnpj, $config, $confirmations);
    if ($apply) {
        try {
            $result = applyInactivateOnly($pdo, $tenantId, $auditUserId, $cnpj, $config, $plan);
            $plan['applied'] = $result;
            $report['summary']['inactivate_only_groups']++;
            $report['summary']['inactivated_survivors'] += $result['inactivated_survivors'];
        } catch (Throwable $exception) {
            $plan['error'] = $exception->getMessage();
            $report['summary']['errors']++;
        }
    }
    $report['inactivate_only'][$cnpj] = $plan;
}

$outFile = $basePath . '/storage/imports/merge_inactivate_intermediate_safe_20260721_' . ($apply ? 'apply' : 'dry_run') . '.json';
file_put_contents($outFile, json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
echo json_encode($report['summary'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
echo 'Relatório salvo em: ', str_replace($basePath . '/', '', $outFile), PHP_EOL;
if (($report['summary']['errors'] ?? 0) > 0) {
    exit(1);
}

function planMerge(PDO $pdo, int $tenantId, string $cnpj, array $config, array $confirmations): array
{
    $confirmation = confirmedNotActive($cnpj, $confirmations);
    $survivorId = (int) $config['survivor_id'];
    $placeholderIds = array_values(array_map('intval', $config['placeholder_ids']));
    $ids = array_merge([$survivorId], $placeholderIds);
    $companies = fetchCompanies($pdo, $tenantId, $ids);
    $boletos = fetchBoletos($pdo, $tenantId, $ids);

    $moveIds = [];
    $voidIds = [];
    $blocks = [];
    $notes = [];

    foreach (groupBoletos($boletos) as $key => $rows) {
        $survivorRows = array_values(array_filter($rows, static fn (array $r): bool => (int) $r['company_id'] === $survivorId));
        $placeholderRows = array_values(array_filter($rows, static fn (array $r): bool => in_array((int) $r['company_id'], $placeholderIds, true)));
        if ($placeholderRows === []) {
            continue;
        }
        if ($survivorRows === []) {
            foreach ($placeholderRows as $row) {
                $moveIds[] = (int) $row['id'];
            }
            continue;
        }

        $survivorPaid = rowsByStatus($survivorRows, ['paid', 'partial']);
        $placeholderPaid = rowsByStatus($placeholderRows, ['paid', 'partial']);
        if ($survivorPaid !== [] && $placeholderPaid !== []) {
            $blocks[] = "{$key}: pagamento registrado em ambos os cadastros";
            continue;
        }

        $survivorOpen = rowsByStatus($survivorRows, ['open']);
        $placeholderOpen = rowsByStatus($placeholderRows, ['open']);

        if ($placeholderPaid !== []) {
            foreach ($survivorOpen as $row) {
                $voidIds[] = (int) $row['id'];
            }
            foreach ($placeholderPaid as $row) {
                $moveIds[] = (int) $row['id'];
            }
            $notes[] = "{$key}: pagamento do placeholder preservado; aberto do sobrevivente desconsiderado quando existia";
            continue;
        }

        if ($survivorPaid !== []) {
            foreach ($placeholderOpen as $row) {
                $voidIds[] = (int) $row['id'];
            }
            $notes[] = "{$key}: pagamento do sobrevivente preservado; aberto do placeholder desconsiderado quando existia";
            continue;
        }

        if ($survivorOpen !== [] && $placeholderOpen !== []) {
            foreach ($placeholderOpen as $row) {
                $voidIds[] = (int) $row['id'];
            }
            $notes[] = "{$key}: aberto duplicado do placeholder desconsiderado";
            continue;
        }

        if ($survivorOpen === [] && $placeholderOpen !== []) {
            foreach ($placeholderOpen as $row) {
                $moveIds[] = (int) $row['id'];
            }
            $notes[] = "{$key}: aberto do placeholder movido porque o sobrevivente não tinha aberto equivalente";
        }
    }

    if ($blocks !== []) {
        throw new RuntimeException("Grupo {$cnpj} bloqueado: " . implode('; ', $blocks));
    }

    return [
        'group_cnpj' => $cnpj,
        'survivor' => summarizeCompany($companies[$survivorId] ?? null),
        'placeholders' => array_map(static fn (int $id): ?array => summarizeCompany($companies[$id] ?? null), $placeholderIds),
        'brasilapi' => $confirmation,
        'cancelled_at' => cancellationDate($confirmation),
        'cancellation_reason' => cancellationReason($confirmation),
        'move_boleto_ids' => array_values(array_unique($moveIds)),
        'void_boleto_ids' => array_values(array_unique($voidIds)),
        'collision_notes' => array_values(array_unique($notes)),
    ];
}

function planInactivateOnly(PDO $pdo, int $tenantId, string $cnpj, array $config, array $confirmations): array
{
    $confirmation = confirmedNotActive($cnpj, $confirmations);
    $survivorId = (int) $config['survivor_id'];
    $placeholderIds = array_values(array_map('intval', $config['placeholder_ids']));
    $companies = fetchCompanies($pdo, $tenantId, array_merge([$survivorId], $placeholderIds));
    return [
        'group_cnpj' => $cnpj,
        'survivor' => summarizeCompany($companies[$survivorId] ?? null),
        'placeholders' => array_map(static fn (int $id): ?array => summarizeCompany($companies[$id] ?? null), $placeholderIds),
        'brasilapi' => $confirmation,
        'cancelled_at' => cancellationDate($confirmation),
        'cancellation_reason' => cancellationReason($confirmation) . ' Grupo mantido sem mesclagem automática por divergência de identidade entre canônico e Receita.',
    ];
}

function applyMerge(PDO $pdo, int $tenantId, int $auditUserId, string $cnpj, array $config, array $plan): array
{
    $survivorId = (int) $config['survivor_id'];
    $placeholderIds = array_values(array_map('intval', $config['placeholder_ids']));
    $ids = array_merge([$survivorId], $placeholderIds);
    $pdo->beginTransaction();
    try {
        $oldCompanies = fetchCompanies($pdo, $tenantId, $ids, true);
        fetchBoletos($pdo, $tenantId, $ids, true);
        $voided = voidOpenBoletos($pdo, $tenantId, $auditUserId, decodeIds($plan['void_boleto_ids'] ?? []));
        $moved = moveBoletos($pdo, $tenantId, $survivorId, decodeIds($plan['move_boleto_ids'] ?? []));
        mergeRelation($pdo, 'company_contribution_types', 'contribution_type_id', $tenantId, $survivorId, $placeholderIds);
        mergeRelation($pdo, 'company_activities', 'activity_id', $tenantId, $survivorId, $placeholderIds);
        moveRepisWithoutConflict($pdo, $tenantId, $survivorId, $placeholderIds);
        $archived = archiveCompanies(
            $pdo,
            $tenantId,
            $placeholderIds,
            (string) $plan['cancelled_at'],
            'Saneamento cadastral: placeholder inativado e arquivado após mesclagem com cadastro sobrevivente.'
        );
        clearDuplicateFlags($pdo, $tenantId, $survivorId);
        appendCompanyNote($pdo, $tenantId, $survivorId, 'Registro operacional: duplicata mesclada após confirmação BrasilAPI; contribuinte inativado por situação cadastral não ativa na Receita.');
        $inactivated = inactivateCompany($pdo, $tenantId, $survivorId, (string) $plan['cancelled_at'], (string) $plan['cancellation_reason']);
        saveDecision($pdo, $tenantId, $cnpj, $survivorId, $placeholderIds, 'merge', 'Registro operacional: mesclagem com preservação do histórico financeiro e inativação após confirmação BrasilAPI.', $auditUserId);
        insertAudit($pdo, $tenantId, $auditUserId, 'DUPLICATE_COMPANY_MERGE_INACTIVATE', $survivorId, $oldCompanies, [
            'group_cnpj' => $cnpj,
            'survivor_id' => $survivorId,
            'placeholder_ids' => $placeholderIds,
            'moved_boleto_ids' => decodeIds($plan['move_boleto_ids'] ?? []),
            'voided_boleto_ids' => decodeIds($plan['void_boleto_ids'] ?? []),
            'archived_placeholder_ids' => $placeholderIds,
            'brasilapi' => $plan['brasilapi'],
            'collision_notes' => $plan['collision_notes'],
        ]);
        $pdo->commit();
        return ['moved_boletos' => $moved, 'voided_boletos' => $voided, 'archived_placeholders' => $archived, 'inactivated_survivors' => $inactivated];
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $exception;
    }
}

function applyInactivateOnly(PDO $pdo, int $tenantId, int $auditUserId, string $cnpj, array $config, array $plan): array
{
    $survivorId = (int) $config['survivor_id'];
    $placeholderIds = array_values(array_map('intval', $config['placeholder_ids']));
    $ids = array_merge([$survivorId], $placeholderIds);
    $pdo->beginTransaction();
    try {
        $oldCompanies = fetchCompanies($pdo, $tenantId, $ids, true);
        appendCompanyNote($pdo, $tenantId, $survivorId, 'Registro operacional: contribuinte inativado após confirmação BrasilAPI; grupo mantido sem mesclagem por divergência de identidade.');
        $inactivated = inactivateCompany($pdo, $tenantId, $survivorId, (string) $plan['cancelled_at'], (string) $plan['cancellation_reason']);
        saveDecision($pdo, $tenantId, $cnpj, $survivorId, $placeholderIds, 'no_merge', 'Registro operacional: grupo mantido sem mesclagem automática por divergência de identidade entre canônico e Receita.', $auditUserId);
        insertAudit($pdo, $tenantId, $auditUserId, 'DUPLICATE_COMPANY_INACTIVATE_ONLY', $survivorId, $oldCompanies, [
            'group_cnpj' => $cnpj,
            'survivor_id' => $survivorId,
            'placeholder_ids' => $placeholderIds,
            'brasilapi' => $plan['brasilapi'],
            'reason' => 'Grupo mantido sem mesclagem por divergência de identidade.',
        ]);
        $pdo->commit();
        return ['inactivated_survivors' => $inactivated];
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $exception;
    }
}

function confirmedNotActive(string $cnpj, array $confirmations): array
{
    $key = digits($cnpj);
    $confirmation = $confirmations[$key] ?? null;
    if (!is_array($confirmation) || (int) ($confirmation['http'] ?? 0) !== 200) {
        throw new RuntimeException("BrasilAPI sem confirmação HTTP 200 para {$cnpj}");
    }
    $situacao = strtoupper((string) ($confirmation['situacao'] ?? ''));
    if (!in_array($situacao, ['BAIXADA', 'INAPTA', 'SUSPENSA', 'NULA'], true)) {
        throw new RuntimeException("BrasilAPI retornou situação não bloqueante para {$cnpj}: {$situacao}");
    }
    return $confirmation;
}

function cancellationDate(array $confirmation): string
{
    $date = (string) ($confirmation['data_situacao'] ?? '');
    return validDate($date) ? $date : date('Y-m-d');
}

function cancellationReason(array $confirmation): string
{
    $situacao = strtoupper((string) ($confirmation['situacao'] ?? ''));
    $date = cancellationDate($confirmation);
    return "Saneamento cadastral: BrasilAPI confirmou situação {$situacao} em {$date}; contribuinte inativado.";
}

function fetchCompanies(PDO $pdo, int $tenantId, array $ids, bool $forUpdate = false): array
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
    if ($ids === []) return [];
    $in = implode(',', array_fill(0, count($ids), '?'));
    $sql = "SELECT id, external_code, razao_social, cnpj, status, cancelled_at, cancellation_reason, deleted_at, quality_flags, cnpj_duplicate_group, notes FROM companies WHERE tenant_id = ? AND id IN ({$in})";
    if ($forUpdate) $sql .= ' FOR UPDATE';
    $stmt = $pdo->prepare($sql);
    $stmt->execute(array_merge([$tenantId], $ids));
    $rows = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) $rows[(int) $row['id']] = $row;
    return $rows;
}

function fetchBoletos(PDO $pdo, int $tenantId, array $ids, bool $forUpdate = false): array
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
    if ($ids === []) return [];
    $in = implode(',', array_fill(0, count($ids), '?'));
    $sql = "SELECT id, company_id, contribution_type_id, exercise_year, contribution_rate_id, status FROM boletos WHERE tenant_id = ? AND company_id IN ({$in}) AND status <> ?";
    if ($forUpdate) $sql .= ' FOR UPDATE';
    $stmt = $pdo->prepare($sql);
    $stmt->execute(array_merge([$tenantId], $ids, ['voided']));
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function groupBoletos(array $boletos): array
{
    $grouped = [];
    foreach ($boletos as $boleto) $grouped[boletoKey($boleto)][] = $boleto;
    return $grouped;
}

function rowsByStatus(array $rows, array $statuses): array
{
    return array_values(array_filter($rows, static fn (array $row): bool => in_array((string) $row['status'], $statuses, true)));
}

function moveBoletos(PDO $pdo, int $tenantId, int $survivorId, array $ids): int
{
    if ($ids === []) return 0;
    $in = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $pdo->prepare("UPDATE boletos SET company_id = ?, updated_at = NOW() WHERE tenant_id = ? AND id IN ({$in})");
    $stmt->execute(array_merge([$survivorId, $tenantId], $ids));
    return $stmt->rowCount();
}

function voidOpenBoletos(PDO $pdo, int $tenantId, int $auditUserId, array $ids): int
{
    if ($ids === []) return 0;
    $in = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $pdo->prepare("UPDATE boletos SET voided_original_status = 'open', status = 'voided', voided_at = NOW(), voided_by = ?, void_reason = 'Duplicata de contribuinte resolvida; boleto aberto redundante desconsiderado.', updated_at = NOW() WHERE tenant_id = ? AND id IN ({$in}) AND status = 'open'");
    $stmt->execute(array_merge([$auditUserId, $tenantId], $ids));
    return $stmt->rowCount();
}

function mergeRelation(PDO $pdo, string $table, string $keyColumn, int $tenantId, int $survivorId, array $placeholderIds): void
{
    foreach ($placeholderIds as $placeholderId) {
        $stmt = $pdo->prepare("SELECT {$keyColumn} AS relation_id FROM {$table} WHERE company_id = ? AND tenant_id = ?");
        $stmt->execute([$placeholderId, $tenantId]);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $relationId = (int) $row['relation_id'];
            if ($table === 'company_contribution_types') {
                $pdo->prepare("INSERT IGNORE INTO {$table} (company_id, {$keyColumn}, tenant_id, status, created_at, updated_at) SELECT ?, {$keyColumn}, tenant_id, status, created_at, NOW() FROM {$table} WHERE company_id = ? AND tenant_id = ? AND {$keyColumn} = ?")
                    ->execute([$survivorId, $placeholderId, $tenantId, $relationId]);
            } else {
                $pdo->prepare("INSERT IGNORE INTO {$table} (company_id, {$keyColumn}, tenant_id, created_at) SELECT ?, {$keyColumn}, tenant_id, created_at FROM {$table} WHERE company_id = ? AND tenant_id = ? AND {$keyColumn} = ?")
                    ->execute([$survivorId, $placeholderId, $tenantId, $relationId]);
            }
        }
        $pdo->prepare("DELETE FROM {$table} WHERE company_id = ? AND tenant_id = ?")->execute([$placeholderId, $tenantId]);
    }
}

function moveRepisWithoutConflict(PDO $pdo, int $tenantId, int $survivorId, array $placeholderIds): void
{
    $stmt = $pdo->prepare('SELECT exercise_year FROM repis_authorizations WHERE tenant_id = ? AND company_id = ?');
    $stmt->execute([$tenantId, $survivorId]);
    $survivorYears = array_flip(array_map('intval', array_column($stmt->fetchAll(PDO::FETCH_ASSOC), 'exercise_year')));
    foreach ($placeholderIds as $placeholderId) {
        $stmt = $pdo->prepare('SELECT id, exercise_year FROM repis_authorizations WHERE tenant_id = ? AND company_id = ?');
        $stmt->execute([$tenantId, $placeholderId]);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            if (isset($survivorYears[(int) $row['exercise_year']])) continue;
            $pdo->prepare('UPDATE repis_authorizations SET company_id = ?, updated_at = NOW() WHERE tenant_id = ? AND id = ?')
                ->execute([$survivorId, $tenantId, (int) $row['id']]);
        }
    }
}

function archiveCompanies(PDO $pdo, int $tenantId, array $ids, string $cancelledAt, string $reason): int
{
    if ($ids === []) return 0;
    $in = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $pdo->prepare(
        "UPDATE companies
            SET status = 0,
                cancelled_at = COALESCE(cancelled_at, ?),
                cancellation_reason = COALESCE(NULLIF(cancellation_reason, ''), ?),
                status_repis = 0,
                deleted_at = NOW(),
                updated_at = NOW()
          WHERE tenant_id = ?
            AND id IN ({$in})
            AND deleted_at IS NULL"
    );
    $stmt->execute(array_merge([$cancelledAt, $reason, $tenantId], $ids));
    return $stmt->rowCount();
}

function clearDuplicateFlags(PDO $pdo, int $tenantId, int $id): void
{
    $stmt = $pdo->prepare('SELECT quality_flags FROM companies WHERE tenant_id = ? AND id = ?');
    $stmt->execute([$tenantId, $id]);
    $flags = decodeFlags($stmt->fetchColumn() ?: '[]');
    $flags = array_values(array_filter($flags, static fn (string $flag): bool => !in_array($flag, ['cnpj_duplicate', 'legacy_inactive_duplicate', 'document_pending_review'], true)));
    $pdo->prepare('UPDATE companies SET quality_flags = ?, cnpj_duplicate_group = NULL, updated_at = NOW() WHERE tenant_id = ? AND id = ?')
        ->execute([json_encode($flags, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $tenantId, $id]);
}

function inactivateCompany(PDO $pdo, int $tenantId, int $id, string $cancelledAt, string $reason): int
{
    $stmt = $pdo->prepare('UPDATE companies SET status = 0, cancelled_at = ?, cancellation_reason = ?, status_repis = 0, updated_at = NOW() WHERE tenant_id = ? AND id = ? AND deleted_at IS NULL');
    $stmt->execute([$cancelledAt, $reason, $tenantId, $id]);
    return $stmt->rowCount();
}

function appendCompanyNote(PDO $pdo, int $tenantId, int $id, string $note): void
{
    $stmt = $pdo->prepare('SELECT notes FROM companies WHERE tenant_id = ? AND id = ?');
    $stmt->execute([$tenantId, $id]);
    $current = (string) ($stmt->fetchColumn() ?: '');
    if (str_contains($current, $note)) return;
    $pdo->prepare('UPDATE companies SET notes = ?, updated_at = NOW() WHERE tenant_id = ? AND id = ?')
        ->execute([trim($current . "\n" . $note), $tenantId, $id]);
}

function saveDecision(PDO $pdo, int $tenantId, string $groupCnpj, int $canonicalId, array $placeholderIds, string $decision, string $notes, int $userId): void
{
    $pdo->prepare('INSERT INTO duplicate_merge_decisions (tenant_id, group_cnpj, canonical_id, placeholder_ids, decision, notes, decided_by) VALUES (:tid, :cnpj, :can, :phs, :dec, :notes, :uid) ON DUPLICATE KEY UPDATE canonical_id = VALUES(canonical_id), placeholder_ids = VALUES(placeholder_ids), decision = VALUES(decision), notes = VALUES(notes), decided_by = VALUES(decided_by), decided_at = CURRENT_TIMESTAMP')
        ->execute(['tid' => $tenantId, 'cnpj' => $groupCnpj, 'can' => $canonicalId, 'phs' => json_encode(array_values(array_map('intval', $placeholderIds))), 'dec' => $decision, 'notes' => $notes, 'uid' => $userId]);
}

function insertAudit(PDO $pdo, int $tenantId, int $userId, string $action, int $entityId, array $oldCompanies, array $newValues): void
{
    $pdo->prepare('INSERT INTO audit_logs (tenant_id, user_id, action, entity_type, entity_id, old_values, new_values) VALUES (?, ?, ?, ?, ?, ?, ?)')
        ->execute([$tenantId, $userId, $action, 'companies', $entityId, json_encode(['companies' => array_values($oldCompanies)], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), json_encode($newValues, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]);
}

function boletoKey(array $boleto): string
{
    return ((int) $boleto['contribution_type_id']) . '|' . ((int) $boleto['exercise_year']) . '|' . ((int) ($boleto['contribution_rate_id'] ?? 0));
}

function digits(string $value): string
{
    return preg_replace('/\D+/', '', $value) ?? '';
}

function validDate(string $date): bool
{
    $parsed = DateTime::createFromFormat('Y-m-d', $date);
    return $parsed instanceof DateTime && $parsed->format('Y-m-d') === $date;
}

function decodeIds(mixed $value): array
{
    $decoded = is_string($value) ? json_decode($value, true) : $value;
    return is_array($decoded) ? array_values(array_filter(array_map('intval', $decoded), static fn (int $id): bool => $id > 0)) : [];
}

function decodeFlags(mixed $value): array
{
    $decoded = is_string($value) ? json_decode($value, true) : $value;
    return is_array($decoded) ? array_values(array_filter(array_map('strval', $decoded))) : [];
}

function summarizeCompany(?array $company): ?array
{
    if ($company === null) return null;
    return [
        'id' => (int) $company['id'],
        'external_code' => $company['external_code'] ?? null,
        'razao_social' => $company['razao_social'] ?? null,
        'cnpj' => $company['cnpj'] ?? null,
        'status' => isset($company['status']) ? (int) $company['status'] : null,
        'cancelled_at' => $company['cancelled_at'] ?? null,
        'deleted_at' => $company['deleted_at'] ?? null,
        'quality_flags' => decodeFlags($company['quality_flags'] ?? '[]'),
        'cnpj_duplicate_group' => $company['cnpj_duplicate_group'] ?? null,
    ];
}
