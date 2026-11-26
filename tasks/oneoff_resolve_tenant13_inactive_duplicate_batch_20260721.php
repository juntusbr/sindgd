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
$nowLabel = date('Y-m-d H:i:s');

$mergeGroups = [
    '05.363.666/0001-28' => [
        'survivor_id' => 13568,
        'discard_id' => 13567,
        'real_cnpj' => '05.363.666/0001-28',
        'discard_cnpj' => '99.000.000/0176-01',
        'note' => 'Registro operacional: inversão de canônico corrigida; manter MARIA REGINA DE SOUZA LIMA CALCADOS ME inativa como sobrevivente e arquivar LIMA & PERONTI.',
    ],
    '27.095.996/0001-12' => [
        'survivor_id' => 20526,
        'discard_id' => 20527,
        'real_cnpj' => '27.095.996/0001-12',
        'discard_cnpj' => null,
        'note' => 'Registro operacional: mesclagem de duplicata inativa e arquivamento do placeholder.',
    ],
    '50.513.902/0002-80' => [
        'survivor_id' => 10614,
        'discard_id' => 10615,
        'real_cnpj' => '50.513.902/0002-80',
        'discard_cnpj' => null,
        'note' => 'Registro operacional: mesclagem de duplicata inativa e arquivamento do placeholder.',
    ],
];

$noMergeGroups = [
    '01.811.477/0001-10',
    '02.637.294/0001-92',
    '03.848.143/0001-46',
    '07.051.985/0001-23',
    '08.235.070/0001-30',
    '10.281.151/0001-19',
    '53.289.039/0001-37',
    '66.778.895/0001-06',
];

$report = [
    'mode' => $apply ? 'apply' : 'dry-run',
    'tenant_id' => $tenantId,
    'audit_user_id' => $auditUserId,
    'generated_at' => $nowLabel,
    'merge_groups' => [],
    'no_merge_groups' => [],
    'summary' => [
        'merged_groups' => 0,
        'flagged_no_merge_groups' => 0,
        'moved_boletos' => 0,
        'voided_boletos' => 0,
        'archived_companies' => 0,
    ],
];

$pdo = Database::getInstance()->getConnection();

foreach ($mergeGroups as $groupCnpj => $config) {
    $plan = planMerge($pdo, $tenantId, $groupCnpj, $config);
    if ($apply) {
        $result = applyMerge($pdo, $tenantId, $auditUserId, $groupCnpj, $config, $plan);
        $plan['applied'] = $result;
        $report['summary']['merged_groups']++;
        $report['summary']['moved_boletos'] += $result['moved_boletos'];
        $report['summary']['voided_boletos'] += $result['voided_boletos'];
        $report['summary']['archived_companies'] += $result['archived_companies'];
    }
    $report['merge_groups'][$groupCnpj] = $plan;
}

foreach ($noMergeGroups as $groupCnpj) {
    $plan = planNoMergeFlag($pdo, $tenantId, $groupCnpj);
    if ($apply) {
        $result = applyNoMergeFlag($pdo, $tenantId, $auditUserId, $groupCnpj, $plan);
        $plan['applied'] = $result;
        $report['summary']['flagged_no_merge_groups']++;
    }
    $report['no_merge_groups'][$groupCnpj] = $plan;
}

