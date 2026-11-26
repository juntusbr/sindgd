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
$confirmFile = $basePath . '/storage/imports/brasilapi_confirm_9_active_rfb_not_active_20260721.json';

$groups = [
    '00.275.471/0001-02' => ['survivor_id' => 504, 'placeholder_ids' => [8357]],
    '00.953.993/0001-16' => ['survivor_id' => 2852, 'placeholder_ids' => [7969]],
    '03.787.674/0001-76' => ['survivor_id' => 799, 'placeholder_ids' => [10961]],
    '07.246.506/0001-24' => ['survivor_id' => 2863, 'placeholder_ids' => [13520]],
    '09.583.109/0001-73' => ['survivor_id' => 3365, 'placeholder_ids' => [14819]],
    '10.753.589/0001-52' => ['survivor_id' => 4263, 'placeholder_ids' => [14888]],
    '11.010.566/0001-10' => ['survivor_id' => 2387, 'placeholder_ids' => [15467]],
    '20.584.400/0001-07' => ['survivor_id' => 3190, 'placeholder_ids' => [17602]],
    '67.705.442/0001-04' => ['survivor_id' => 2040, 'placeholder_ids' => [6615]],
];

$confirmations = is_file($confirmFile) ? json_decode((string) file_get_contents($confirmFile), true) : [];
if (!is_array($confirmations)) {
    throw new RuntimeException('Confirmação BrasilAPI inválida: ' . $confirmFile);
}

$pdo = Database::getInstance()->getConnection();
$report = [
    'mode' => $apply ? 'apply' : 'dry-run',
    'tenant_id' => $tenantId,
    'audit_user_id' => $auditUserId,
    'confirmation_file' => str_replace($basePath . '/', '', $confirmFile),
    'generated_at' => date('Y-m-d H:i:s'),
    'groups' => [],
    'summary' => [
        'groups' => 0,
        'moved_boletos' => 0,
        'archived_placeholders' => 0,
        'inactivated_survivors' => 0,
        'errors' => 0,
    ],
];

foreach ($groups as $cnpj => $config) {
    $plan = planGroup($pdo, $tenantId, $cnpj, $config, $confirmations);
    if ($apply) {
        try {
            $result = applyGroup($pdo, $tenantId, $auditUserId, $cnpj, $config, $plan);
            $plan['applied'] = $result;
            $report['summary']['groups']++;
            $report['summary']['moved_boletos'] += $result['moved_boletos'];
            $report['summary']['archived_placeholders'] += $result['archived_placeholders'];
            $report['summary']['inactivated_survivors'] += $result['inactivated_survivors'];
        } catch (Throwable $exception) {
            $plan['error'] = $exception->getMessage();
            $report['summary']['errors']++;
        }
    }
    $report['groups'][$cnpj] = $plan;
}

