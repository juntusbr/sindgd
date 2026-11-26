<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use InvalidArgumentException;
use PDO;

final class CsvMasterDataImportService
{
    /** @param list<array<string, string>> $rows @return list<array<string, mixed>> */
    public function validate(string $type, array $rows, int $tenantId): array
    {
        return match ($type) {
            'cidades' => $this->validateCities($rows, $tenantId),
            'cnaes' => $this->validateActivities($rows, $tenantId),
            'regimes' => $this->validateRegimes($rows, $tenantId),
            'portes' => $this->validateCompanySizes($rows, $tenantId),
            default => throw new InvalidArgumentException("Tipo de cadastro base inválido: {$type}"),
        };
    }

    /** @param list<array<string, mixed>> $rows @return array<string, int> */
    public function apply(string $type, array $rows, int $tenantId): array
    {
        [$table, $matchFields, $updateFields] = match ($type) {
            'cidades' => ['cities', ['name', 'uf'], ['code_ibge']],
            'cnaes' => ['activities', ['cnae_code'], ['description']],
            'regimes' => ['regimes', ['name'], []],
            'portes' => ['company_sizes', ['name'], ['acronym']],
            default => throw new InvalidArgumentException("Tipo de cadastro base inválido: {$type}"),
        };

        return $this->applyRows($rows, $tenantId, $table, $matchFields, $updateFields);
    }

    /** @param list<array<string, string>> $rows @return list<array<string, mixed>> */
    private function validateCities(array $rows, int $tenantId): array
    {
        $pdo = Database::getInstance()->getConnection();
        $allNames = array_unique(array_filter(array_map(static fn (array $r): string => mb_strtolower(trim($r['name'] ?? '')), $rows)));
        $existingMap = $this->existingByLowerField($pdo, 'cities', 'name', $allNames, $tenantId);

        $validated = [];
        foreach ($rows as $row) {
            $name = mb_substr(trim($row['name'] ?? ''), 0, 100);
            $uf = mb_strtoupper(mb_substr(trim($row['uf'] ?? ''), 0, 2));
            $errors = [];
            if ($name === '') {
                $errors[] = 'Nome obrigatório';
            }
            if ($uf === '' || strlen($uf) !== 2) {
                $errors[] = 'UF obrigatória (2 letras)';
            }

            $existing = $existingMap[mb_strtolower($name)] ?? null;
            $validated[] = [
                '_line' => (int) ($row['_line'] ?? 0),
                'action' => $errors !== [] ? 'reject' : ($existing !== null ? 'update' : 'create'),
                'errors' => $errors,
                'warnings' => [],
                'item_id' => $existing,
                'data' => [
                    'name' => $name,
                    'uf' => $uf,
                    'code_ibge' => mb_substr(trim($row['code_ibge'] ?? ''), 0, 20),
                    'status' => ($row['status'] ?? '1') === '0' ? 0 : 1,
                ],
            ];
        }

        return $validated;
    }

    /** @param list<array<string, string>> $rows @return list<array<string, mixed>> */
    private function validateActivities(array $rows, int $tenantId): array
    {
        $pdo = Database::getInstance()->getConnection();
        $allCodes = array_unique(array_filter(array_column($rows, 'cnae_code')));
        $existingMap = [];
        if ($allCodes !== []) {
            $in = implode(',', array_fill(0, count($allCodes), '?'));
            $stmt = $pdo->prepare("SELECT id, cnae_code FROM activities WHERE tenant_id = ? AND cnae_code IN ({$in})");
            $stmt->execute([$tenantId, ...$allCodes]);
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $existingMap[(string) $row['cnae_code']] = (int) $row['id'];
            }
        }

        $validated = [];
        foreach ($rows as $row) {
            $code = mb_substr(trim($row['cnae_code'] ?? ''), 0, 20);
            $errors = $code === '' ? ['Código CNAE obrigatório'] : [];
            $existing = $existingMap[$code] ?? null;
            $validated[] = [
                '_line' => (int) ($row['_line'] ?? 0),
                'action' => $errors !== [] ? 'reject' : ($existing !== null ? 'update' : 'create'),
                'errors' => $errors,
                'warnings' => [],
                'item_id' => $existing,
                'data' => [
                    'cnae_code' => $code,
                    'description' => mb_substr(trim($row['description'] ?? ''), 0, 200),
                    'status' => ($row['status'] ?? '1') === '0' ? 0 : 1,
                ],
            ];
        }

