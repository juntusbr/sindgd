<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Support\Cnpj;
use App\Support\ContributionAliquot;
use InvalidArgumentException;
use PDO;

final class CsvContributionImportService
{
    /** @param list<array<string, string>> $rows @return list<array<string, mixed>> */
    public function validate(string $type, array $rows, int $tenantId): array
    {
        return match ($type) {
            'vinculos_contribuicao' => $this->validateContributionLinks($rows, $tenantId),
            'tipos_contribuicao' => $this->validateContributionTypes($rows, $tenantId),
            'cct_tabelas' => $this->validateContributionRates($rows, $tenantId),
            default => throw new InvalidArgumentException("Tipo de contribuição inválido: {$type}"),
        };
    }

    /** @param list<array<string, mixed>> $rows @return array<string, int> */
    public function apply(string $type, array $rows, int $tenantId): array
    {
        return match ($type) {
            'vinculos_contribuicao' => $this->applyContributionLinks($rows, $tenantId),
            'tipos_contribuicao' => $this->applyContributionTypes($rows, $tenantId),
            'cct_tabelas' => $this->applyContributionRates($rows, $tenantId),
            default => throw new InvalidArgumentException("Tipo de contribuição inválido: {$type}"),
        };
    }

    /** @param list<array<string, string>> $rows @return list<array<string, mixed>> */
    private function validateContributionLinks(array $rows, int $tenantId): array
    {
        $pdo = Database::getInstance()->getConnection();
        $companies = $this->fetchExistingCompanies($pdo, array_map(static fn (array $r): string => Cnpj::normalize($r['cnpj'] ?? ''), $rows), $tenantId);
        $types = $this->fetchContributionTypesMap($pdo, array_column($rows, 'contribution_type'), $tenantId);
        $validated = [];

        foreach ($rows as $row) {
            $errors = [];
            $cnpj = Cnpj::normalize($row['cnpj'] ?? '');
            $company = $companies[$cnpj] ?? null;
            if ($company === null) {
                $errors[] = 'Contribuinte não encontrado pelo CNPJ';
            }

            $typeKey = trim((string) ($row['contribution_type'] ?? ''));
            $typeId = $types[mb_strtolower($typeKey)] ?? (ctype_digit($typeKey) ? ($types[$typeKey] ?? null) : null);
            if ($typeId === null) {
                $errors[] = 'Tipo de contribuição não encontrado';
            }

            $validated[] = [
                '_line' => (int) ($row['_line'] ?? 0),
                'action' => $errors === [] ? 'update' : 'reject',
                'errors' => $errors,
                'warnings' => [],
                'quality_flags' => [],
                'data' => [
                    'company_id' => $company !== null ? (int) $company['id'] : null,
                    'contribution_type_id' => $typeId,
                    'status' => ($row['status'] ?? '1') === '0' ? 0 : 1,
                    'cnpj' => $cnpj,
                    'contribution_type' => $typeKey,
                ],
            ];
        }

        return $validated;
    }

    /** @param list<array<string, string>> $rows @return list<array<string, mixed>> */
    private function validateContributionTypes(array $rows, int $tenantId): array
    {
        $pdo = Database::getInstance()->getConnection();
        $descriptions = array_unique(array_filter(array_map(static fn (array $r): string => mb_strtolower(trim($r['description'] ?? '')), $rows)));
        $existing = [];
        if ($descriptions !== []) {
            $in = implode(',', array_fill(0, count($descriptions), '?'));
            $stmt = $pdo->prepare("SELECT id, description FROM contribution_types WHERE tenant_id = ? AND LOWER(description) IN ({$in})");
            $stmt->execute([$tenantId, ...$descriptions]);
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $existing[mb_strtolower((string) $row['description'])] = (int) $row['id'];
            }
        }

