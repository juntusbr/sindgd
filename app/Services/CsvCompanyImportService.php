<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Support\Cnpj;
use PDO;

final class CsvCompanyImportService
{
    /** @param list<array<string, string>> $rows @return list<array<string, mixed>> */
    public function validate(array $rows, int $tenantId): array
    {
        $pdo = Database::getInstance()->getConnection();

        $cnpjOccurrences = [];
        foreach ($rows as $row) {
            $normalizedCnpj = Cnpj::normalize($row['cnpj'] ?? '');
            if ($normalizedCnpj !== '') {
                $cnpjOccurrences[$normalizedCnpj] = ($cnpjOccurrences[$normalizedCnpj] ?? 0) + 1;
            }
        }

        // Código externo (external_code): rastreia ocorrências no próprio arquivo para
        // detectar duplicidade, e depois cruza contra o banco (fetchExternalCodeOwners)
        // para detectar colisão com outro contribuinte já existente.
        $externalCodeOccurrences = [];
        foreach ($rows as $row) {
            $normalizedCode = mb_substr(trim((string) ($row['external_code'] ?? '')), 0, 60);
            if ($normalizedCode !== '') {
                $externalCodeOccurrences[$normalizedCode] = ($externalCodeOccurrences[$normalizedCode] ?? 0) + 1;
            }
        }

        $allCnpjs = array_keys($cnpjOccurrences);
        $allCityNames = array_unique(array_filter(array_column($rows, 'city_name')));
        $allCityUfs = array_unique(array_filter(array_column($rows, 'city_uf')));
        $allCityIbgeCodes = array_unique(array_filter(array_column($rows, 'city_ibge')));
        $allCnaes = array_unique(array_filter(array_column($rows, 'cnae_code')));
        $allRegimes = array_unique(array_filter(array_column($rows, 'regime_name')));
        $allSizes = array_unique(array_filter(array_column($rows, 'size_acronym')));
        $allSizeNames = array_unique(array_filter(array_column($rows, 'size_name_rf')));
        $allSizeInputs = array_unique(array_merge($allSizes, $allSizeNames));
        $allAccountants = array_unique(array_filter(array_merge(
            array_column($rows, 'accountant'),
            array_column($rows, 'accountant_code')
        )));
        $allContributionTypes = [];
        foreach ($rows as $row) {
            array_push($allContributionTypes, ...$this->splitContributionTypeNames((string) ($row['contribution_types'] ?? '')));
        }

        $existingMap   = $this->fetchExistingCompanies($pdo, $allCnpjs, $tenantId);
        $externalCodeOwnerMap = $this->fetchExternalCodeOwners($pdo, array_keys($externalCodeOccurrences), $tenantId);
        $cityMap       = $this->fetchCitiesMap($pdo, $allCityNames, $allCityUfs, $tenantId);
        $cityIbgeMap   = $allCityIbgeCodes !== [] ? $this->fetchCitiesByIbgeMap($pdo, $allCityIbgeCodes, $tenantId) : [];
        $cnaeMap       = $this->fetchCnaesMap($pdo, $allCnaes, $tenantId);
        $regimeMap     = $this->fetchMapByField($pdo, 'regimes', 'name', $allRegimes, $tenantId);
        $sizeMap       = $this->fetchMapByField($pdo, 'company_sizes', 'acronym', $allSizes, $tenantId);
        $sizeByNameMap = $allSizeInputs !== [] ? $this->fetchMapByField($pdo, 'company_sizes', 'name', $allSizeInputs, $tenantId) : [];
        $accountantMap = $this->fetchAccountantsMap($pdo, $allAccountants, $tenantId);
        $contributionTypeMap = $this->fetchContributionTypesMap($pdo, $allContributionTypes, $tenantId);

        $validated = [];
        foreach ($rows as $row) {
            $errors = [];
            $warnings = [];
            $flags = [];
            $missingReferences = [];
            $isRfRow = ($row['city_ibge'] ?? '') !== ''
                || ($row['size_name_rf'] ?? '') !== ''
                || ($row['situacao_cadastral'] ?? '') !== '';

            // RF: combine tipo logradouro with logradouro
            if (($row['address_type'] ?? '') !== '' && ($row['address'] ?? '') !== '') {
                $row['address'] = trim(trim($row['address_type']) . ' ' . trim($row['address']));
            }
            // RF: situação cadastral → status
            if (($row['situacao_cadastral'] ?? '') !== '') {
                $row['status'] = mb_strtolower(trim($row['situacao_cadastral'])) === 'ativa' ? '1' : '0';
            }
            // RF: pad CEP to 8 digits when city_ibge is present
            if (($row['city_ibge'] ?? '') !== '' && ($row['zip_code'] ?? '') !== '') {
                $stripped = preg_replace('/\D/', '', $row['zip_code']);
                if ($stripped !== '') {
                    $row['zip_code'] = str_pad($stripped, 8, '0', STR_PAD_LEFT);
                }
            }

            $cnpj = Cnpj::normalize($row['cnpj'] ?? '');
            if ($cnpj === '') {
                $errors[] = 'CNPJ ausente. Informe um identificador antes de importar.';
            } elseif (strlen($cnpj) !== 14 || !Cnpj::validate($cnpj)) {
                $warnings[] = 'CNPJ importado em modo saneamento; revise o cadastro depois.';
                $flags[] = 'document_pending_review';
            }
            if ($cnpj !== '' && ($cnpjOccurrences[$cnpj] ?? 0) > 1) {
                $errors[] = 'CNPJ duplicado no arquivo de importação';
            }

            $externalCode = mb_substr(trim((string) ($row['external_code'] ?? '')), 0, 60);
            if ($externalCode !== '') {
                if (($externalCodeOccurrences[$externalCode] ?? 0) > 1) {
                    $errors[] = 'Código externo duplicado no arquivo de importação: ' . $externalCode;
                } elseif (isset($externalCodeOwnerMap[$externalCode]) && $externalCodeOwnerMap[$externalCode] !== $cnpj) {
                    $errors[] = 'Código externo já usado por outro contribuinte (CNPJ diferente): ' . $externalCode;
                }
            }

            $razaoSocial = mb_substr(trim($row['razao_social'] ?? ''), 0, 180);
            if ($razaoSocial === '') {
                $errors[] = 'Razão Social obrigatória';
            }

            $cityId = null;
            $hasCityInput = ($row['city_name'] ?? '') !== '' || ($row['city_ibge'] ?? '') !== '';
            if (($row['city_name'] ?? '') !== '') {
                $cityKey = mb_strtolower(trim($row['city_name'])) . '|' . mb_strtoupper(trim($row['city_uf'] ?? ''));
                $cityId = $cityMap[$cityKey] ?? ($cityMap[mb_strtolower(trim($row['city_name']))] ?? null);
            }
            // RF: city lookup by IBGE code (col 23 of RF file)
            if ($cityId === null && ($row['city_ibge'] ?? '') !== '') {
                $cityId = $cityIbgeMap[trim($row['city_ibge'])] ?? null;
            }
            if ($hasCityInput && $cityId === null) {
                $cityLabel = trim($row['city_name'] ?? $row['city_ibge'] ?? '');
                $cityUf    = trim($row['city_uf'] ?? '');
                $warnings[] = 'Cidade não encontrada na base: ' . $cityLabel . ($cityUf !== '' ? ' / ' . mb_strtoupper($cityUf) : '');
                $flags[] = 'city_not_found';
                $missingReferences[] = [
                    'type'  => 'city',
                    'label' => $cityLabel . ($cityUf !== '' ? '/' . mb_strtoupper($cityUf) : ''),
                    'raw'   => ['name' => $cityLabel, 'uf' => mb_strtoupper($cityUf)],
                ];
            }

            $cnaeId = null;
            if (($row['cnae_code'] ?? '') !== '') {
                $cnaeCode = trim($row['cnae_code']);
                $cnaeId = $cnaeMap[$cnaeCode] ?? null;
                if ($cnaeId === null) {
                    $warnings[] = 'CNAE não encontrado na base: ' . $cnaeCode;
                    $flags[] = 'cnae_not_found';
                    $missingReferences[] = [
                        'type'  => 'cnae',
                        'label' => $cnaeCode,
                        'raw'   => ['cnae_code' => $cnaeCode],
                    ];
                }
            }

            $regimeId = null;
            if (($row['regime_name'] ?? '') !== '') {
                $regimeName = trim($row['regime_name']);
                $regimeId = $regimeMap[mb_strtolower($regimeName)] ?? null;
                if ($regimeId === null) {
                    $warnings[] = 'Regime não encontrado na base: ' . $regimeName;
                    $flags[] = 'regime_not_found';
                    $missingReferences[] = [
                        'type'  => 'regime',
                        'label' => $regimeName,
                        'raw'   => ['name' => $regimeName],
                    ];
                }
            }

            $sizeId = null;
            $sizeInput = ($row['size_acronym'] ?? '') !== '' ? $row['size_acronym'] : (($row['size_name_rf'] ?? '') !== '' ? $row['size_name_rf'] : null);
            if ($sizeInput !== null) {
                $sizeId = $sizeMap[mb_strtoupper(trim($sizeInput))]
                       ?? $sizeByNameMap[mb_strtolower(trim($sizeInput))]
                       ?? null;
                if ($sizeId === null) {
                    $warnings[] = 'Porte não encontrado na base: ' . trim($sizeInput);
                    $flags[] = 'size_not_found';
                }
            }

            $accountantId = null;
            $accountantLookup = trim((string) ($row['accountant_code'] ?? '')) !== ''
                ? 'code:' . trim((string) $row['accountant_code'])
                : mb_strtolower(trim((string) ($row['accountant'] ?? '')));
            if ($accountantLookup !== '') {
                $accountantId = $accountantMap[$accountantLookup] ?? null;
                if ($accountantId === null) {
                    $accountantLabel = trim((string) ($row['accountant_code'] ?? $row['accountant'] ?? ''));
                    $warnings[] = 'Escritório não encontrado — será ignorado: ' . $accountantLabel;
                    $flags[] = 'accountant_not_found';
                }
            }

            $legacyNotes = $this->legacyNotes([
                'Código legado do escritório' => $row['accountant_code'] ?? '',
                'Tipo empresa legado' => $row['legacy_company_type_code'] ?? '',
            ], (string) ($row['notes'] ?? ''));

            $contributionTypeNames = $this->splitContributionTypeNames((string) ($row['contribution_types'] ?? ''));
            if ($contributionTypeNames !== []) {
                $missingTypes = [];
                foreach ($contributionTypeNames as $name) {
                    $typeId = $contributionTypeMap[mb_strtolower($name)]
                        ?? (ctype_digit($name) ? ($contributionTypeMap[$name] ?? null) : null);
                    if ($typeId === null) {
                        $missingTypes[] = $name;
                    }
                }
                if ($missingTypes !== []) {
                    $errors[] = 'Tipo(s) de contribuição não encontrado(s): ' . implode(', ', $missingTypes);
                    $flags[] = 'contribution_type_not_found';
                }
            }

            $action = 'reject';
            $companyId = null;
            if ($errors === []) {
                $existing = $existingMap[$cnpj] ?? null;
                $action = $existing !== null ? (!empty($existing['deleted']) ? 'restore' : 'update') : 'create';
                $companyId = $existing !== null ? (int) $existing['id'] : null;
                if ($action === 'restore') {
                    $warnings[] = 'Contribuinte arquivado será restaurado e atualizado pela importação.';
                } elseif ($action === 'update') {
                    $warnings[] = 'CNPJ já cadastrado; o contribuinte existente será atualizado.';
                    if (trim((string) ($row['external_code'] ?? '')) === '') {
                        $warnings[] = 'Código externo ausente no CSV; o código atual do contribuinte será mantido.';
                    }
                } elseif ($action === 'create') {
                    $warnings[] = 'O sistema gerará um código interno automático para o contribuinte.';
                }
            }

            $validated[] = [
                '_line' => (int) ($row['_line'] ?? 0),
                'action' => $action,
                'errors' => $errors,
                'warnings' => $warnings,
                'quality_flags' => $flags,
                'missing_references' => $missingReferences,
                'company_id' => $companyId,
                'data' => [
                    'cnpj' => Cnpj::format($cnpj),
                    'external_code' => $externalCode,
                    'ie' => mb_substr(trim($row['ie'] ?? ''), 0, 30),
                    'nire' => mb_substr(trim($row['nire'] ?? ''), 0, 30),
                    'razao_social' => $razaoSocial,
                    'nome_fantasia' => mb_substr(trim($row['nome_fantasia'] ?? ''), 0, 180),
                    'phone' => mb_substr(trim($row['phone'] ?? ''), 0, 30),
                    'email_1' => mb_substr(trim($row['email_1'] ?? ''), 0, 180),
                    'email_2' => mb_substr(trim($row['email_2'] ?? ''), 0, 180),
                    'email_3' => mb_substr(trim($row['email_3'] ?? ''), 0, 180),
                    'zip_code' => mb_substr(trim($row['zip_code'] ?? ''), 0, 9),
                    'address' => mb_substr(trim($row['address'] ?? ''), 0, 180),
                    'number' => mb_substr(trim($row['number'] ?? ''), 0, 20),
                    'district' => mb_substr(trim($row['district'] ?? ''), 0, 120),
                    'complement' => mb_substr(trim($row['complement'] ?? ''), 0, 80),
                    'city_id' => $cityId,
                    'main_activity_id' => $cnaeId,
                    'regime_id' => $regimeId,
                    'company_size_id' => $sizeId,
                    'id_contador' => $accountantId,
                    'registered_at' => $this->csvDate($row['registered_at'] ?? '', $isRfRow) ?: date('Y-m-d'),
                    'capital_social' => $this->decimalOrNull($row['capital_social'] ?? ''),
                    'status_repis' => $this->boolInt($row['status_repis'] ?? '0'),
                    'direct_mail_enabled' => $this->boolInt($row['direct_mail_enabled'] ?? '1'),
                    'certificate_blocked' => $this->boolInt($row['certificate_blocked'] ?? '0'),
                    'notes' => mb_substr($legacyNotes, 0, 5000),
                    'contribution_types' => trim($row['contribution_types'] ?? ''),
                    'status' => $this->statusInt($row['status'] ?? '1'),
                ],
            ];
        }

        return $validated;
    }