        return $validated;
    }

    /** @param list<array<string, string>> $rows @return list<array<string, mixed>> */
    private function validateRegimes(array $rows, int $tenantId): array
    {
        $pdo = Database::getInstance()->getConnection();
        $allNames = array_unique(array_filter(array_map(static fn (array $r): string => mb_strtolower(trim($r['name'] ?? '')), $rows)));
        $existingMap = $this->existingByLowerField($pdo, 'regimes', 'name', $allNames, $tenantId);

        $validated = [];
        foreach ($rows as $row) {
            $name = mb_substr(trim($row['name'] ?? ''), 0, 100);
            $errors = $name === '' ? ['Nome obrigatório'] : [];
            $existing = $existingMap[mb_strtolower($name)] ?? null;
            $validated[] = [
                '_line' => (int) ($row['_line'] ?? 0),
                'action' => $errors !== [] ? 'reject' : ($existing !== null ? 'update' : 'create'),
                'errors' => $errors,
                'warnings' => [],
                'item_id' => $existing,
                'data' => [
                    'name' => $name,
                    'code' => mb_substr(trim($row['code'] ?? ''), 0, 20),
                    'status' => ($row['status'] ?? '1') === '0' ? 0 : 1,
                ],
            ];
        }

        return $validated;
    }

    /** @param list<array<string, string>> $rows @return list<array<string, mixed>> */
    private function validateCompanySizes(array $rows, int $tenantId): array
    {
        $pdo = Database::getInstance()->getConnection();
        $allNames = array_unique(array_filter(array_map(static fn (array $r): string => mb_strtolower(trim($r['name'] ?? '')), $rows)));
        $existingMap = $this->existingByLowerField($pdo, 'company_sizes', 'name', $allNames, $tenantId);

        $validated = [];
        foreach ($rows as $row) {
            $name = mb_substr(trim($row['name'] ?? ''), 0, 100);
            $errors = $name === '' ? ['Nome obrigatório'] : [];
            $existing = $existingMap[mb_strtolower($name)] ?? null;
            $validated[] = [
                '_line' => (int) ($row['_line'] ?? 0),
                'action' => $errors !== [] ? 'reject' : ($existing !== null ? 'update' : 'create'),
                'errors' => $errors,
                'warnings' => [],
                'item_id' => $existing,
                'data' => [
                    'name' => $name,
                    'acronym' => mb_strtoupper(mb_substr(trim($row['acronym'] ?? ''), 0, 20)),
                    'status' => ($row['status'] ?? '1') === '0' ? 0 : 1,
                ],
            ];
        }

        return $validated;
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @param list<string> $matchFields
     * @param list<string> $updateFields
     * @return array<string, int>
     */
    private function applyRows(array $rows, int $tenantId, string $table, array $matchFields, array $updateFields): array
    {
        $pdo = Database::getInstance()->getConnection();
        $created = $updated = $skipped = 0;
        $allFields = array_merge($matchFields, $updateFields, ['status']);

        foreach ($rows as $row) {
            if ($row['action'] === 'reject') {
                $skipped++;
                continue;
            }
            $data = (array) $row['data'];

            if ($row['action'] === 'create') {
                $cols = implode(', ', array_merge(['tenant_id'], $allFields));
                $params = implode(', ', array_merge([':tenant_id'], array_map(static fn (string $field): string => ":{$field}", $allFields)));
                $values = ['tenant_id' => $tenantId];
                foreach ($allFields as $field) {
                    $values[$field] = $data[$field] ?? null;
                }
                $pdo->prepare("INSERT INTO {$table} ({$cols}) VALUES ({$params})")->execute($values);
                $created++;
                continue;
            }

            $sets = implode(', ', array_map(static fn (string $field): string => "{$field} = :{$field}", array_merge($updateFields, ['status'])));
            $values = ['id' => (int) $row['item_id'], 'tenant_id' => $tenantId];
            foreach (array_merge($updateFields, ['status']) as $field) {
                $values[$field] = $data[$field] ?? null;
            }
            $pdo->prepare("UPDATE {$table} SET {$sets} WHERE id = :id AND tenant_id = :tenant_id")->execute($values);
            $updated++;
        }

        return compact('created', 'updated', 'skipped');
    }

    /** @param list<string> $values @return array<string, int> */
    private function existingByLowerField(PDO $pdo, string $table, string $field, array $values, int $tenantId): array
    {
        if ($values === []) {
            return [];
        }

        $in = implode(',', array_fill(0, count($values), '?'));
        $stmt = $pdo->prepare("SELECT id, {$field} FROM {$table} WHERE tenant_id = ? AND LOWER({$field}) IN ({$in})");
        $stmt->execute([$tenantId, ...$values]);

        $map = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $map[mb_strtolower((string) $row[$field])] = (int) $row['id'];
        }

        return $map;
    }
}
