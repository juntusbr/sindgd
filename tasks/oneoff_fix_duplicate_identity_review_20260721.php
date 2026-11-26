<?php

declare(strict_types=1);

use App\Core\Database;

require_once __DIR__ . '/../app/Core/Database.php';

$apply = in_array('--apply', $argv, true);
$tenantId = 13;
$auditUserId = 28;
$now = date('Y-m-d H:i:s');

$nameCorrections = [
    [
        'id' => 4610,
        'cnpj' => '01.103.269/0001-66',
        'razao_social' => 'ELETROPRINI COMERCIO E ENGENHARIA ELETRICA LTDA',
        'nome_fantasia' => 'ELETROPRINI-ELETRICA GERAL',
        'reason' => 'Razão social atualizada conforme BrasilAPI; nome anterior identificava o sócio.',
    ],
    [
        'id' => 414,
        'cnpj' => '59.224.485/0001-40',
        'razao_social' => 'BOUTIQUE MARISA GAION & JOSE MARIA LTDA',
        'nome_fantasia' => null,
        'reason' => 'Razão social atualizada conforme BrasilAPI; nome anterior identificava sócias/sócio.',
    ],
    [
        'id' => 4399,
        'cnpj' => '04.061.774/0001-83',
        'razao_social' => 'RENATA MODA INTIMA E CONFECCAO LTDA',
        'nome_fantasia' => 'ANGELINA RICCI',
        'reason' => 'Razão social atualizada conforme BrasilAPI; nome anterior identificava a sócia.',
    ],
];

$reversals = [
    [
        'group_cnpj' => '03.161.638/0001-00',
        'wrong_id' => 1187,
        'correct_id' => 22275,
        'wrong_masked_cnpj' => '98.000.000/0096-74',
        'correct_name' => 'ACOUGUE E MINI MERCADO ERIK CUSIN LTDA',
        'correct_trade_name' => 'CASA DE CARNE ERIK CUSIN',
        'move_boleto_ids' => [14138, 17385],
        'restore_voided_ids' => [96004, 170486, 176198, 184277, 181197, 184521, 190199, 192753, 196061],
        'reason' => 'Merge desfeito por possível identidade distinta; COMERCIO DE BEBIDAS FESTAS CUSIN não deve permanecer com este CNPJ.',
    ],
    [
        'group_cnpj' => '00.260.088/0001-80',
        'wrong_id' => 328,
        'correct_id' => 7102,
        'wrong_masked_cnpj' => '98.000.000/0025-54',
        'correct_name' => 'BUTTARELLO & BAICHI AGUA E GAS LTDA',
        'correct_trade_name' => 'ITA AGUA',
        'move_boleto_ids' => [],
        'restore_voided_ids' => [],
        'reason' => 'Merge desfeito por identidade incerta entre GONCALES & BARSOTI e o cadastro Receita.',
    ],
    [
        'group_cnpj' => '10.487.821/0001-58',
        'wrong_id' => 1967,
        'correct_id' => 14788,
        'wrong_masked_cnpj' => '98.000.000/0135-05',
        'correct_name' => 'M. H. DOS SANTOS & CIA. LTDA',
        'correct_trade_name' => 'OLFATTO BY MIMO DE MOCA',
        'move_boleto_ids' => [66911, 72084, 43210, 50830, 56606],
        'restore_voided_ids' => [67372, 72488, 170780, 176477, 181154, 184787, 180190, 190332, 193739, 196516],
        'reason' => 'Merge desfeito por identidade incerta entre SANTOS CURIONI E SALVADOR e o cadastro Receita.',
    ],
];

$pdo = Database::getInstance()->getConnection();
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

function fetchCompany(PDO $pdo, int $tenantId, int $id): array
{
    $stmt = $pdo->prepare('SELECT * FROM companies WHERE tenant_id = ? AND id = ?');
    $stmt->execute([$tenantId, $id]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$row) {
        throw new RuntimeException("Contribuinte {$id} não encontrado.");
    }
    return $row;
}

function decodeFlags(?string $json): array
{
    $flags = json_decode((string) $json, true);
    return is_array($flags) ? array_values(array_filter(array_map('strval', $flags))) : [];
}