$outFile = $basePath . '/storage/imports/merge_inactivate_active_rfb_not_active_clean_20260721_' . ($apply ? 'apply' : 'dry_run') . '.json';
file_put_contents($outFile, json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

echo json_encode($report['summary'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), PHP_EOL;
echo 'Relatório salvo em: ', str_replace($basePath . '/', '', $outFile), PHP_EOL;
if (($report['summary']['errors'] ?? 0) > 0) {
    exit(1);
}

/**
 * @param array<string, mixed> $config
 * @param array<string, mixed> $confirmations
 * @return array<string, mixed>
 */
function planGroup(PDO $pdo, int $tenantId, string $cnpj, array $config, array $confirmations): array
{
    $cnpj14 = digits($cnpj);
    $confirmation = $confirmations[$cnpj14] ?? null;
    if (!is_array($confirmation) || (int) ($confirmation['http'] ?? 0) !== 200) {
        throw new RuntimeException("BrasilAPI sem confirmação HTTP 200 para {$cnpj}");
    }

    $situacao = strtoupper((string) ($confirmation['situacao'] ?? ''));
    if (!in_array($situacao, ['BAIXADA', 'INAPTA', 'SUSPENSA', 'NULA'], true)) {
        throw new RuntimeException("BrasilAPI retornou situação não bloqueante para {$cnpj}: {$situacao}");
    }

    $survivorId = (int) $config['survivor_id'];
    $placeholderIds = array_values(array_map('intval', $config['placeholder_ids']));
    $ids = array_merge([$survivorId], $placeholderIds);
    $companies = fetchCompanies($pdo, $tenantId, $ids);
    $boletos = fetchBoletos($pdo, $tenantId, $ids);

    $collisions = collisionKeys($boletos, $survivorId, $placeholderIds);
    if ($collisions !== []) {
        throw new RuntimeException("Grupo {$cnpj} deixou de ser limpo; colisões encontradas: " . implode(', ', $collisions));
    }

    $moveBoletoIds = [];
    foreach ($boletos as $boleto) {
        if (in_array((int) $boleto['company_id'], $placeholderIds, true)) {
            $moveBoletoIds[] = (int) $boleto['id'];
        }
    }

    $cancelledAt = validDate((string) ($confirmation['data_situacao'] ?? '')) ? (string) $confirmation['data_situacao'] : date('Y-m-d');

    return [
        'group_cnpj' => $cnpj,
        'survivor' => summarizeCompany($companies[$survivorId] ?? null),
        'placeholders' => array_map(static fn (int $id): ?array => summarizeCompany($companies[$id] ?? null), $placeholderIds),
        'brasilapi' => $confirmation,
        'cancelled_at' => $cancelledAt,
        'cancellation_reason' => "Saneamento cadastral: BrasilAPI confirmou situação {$situacao} em {$cancelledAt}; duplicata histórica mesclada e contribuinte inativado.",
        'move_boleto_ids' => $moveBoletoIds,
        'archive_placeholder_ids' => $placeholderIds,
    ];
}

/**
 * @param array<string, mixed> $config
 * @param array<string, mixed> $plan
 * @return array<string, int>
 */
function applyGroup(PDO $pdo, int $tenantId, int $auditUserId, string $cnpj, array $config, array $plan): array
{
    $survivorId = (int) $config['survivor_id'];
    $placeholderIds = array_values(array_map('intval', $config['placeholder_ids']));
    $ids = array_merge([$survivorId], $placeholderIds);

    $pdo->beginTransaction();
    try {
        $oldCompanies = fetchCompanies($pdo, $tenantId, $ids, true);
        fetchBoletos($pdo, $tenantId, $ids, true);

        $moved = moveBoletos($pdo, $tenantId, $survivorId, decodeIds($plan['move_boleto_ids'] ?? []));
        mergeRelation($pdo, 'company_contribution_types', 'contribution_type_id', $tenantId, $survivorId, $placeholderIds);
        mergeRelation($pdo, 'company_activities', 'activity_id', $tenantId, $survivorId, $placeholderIds);
        moveRepisWithoutConflict($pdo, $tenantId, $survivorId, $placeholderIds);
        $archived = archiveCompanies($pdo, $tenantId, $placeholderIds);
        clearDuplicateFlags($pdo, $tenantId, $survivorId);

        $note = 'Registro operacional: duplicata limpa mesclada após confirmação BrasilAPI; contribuinte inativado por situação cadastral não ativa na Receita.';
        appendCompanyNote($pdo, $tenantId, $survivorId, $note);
        $inactivated = inactivateCompany($pdo, $tenantId, $survivorId, (string) $plan['cancelled_at'], (string) $plan['cancellation_reason']);
        saveDecision($pdo, $tenantId, $cnpj, $survivorId, $placeholderIds, 'merge', $note, $auditUserId);
        insertAudit($pdo, $tenantId, $auditUserId, 'DUPLICATE_COMPANY_MERGE_INACTIVATE', $survivorId, $oldCompanies, [
            'group_cnpj' => $cnpj,
            'survivor_id' => $survivorId,
            'placeholder_ids' => $placeholderIds,
            'moved_boleto_ids' => decodeIds($plan['move_boleto_ids'] ?? []),
            'archived_placeholder_ids' => $placeholderIds,
            'inactivated_survivor' => [
                'status' => 0,
                'cancelled_at' => $plan['cancelled_at'],
                'cancellation_reason' => $plan['cancellation_reason'],
                'brasilapi' => $plan['brasilapi'],
            ],
        ]);

        $pdo->commit();
        return [
            'moved_boletos' => $moved,
            'archived_placeholders' => $archived,
            'inactivated_survivors' => $inactivated,
        ];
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
function fetchCompanies(PDO $pdo, int $tenantId, array $ids, bool $forUpdate = false): array
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
    if ($ids === []) {
        return [];
    }
    $in = implode(',', array_fill(0, count($ids), '?'));
    $sql = "SELECT id, external_code, razao_social, cnpj, status, cancelled_at, cancellation_reason, deleted_at, quality_flags, cnpj_duplicate_group, notes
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
function fetchBoletos(PDO $pdo, int $tenantId, array $ids, bool $forUpdate = false): array
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
    if ($ids === []) {
        return [];
    }
    $in = implode(',', array_fill(0, count($ids), '?'));
    $sql = "SELECT id, company_id, contribution_type_id, exercise_year, contribution_rate_id, status
              FROM boletos
             WHERE tenant_id = ?
               AND company_id IN ({$in})
               AND status <> ?";
    if ($forUpdate) {
        $sql .= ' FOR UPDATE';
    }
    $stmt = $pdo->prepare($sql);
    $stmt->execute(array_merge([$tenantId], $ids, ['voided']));
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/**
 * @param list<array<string, mixed>> $boletos
 * @param list<int> $placeholderIds
 * @return list<string>
 */
function collisionKeys(array $boletos, int $survivorId, array $placeholderIds): array
{
    $byKey = [];
    foreach ($boletos as $boleto) {
        $byKey[boletoKey($boleto)][] = $boleto;
    }

    $collisions = [];
    foreach ($byKey as $key => $rows) {
        $hasSurvivor = false;
        $hasPlaceholder = false;
        foreach ($rows as $row) {
            $companyId = (int) $row['company_id'];
            $hasSurvivor = $hasSurvivor || $companyId === $survivorId;
            $hasPlaceholder = $hasPlaceholder || in_array($companyId, $placeholderIds, true);
        }
        if ($hasSurvivor && $hasPlaceholder) {
            $collisions[] = $key;
        }
    }
    return $collisions;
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

function mergeRelation(PDO $pdo, string $table, string $keyColumn, int $tenantId, int $survivorId, array $placeholderIds): void
{
    foreach ($placeholderIds as $placeholderId) {
        $stmt = $pdo->prepare("SELECT {$keyColumn} AS relation_id FROM {$table} WHERE company_id = ? AND tenant_id = ?");
        $stmt->execute([$placeholderId, $tenantId]);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $relationId = (int) $row['relation_id'];
            if ($table === 'company_contribution_types') {
                $pdo->prepare(
                    "INSERT IGNORE INTO {$table} (company_id, {$keyColumn}, tenant_id, status, created_at, updated_at)
                     SELECT ?, {$keyColumn}, tenant_id, status, created_at, NOW()
                       FROM {$table}
                      WHERE company_id = ? AND tenant_id = ? AND {$keyColumn} = ?"
                )->execute([$survivorId, $placeholderId, $tenantId, $relationId]);
            } else {
                $pdo->prepare(
                    "INSERT IGNORE INTO {$table} (company_id, {$keyColumn}, tenant_id, created_at)
                     SELECT ?, {$keyColumn}, tenant_id, created_at
                       FROM {$table}
                      WHERE company_id = ? AND tenant_id = ? AND {$keyColumn} = ?"
                )->execute([$survivorId, $placeholderId, $tenantId, $relationId]);
            }
        }
        $pdo->prepare("DELETE FROM {$table} WHERE company_id = ? AND tenant_id = ?")->execute([$placeholderId, $tenantId]);
    }
}

/**
 * @param list<int> $placeholderIds
 */
function moveRepisWithoutConflict(PDO $pdo, int $tenantId, int $survivorId, array $placeholderIds): void
{
    $stmt = $pdo->prepare('SELECT exercise_year FROM repis_authorizations WHERE tenant_id = ? AND company_id = ?');
    $stmt->execute([$tenantId, $survivorId]);
    $survivorYears = array_flip(array_map('intval', array_column($stmt->fetchAll(PDO::FETCH_ASSOC), 'exercise_year')));

    foreach ($placeholderIds as $placeholderId) {
        $stmt = $pdo->prepare('SELECT id, exercise_year FROM repis_authorizations WHERE tenant_id = ? AND company_id = ?');
        $stmt->execute([$tenantId, $placeholderId]);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            if (isset($survivorYears[(int) $row['exercise_year']])) {
                continue;
            }
            $pdo->prepare('UPDATE repis_authorizations SET company_id = ?, updated_at = NOW() WHERE tenant_id = ? AND id = ?')
                ->execute([$survivorId, $tenantId, (int) $row['id']]);
        }
    }
}

function archiveCompanies(PDO $pdo, int $tenantId, array $ids): int
{
    if ($ids === []) {
        return 0;
    }
    $in = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $pdo->prepare("UPDATE companies SET deleted_at = NOW(), updated_at = NOW() WHERE tenant_id = ? AND id IN ({$in}) AND deleted_at IS NULL");
    $stmt->execute(array_merge([$tenantId], $ids));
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
    $stmt = $pdo->prepare(
        'UPDATE companies
            SET status = 0,
                cancelled_at = ?,
                cancellation_reason = ?,
                status_repis = 0,
                updated_at = NOW()
          WHERE tenant_id = ?
            AND id = ?
            AND deleted_at IS NULL'
    );
    $stmt->execute([$cancelledAt, $reason, $tenantId, $id]);
    return $stmt->rowCount();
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

function boletoKey(array $boleto): string
{
    return implode('|', [
        (int) $boleto['contribution_type_id'],
        (int) $boleto['exercise_year'],
        (int) ($boleto['contribution_rate_id'] ?? 0),
    ]);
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
        'cancelled_at' => $company['cancelled_at'] ?? null,
        'deleted_at' => $company['deleted_at'] ?? null,
        'quality_flags' => decodeFlags($company['quality_flags'] ?? '[]'),
        'cnpj_duplicate_group' => $company['cnpj_duplicate_group'] ?? null,
    ];
}