        $validated = [];
        foreach ($rows as $row) {
            $description = mb_substr(trim($row['description'] ?? ''), 0, 180);
            $errors = $description === '' ? ['Descrição obrigatória'] : [];
            $periodicity = $this->normalizeEnum((string) ($row['periodicity'] ?? 'annual'), ['monthly', 'annual', 'single'], 'annual');
            $strategy = $this->normalizeEnum((string) ($row['calculation_strategy'] ?? 'fixed_by_size'), ['progressive', 'fixed_by_size'], 'fixed_by_size');
            $bankAccountId = (int) ($row['bank_account_id'] ?? 0);
            if ($bankAccountId <= 0) {
                $errors[] = 'Conta bancária obrigatória';
            } elseif (!$this->idBelongsToTenant($pdo, 'bank_accounts', $bankAccountId, $tenantId)) {
                $errors[] = 'Conta bancária não pertence ao tenant';
            }

            $itemId = $existing[mb_strtolower($description)] ?? null;
            $validated[] = [
                '_line' => (int) ($row['_line'] ?? 0),
                'action' => $errors !== [] ? 'reject' : ($itemId !== null ? 'update' : 'create'),
                'errors' => $errors,
                'warnings' => [],
                'quality_flags' => [],
                'item_id' => $itemId,
                'data' => [
                    'description' => $description,
                    'periodicity' => $periodicity,
                    'calculation_strategy' => $strategy,
                    'bank_account_id' => $bankAccountId > 0 ? $bankAccountId : null,
                    'include_bank_fee' => $this->boolInt($row['include_bank_fee'] ?? '0'),
                    'fine_percent' => $this->decimalOrNull($row['fine_percent'] ?? '') ?? 0,
                    'monthly_interest_percent' => $this->decimalOrNull($row['monthly_interest_percent'] ?? '') ?? 0,
                    'instruction_1' => mb_substr(trim($row['instruction_1'] ?? ''), 0, 80),
                    'instruction_2' => mb_substr(trim($row['instruction_2'] ?? ''), 0, 80),
                    'instruction_3' => mb_substr(trim($row['instruction_3'] ?? ''), 0, 80),
                    'instruction_4' => mb_substr(trim($row['instruction_4'] ?? ''), 0, 80),
                    'is_required_for_certificate' => $this->boolInt($row['is_required_for_certificate'] ?? '0'),
                    'status' => ($row['status'] ?? '1') === '0' ? 0 : 1,
                ],
            ];
        }