    /** @param list<array<string, mixed>> $rows @return array<string, int> */
    public function apply(array $rows, int $tenantId, bool $inactivateAbsent, ?bool $bulkRepis = null, ?array $bulkContributionTypeIds = null, ?int $bulkAccountantId = null, ?bool $bulkCertificateBlocked = null, ?bool $bulkDirectMail = null): array
    {
        $pdo = Database::getInstance()->getConnection();
        $created = $updated = $skipped = 0;
        $appliedCnpjs = [];

        foreach ($rows as $row) {
            if ($row['action'] === 'reject') {
                $skipped++;
                continue;
            }

            $data = (array) $row['data'];
            if ($bulkRepis !== null) {
                $data['status_repis'] = $bulkRepis ? 1 : 0;
            }
            if ($bulkAccountantId !== null) {
                $data['id_contador'] = $bulkAccountantId;
            }
            if ($bulkCertificateBlocked !== null) {
                $data['certificate_blocked'] = $bulkCertificateBlocked ? 1 : 0;
            }
            if ($bulkDirectMail !== null) {
                $data['direct_mail_enabled'] = $bulkDirectMail ? 1 : 0;
            }
            $flags = json_encode($row['quality_flags'] ?? [], JSON_UNESCAPED_UNICODE);

            if ($row['action'] === 'create') {
                $pdo->prepare(
                    'INSERT INTO companies (tenant_id, external_code, cnpj, ie, nire, razao_social, nome_fantasia, phone,
                     email_1, email_2, email_3, zip_code, address, number, district, complement,
                     city_id, main_activity_id, regime_id, company_size_id, id_contador,
                     status, quality_flags, registered_at, status_repis, direct_mail_enabled,
                     capital_social, certificate_blocked, notes)
                     VALUES (:tenant_id, :external_code, :cnpj, :ie, :nire, :razao_social, :nome_fantasia, :phone,
                     :email_1, :email_2, :email_3, :zip_code, :address, :number, :district, :complement,
                     :city_id, :main_activity_id, :regime_id, :company_size_id, :id_contador,
                     :status, :quality_flags, :registered_at, :status_repis, :direct_mail_enabled,
                     :capital_social, :certificate_blocked, :notes)'
                )->execute([
                    'tenant_id' => $tenantId,
                    'external_code' => $data['external_code'] !== '' ? $data['external_code'] : null,
                    'cnpj' => $data['cnpj'],
                    'ie' => $data['ie'] ?: null,
                    'nire' => $data['nire'] ?: null,
                    'razao_social' => $data['razao_social'],
                    'nome_fantasia' => $data['nome_fantasia'] ?: null,
                    'phone' => $data['phone'] ?: null,
                    'email_1' => $data['email_1'] ?: null,
                    'email_2' => $data['email_2'] ?: null,
                    'email_3' => $data['email_3'] ?: null,
                    'zip_code' => $data['zip_code'] ?: null,
                    'address' => $data['address'] ?: null,
                    'number' => $data['number'] ?: null,
                    'district' => $data['district'] ?: null,
                    'complement' => $data['complement'] ?: null,
                    'city_id' => $data['city_id'],
                    'main_activity_id' => $data['main_activity_id'],
                    'regime_id' => $data['regime_id'],
                    'company_size_id' => $data['company_size_id'],
                    'id_contador' => $data['id_contador'],
                    'status' => $data['status'],
                    'quality_flags' => $flags,
                    'registered_at' => $data['registered_at'],
                    'status_repis' => $data['status_repis'],
                    'direct_mail_enabled' => $data['direct_mail_enabled'],
                    'capital_social' => $data['capital_social'],
                    'certificate_blocked' => $data['certificate_blocked'],
                    'notes' => $data['notes'] ?: null,
                ]);
                $companyId = (int) $pdo->lastInsertId();
                // Só auto-gera código sequencial se o CSV não trouxe um (preservado acima).
                // Antes disso descartava incondicionalmente o código do CSV legado — corrigido.
                if ($data['external_code'] === '') {
                    $pdo->prepare(
                        'UPDATE companies SET external_code = :code
                          WHERE id = :id AND tenant_id = :tid'
                    )->execute(['code' => $this->nextExternalCode($pdo, $tenantId), 'id' => $companyId, 'tid' => $tenantId]);
                }
                $created++;
            } else {
                $companyId = (int) $row['company_id'];
                $pdo->prepare(
                    'UPDATE companies SET external_code = COALESCE(NULLIF(:external_code, \'\'), external_code),
                     ie = :ie, nire = :nire, razao_social = :razao_social,
                     nome_fantasia = :nome_fantasia, phone = :phone, email_1 = :email_1,
                     email_2 = :email_2, email_3 = :email_3, zip_code = :zip_code,
                     address = :address, number = :number, district = :district, complement = :complement,
                     city_id = :city_id,
                     main_activity_id = :main_activity_id, regime_id = :regime_id,
                     company_size_id = :company_size_id, id_contador = :id_contador,
                     status = :status, quality_flags = :quality_flags, registered_at = :registered_at,
                     status_repis = :status_repis, direct_mail_enabled = :direct_mail_enabled,
                     capital_social = :capital_social, certificate_blocked = :certificate_blocked, notes = :notes,
                     deleted_at = NULL
                     WHERE id = :id AND tenant_id = :tenant_id'
                )->execute([
                    'external_code' => $data['external_code'],
                    'ie' => $data['ie'] ?: null,
                    'nire' => $data['nire'] ?: null,
                    'razao_social' => $data['razao_social'],
                    'nome_fantasia' => $data['nome_fantasia'] ?: null,
                    'phone' => $data['phone'] ?: null,
                    'email_1' => $data['email_1'] ?: null,
                    'email_2' => $data['email_2'] ?: null,
                    'email_3' => $data['email_3'] ?: null,
                    'zip_code' => $data['zip_code'] ?: null,
                    'address' => $data['address'] ?: null,
                    'number' => $data['number'] ?: null,
                    'district' => $data['district'] ?: null,
                    'complement' => $data['complement'] ?: null,
                    'city_id' => $data['city_id'],
                    'main_activity_id' => $data['main_activity_id'],
                    'regime_id' => $data['regime_id'],
                    'company_size_id' => $data['company_size_id'],
                    'id_contador' => $data['id_contador'],
                    'status' => $data['status'],
                    'quality_flags' => $flags,
                    'registered_at' => $data['registered_at'],
                    'status_repis' => $data['status_repis'],
                    'direct_mail_enabled' => $data['direct_mail_enabled'],
                    'capital_social' => $data['capital_social'],
                    'certificate_blocked' => $data['certificate_blocked'],
                    'notes' => $data['notes'] ?: null,
                    'id' => $companyId,
                    'tenant_id' => $tenantId,
                ]);
                $updated++;
            }

            if ($bulkContributionTypeIds !== null && $bulkContributionTypeIds !== []) {
                $this->syncContributionTypeIds($pdo, $tenantId, $companyId, $bulkContributionTypeIds);
            } elseif (trim((string) ($data['contribution_types'] ?? '')) !== '') {
                $this->syncCompanyContributionTypes($pdo, $tenantId, $companyId, (string) $data['contribution_types']);
            }

            $appliedCnpjs[] = $data['cnpj'];
        }