$outFile = $basePath . '/storage/imports/duplicate_resolution_inactive_rfb_not_active_20260721_' . ($apply ? 'apply' : 'dry_run') . '.json';
file_put_contents($outFile, json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

echo json_encode($report['summary'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
echo 'Relatório salvo em: ', str_replace($basePath . '/', '', $outFile), PHP_EOL;

/**
 * @param array<string, mixed> $config
 * @return array<string, mixed>
 */
function planMerge(PDO $pdo, int $tenantId, string $groupCnpj, array $config): array
{
    $survivorId = (int) $config['survivor_id'];
    $discardId = (int) $config['discard_id'];
    $companies = fetchCompaniesByIds($pdo, $tenantId, [$survivorId, $discardId]);
    $boletos = fetchBoletosByCompanyIds($pdo, $tenantId, [$survivorId, $discardId]);

    $survivorKeys = [];
    foreach ($boletos as $boleto) {
        if ((int) $boleto['company_id'] !== $survivorId || $boleto['status'] === 'voided') {
            continue;
        }
        $survivorKeys[boletoKey($boleto)][] = $boleto;
    }

    $moveIds = [];
    $voidIds = [];
    $collisionNotes = [];

    foreach ($boletos as $boleto) {
        if ((int) $boleto['company_id'] !== $discardId || $boleto['status'] === 'voided') {
            continue;
        }

        $key = boletoKey($boleto);
        $matching = $survivorKeys[$key] ?? [];
        if ($matching === []) {
            $moveIds[] = (int) $boleto['id'];
            continue;
        }

        $discardIsPaid = isPaidStatus((string) $boleto['status']);
        $survivorPaid = array_values(array_filter($matching, static fn (array $row): bool => isPaidStatus((string) $row['status'])));
        $survivorOpen = array_values(array_filter($matching, static fn (array $row): bool => $row['status'] === 'open'));

        if ($discardIsPaid && $survivorPaid === []) {
            foreach ($survivorOpen as $open) {
                $voidIds[] = (int) $open['id'];
            }
            $moveIds[] = (int) $boleto['id'];
            $collisionNotes[] = "{$key}: pagamento estava no descartado; pagamento movido e aberto do sobrevivente desconsiderado quando existia.";
            continue;
        }

        if ($discardIsPaid && $survivorPaid !== []) {
            $voidIds[] = (int) $boleto['id'];
            $collisionNotes[] = "{$key}: pago x pago; preservado pagamento do sobrevivente e desconsiderado pagamento duplicado do descartado.";
            continue;
        }

        if ($boleto['status'] === 'open') {
            $voidIds[] = (int) $boleto['id'];
            $collisionNotes[] = "{$key}: aberto duplicado do descartado desconsiderado.";
        }
    }

    return [
        'group_cnpj' => $groupCnpj,
        'survivor' => summarizeCompany($companies[$survivorId] ?? null),
        'discard' => summarizeCompany($companies[$discardId] ?? null),
        'move_boleto_ids' => array_values(array_unique($moveIds)),
        'void_boleto_ids' => array_values(array_unique($voidIds)),
        'collision_notes' => array_values(array_unique($collisionNotes)),
    ];
}

/**
 * @param array<string, mixed> $config
 * @param array<string, mixed> $plan
 * @return array<string, int>
 */
function applyMerge(PDO $pdo, int $tenantId, int $auditUserId, string $groupCnpj, array $config, array $plan): array
{
    $survivorId = (int) $config['survivor_id'];
    $discardId = (int) $config['discard_id'];

    $pdo->beginTransaction();
    try {
        $oldCompanies = fetchCompaniesByIds($pdo, $tenantId, [$survivorId, $discardId], true);
        fetchBoletosByCompanyIds($pdo, $tenantId, [$survivorId, $discardId], true);

        if ($config['discard_cnpj'] !== null) {
            $pdo->prepare('UPDATE companies SET cnpj = ?, updated_at = NOW() WHERE tenant_id = ? AND id = ?')
                ->execute([(string) $config['discard_cnpj'], $tenantId, $discardId]);
            $pdo->prepare('UPDATE companies SET cnpj = ?, updated_at = NOW() WHERE tenant_id = ? AND id = ?')
                ->execute([(string) $config['real_cnpj'], $tenantId, $survivorId]);
        }

        $voided = voidBoletosForMerge($pdo, $tenantId, $auditUserId, decodeIds($plan['void_boleto_ids'] ?? []));
        $moved = moveBoletos($pdo, $tenantId, $survivorId, decodeIds($plan['move_boleto_ids'] ?? []));

        mergeRelation($pdo, 'company_contribution_types', 'contribution_type_id', $tenantId, $survivorId, [$discardId]);
        mergeRelation($pdo, 'company_activities', 'activity_id', $tenantId, $survivorId, [$discardId]);
        moveRepisWithoutConflict($pdo, $tenantId, $survivorId, $discardId);

        appendCompanyNote($pdo, $tenantId, $survivorId, (string) $config['note']);
        clearDuplicateFlags($pdo, $tenantId, $survivorId);
        $archived = archiveCompany($pdo, $tenantId, $discardId);

        saveDecision($pdo, $tenantId, $groupCnpj, $survivorId, [$discardId], 'merge', (string) $config['note'], $auditUserId);
        insertAudit($pdo, $tenantId, $auditUserId, 'DUPLICATE_COMPANY_MERGE', $survivorId, $oldCompanies, [
            'group_cnpj' => $groupCnpj,
            'survivor_id' => $survivorId,
            'discarded_id' => $discardId,
            'inverted_canonical' => $config['discard_cnpj'] !== null,
            'moved_boleto_ids' => decodeIds($plan['move_boleto_ids'] ?? []),
            'voided_boleto_ids' => decodeIds($plan['void_boleto_ids'] ?? []),
            'archived_company_id' => $discardId,
            'note' => (string) $config['note'],
        ]);

        $pdo->commit();
        return [
            'moved_boletos' => $moved,
            'voided_boletos' => $voided,
            'archived_companies' => $archived,
        ];
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $exception;
    }
}

/**
 * @return array<string, mixed>
 */
function planNoMergeFlag(PDO $pdo, int $tenantId, string $groupCnpj): array
{
    $stmt = $pdo->prepare(
        'SELECT id, external_code, razao_social, cnpj, status, deleted_at, quality_flags, cnpj_duplicate_group
           FROM companies
          WHERE tenant_id = ?
            AND cnpj_duplicate_group = ?
            AND deleted_at IS NULL
          ORDER BY cnpj = ? DESC, id'
    );
    $stmt->execute([$tenantId, $groupCnpj, $groupCnpj]);
    $companies = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $ids = array_map(static fn (array $row): int => (int) $row['id'], $companies);
    $collisions = paidCollisionSummary($pdo, $tenantId, $ids);

    return [
        'group_cnpj' => $groupCnpj,
        'company_ids' => $ids,
        'companies' => array_map('summarizeCompany', $companies),
        'flag' => 'duplicate_paid_collision_no_merge',
        'collisions' => $collisions,
    ];
}

/**
 * @param array<string, mixed> $plan
 * @return array<string, int>
 */
function applyNoMergeFlag(PDO $pdo, int $tenantId, int $auditUserId, string $groupCnpj, array $plan): array
{
    $ids = decodeIds($plan['company_ids'] ?? []);
    if ($ids === []) {
        return ['flagged_companies' => 0];
    }

    $pdo->beginTransaction();
    try {
        $oldCompanies = fetchCompaniesByIds($pdo, $tenantId, $ids, true);
        $flagged = 0;
        $note = 'Registro operacional: grupo mantido sem mesclagem automática por haver registros pagos em ambos os cadastros. Manter flag para conferência se algum cadastro voltar a ficar ativo.';
        foreach ($ids as $id) {
            addCompanyFlag($pdo, $tenantId, $id, 'duplicate_paid_collision_no_merge');
            appendCompanyNote($pdo, $tenantId, $id, $note);
            $flagged++;
        }

        $canonicalId = (int) ($ids[0] ?? 0);
        $placeholderIds = array_slice($ids, 1);
        saveDecision($pdo, $tenantId, $groupCnpj, $canonicalId, $placeholderIds, 'no_merge', $note, $auditUserId);
        insertAudit($pdo, $tenantId, $auditUserId, 'DUPLICATE_COMPANY_NO_MERGE_FLAG', $canonicalId, $oldCompanies, [
            'group_cnpj' => $groupCnpj,
            'company_ids' => $ids,
            'flag' => 'duplicate_paid_collision_no_merge',
            'collisions' => $plan['collisions'] ?? [],
            'note' => $note,
        ]);

        $pdo->commit();
        return ['flagged_companies' => $flagged];
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $exception;
    }
}

/**
 * @param list<int> $ids
 * @return array<int, array<string, mixed>>
 */
function fetchCompaniesByIds(PDO $pdo, int $tenantId, array $ids, bool $forUpdate = false): array
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
    if ($ids === []) {
        return [];
    }
    $in = implode(',', array_fill(0, count($ids), '?'));
    $sql = "SELECT id, external_code, razao_social, cnpj, status, deleted_at, quality_flags, cnpj_duplicate_group, notes
              FROM companies
             WHERE tenant_id = ?
               AND id IN ({$in})";
    if ($forUpdate) {
        $sql .= ' FOR UPDATE';
    }
    $stmt = $pdo->prepare($sql);
    $stmt->execute(array_merge([$tenantId], $ids));
    $rows = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $rows[(int) $row['id']] = $row;
    }
    return $rows;
}

/**
 * @param list<int> $ids
 * @return list<array<string, mixed>>
 */
function fetchBoletosByCompanyIds(PDO $pdo, int $tenantId, array $ids, bool $forUpdate = false): array
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
    if ($ids === []) {
        return [];
    }
    $in = implode(',', array_fill(0, count($ids), '?'));
    $sql = "SELECT id, company_id, contribution_type_id, exercise_year, contribution_rate_id, status
              FROM boletos
             WHERE tenant_id = ?
               AND company_id IN ({$in})";
    if ($forUpdate) {
        $sql .= ' FOR UPDATE';
    }
    $stmt = $pdo->prepare($sql);
    $stmt->execute(array_merge([$tenantId], $ids));
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function moveBoletos(PDO $pdo, int $tenantId, int $survivorId, array $ids): int
{
    if ($ids === []) {
        return 0;
    }
    $in = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $pdo->prepare("UPDATE boletos SET company_id = ?, updated_at = NOW() WHERE tenant_id = ? AND id IN ({$in})");
    $stmt->execute(array_merge([$survivorId, $tenantId], $ids));
    return $stmt->rowCount();
}

function voidBoletosForMerge(PDO $pdo, int $tenantId, int $auditUserId, array $ids): int
{
    if ($ids === []) {
        return 0;
    }
    $in = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $pdo->prepare(
        "UPDATE boletos
            SET voided_original_status = IF(status IN ('open','paid','partial','cancelled'), status, voided_original_status),
                status = 'voided',
                voided_at = NOW(),
                voided_by = ?,
                void_reason = 'Duplicata de contribuinte resolvida por decisão operacional; boleto redundante desconsiderado.',
                updated_at = NOW()
          WHERE tenant_id = ?
            AND id IN ({$in})
            AND status <> 'voided'"
    );
    $stmt->execute(array_merge([$auditUserId, $tenantId], $ids));
    return $stmt->rowCount();
}

function mergeRelation(PDO $pdo, string $table, string $keyColumn, int $tenantId, int $survivorId, array $discardIds): void
{
    foreach ($discardIds as $discardId) {
        $stmt = $pdo->prepare("SELECT {$keyColumn} AS relation_id FROM {$table} WHERE company_id = ? AND tenant_id = ?");
        $stmt->execute([$discardId, $tenantId]);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $relationId = (int) $row['relation_id'];
            if ($table === 'company_contribution_types') {
                $pdo->prepare(
                    "INSERT IGNORE INTO {$table} (company_id, {$keyColumn}, tenant_id, status, created_at, updated_at)
                     SELECT ?, {$keyColumn}, tenant_id, status, created_at, NOW()
                       FROM {$table}
                      WHERE company_id = ? AND tenant_id = ? AND {$keyColumn} = ?"
                )->execute([$survivorId, $discardId, $tenantId, $relationId]);
            } else {
                $pdo->prepare(
                    "INSERT IGNORE INTO {$table} (company_id, {$keyColumn}, tenant_id, created_at)
                     SELECT ?, {$keyColumn}, tenant_id, created_at
                       FROM {$table}
                      WHERE company_id = ? AND tenant_id = ? AND {$keyColumn} = ?"
                )->execute([$survivorId, $discardId, $tenantId, $relationId]);
            }
        }
        $pdo->prepare("DELETE FROM {$table} WHERE company_id = ? AND tenant_id = ?")->execute([$discardId, $tenantId]);
    }
}

