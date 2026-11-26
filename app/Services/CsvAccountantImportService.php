<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Support\Cnpj;
use PDO;

final class CsvAccountantImportService
{
    /** @param list<array<string, string>> $rows @return list<array<string, mixed>> */
    public function validate(array $rows, int $tenantId): array
    {
        $pdo = Database::getInstance()->getConnection();

        $allDocs = array_unique(array_filter(array_map(
            fn (array $row): string => $this->normalizeDocument((string) ($row['document'] ?? '')),
            $rows
        )));
        $allCodes = array_unique(array_filter(array_map(
            static fn (array $row): string => trim((string) ($row['external_code'] ?? '')),
            $rows
        )));

        $existingMap = [];
        if ($allDocs !== []) {
            $in = implode(',', array_fill(0, count($allDocs), '?'));
            $stmt = $pdo->prepare(
                "SELECT id, document, deleted_at
                 FROM accountants
                 WHERE tenant_id = ?
                   AND REPLACE(REPLACE(REPLACE(REPLACE(UPPER(document), '.', ''), '/', ''), '-', ''), ' ', '') IN ({$in})"
            );
            $stmt->execute([$tenantId, ...$allDocs]);
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $existingMap['doc:' . $this->normalizeDocument((string) $row['document'])] = [
                    'id' => (int) $row['id'],
                    'deleted' => $row['deleted_at'] !== null && $row['deleted_at'] !== '',
                ];
            }
        }
        if ($allCodes !== []) {
            $in = implode(',', array_fill(0, count($allCodes), '?'));
            $stmt = $pdo->prepare("SELECT id, external_code, deleted_at FROM accountants WHERE tenant_id = ? AND external_code IN ({$in})");
            $stmt->execute([$tenantId, ...$allCodes]);
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $existingMap['code:' . trim((string) $row['external_code'])] = [
                    'id' => (int) $row['id'],
                    'deleted' => $row['deleted_at'] !== null && $row['deleted_at'] !== '',
                ];
            }
        }

        $validated = [];
        foreach ($rows as $row) {
            $errors = [];
            $warnings = [];

            $document = $this->normalizeDocument((string) ($row['document'] ?? ''));
            $externalCode = mb_substr(trim($row['external_code'] ?? ''), 0, 60);
            $name = mb_substr(trim($row['name'] ?? ''), 0, 150);

            if ($document !== '' && strlen($document) !== 11 && strlen($document) !== 14) {
                $warnings[] = 'Documento do escritório será importado como pendência de saneamento';
            }
            if ($document === '' && $externalCode === '') {
                $errors[] = 'Informe documento ou código legado do escritório';
            }
            if ($name === '') {
                $errors[] = 'Nome obrigatório';
            }

            $action = 'reject';
            $accountantId = null;
            if ($errors === []) {
                $existing = $document !== '' ? ($existingMap['doc:' . $document] ?? null) : null;
                $existing = $existing ?? ($externalCode !== '' ? ($existingMap['code:' . $externalCode] ?? null) : null);
                $action = $existing !== null ? (!empty($existing['deleted']) ? 'restore' : 'update') : 'create';
                $accountantId = $existing !== null ? (int) $existing['id'] : null;
                if ($action === 'restore') {
                    $warnings[] = 'Escritório arquivado será restaurado e atualizado pela importação.';
                } elseif ($action === 'update') {
                    $warnings[] = $document !== ''
                        ? 'Documento já cadastrado; o escritório existente será atualizado.'
                        : 'Código legado já cadastrado; o escritório existente será atualizado.';
                } elseif ($action === 'create' && $externalCode === '') {
                    $warnings[] = 'Código externo ausente; o escritório será criado sem código.';
                }
            }

            $crcStatus = (string) ($row['crc_status'] ?? '');
            if (!in_array($crcStatus, ['active', 'inactive', 'unknown'], true)) {
                $crcStatus = 'unknown';
            }

            $validated[] = [
                '_line' => (int) ($row['_line'] ?? 0),
                'action' => $action,
                'errors' => $errors,
                'warnings' => $warnings,
                'accountant_id' => $accountantId,
                'data' => [
                    'external_code' => $externalCode,
                    'document' => $this->formatDocument($document),
                    'document_type' => strlen($document) === 11 ? 'cpf' : (strlen($document) === 14 ? 'cnpj' : 'unknown'),
                    'name' => $name,
                    'trade_name' => mb_substr(trim($row['trade_name'] ?? ''), 0, 180),
                    'crc_number' => mb_substr(trim($row['crc_number'] ?? ''), 0, 40),
                    'crc_status' => $crcStatus,
                    'responsible_name' => mb_substr(trim($row['responsible_name'] ?? ''), 0, 150),
                    'responsavel_rh' => mb_substr(trim($row['responsavel_rh'] ?? ''), 0, 100),
                    'zip_code' => mb_substr(trim($row['zip_code'] ?? ''), 0, 12),
                    'address' => mb_substr(trim($row['address'] ?? ''), 0, 180),
                    'number' => mb_substr(trim($row['number'] ?? ''), 0, 20),
                    'district' => mb_substr(trim($row['district'] ?? ''), 0, 100),
                    'complement' => mb_substr(trim($row['complement'] ?? ''), 0, 80),
                    'city_code' => mb_substr(trim($row['city_code'] ?? ''), 0, 60),
                    'city' => mb_substr(trim($row['city'] ?? ''), 0, 100),
                    'uf' => mb_strtoupper(mb_substr(trim($row['uf'] ?? ''), 0, 2)),
                    'email' => mb_substr(trim($row['email'] ?? ''), 0, 180),
                    'email_2' => mb_substr(trim($row['email_2'] ?? ''), 0, 180),
                    'email_3' => mb_substr(trim($row['email_3'] ?? ''), 0, 180),
                    'phone' => mb_substr(trim($row['phone'] ?? ''), 0, 30),
                    'fax' => mb_substr(trim($row['fax'] ?? ''), 0, 30),
                    'contact_name' => mb_substr(trim($row['contact_name'] ?? ''), 0, 150),
                    'contact_role' => mb_substr(trim($row['contact_role'] ?? ''), 0, 80),
                    'notes' => mb_substr($this->legacyNotes([
                        'Código legado da cidade' => $row['city_code'] ?? '',
                    ], (string) ($row['notes'] ?? '')), 0, 5000),
                    'status' => ($row['status'] ?? '1') === '0' ? 0 : 1,
                ],
            ];
        }

        return $validated;
    }

    /** @param list<array<string, mixed>> $rows @return array<string, int> */
    public function apply(array $rows, int $tenantId, bool $inactivateAbsent): array
    {
        $pdo = Database::getInstance()->getConnection();
        $created = $updated = $skipped = 0;
        $appliedDocs = [];
        $appliedCodes = [];

        foreach ($rows as $row) {
            if ($row['action'] === 'reject') {
                $skipped++;
                continue;
            }

            $data = (array) $row['data'];

            if ($row['action'] === 'create') {
                $pdo->prepare(
                    'INSERT INTO accountants (tenant_id, external_code, document, document_type, name, trade_name, crc_number, crc_status,
                     responsible_name, responsavel_rh, zip_code, address, number, district, complement,
                     city, uf, email, email_2, email_3, phone, fax, notes, status)
                     VALUES (:tenant_id, :external_code, :document, :document_type, :name, :trade_name, :crc_number, :crc_status,
                     :responsible_name, :responsavel_rh, :zip_code, :address, :number, :district, :complement,
                     :city, :uf, :email, :email_2, :email_3, :phone, :fax, :notes, :status)'
                )->execute([
                    'tenant_id' => $tenantId,
                    'external_code' => $data['external_code'] ?: null,
                    'document' => $data['document'] ?: null,
                    'document_type' => $data['document_type'],
                    'name' => $data['name'],
                    'trade_name' => $data['trade_name'] ?: null,
                    'crc_number' => $data['crc_number'] ?: null,
                    'crc_status' => $data['crc_status'],
                    'responsible_name' => $data['responsible_name'] ?: null,
                    'responsavel_rh' => $data['responsavel_rh'] ?: null,
                    'zip_code' => $data['zip_code'] ?: null,
                    'address' => $data['address'] ?: null,
                    'number' => $data['number'] ?: null,
                    'district' => $data['district'] ?: null,
                    'complement' => $data['complement'] ?: null,
                    'city' => $data['city'] ?: null,
                    'uf' => $data['uf'] ?: null,
                    'email' => $data['email'] ?: null,
                    'email_2' => $data['email_2'] ?: null,
                    'email_3' => $data['email_3'] ?: null,
                    'phone' => $data['phone'] ?: null,
                    'fax' => $data['fax'] ?: null,
                    'notes' => $data['notes'] ?: null,
                    'status' => $data['status'],
                ]);
                $accountantId = (int) $pdo->lastInsertId();
                $created++;
            } else {
                $accountantId = (int) $row['accountant_id'];
                $pdo->prepare(
                    'UPDATE accountants SET external_code = :external_code, document = :document, document_type = :document_type,
                     name = :name, trade_name = :trade_name,
                     crc_number = :crc_number, crc_status = :crc_status, responsible_name = :responsible_name,
                     responsavel_rh = :responsavel_rh, zip_code = :zip_code, address = :address,
                     number = :number, district = :district, complement = :complement,
                     city = :city, uf = :uf, email = :email, email_2 = :email_2, email_3 = :email_3,
                     phone = :phone, fax = :fax, notes = :notes, status = :status, deleted_at = NULL
                     WHERE id = :id AND tenant_id = :tenant_id'
                )->execute([
                    'external_code' => $data['external_code'] ?: null,
                    'document' => $data['document'] ?: null,
                    'document_type' => $data['document_type'],
                    'name' => $data['name'],
                    'trade_name' => $data['trade_name'] ?: null,
                    'crc_number' => $data['crc_number'] ?: null,
                    'crc_status' => $data['crc_status'],
                    'responsible_name' => $data['responsible_name'] ?: null,
                    'responsavel_rh' => $data['responsavel_rh'] ?: null,
                    'zip_code' => $data['zip_code'] ?: null,
                    'address' => $data['address'] ?: null,
                    'number' => $data['number'] ?: null,
                    'district' => $data['district'] ?: null,
                    'complement' => $data['complement'] ?: null,
                    'city' => $data['city'] ?: null,
                    'uf' => $data['uf'] ?: null,
                    'email' => $data['email'] ?: null,
                    'email_2' => $data['email_2'] ?: null,
                    'email_3' => $data['email_3'] ?: null,
                    'phone' => $data['phone'] ?: null,
                    'fax' => $data['fax'] ?: null,
                    'notes' => $data['notes'] ?: null,
                    'status' => $data['status'],
                    'id' => $accountantId,
                    'tenant_id' => $tenantId,
                ]);
                $updated++;
            }

            if (($data['contact_name'] ?? '') !== '' || ($data['email'] ?? '') !== '' || ($data['phone'] ?? '') !== '') {
                $this->upsertPrimaryContact($pdo, $tenantId, $accountantId, $data);
            }

            if ($data['document'] !== '') {
                $appliedDocs[] = $data['document'];
            }
            if ($data['external_code'] !== '') {
                $appliedCodes[] = $data['external_code'];
            }
        }

        if ($inactivateAbsent && ($appliedDocs !== [] || $appliedCodes !== [])) {
            $clauses = [];
            $params = [$tenantId];
            if ($appliedDocs !== []) {
                $clauses[] = 'document NOT IN (' . implode(',', array_fill(0, count($appliedDocs), '?')) . ')';
                array_push($params, ...$appliedDocs);
            }
            if ($appliedCodes !== []) {
                $clauses[] = '(external_code IS NULL OR external_code NOT IN (' . implode(',', array_fill(0, count($appliedCodes), '?')) . '))';
                array_push($params, ...$appliedCodes);
            }
            $pdo->prepare('UPDATE accountants SET status = 0 WHERE tenant_id = ? AND status = 1 AND deleted_at IS NULL AND ' . implode(' AND ', $clauses))
                ->execute($params);
        }

        return compact('created', 'updated', 'skipped');
    }

    /** @param array<string, mixed> $data */
    private function upsertPrimaryContact(PDO $pdo, int $tenantId, int $accountantId, array $data): void
    {
        $name = trim((string) ($data['contact_name'] ?? '')) ?: trim((string) ($data['responsible_name'] ?? '')) ?: 'Contato principal';
        $email = trim((string) ($data['email'] ?? ''));
        $phone = trim((string) ($data['phone'] ?? ''));
        $role = trim((string) ($data['contact_role'] ?? ''));

        $stmt = $pdo->prepare('SELECT id FROM accountant_contacts WHERE tenant_id = :tenant_id AND accountant_id = :accountant_id AND is_primary = 1 LIMIT 1');
        $stmt->execute(['tenant_id' => $tenantId, 'accountant_id' => $accountantId]);
        $id = (int) ($stmt->fetchColumn() ?: 0);

        if ($id > 0) {
            $pdo->prepare('UPDATE accountant_contacts SET name = :name, email = :email, phone = :phone, role = :role, status = 1 WHERE id = :id AND tenant_id = :tenant_id')
                ->execute(['name' => $name, 'email' => $email ?: null, 'phone' => $phone ?: null, 'role' => $role ?: null, 'id' => $id, 'tenant_id' => $tenantId]);
            return;
        }

        $pdo->prepare(
            'INSERT INTO accountant_contacts (tenant_id, accountant_id, name, email, phone, role, is_primary, status)
             VALUES (:tenant_id, :accountant_id, :name, :email, :phone, :role, 1, 1)'
        )->execute([
            'tenant_id' => $tenantId,
            'accountant_id' => $accountantId,
            'name' => $name,
            'email' => $email ?: null,
            'phone' => $phone ?: null,
            'role' => $role ?: null,
        ]);
    }

    /** @param array<string, mixed> $pairs */
    private function legacyNotes(array $pairs, string $existingNotes = ''): string
    {
        $lines = [];
        foreach ($pairs as $label => $value) {
            $value = trim((string) $value);
            if ($value !== '') {
                $lines[] = "{$label}: {$value}";
            }
        }
        $existingNotes = trim($existingNotes);
        if ($existingNotes !== '') {
            $lines[] = $existingNotes;
        }
        return implode("\n", $lines);
    }

    private function normalizeDocument(string $document): string
    {
        return Cnpj::normalize($document);
    }

    private function formatDocument(string $document): string
    {
        if ($document === '') {
            return '';
        }

        if (preg_match('/^\d{11}$/', $document)) {
            return sprintf(
                '%s.%s.%s-%s',
                substr($document, 0, 3),
                substr($document, 3, 3),
                substr($document, 6, 3),
                substr($document, 9, 2)
            );
        }

        if (preg_match('/^[A-Z0-9]{12}\d{2}$/', $document)) {
            return Cnpj::format($document);
        }

        return mb_substr($document, 0, 20);
    }
}
