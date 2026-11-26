<?php

declare(strict_types=1);

use App\Core\Database;

require_once __DIR__ . '/../app/Core/Database.php';

$apply = in_array('--apply', $argv, true);
$tenantId = 13;
$auditUserId = 28;
$now = date('Y-m-d H:i:s');

$groups = [
    [
        'group_cnpj' => '07.619.741/0001-02',
        'wrong_id' => 1519,
        'correct_id' => 16156,
        'masked_cnpj' => '98.000.000/0138-30',
        'correct_name' => 'DEROBIO - LANCHONETE, BAR E RESTAURANTE LTDA',
        'correct_trade_name' => '',
        'correct_status' => 1,
        'correct_status_repis' => 1,
        'correct_cancelled_at' => null,
        'correct_cancellation_reason' => null,
        'move_boleto_ids' => [],
        'restore_voided_ids' => [171227, 176843],
        'note' => 'BrasilAPI indica que o CNPJ pertence a DEROBIO; cadastro LAURA preservado com documento mascarado.',
    ],
    [
        'group_cnpj' => '56.528.854/0001-08',
        'wrong_id' => 9510,
        'correct_id' => 9511,
        'masked_cnpj' => '99.000.000/0044-41',
        'correct_name' => 'ORTEGA & JANKE LTDA',
        'correct_trade_name' => 'BJ BEL JANKE',
        'correct_status' => 0,
        'correct_status_repis' => 0,
        'correct_cancelled_at' => '2021-01-18',
        'correct_cancellation_reason' => 'Saneamento cadastral: BrasilAPI confirmou situação BAIXADA em 2021-01-18; CNPJ pertence a ORTEGA & JANKE LTDA.',
        'move_boleto_ids' => [2945, 4721, 16592, 20491, 38990, 42854, 41122, 43802, 46986, 60173, 62979, 65512, 78956, 79457, 82151, 91297, 106689, 95012, 95783, 96301, 98688, 107255, 115580, 175412, 180736, 184409, 189658, 192671, 193841, 195348, 195522, 195696, 196054, 196416],
        'restore_voided_ids' => [],
        'note' => 'BrasilAPI indica que o CNPJ pertence a ORTEGA; cadastro MAZZOLA preservado com documento mascarado.',
    ],
    [
        'group_cnpj' => '13.721.590/0001-93',
        'wrong_id' => 16144,
        'correct_id' => 16145,
        'masked_cnpj' => '99.000.000/0132-06',
        'correct_name' => 'PREARO, MOCO & CIA LTDA',
        'correct_trade_name' => 'CHOCOLATE COM PIMENTA',
        'correct_status' => 0,
        'correct_status_repis' => 0,
        'correct_cancelled_at' => '2023-12-14',
        'correct_cancellation_reason' => 'Saneamento cadastral: BrasilAPI confirmou situação BAIXADA em 2023-12-14; CNPJ pertence a PREARO, MOCO & CIA LTDA.',
        'move_boleto_ids' => [62054, 83642, 89528, 72408, 77939, 181319, 185301, 187313, 190460, 194019, 196603],
        'restore_voided_ids' => [171075, 176701],
        'note' => 'BrasilAPI indica que o CNPJ pertence a PREARO/MOCO; cadastro MURILO preservado com documento mascarado.',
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

function insertAudit(PDO $pdo, int $tenantId, int $userId, int $entityId, array $old, array $new, string $now): void
{
    $stmt = $pdo->prepare(
        'INSERT INTO audit_logs (tenant_id, user_id, action, entity_type, entity_id, old_values, new_values, created_at)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([
        $tenantId,
        $userId,
        'DUPLICATE_MERGE_REVERSED',
        'company',
        $entityId,
        json_encode($old, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        json_encode($new, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        $now,
    ]);
}

function upsertDecision(PDO $pdo, int $tenantId, array $group, string $now): void
{
    $stmt = $pdo->prepare(
        'INSERT INTO duplicate_merge_decisions (tenant_id, group_cnpj, canonical_id, placeholder_ids, decision, notes, decided_by, decided_at, created_at)
         VALUES (?, ?, ?, ?, "no_merge", ?, ?, ?, ?)
         ON DUPLICATE KEY UPDATE canonical_id = VALUES(canonical_id), placeholder_ids = VALUES(placeholder_ids),
             decision = VALUES(decision), notes = VALUES(notes), decided_by = VALUES(decided_by), decided_at = VALUES(decided_at)'
    );
    $stmt->execute([
        $tenantId,
        $group['group_cnpj'],
        $group['correct_id'],
        json_encode([$group['wrong_id']], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        'Reversão de mesclagem por divergência de identidade: ' . $group['note'],
        28,
        $now,
        $now,
    ]);
}

$report = [
    'mode' => $apply ? 'apply' : 'dry-run',
    'tenant_id' => $tenantId,
    'generated_at' => date('c'),
    'groups' => [],
    'summary' => [
        'groups' => 0,
        'boletos_moved_back' => 0,
        'boletos_restored' => 0,
        'companies_unarchived' => 0,
        'errors' => 0,
    ],
];

foreach ($groups as $group) {
    $entry = [
        'group_cnpj' => $group['group_cnpj'],
        'wrong_id' => $group['wrong_id'],
        'correct_id' => $group['correct_id'],
        'move_boleto_ids' => $group['move_boleto_ids'],
        'restore_voided_ids' => $group['restore_voided_ids'],
        'note' => $group['note'],
    ];

    try {
        $wrongBefore = fetchCompany($pdo, $tenantId, $group['wrong_id']);
        $correctBefore = fetchCompany($pdo, $tenantId, $group['correct_id']);
        $moveBoletos = fetchBoletos($pdo, $tenantId, $group['move_boleto_ids']);
        $restoreBoletos = fetchBoletos($pdo, $tenantId, $group['restore_voided_ids']);

        $entry['before'] = [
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
        ];

        $entry['planned'] = [
            'wrong_company' => [
                'id' => $group['wrong_id'],
                'cnpj' => $group['masked_cnpj'],
                'quality_flags_add' => ['document_pending_review', 'duplicate_merge_reverted_identity_mismatch'],
                'cnpj_duplicate_group' => null,
            ],
            'correct_company' => [
                'id' => $group['correct_id'],
                'cnpj' => $group['group_cnpj'],
                'razao_social' => $group['correct_name'],
                'nome_fantasia' => $group['correct_trade_name'],
                'status' => $group['correct_status'],
                'status_repis' => $group['correct_status_repis'],
                'cancelled_at' => $group['correct_cancelled_at'],
                'cancellation_reason' => $group['correct_cancellation_reason'],
                'deleted_at' => null,
                'quality_flags_add' => ['duplicate_merge_corrected_identity'],
                'quality_flags_remove' => ['document_pending_review', 'cnpj_duplicate', 'legacy_inactive_duplicate'],
                'cnpj_duplicate_group' => null,
            ],
            'move_boletos_back' => count($group['move_boleto_ids']),
            'restore_voided_to_open' => count($group['restore_voided_ids']),
        ];

        if ($apply) {
            $pdo->beginTransaction();

            $tmpCnpj = 'TMP-REV-' . $group['correct_id'];
            $wrongFlags = addFlags(decodeFlags($wrongBefore['quality_flags']), ['document_pending_review', 'duplicate_merge_reverted_identity_mismatch']);
            $correctFlags = addFlags(
                removeFlags(decodeFlags($correctBefore['quality_flags']), ['document_pending_review', 'cnpj_duplicate', 'legacy_inactive_duplicate']),
                ['duplicate_merge_corrected_identity']
            );

            $pdo->prepare('UPDATE companies SET cnpj = ?, updated_at = ? WHERE tenant_id = ? AND id = ?')
                ->execute([$tmpCnpj, $now, $tenantId, $group['correct_id']]);

            $pdo->prepare(
                'UPDATE companies
                    SET cnpj = ?, quality_flags = ?, cnpj_duplicate_group = NULL, updated_at = ?
                  WHERE tenant_id = ? AND id = ?'
            )->execute([
                $group['masked_cnpj'],
                encodeFlags($wrongFlags),
                $now,
                $tenantId,
                $group['wrong_id'],
            ]);

            $pdo->prepare(
                'UPDATE companies
                    SET cnpj = ?, razao_social = ?, nome_fantasia = ?, status = ?, status_repis = ?,
                        cancelled_at = ?, cancellation_reason = ?, deleted_at = NULL,
                        quality_flags = ?, cnpj_duplicate_group = NULL, updated_at = ?
                  WHERE tenant_id = ? AND id = ?'
            )->execute([
                $group['group_cnpj'],
                $group['correct_name'],
                $group['correct_trade_name'] !== '' ? $group['correct_trade_name'] : null,
                $group['correct_status'],
                $group['correct_status_repis'],
                $group['correct_cancelled_at'],
                $group['correct_cancellation_reason'],
                encodeFlags($correctFlags),
                $now,
                $tenantId,
                $group['correct_id'],
            ]);

            if ($group['move_boleto_ids'] !== []) {
                $in = implode(',', array_fill(0, count($group['move_boleto_ids']), '?'));
                $pdo->prepare("UPDATE boletos SET company_id = ?, updated_at = ? WHERE tenant_id = ? AND id IN ({$in})")
                    ->execute(array_merge([$group['correct_id'], $now, $tenantId], $group['move_boleto_ids']));
            }

            if ($group['restore_voided_ids'] !== []) {
                $in = implode(',', array_fill(0, count($group['restore_voided_ids']), '?'));
                $pdo->prepare(
                    "UPDATE boletos
                        SET status = COALESCE(voided_original_status, 'open'),
                            voided_at = NULL,
                            voided_by = NULL,
                            void_reason = NULL,
                            voided_original_status = NULL,
                            updated_at = ?
                      WHERE tenant_id = ? AND id IN ({$in})"
                )->execute(array_merge([$now, $tenantId], $group['restore_voided_ids']));
            }

            ensureContributionTypes($pdo, $tenantId, $group['correct_id'], $now);
            ensureContributionTypes($pdo, $tenantId, $group['wrong_id'], $now);
            upsertDecision($pdo, $tenantId, $group, $now);

            insertAudit($pdo, $tenantId, $auditUserId, $group['correct_id'], $entry['before'], $entry['planned'], $now);

            $pdo->commit();
        }

        $entry['success'] = true;
        $report['summary']['groups']++;
        $report['summary']['boletos_moved_back'] += count($group['move_boleto_ids']);
        $report['summary']['boletos_restored'] += count($group['restore_voided_ids']);
        $report['summary']['companies_unarchived']++;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $entry['success'] = false;
        $entry['error'] = $e->getMessage();
        $report['summary']['errors']++;
    }

    $report['groups'][$group['group_cnpj']] = $entry;
}

$out = __DIR__ . '/../storage/imports/reverse_suspicious_duplicate_merges_20260721_' . ($apply ? 'apply' : 'dry_run') . '.json';
file_put_contents($out, json_encode($report, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));

echo json_encode($report['summary'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) . PHP_EOL;
echo 'Relatório salvo em: ' . str_replace(dirname(__DIR__) . '/', '', $out) . PHP_EOL;