        if ($inactivateAbsent && $appliedCnpjs !== []) {
            $in = implode(',', array_fill(0, count($appliedCnpjs), '?'));
            $pdo->prepare("UPDATE companies SET status = 0 WHERE tenant_id = ? AND cnpj NOT IN ({$in}) AND status = 1 AND deleted_at IS NULL")
                ->execute([$tenantId, ...$appliedCnpjs]);
        }

        return compact('created', 'updated', 'skipped');
    }

    /**
     * Inativação em massa por CNPJ: casa contribuintes existentes e grava apenas
     * status/cancelled_at/cancellation_reason/status_repis. Nunca cria contribuinte novo
     * e nunca altera nenhum outro campo cadastral.
     *
     * @param list<array<string, string>> $rows @return list<array<string, mixed>>
     */
    public function validateInactivation(array $rows, int $tenantId): array
    {
        $pdo = Database::getInstance()->getConnection();

        $cnpjOccurrences = [];
        foreach ($rows as $row) {
            $normalizedCnpj = Cnpj::normalize($row['cnpj'] ?? '');
            if ($normalizedCnpj !== '') {
                $cnpjOccurrences[$normalizedCnpj] = ($cnpjOccurrences[$normalizedCnpj] ?? 0) + 1;
            }
        }

        $existingMap = $this->fetchExistingCompaniesForInactivation($pdo, array_keys($cnpjOccurrences), $tenantId);

        $validated = [];
        foreach ($rows as $row) {
            $errors = [];
            $warnings = [];

            $cnpj = Cnpj::normalize($row['cnpj'] ?? '');
            $action = 'reject';
            $companyId = null;

            if ($cnpj === '') {
                $errors[] = 'CNPJ ausente.';
            } elseif (!Cnpj::validate($cnpj)) {
                $errors[] = 'CNPJ inválido.';
            } elseif (($cnpjOccurrences[$cnpj] ?? 0) > 1) {
                $errors[] = 'CNPJ duplicado no arquivo de importação.';
            } else {
                $existing = $existingMap[$cnpj] ?? null;
                if ($existing === null) {
                    $errors[] = 'CNPJ não encontrado.';
                } elseif (!empty($existing['deleted'])) {
                    $errors[] = 'Contribuinte arquivado — ignorado.';
                } else {
                    $action = 'update';
                    $companyId = (int) $existing['id'];
                    $warnings[] = (int) $existing['status'] === 0
                        ? 'Contribuinte já estava inativo; dados de cancelamento serão atualizados.'
                        : 'Contribuinte será inativado.';
                }
            }

            $reason = trim($row['reason'] ?? '');
            $reason = $reason !== ''
                ? mb_substr(\App\Security\DataMasker::maskText($reason), 0, 1000)
                : 'Importação CSV - inativação em massa';
            $cancelledAt = $this->csvDate($row['canceled_at'] ?? '', false) ?: date('Y-m-d');

            $validated[] = [
                '_line' => (int) ($row['_line'] ?? 0),
                'action' => $action,
                'errors' => $errors,
                'warnings' => $warnings,
                'quality_flags' => [],
                'company_id' => $companyId,
                'data' => [
                    'cnpj' => $cnpj !== '' ? Cnpj::format($cnpj) : ($row['cnpj'] ?? ''),
                    'reason' => $reason,
                    'cancelled_at' => $cancelledAt,
                ],
            ];
        }

        return $validated;
    }

    /** @param list<array<string, mixed>> $rows @return array<string, int> */
    public function applyInactivation(array $rows, int $tenantId): array
    {
        $pdo = Database::getInstance()->getConnection();
        $updated = $skipped = 0;

        foreach ($rows as $row) {
            if ($row['action'] !== 'update') {
                $skipped++;
                continue;
            }

            $data = (array) $row['data'];
            $pdo->prepare(
                'UPDATE companies
                    SET status = 0, cancelled_at = :cancelled_at, cancellation_reason = :reason, status_repis = 0
                  WHERE id = :id AND tenant_id = :tenant_id'
            )->execute([
                'cancelled_at' => $data['cancelled_at'],
                'reason' => $data['reason'],
                'id' => (int) $row['company_id'],
                'tenant_id' => $tenantId,
            ]);
            $updated++;
        }

        return ['created' => 0, 'updated' => $updated, 'skipped' => $skipped];
    }

    /** @return array<string, array<string, mixed>> */
    private function fetchExistingCompanies(PDO $pdo, array $cnpjs, int $tenantId): array
    {
        if ($cnpjs === []) {
            return [];
        }
        // companies.cnpj é gravado sempre com máscara (Cnpj::format()) — o filtro precisa
        // comparar no mesmo formato, senão o IN (...) nunca casa com nenhuma linha.
        $cleanCnpjs = array_map(static fn (string $cnpj): string => Cnpj::format($cnpj), $cnpjs);
        $cleanCnpjs = array_values(array_filter($cleanCnpjs, static fn (string $cnpj): bool => strlen($cnpj) === 18));
        if ($cleanCnpjs === []) {
            return [];
        }
        $in = implode(',', array_fill(0, count($cleanCnpjs), '?'));
        $stmt = $pdo->prepare("SELECT id, cnpj, deleted_at FROM companies WHERE tenant_id = ? AND cnpj IN ({$in})");
        $stmt->execute([$tenantId, ...$cleanCnpjs]);
        $map = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $row['deleted'] = $row['deleted_at'] !== null && $row['deleted_at'] !== '';
            $map[Cnpj::normalize((string) $row['cnpj'])] = $row;
        }
        return $map;
    }

    /**
     * Mapeia cada external_code candidato para o CNPJ (normalizado) do contribuinte
     * que já o possui hoje no tenant — usado para detectar colisão antes de gravar
     * um código vindo do CSV em um contribuinte diferente.
     * @return array<string, string> external_code => cnpj normalizado
     */
    private function fetchExternalCodeOwners(PDO $pdo, array $codes, int $tenantId): array
    {
        $codes = array_values(array_unique(array_filter($codes, static fn (string $c): bool => $c !== '')));
        if ($codes === []) {
            return [];
        }
        $in = implode(',', array_fill(0, count($codes), '?'));
        $stmt = $pdo->prepare("SELECT external_code, cnpj FROM companies WHERE tenant_id = ? AND external_code IN ({$in})");
        $stmt->execute([$tenantId, ...$codes]);
        $map = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $map[(string) $row['external_code']] = Cnpj::normalize((string) $row['cnpj']);
        }
        return $map;
    }

    /** @return array<string, array<string, mixed>> */
    private function fetchExistingCompaniesForInactivation(PDO $pdo, array $cnpjs, int $tenantId): array
    {
        if ($cnpjs === []) {
            return [];
        }
        // companies.cnpj é gravado sempre com máscara (Cnpj::format()) — o filtro precisa
        // comparar no mesmo formato, senão o IN (...) nunca casa com nenhuma linha.
        $cleanCnpjs = array_map(static fn (string $cnpj): string => Cnpj::format($cnpj), $cnpjs);
        $cleanCnpjs = array_values(array_filter($cleanCnpjs, static fn (string $cnpj): bool => strlen($cnpj) === 18));
        if ($cleanCnpjs === []) {
            return [];
        }
        $in = implode(',', array_fill(0, count($cleanCnpjs), '?'));
        $stmt = $pdo->prepare("SELECT id, cnpj, status, deleted_at FROM companies WHERE tenant_id = ? AND cnpj IN ({$in})");
        $stmt->execute([$tenantId, ...$cleanCnpjs]);
        $map = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $row['deleted'] = $row['deleted_at'] !== null && $row['deleted_at'] !== '';
            $map[Cnpj::normalize((string) $row['cnpj'])] = $row;
        }
        return $map;
    }

    /** @return array<string, int> */
    private function fetchCitiesByIbgeMap(PDO $pdo, array $codes, int $tenantId): array
    {
        $clean = array_values(array_unique(array_filter(array_map('trim', $codes))));
        if ($clean === []) {
            return [];
        }
        $in = implode(',', array_fill(0, count($clean), '?'));
        $stmt = $pdo->prepare("SELECT id, code_ibge FROM cities WHERE tenant_id = ? AND code_ibge IN ({$in})");
        $stmt->execute([$tenantId, ...$clean]);
        $map = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $map[(string) $row['code_ibge']] = (int) $row['id'];
        }
        return $map;
    }

    /** @return array<string, int> */
    private function fetchCitiesMap(PDO $pdo, array $names, array $ufs, int $tenantId): array
    {
        if ($names === []) {
            return [];
        }
        $lowerNames = array_map('mb_strtolower', $names);
        $in = implode(',', array_fill(0, count($lowerNames), '?'));
        $stmt = $pdo->prepare("SELECT id, name, uf FROM cities WHERE tenant_id = ? AND LOWER(name) IN ({$in})");
        $stmt->execute([$tenantId, ...$lowerNames]);
        $map = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $nameKey = mb_strtolower((string) $row['name']);
            $map[$nameKey . '|' . mb_strtoupper((string) $row['uf'])] = (int) $row['id'];
            $map[$nameKey] = (int) $row['id'];
        }
        return $map;
    }

    /** @return array<string, int> */
    private function fetchCnaesMap(PDO $pdo, array $codes, int $tenantId): array
    {
        $cleanCodes = array_values(array_unique(array_filter(array_map(
            static fn (mixed $value): string => preg_replace('/\D/', '', (string) $value) ?? '',
            $codes
        ))));

        if ($cleanCodes === []) {
            return [];
        }

        $in = implode(',', array_fill(0, count($cleanCodes), '?'));
        $stmt = $pdo->prepare(
            "SELECT id, cnae_code FROM activities
             WHERE tenant_id = ?
               AND REPLACE(REPLACE(REPLACE(cnae_code, '.', ''), '-', ''), '/', '') IN ({$in})"
        );
        $stmt->execute([$tenantId, ...$cleanCodes]);

        $map = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $code = trim((string) $row['cnae_code']);
            $digits = preg_replace('/\D/', '', $code) ?? '';
            $map[$code] = (int) $row['id'];
            if ($digits !== '') {
                $map[$digits] = (int) $row['id'];
            }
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

    /** @return array<string, int> */
    private function fetchAccountantsMap(PDO $pdo, array $values, int $tenantId): array
    {
        $values = array_values(array_unique(array_filter(array_map(static fn (mixed $value): string => trim((string) $value), $values))));
        if ($values === []) {
            return [];
        }
        $in = implode(',', array_fill(0, count($values), '?'));
        $lower = array_map('mb_strtolower', $values);
        $stmt = $pdo->prepare("SELECT id, name, document, external_code FROM accountants WHERE tenant_id = ? AND deleted_at IS NULL AND (LOWER(name) IN ({$in}) OR document IN ({$in}) OR external_code IN ({$in}))");
        $stmt->execute([$tenantId, ...$lower, ...$values, ...$values]);
        $map = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $map[mb_strtolower((string) $row['name'])] = (int) $row['id'];
            $map[preg_replace('/\D/', '', (string) $row['document'])] = (int) $row['id'];
            if (trim((string) $row['external_code']) !== '') {
                $map['code:' . trim((string) $row['external_code'])] = (int) $row['id'];
            }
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

    private function syncContributionTypeIds(PDO $pdo, int $tenantId, int $companyId, array $ids): void
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
        if ($ids === []) {
            return;
        }
        $pdo->prepare('DELETE FROM company_contribution_types WHERE tenant_id = :tenant_id AND company_id = :company_id')
            ->execute(['tenant_id' => $tenantId, 'company_id' => $companyId]);
        $stmt = $pdo->prepare('INSERT INTO company_contribution_types (tenant_id, company_id, contribution_type_id, status) VALUES (:tenant_id, :company_id, :type_id, 1)');
        foreach ($ids as $id) {
            $stmt->execute(['tenant_id' => $tenantId, 'company_id' => $companyId, 'type_id' => $id]);
        }
    }

    private function syncCompanyContributionTypes(PDO $pdo, int $tenantId, int $companyId, string $rawTypes): void
    {
        $names = $this->splitContributionTypeNames($rawTypes);
        if ($names === []) {
            return;
        }
        $typeMap = $this->fetchContributionTypesMap($pdo, $names, $tenantId);
        $ids = [];
        foreach ($names as $name) {
            $id = $typeMap[mb_strtolower($name)] ?? (ctype_digit($name) ? ($typeMap[$name] ?? null) : null);
            if ($id !== null) {
                $ids[] = $id;
            }
        }
        $ids = array_values(array_unique($ids));
        if ($ids === []) {
            return;
        }

        $pdo->prepare('DELETE FROM company_contribution_types WHERE tenant_id = :tenant_id AND company_id = :company_id')
            ->execute(['tenant_id' => $tenantId, 'company_id' => $companyId]);
        $stmt = $pdo->prepare('INSERT INTO company_contribution_types (tenant_id, company_id, contribution_type_id, status) VALUES (:tenant_id, :company_id, :type_id, 1)');
        foreach ($ids as $id) {
            $stmt->execute(['tenant_id' => $tenantId, 'company_id' => $companyId, 'type_id' => $id]);
        }
    }

    /** @return list<string> */
    private function splitContributionTypeNames(string $rawTypes): array
    {
        return array_values(array_filter(array_map(
            static fn (string $value): string => trim($value),
            preg_split('/[|,;]/', $rawTypes) ?: []
        )));
    }

    private function boolInt(mixed $value): int
    {
        $text = mb_strtolower(trim((string) $value));
        return in_array($text, ['1', 'sim', 's', 'yes', 'true', 'ativo', 'ativa'], true) ? 1 : 0;
    }

    private function statusInt(mixed $value): int
    {
        $text = mb_strtolower(trim((string) $value));
        if (in_array($text, ['0', 'n', 'nao', 'não', 'inativo', 'inativa', 'false'], true)) {
            return 0;
        }
        return 1;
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

    private function csvDate(mixed $value, bool $preferMonthFirst = false): ?string
    {
        $text = trim((string) $value);
        if ($text === '') {
            return null;
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $text)) {
            return $text;
        }
        if (preg_match('/^(\d{1,2})\/(\d{1,2})\/(\d{4})$/', $text, $m)) {
            $first = (int) $m[1];
            $second = (int) $m[2];
            $day = $preferMonthFirst && $first <= 12 ? $second : $first;
            $month = $preferMonthFirst && $first <= 12 ? $first : $second;
            if ($month > 12 && $second <= 12) {
                $day = $month;
                $month = $second;
            }
            return checkdate($month, $day, (int) $m[3])
                ? sprintf('%04d-%02d-%02d', (int) $m[3], $month, $day)
                : null;
        }
        if (preg_match('/^(\d{1,2})-(\d{1,2})-(\d{4})$/', $text, $m)) {
            $first = (int) $m[1];
            $second = (int) $m[2];
            $day = $preferMonthFirst && $first <= 12 ? $second : $first;
            $month = $preferMonthFirst && $first <= 12 ? $first : $second;
            if ($month > 12 && $second <= 12) {
                $day = $month;
                $month = $second;
            }
            return checkdate($month, $day, (int) $m[3])
                ? sprintf('%04d-%02d-%02d', (int) $m[3], $month, $day)
                : null;
        }
        // Excel serial date (days since 1899-12-30, adjusted for the 1900 leap year bug)
        if (ctype_digit($text) && (int) $text > 10000) {
            try {
                $date = new \DateTime('1899-12-30');
                $date->modify('+' . ((int) $text) . ' days');
                return $date->format('Y-m-d');
            } catch (\Exception) {
                return null;
            }
        }
        return null;
    }

    private function nextExternalCode(PDO $pdo, int $tenantId): string
    {
        $stmt = $pdo->prepare(
            "SELECT MAX(CAST(external_code AS UNSIGNED))
             FROM companies
             WHERE tenant_id = :tenant_id
               AND external_code REGEXP '^[0-9]+$'"
        );
        $stmt->execute(['tenant_id' => $tenantId]);
        return (string) (((int) $stmt->fetchColumn()) + 1);
    }
}