function encodeFlags(array $flags): string
{
    $flags = array_values(array_unique(array_filter($flags)));
    sort($flags, SORT_STRING);
    return json_encode($flags, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}

function addFlags(array $flags, array $add): array
{
    return array_values(array_unique(array_merge($flags, $add)));
}

function removeFlags(array $flags, array $remove): array
{
    return array_values(array_filter($flags, static fn (string $flag): bool => !in_array($flag, $remove, true)));
}

function fetchBoletos(PDO $pdo, int $tenantId, array $ids): array
{
    if ($ids === []) {
        return [];
    }

    $in = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $pdo->prepare("SELECT id, company_id, status, voided_original_status FROM boletos WHERE tenant_id = ? AND id IN ({$in}) ORDER BY id");
    $stmt->execute(array_merge([$tenantId], $ids));
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function ensureNoCnpjConflict(PDO $pdo, int $tenantId, string $cnpj, int ...$allowedIds): void
{
    $in = implode(',', array_fill(0, count($allowedIds), '?'));
    $stmt = $pdo->prepare("SELECT id, razao_social FROM companies WHERE tenant_id = ? AND cnpj = ? AND id NOT IN ({$in}) AND deleted_at IS NULL");
    $stmt->execute(array_merge([$tenantId, $cnpj], $allowedIds));
    $conflicts = $stmt->fetchAll(PDO::FETCH_ASSOC);
    if ($conflicts !== []) {
        throw new RuntimeException("CNPJ {$cnpj} conflita com outro contribuinte ativo: " . json_encode($conflicts, JSON_UNESCAPED_UNICODE));
    }
}

function ensureContributionTypes(PDO $pdo, int $tenantId, int $companyId, string $now): void
{
    $stmt = $pdo->prepare(
        'INSERT INTO company_contribution_types (company_id, contribution_type_id, tenant_id, status, created_at, updated_at)
         VALUES (?, ?, ?, 1, ?, ?)
         ON DUPLICATE KEY UPDATE status = VALUES(status), updated_at = VALUES(updated_at)'
    );
    foreach ([14, 15] as $typeId) {
        $stmt->execute([$companyId, $typeId, $tenantId, $now, $now]);
    }
}

function insertAudit(PDO $pdo, int $tenantId, int $userId, string $action, int $entityId, array $old, array $new, string $now): void
{
    $stmt = $pdo->prepare(
        'INSERT INTO audit_logs (tenant_id, user_id, action, entity_type, entity_id, old_values, new_values, created_at)
         VALUES (?, ?, ?, "company", ?, ?, ?, ?)'
    );
    $stmt->execute([
        $tenantId,
        $userId,
        $action,
        $entityId,
        json_encode($old, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        json_encode($new, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        $now,
    ]);
}

function updateDecision(PDO $pdo, int $tenantId, array $reversal, int $userId, string $now): void
{
    $payload = json_encode([
        'reason' => 'no_merge',
        'notes' => $reversal['reason'],
        'correct_company_id' => $reversal['correct_id'],
        'preserved_company_id' => $reversal['wrong_id'],
        'updated_by_script' => basename(__FILE__),
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    $stmt = $pdo->prepare(
        'INSERT INTO duplicate_merge_decisions
            (tenant_id, group_cnpj, canonical_id, placeholder_ids, decision, notes, decided_by, decided_at, created_at)
         VALUES (?, ?, ?, ?, "no_merge", ?, ?, ?, ?)
         ON DUPLICATE KEY UPDATE
            canonical_id    = VALUES(canonical_id),
            placeholder_ids = VALUES(placeholder_ids),
            decision        = VALUES(decision),
            notes           = VALUES(notes),
            decided_by      = VALUES(decided_by),
            decided_at      = VALUES(decided_at)'
    );
    $stmt->execute([
        $tenantId,
        $reversal['group_cnpj'],
        $reversal['correct_id'],
        json_encode([$reversal['wrong_id']]),
        $reversal['reason'],
        $userId,
        $now,
        $now,
    ]);
}

$report = [
    'mode' => $apply ? 'apply' : 'dry-run',
    'tenant_id' => $tenantId,
    'generated_at' => date('c'),
    'name_corrections' => [],
    'reversals' => [],
    'summary' => [
        'names_corrected' => 0,
        'merges_reversed' => 0,
        'boletos_moved_back' => 0,
        'boletos_restored' => 0,
        'errors' => 0,
    ],
];

try {
    if ($apply) {
        $pdo->beginTransaction();
    }

    foreach ($nameCorrections as $correction) {
        ensureNoCnpjConflict($pdo, $tenantId, $correction['cnpj'], $correction['id']);

        $before = fetchCompany($pdo, $tenantId, $correction['id']);
        $flags = addFlags(decodeFlags($before['quality_flags']), ['duplicate_merge_name_corrected']);
        $planned = [
            'id' => $correction['id'],
            'cnpj' => $correction['cnpj'],
            'razao_social' => $correction['razao_social'],
            'nome_fantasia' => $correction['nome_fantasia'],
            'quality_flags' => encodeFlags($flags),
            'reason' => $correction['reason'],
        ];

        if ($apply) {
            $stmt = $pdo->prepare(
                'UPDATE companies
                    SET razao_social = ?, nome_fantasia = ?, quality_flags = ?, updated_at = ?
                  WHERE tenant_id = ? AND id = ? AND cnpj = ?'
            );
            $stmt->execute([
                $correction['razao_social'],
                $correction['nome_fantasia'],
                encodeFlags($flags),
                $now,
                $tenantId,
                $correction['id'],
                $correction['cnpj'],
            ]);
            insertAudit($pdo, $tenantId, $auditUserId, 'DUPLICATE_CANONICAL_NAME_CORRECTED', $correction['id'], [
                'razao_social' => $before['razao_social'],
                'nome_fantasia' => $before['nome_fantasia'],
                'quality_flags' => $before['quality_flags'],
            ], $planned, $now);
        }

        $report['name_corrections'][] = [
            'success' => true,
            'before' => [
                'id' => (int) $before['id'],
                'cnpj' => $before['cnpj'],
                'razao_social' => $before['razao_social'],
                'nome_fantasia' => $before['nome_fantasia'],
            ],
            'planned' => $planned,
        ];
        $report['summary']['names_corrected']++;
    }

    foreach ($reversals as $reversal) {
        ensureNoCnpjConflict($pdo, $tenantId, $reversal['group_cnpj'], $reversal['correct_id'], $reversal['wrong_id']);
        ensureNoCnpjConflict($pdo, $tenantId, $reversal['wrong_masked_cnpj'], $reversal['wrong_id']);

        $wrongBefore = fetchCompany($pdo, $tenantId, $reversal['wrong_id']);
        $correctBefore = fetchCompany($pdo, $tenantId, $reversal['correct_id']);
        $moveBoletos = fetchBoletos($pdo, $tenantId, $reversal['move_boleto_ids']);
        $restoreBoletos = fetchBoletos($pdo, $tenantId, $reversal['restore_voided_ids']);

        $wrongFlags = addFlags(decodeFlags($wrongBefore['quality_flags']), ['document_pending_review', 'duplicate_merge_reverted_identity_mismatch']);
        $correctFlags = addFlags(
            removeFlags(decodeFlags($correctBefore['quality_flags']), ['document_pending_review', 'cnpj_duplicate', 'legacy_inactive_duplicate']),
            ['duplicate_merge_corrected_identity']
        );

        $planned = [
            'wrong_company' => [
                'id' => $reversal['wrong_id'],
                'cnpj' => $reversal['wrong_masked_cnpj'],
                'quality_flags' => encodeFlags($wrongFlags),
                'cnpj_duplicate_group' => null,
            ],
            'correct_company' => [
                'id' => $reversal['correct_id'],
                'cnpj' => $reversal['group_cnpj'],
                'razao_social' => $reversal['correct_name'],
                'nome_fantasia' => $reversal['correct_trade_name'],
                'status' => 1,
                'status_repis' => 1,
                'deleted_at' => null,
                'cancelled_at' => null,
                'cancellation_reason' => null,
                'quality_flags' => encodeFlags($correctFlags),
                'cnpj_duplicate_group' => null,
            ],
            'move_boleto_ids' => $reversal['move_boleto_ids'],
            'restore_voided_ids' => $reversal['restore_voided_ids'],
            'reason' => $reversal['reason'],
        ];

        if ($apply) {
            $tmpCnpj = 'TMP-REV-' . $reversal['correct_id'];
            $pdo->prepare('UPDATE companies SET cnpj = ?, updated_at = ? WHERE tenant_id = ? AND id = ?')
                ->execute([$tmpCnpj, $now, $tenantId, $reversal['correct_id']]);

            $pdo->prepare(
                'UPDATE companies
                    SET cnpj = ?, quality_flags = ?, cnpj_duplicate_group = NULL, updated_at = ?
                  WHERE tenant_id = ? AND id = ?'
            )->execute([
                $reversal['wrong_masked_cnpj'],
                encodeFlags($wrongFlags),
                $now,
                $tenantId,
                $reversal['wrong_id'],
            ]);

            $pdo->prepare(
                'UPDATE companies
                    SET cnpj = ?, razao_social = ?, nome_fantasia = ?, status = 1, status_repis = 1,
                        deleted_at = NULL, cancelled_at = NULL, cancellation_reason = NULL,
                        quality_flags = ?, cnpj_duplicate_group = NULL, updated_at = ?
                  WHERE tenant_id = ? AND id = ?'
            )->execute([
                $reversal['group_cnpj'],
                $reversal['correct_name'],
                $reversal['correct_trade_name'],
                encodeFlags($correctFlags),
                $now,
                $tenantId,
                $reversal['correct_id'],
            ]);

            if ($reversal['move_boleto_ids'] !== []) {
                $in = implode(',', array_fill(0, count($reversal['move_boleto_ids']), '?'));
                $pdo->prepare("UPDATE boletos SET company_id = ?, updated_at = ? WHERE tenant_id = ? AND id IN ({$in})")
                    ->execute(array_merge([$reversal['correct_id'], $now, $tenantId], $reversal['move_boleto_ids']));
                $report['summary']['boletos_moved_back'] += count($reversal['move_boleto_ids']);
            }

            if ($reversal['restore_voided_ids'] !== []) {
                $in = implode(',', array_fill(0, count($reversal['restore_voided_ids']), '?'));
                $pdo->prepare(
                    "UPDATE boletos
                        SET status = COALESCE(voided_original_status, 'open'),
                            voided_at = NULL,
                            voided_by = NULL,
                            void_reason = NULL,
                            voided_original_status = NULL,
                            updated_at = ?
                      WHERE tenant_id = ? AND id IN ({$in})"
                )->execute(array_merge([$now, $tenantId], $reversal['restore_voided_ids']));
                $report['summary']['boletos_restored'] += count($reversal['restore_voided_ids']);
            }

            ensureContributionTypes($pdo, $tenantId, $reversal['correct_id'], $now);
            ensureContributionTypes($pdo, $tenantId, $reversal['wrong_id'], $now);
            updateDecision($pdo, $tenantId, $reversal, $auditUserId, $now);

            insertAudit($pdo, $tenantId, $auditUserId, 'DUPLICATE_MERGE_REVERSED', $reversal['correct_id'], [
                'wrong_company_before' => [
                    'id' => $wrongBefore['id'],
                    'cnpj' => $wrongBefore['cnpj'],
                    'razao_social' => $wrongBefore['razao_social'],
                    'deleted_at' => $wrongBefore['deleted_at'],
                ],
                'correct_company_before' => [
                    'id' => $correctBefore['id'],
                    'cnpj' => $correctBefore['cnpj'],
                    'razao_social' => $correctBefore['razao_social'],
                    'deleted_at' => $correctBefore['deleted_at'],
                ],
                'move_boletos' => $moveBoletos,
                'restore_boletos' => $restoreBoletos,
            ], $planned, $now);
        }

        $report['reversals'][] = [
            'success' => true,
            'group_cnpj' => $reversal['group_cnpj'],
            'before' => [
                'wrong' => [
                    'id' => (int) $wrongBefore['id'],
                    'cnpj' => $wrongBefore['cnpj'],
                    'razao_social' => $wrongBefore['razao_social'],
                    'status' => (int) $wrongBefore['status'],
                    'deleted_at' => $wrongBefore['deleted_at'],
                ],
                'correct' => [
                    'id' => (int) $correctBefore['id'],
                    'cnpj' => $correctBefore['cnpj'],
                    'razao_social' => $correctBefore['razao_social'],
                    'status' => (int) $correctBefore['status'],
                    'deleted_at' => $correctBefore['deleted_at'],
                ],
                'move_boletos' => $moveBoletos,
                'restore_boletos' => $restoreBoletos,
            ],
            'planned' => $planned,
        ];
        $report['summary']['merges_reversed']++;
    }

    if ($apply) {
        $pdo->commit();
    }
} catch (Throwable $e) {
    if ($apply && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    $report['summary']['errors']++;
    $report['error'] = $e->getMessage();
}

$suffix = $apply ? 'apply' : 'dry_run';
$path = __DIR__ . "/../storage/imports/duplicate_identity_review_20260721_{$suffix}.json";
file_put_contents($path, json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

echo json_encode([
    'success' => $report['summary']['errors'] === 0,
    'mode' => $report['mode'],
    'summary' => $report['summary'],
    'report' => $path,
], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;

exit($report['summary']['errors'] === 0 ? 0 : 1);