        return $validated;
    }

    /** @param list<array<string, string>> $rows @return list<array<string, mixed>> */
    private function validateContributionRates(array $rows, int $tenantId): array
    {
        $pdo = Database::getInstance()->getConnection();
        $overlap = new ContributionRateOverlapService();
        $types = $this->fetchContributionTypesMap($pdo, array_column($rows, 'contribution_type'), $tenantId);
        $sizes = $this->fetchMapByField($pdo, 'company_sizes', 'acronym', array_unique(array_filter(array_column($rows, 'size_acronym'))), $tenantId);
        $validated = [];
        $batchActive = [];

        foreach ($rows as $row) {
            $errors = [];
            $warnings = [];
            $typeKey = trim((string) ($row['contribution_type'] ?? ''));
            $typeId = $types[mb_strtolower($typeKey)] ?? (ctype_digit($typeKey) ? ($types[$typeKey] ?? null) : null);
            if ($typeId === null) {
                $errors[] = 'Tipo de contribuição não encontrado';
            }
            $year = (int) ($row['exercise_year'] ?? 0);
            if ($year < 2000 || $year > 2100) {
                $errors[] = 'Exercício inválido';
            }
            $sizeKey = trim((string) ($row['size_acronym'] ?? ''));
            $sizeId = $sizeKey !== '' ? ($sizes[mb_strtoupper($sizeKey)] ?? $sizes[$sizeKey] ?? null) : null;
            if ($sizeKey !== '' && $sizeId === null) {
                $errors[] = 'Porte não encontrado';
            }

            $version = max(1, (int) ($row['version'] ?? 1));
            $rangeStart = $this->decimalOrNull($row['range_start'] ?? '') ?? 0;
            $rawEnd = trim((string) ($row['range_end'] ?? ''));
            // Vazio é teto aberto (NULL). 0 é fim real e não vira NULL nem infinito.
            $rangeEnd = $this->decimalOrNull($rawEnd);
            if ($rawEnd !== '' && $rangeEnd === null) {
                $errors[] = 'Faixa final inválida.';
            }
            if ($overlap->startsAfterEnd($rangeStart, $rangeEnd)) {
                $errors[] = 'Faixa inicial deve ser menor ou igual à faixa final.';
            }
            $status = ($row['status'] ?? '1') === '0' ? 0 : 1;
            $existingId = null;
            $existingStatus = null;
            if ($errors === [] && $typeId !== null) {
                $stmt = $pdo->prepare(
                    'SELECT id, status FROM contribution_rates
                     WHERE tenant_id = :tenant_id AND contribution_type_id = :type_id
                       AND exercise_year = :year AND version = :version
                       AND COALESCE(company_size_id, 0) = :size_id
                       AND range_start = :range_start
                       AND COALESCE(range_end, -1) = :range_end
                     LIMIT 1'
                );
                $stmt->execute([
                    'tenant_id' => $tenantId,
                    'type_id' => $typeId,
                    'year' => $year,
                    'version' => $version,
                    'size_id' => $sizeId ?? 0,
                    'range_start' => $rangeStart,
                    'range_end' => $rangeEnd ?? -1,
                ]);
                $existing = $stmt->fetch(PDO::FETCH_ASSOC);
                if ($existing !== false) {
                    $existingId = (int) $existing['id'];
                    $existingStatus = (int) $existing['status'];
                }
            }

            $probe = [
                'contribution_type_id' => $typeId,
                'company_size_id' => $sizeId,
                'exercise_year' => $year,
                'version' => $version,
                'range_start' => $rangeStart,
                'range_end' => $rangeEnd,
            ];
            $activating = $existingId !== null && $existingStatus !== 1 && $status === 1;
            if ($errors === [] && $status === 1 && $typeId !== null) {
                $hits = $overlap->findActiveOverlaps($pdo, $tenantId, $probe, $existingId ?? 0);
                $storedBoundary = $existingId !== null && !$activating;
                if ($hits !== [] && !$storedBoundary) {
                    $errors[] = $overlap->message($hits, $rangeStart, $rangeEnd);
                } elseif ($hits !== [] && $storedBoundary) {
                    $warnings[] = $overlap->boundaryWarning($hits);
                }

                foreach ($batchActive as $prior) {
                    if (!$overlap->sameOverlapKey($probe, $prior) || !$overlap->intervalsOverlap($rangeStart, $rangeEnd, $prior['range_start'], $prior['range_end'])) {
                        continue;
                    }
                    if ($existingId !== null && !$activating) {
                        continue;
                    }
                    $errors[] = $overlap->message([$prior], $rangeStart, $rangeEnd);
                    break;
                }
            }

            if ($errors === [] && $status === 1) {
                $batchActive[] = $probe + [
                    'id' => $existingId ?? 0,
                    'status' => 1,
                ];
            }

            $validated[] = [
                '_line' => (int) ($row['_line'] ?? 0),
                'action' => $errors !== [] ? 'reject' : ($existingId !== null ? 'update' : 'create'),
                'errors' => $errors,
                'warnings' => $warnings,
                'quality_flags' => [],
                'item_id' => $existingId,
                'previous_status' => $existingStatus,
                'data' => [
                    'contribution_type_id' => $typeId,
                    'company_size_id' => $sizeId,
                    'exercise_year' => $year,
                    'version' => $version,
                    'range_start' => $rangeStart,
                    'range_end' => $rangeEnd,
                    'aliquot' => ContributionAliquot::percentPointsToFraction(
                        $this->decimalOrNull($row['aliquot'] ?? '') ?? 0.0
                    ),
                    'add_amount' => $this->decimalOrNull($row['add_amount'] ?? '') ?? 0,
                    'min_amount' => $this->decimalOrNull($row['min_amount'] ?? '') ?? 0,
                    'max_amount' => $this->decimalOrNull($row['max_amount'] ?? ''),
                    'decision_date' => $this->csvDate($row['decision_date'] ?? ''),
                    'standard_due_date' => $this->csvDate($row['standard_due_date'] ?? ''),
                    'row_description' => mb_substr(trim($row['row_description'] ?? ''), 0, 150),
                    'status' => $status,
                ],
            ];
        }

        return $validated;
    }

    /** @param list<array<string, mixed>> $rows @return array<string, int> */
    private function applyContributionLinks(array $rows, int $tenantId): array
    {
        $pdo = Database::getInstance()->getConnection();
        $created = $updated = $skipped = 0;
        foreach ($rows as $row) {
            if ($row['action'] === 'reject') {
                $skipped++;
                continue;
            }
            $data = (array) $row['data'];
            $exists = $pdo->prepare('SELECT status FROM company_contribution_types WHERE tenant_id = :tenant_id AND company_id = :company_id AND contribution_type_id = :type_id');
            $exists->execute(['tenant_id' => $tenantId, 'company_id' => $data['company_id'], 'type_id' => $data['contribution_type_id']]);
            if ($exists->fetchColumn() === false) {
                $pdo->prepare('INSERT INTO company_contribution_types (tenant_id, company_id, contribution_type_id, status) VALUES (:tenant_id, :company_id, :type_id, :status)')
                    ->execute(['tenant_id' => $tenantId, 'company_id' => $data['company_id'], 'type_id' => $data['contribution_type_id'], 'status' => $data['status']]);
                $created++;
                continue;
            }

            $pdo->prepare('UPDATE company_contribution_types SET status = :status WHERE tenant_id = :tenant_id AND company_id = :company_id AND contribution_type_id = :type_id')
                ->execute(['status' => $data['status'], 'tenant_id' => $tenantId, 'company_id' => $data['company_id'], 'type_id' => $data['contribution_type_id']]);
            $updated++;
        }
        return compact('created', 'updated', 'skipped');
    }

    /** @param list<array<string, mixed>> $rows @return array<string, int> */
    private function applyContributionTypes(array $rows, int $tenantId): array
    {
        $pdo = Database::getInstance()->getConnection();
        $created = $updated = $skipped = 0;
        foreach ($rows as $row) {
            if ($row['action'] === 'reject') {
                $skipped++;
                continue;
            }
            $data = (array) $row['data'];
            if ($row['action'] === 'create') {
                $pdo->prepare(
                    'INSERT INTO contribution_types
                     (tenant_id, description, bank_account_id, periodicity, calculation_strategy, include_bank_fee,
                      fine_percent, monthly_interest_percent, instruction_1, instruction_2, instruction_3, instruction_4,
                      is_required_for_certificate, status)
                     VALUES (:tenant_id, :description, :bank_account_id, :periodicity, :calculation_strategy, :include_bank_fee,
                      :fine_percent, :monthly_interest_percent, :instruction_1, :instruction_2, :instruction_3, :instruction_4,
                      :is_required_for_certificate, :status)'
                )->execute(['tenant_id' => $tenantId] + $data);
                $created++;
                continue;
            }

            $pdo->prepare(
                'UPDATE contribution_types SET bank_account_id = :bank_account_id, periodicity = :periodicity,
                 calculation_strategy = :calculation_strategy, include_bank_fee = :include_bank_fee,
                 fine_percent = :fine_percent, monthly_interest_percent = :monthly_interest_percent,
                 instruction_1 = :instruction_1, instruction_2 = :instruction_2, instruction_3 = :instruction_3,
                 instruction_4 = :instruction_4, is_required_for_certificate = :is_required_for_certificate,
                 status = :status WHERE id = :id AND tenant_id = :tenant_id'
            )->execute([
                'bank_account_id' => $data['bank_account_id'],
                'periodicity' => $data['periodicity'],
                'calculation_strategy' => $data['calculation_strategy'],
                'include_bank_fee' => $data['include_bank_fee'],
                'fine_percent' => $data['fine_percent'],
                'monthly_interest_percent' => $data['monthly_interest_percent'],
                'instruction_1' => $data['instruction_1'] ?: null,
                'instruction_2' => $data['instruction_2'] ?: null,
                'instruction_3' => $data['instruction_3'] ?: null,
                'instruction_4' => $data['instruction_4'] ?: null,
                'is_required_for_certificate' => $data['is_required_for_certificate'],
                'status' => $data['status'],
                'id' => (int) $row['item_id'],
                'tenant_id' => $tenantId,
            ]);
            $updated++;
        }
        return compact('created', 'updated', 'skipped');
    }

    /** @param list<array<string, mixed>> $rows @return array<string, int> */
    private function applyContributionRates(array $rows, int $tenantId): array
    {
        $pdo = Database::getInstance()->getConnection();
        $overlap = new ContributionRateOverlapService();
        $created = $updated = $skipped = 0;
        foreach ($rows as $row) {
            if ($row['action'] === 'reject') {
                $skipped++;
                continue;
            }
            $data = (array) $row['data'];
            if ($overlap->startsAfterEnd($data['range_start'] ?? 0, $data['range_end'] ?? null)) {
                $skipped++;
                continue;
            }
            $willBeActive = (int) ($data['status'] ?? 1) === 1;
            $previousStatus = $row['previous_status'] ?? null;
            $activating = $row['action'] === 'update' && $willBeActive && (int) $previousStatus !== 1;
            $creatingActive = $row['action'] === 'create' && $willBeActive;
            if ($creatingActive || $activating) {
                $ignoreId = $activating ? (int) ($row['item_id'] ?? 0) : 0;
                if ($overlap->findActiveOverlaps($pdo, $tenantId, $data, $ignoreId) !== []) {
                    $skipped++;
                    continue;
                }
            }
            if ($row['action'] === 'create') {
                $pdo->prepare(
                    'INSERT INTO contribution_rates
                     (tenant_id, contribution_type_id, company_size_id, exercise_year, range_start, range_end,
                      aliquot, add_amount, min_amount, max_amount, version, decision_date, standard_due_date,
                      row_description, status)
                     VALUES (:tenant_id, :contribution_type_id, :company_size_id, :exercise_year, :range_start, :range_end,
                      :aliquot, :add_amount, :min_amount, :max_amount, :version, :decision_date, :standard_due_date,
                      :row_description, :status)'
                )->execute(['tenant_id' => $tenantId] + $data);
                $created++;
                continue;
            }

            $pdo->prepare(
                'UPDATE contribution_rates SET aliquot = :aliquot, add_amount = :add_amount, min_amount = :min_amount,
                 max_amount = :max_amount, decision_date = :decision_date, standard_due_date = :standard_due_date,
                 row_description = :row_description, status = :status WHERE id = :id AND tenant_id = :tenant_id'
            )->execute([
                'aliquot' => $data['aliquot'],
                'add_amount' => $data['add_amount'],
                'min_amount' => $data['min_amount'],
                'max_amount' => $data['max_amount'],
                'decision_date' => $data['decision_date'],
                'standard_due_date' => $data['standard_due_date'],
                'row_description' => $data['row_description'] ?: null,
                'status' => $data['status'],
                'id' => (int) $row['item_id'],
                'tenant_id' => $tenantId,
            ]);
            $updated++;
        }
        return compact('created', 'updated', 'skipped');
    }

    /** @return array<string, array<string, mixed>> */
    private function fetchExistingCompanies(PDO $pdo, array $cnpjs, int $tenantId): array
    {
        $cleanCnpjs = array_values(array_filter(array_map(static fn (string $cnpj): string => Cnpj::normalize($cnpj), $cnpjs)));
        if ($cleanCnpjs === []) {
            return [];
        }
        $in = implode(',', array_fill(0, count($cleanCnpjs), '?'));
        $stmt = $pdo->prepare("SELECT id, cnpj FROM companies WHERE tenant_id = ? AND deleted_at IS NULL AND cnpj IN ({$in})");
        $stmt->execute([$tenantId, ...$cleanCnpjs]);
        $map = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $map[Cnpj::normalize((string) $row['cnpj'])] = $row;
        }
        return $map;
    }

    /** @return array<string, int> */
    private function fetchContributionTypesMap(PDO $pdo, array $values, int $tenantId): array
    {
        $clean = array_values(array_unique(array_filter(array_map(static fn (mixed $value): string => trim((string) $value), $values))));
        $map = [];
        if ($clean === []) {
            return $map;
        }

        $lower = array_map('mb_strtolower', $clean);
        $ids = array_values(array_filter($clean, static fn (string $value): bool => ctype_digit($value)));
        $clauses = [];
        $params = ['tenant_id' => $tenantId];
        if ($lower !== []) {
            $clauses[] = 'LOWER(description) IN (' . implode(',', array_fill(0, count($lower), '?')) . ')';
            $params = array_merge($params, $lower);
        }
        if ($ids !== []) {
            $clauses[] = 'id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')';
            $params = array_merge($params, array_map('intval', $ids));
        }

        $stmt = $pdo->prepare('SELECT id, description FROM contribution_types WHERE tenant_id = ? AND (' . implode(' OR ', $clauses) . ')');
        $stmt->execute(array_values($params));
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $map[(string) $row['id']] = (int) $row['id'];
            $map[mb_strtolower((string) $row['description'])] = (int) $row['id'];
        }
        return $map;
    }

    /** @return array<string, int> */
    private function fetchMapByField(PDO $pdo, string $table, string $field, array $values, int $tenantId): array
    {
        if ($values === []) {
            return [];
        }
        $in = implode(',', array_fill(0, count($values), '?'));
        $stmt = $pdo->prepare("SELECT id, {$field} FROM {$table} WHERE tenant_id = ? AND {$field} IN ({$in})");
        $stmt->execute([$tenantId, ...$values]);
        $map = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $map[mb_strtolower((string) $row[$field])] = (int) $row['id'];
            $map[mb_strtoupper((string) $row[$field])] = (int) $row['id'];
            $map[(string) $row[$field]] = (int) $row['id'];
        }
        return $map;
    }

    private function idBelongsToTenant(PDO $pdo, string $table, int $id, int $tenantId): bool
    {
        $table = preg_replace('/[^a-z_]/', '', $table);
        $stmt = $pdo->prepare("SELECT 1 FROM {$table} WHERE id = :id AND tenant_id = :tenant_id LIMIT 1");
        $stmt->execute(['id' => $id, 'tenant_id' => $tenantId]);
        return (bool) $stmt->fetchColumn();
    }

    private function boolInt(mixed $value): int
    {
        $text = mb_strtolower(trim((string) $value));
        return in_array($text, ['1', 'sim', 's', 'yes', 'true', 'ativo', 'ativa'], true) ? 1 : 0;
    }

    private function decimalOrNull(mixed $value): ?float
    {
        $text = trim((string) $value);
        if ($text === '') {
            return null;
        }
        $text = str_replace(['R$', ' '], '', $text);
        if (str_contains($text, ',') && str_contains($text, '.')) {
            $text = str_replace('.', '', $text);
            $text = str_replace(',', '.', $text);
        } else {
            $text = str_replace(',', '.', $text);
        }
        return is_numeric($text) ? (float) $text : null;
    }

    private function csvDate(mixed $value): ?string
    {
        $text = trim((string) $value);
        if ($text === '') {
            return null;
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $text)) {
            return $text;
        }
        if (preg_match('/^(\d{2})\/(\d{2})\/(\d{4})$/', $text, $matches)) {
            return "{$matches[3]}-{$matches[2]}-{$matches[1]}";
        }
        return null;
    }

    private function normalizeEnum(string $value, array $allowed, string $default): string
    {
        $value = trim($value);
        return in_array($value, $allowed, true) ? $value : $default;
    }
}