function moveRepisWithoutConflict(PDO $pdo, int $tenantId, int $survivorId, int $discardId): void
{
    $stmt = $pdo->prepare('SELECT exercise_year FROM repis_authorizations WHERE tenant_id = ? AND company_id = ?');
    $stmt->execute([$tenantId, $survivorId]);
    $survivorYears = array_flip(array_map('intval', array_column($stmt->fetchAll(PDO::FETCH_ASSOC), 'exercise_year')));

    $stmt = $pdo->prepare('SELECT id, exercise_year FROM repis_authorizations WHERE tenant_id = ? AND company_id = ?');
    $stmt->execute([$tenantId, $discardId]);
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        if (isset($survivorYears[(int) $row['exercise_year']])) {
            continue;
        }
        $pdo->prepare('UPDATE repis_authorizations SET company_id = ?, updated_at = NOW() WHERE tenant_id = ? AND id = ?')
            ->execute([$survivorId, $tenantId, (int) $row['id']]);
    }
}

function archiveCompany(PDO $pdo, int $tenantId, int $id): int
{
    $stmt = $pdo->prepare('UPDATE companies SET deleted_at = NOW(), updated_at = NOW() WHERE tenant_id = ? AND id = ? AND deleted_at IS NULL');
    $stmt->execute([$tenantId, $id]);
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

function addCompanyFlag(PDO $pdo, int $tenantId, int $id, string $flag): void
{
    $stmt = $pdo->prepare('SELECT quality_flags FROM companies WHERE tenant_id = ? AND id = ?');
    $stmt->execute([$tenantId, $id]);
    $flags = decodeFlags($stmt->fetchColumn() ?: '[]');
    if (!in_array($flag, $flags, true)) {
        $flags[] = $flag;
    }
    $pdo->prepare('UPDATE companies SET quality_flags = ?, updated_at = NOW() WHERE tenant_id = ? AND id = ?')
        ->execute([json_encode(array_values($flags), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $tenantId, $id]);
}

function appendCompanyNote(PDO $pdo, int $tenantId, int $id, string $note): void
{
    $stmt = $pdo->prepare('SELECT notes FROM companies WHERE tenant_id = ? AND id = ?');
    $stmt->execute([$tenantId, $id]);
    $current = (string) ($stmt->fetchColumn() ?: '');
    if (str_contains($current, $note)) {
        return;
    }
    $next = trim($current . "\n" . $note);
    $pdo->prepare('UPDATE companies SET notes = ?, updated_at = NOW() WHERE tenant_id = ? AND id = ?')
        ->execute([$next, $tenantId, $id]);
}

function saveDecision(PDO $pdo, int $tenantId, string $groupCnpj, int $canonicalId, array $placeholderIds, string $decision, string $notes, int $userId): void
{
    $pdo->prepare(
        'INSERT INTO duplicate_merge_decisions
            (tenant_id, group_cnpj, canonical_id, placeholder_ids, decision, notes, decided_by)
         VALUES
            (:tid, :cnpj, :can, :phs, :dec, :notes, :uid)
         ON DUPLICATE KEY UPDATE
            canonical_id = VALUES(canonical_id),
            placeholder_ids = VALUES(placeholder_ids),
            decision = VALUES(decision),
            notes = VALUES(notes),
            decided_by = VALUES(decided_by),
            decided_at = CURRENT_TIMESTAMP'
    )->execute([
        'tid' => $tenantId,
        'cnpj' => $groupCnpj,
        'can' => $canonicalId,
        'phs' => json_encode(array_values(array_map('intval', $placeholderIds))),
        'dec' => $decision,
        'notes' => $notes,
        'uid' => $userId,
    ]);
}

/**
 * @param array<int, array<string, mixed>> $oldCompanies
 * @param array<string, mixed> $newValues
 */
function insertAudit(PDO $pdo, int $tenantId, int $userId, string $action, int $entityId, array $oldCompanies, array $newValues): void
{
    $pdo->prepare(
        'INSERT INTO audit_logs (tenant_id, user_id, action, entity_type, entity_id, old_values, new_values)
         VALUES (?, ?, ?, ?, ?, ?, ?)'
    )->execute([
        $tenantId,
        $userId,
        $action,
        'companies',
        $entityId,
        json_encode(['companies' => array_values($oldCompanies)], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        json_encode($newValues, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
    ]);
}

/**
 * @param list<int> $companyIds
 * @return list<array<string, mixed>>
 */
function paidCollisionSummary(PDO $pdo, int $tenantId, array $companyIds): array
{
    if (count($companyIds) < 2) {
        return [];
    }
    $boletos = fetchBoletosByCompanyIds($pdo, $tenantId, $companyIds);
    $byKey = [];
    foreach ($boletos as $boleto) {
        if (!isPaidStatus((string) $boleto['status'])) {
            continue;
        }
        $byKey[boletoKey($boleto)][] = [
            'id' => (int) $boleto['id'],
            'company_id' => (int) $boleto['company_id'],
            'status' => $boleto['status'],
        ];
    }
    $collisions = [];
    foreach ($byKey as $key => $rows) {
        $companies = array_unique(array_column($rows, 'company_id'));
        if (count($companies) > 1) {
            $collisions[] = ['key' => $key, 'boletos' => $rows];
        }
    }
    return $collisions;
}

function boletoKey(array $boleto): string
{
    return implode('|', [
        (int) $boleto['contribution_type_id'],
        (int) $boleto['exercise_year'],
        (int) ($boleto['contribution_rate_id'] ?? 0),
    ]);
}

function isPaidStatus(string $status): bool
{
    return in_array($status, ['paid', 'partial'], true);
}

/**
 * @return list<int>
 */
function decodeIds(mixed $value): array
{
    if (is_string($value)) {
        $decoded = json_decode($value, true);
    } else {
        $decoded = $value;
    }
    if (!is_array($decoded)) {
        return [];
    }
    return array_values(array_filter(array_map('intval', $decoded), static fn (int $id): bool => $id > 0));
}

/**
 * @return list<string>
 */
function decodeFlags(mixed $value): array
{
    $decoded = is_string($value) ? json_decode($value, true) : $value;
    if (!is_array($decoded)) {
        return [];
    }
    return array_values(array_filter(array_map('strval', $decoded)));
}

/**
 * @param array<string, mixed>|null $company
 * @return array<string, mixed>|null
 */
function summarizeCompany(?array $company): ?array
{
    if ($company === null) {
        return null;
    }
    return [
        'id' => (int) $company['id'],
        'external_code' => $company['external_code'] ?? null,
        'razao_social' => $company['razao_social'] ?? null,
        'cnpj' => $company['cnpj'] ?? null,
        'status' => isset($company['status']) ? (int) $company['status'] : null,
        'deleted_at' => $company['deleted_at'] ?? null,
        'quality_flags' => decodeFlags($company['quality_flags'] ?? '[]'),
        'cnpj_duplicate_group' => $company['cnpj_duplicate_group'] ?? null,
    ];
}
