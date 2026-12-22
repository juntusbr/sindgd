<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use App\Security\CredentialService;
use App\Services\PublicPortalNotFoundDocumentResolver;
use App\Support\Cnpj;
use PDO;

final class PublicBoletoPortalRepository
{
    public const CURRENT_EXERCISE_YEAR_MIN = 1990;
    public const CURRENT_EXERCISE_YEAR_MAX = 2100;

    /**
     * Ano do exercício vigente, ou null para limpar.
     * Valor vazio é válido e limpa a configuração. Fora de 1990–2100 é inválido.
     *
     * @return array{valid:bool,year:?int,message:string}
     */
    public static function parseCurrentExerciseYear(mixed $value): array
    {
        $invalid = [
            'valid' => false,
            'year' => null,
            'message' => 'Informe um exercício vigente entre 1990 e 2100, ou deixe em branco para listar todos os anos.',
        ];

        if ($value === null || $value === false) {
            return ['valid' => true, 'year' => null, 'message' => ''];
        }

        if (is_string($value)) {
            $value = trim($value);
            if ($value === '') {
                return ['valid' => true, 'year' => null, 'message' => ''];
            }
            if (!preg_match('/^\d{4}$/', $value)) {
                return $invalid;
            }
            $year = (int) $value;
        } elseif (is_int($value)) {
            $year = $value;
        } else {
            return $invalid;
        }

        if ($year < self::CURRENT_EXERCISE_YEAR_MIN || $year > self::CURRENT_EXERCISE_YEAR_MAX) {
            return $invalid;
        }

        return ['valid' => true, 'year' => $year, 'message' => ''];
    }

    /** @return array<string, mixed> */
    public function settings(int $tenantId): array
    {
        $yearSelect = $this->hasCurrentExerciseYearColumn() ? ', current_exercise_year' : '';
        $stmt = Database::getInstance()->getConnection()->prepare(
            'SELECT enabled, captcha_enabled, anti_bot_provider, anti_bot_provider_id, privacy_link_enabled,
                    contact_email_mode, show_address, show_phone, show_mobile' . $yearSelect . '
             FROM tenant_public_boleto_portal_settings
             WHERE tenant_id = :tenant_id
             LIMIT 1'
        );
        $stmt->execute(['tenant_id' => $tenantId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        $parsedYear = self::parseCurrentExerciseYear(is_array($row) ? ($row['current_exercise_year'] ?? null) : null);

        return [
            'enabled' => (int) ($row['enabled'] ?? 0),
            'captcha_enabled' => (int) ($row['captcha_enabled'] ?? 1),
            'anti_bot_provider' => (string) (($row['anti_bot_provider'] ?? '') ?: ((int) ($row['captcha_enabled'] ?? 1) === 1 ? 'global' : 'none')),
            'anti_bot_provider_id' => isset($row['anti_bot_provider_id']) ? (int) $row['anti_bot_provider_id'] : null,
            'privacy_link_enabled' => (int) ($row['privacy_link_enabled'] ?? 0),
            'contact_email_mode' => in_array((string) ($row['contact_email_mode'] ?? ''), ['none', 'institutional', 'contribution', 'both'], true)
                ? (string) $row['contact_email_mode']
                : 'contribution',
            'show_address' => (int) ($row['show_address'] ?? 0),
            'show_phone' => (int) ($row['show_phone'] ?? 0),
            'show_mobile' => (int) ($row['show_mobile'] ?? 0),
            'current_exercise_year' => $parsedYear['valid'] ? $parsedYear['year'] : null,
        ];
    }

    /** @return list<array<string, mixed>> */
    public function contributionTypesForMaster(int $tenantId): array
    {
        $stmt = Database::getInstance()->getConnection()->prepare(
            'SELECT contribution_types.id,
                    contribution_types.description,
                    contribution_types.status,
                    COALESCE(tenant_public_boleto_portal_types.status, 0) AS published,
                    CASE
                        WHEN MAX(CASE WHEN boletos.bank_registration_method = "caixa_sitcs" THEN 1 ELSE 0 END) = 1
                             OR COALESCE(bank_accounts.caixa_sitcs_enabled, 0) = 1
                        THEN "guide"
                        ELSE "boleto"
                    END AS display_kind,
                    COUNT(boletos.id) AS boletos_count
             FROM contribution_types
             LEFT JOIN bank_accounts ON bank_accounts.id = contribution_types.bank_account_id
                AND bank_accounts.tenant_id = contribution_types.tenant_id
             LEFT JOIN boletos ON boletos.contribution_type_id = contribution_types.id
                AND boletos.tenant_id = contribution_types.tenant_id
                AND boletos.deleted_at IS NULL
                AND boletos.status IN ("open", "partial", "paid")
             LEFT JOIN tenant_public_boleto_portal_types
                ON tenant_public_boleto_portal_types.tenant_id = contribution_types.tenant_id
               AND tenant_public_boleto_portal_types.contribution_type_id = contribution_types.id
             WHERE contribution_types.tenant_id = :tenant_id
               AND contribution_types.status = 1
             GROUP BY contribution_types.id, contribution_types.description, contribution_types.status,
                      tenant_public_boleto_portal_types.status, bank_accounts.caixa_sitcs_enabled
             ORDER BY contribution_types.description ASC'
        );
        $stmt->execute(['tenant_id' => $tenantId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /** @param list<int> $typeIds */
    public function saveSettings(int $tenantId, bool $enabled, bool $captchaEnabled, bool $privacyLinkEnabled, array $typeIds, string $antiBotProvider = 'global', ?int $antiBotProviderId = null, ?int $currentExerciseYear = null): void
    {
        $pdo = Database::getInstance()->getConnection();
        $validIds = $this->validContributionTypeIds($tenantId, $typeIds);
        $antiBotProvider = in_array($antiBotProvider, ['global', 'none', 'simple', 'recaptcha', 'turnstile'], true)
            ? $antiBotProvider
            : 'global';
        if ($antiBotProviderId !== null && $antiBotProviderId <= 0) {
            $antiBotProviderId = null;
        }
        if ($antiBotProviderId !== null) {
            $antiBotProvider = 'global';
        }

        $this->assertCurrentExerciseYearCanBeStored($currentExerciseYear);

        $yearColumn = '';
        $yearValue = '';
        $yearUpdate = '';
        $params = [
            'tenant_id' => $tenantId,
            'enabled' => $enabled ? 1 : 0,
            'captcha_enabled' => $captchaEnabled ? 1 : 0,
            'anti_bot_provider' => $antiBotProvider,
            'anti_bot_provider_id' => $antiBotProviderId,
            'privacy_link_enabled' => $privacyLinkEnabled ? 1 : 0,
        ];
        if ($this->hasCurrentExerciseYearColumn()) {
            $yearColumn = ', current_exercise_year';
            $yearValue = ', :current_exercise_year';
            $yearUpdate = ',
                    current_exercise_year = VALUES(current_exercise_year)';
            $params['current_exercise_year'] = $currentExerciseYear;
        }

        $pdo->beginTransaction();
        try {
            $pdo->prepare(
                'INSERT INTO tenant_public_boleto_portal_settings (tenant_id, enabled, captcha_enabled, anti_bot_provider, anti_bot_provider_id, privacy_link_enabled' . $yearColumn . ')
                 VALUES (:tenant_id, :enabled, :captcha_enabled, :anti_bot_provider, :anti_bot_provider_id, :privacy_link_enabled' . $yearValue . ')
                 ON DUPLICATE KEY UPDATE
                    enabled = VALUES(enabled),
                    captcha_enabled = VALUES(captcha_enabled),
                    anti_bot_provider = VALUES(anti_bot_provider),
                    anti_bot_provider_id = VALUES(anti_bot_provider_id),
                    privacy_link_enabled = VALUES(privacy_link_enabled)' . $yearUpdate
            )->execute($params);

            $pdo->prepare(
                'UPDATE tenant_public_boleto_portal_types
                 SET status = 0
                 WHERE tenant_id = :tenant_id'
            )->execute(['tenant_id' => $tenantId]);

            if ($validIds !== []) {
                $insert = $pdo->prepare(
                    'INSERT INTO tenant_public_boleto_portal_types (tenant_id, contribution_type_id, status)
                     VALUES (:tenant_id, :contribution_type_id, 1)
                     ON DUPLICATE KEY UPDATE status = VALUES(status)'
                );

                foreach ($validIds as $typeId) {
                    $insert->execute([
                        'tenant_id' => $tenantId,
                        'contribution_type_id' => $typeId,
                    ]);
                }
            }

            $pdo->commit();
        } catch (\Throwable $exception) {
            $pdo->rollBack();
            throw $exception;
        }
    }

    public function saveContactVisibility(
        int $tenantId,
        string $contactEmailMode,
        bool $showAddress,
        bool $showPhone,
        bool $showMobile,
        ?int $currentExerciseYear = null
    ): void {
        $contactEmailMode = in_array($contactEmailMode, ['none', 'institutional', 'contribution', 'both'], true)
            ? $contactEmailMode
            : 'contribution';

        $this->assertCurrentExerciseYearCanBeStored($currentExerciseYear);

        $yearColumn = '';
        $yearValue = '';
        $yearUpdate = '';
        $params = [
            'tenant_id' => $tenantId,
            'contact_email_mode' => $contactEmailMode,
            'show_address' => $showAddress ? 1 : 0,
            'show_phone' => $showPhone ? 1 : 0,
            'show_mobile' => $showMobile ? 1 : 0,
        ];
        if ($this->hasCurrentExerciseYearColumn()) {
            $yearColumn = ', current_exercise_year';
            $yearValue = ', :current_exercise_year';
            $yearUpdate = ',
                current_exercise_year = VALUES(current_exercise_year)';
            $params['current_exercise_year'] = $currentExerciseYear;
        }

        Database::getInstance()->getConnection()->prepare(
            'INSERT INTO tenant_public_boleto_portal_settings
                (tenant_id, enabled, captcha_enabled, privacy_link_enabled, contact_email_mode, show_address, show_phone, show_mobile' . $yearColumn . ')
             VALUES
                (:tenant_id, 0, 1, 0, :contact_email_mode, :show_address, :show_phone, :show_mobile' . $yearValue . ')
             ON DUPLICATE KEY UPDATE
                contact_email_mode = VALUES(contact_email_mode),
                show_address = VALUES(show_address),
                show_phone = VALUES(show_phone),
                show_mobile = VALUES(show_mobile)' . $yearUpdate
        )->execute($params);
    }

    /** @return array<string, mixed>|null */
    public function tenantBySlug(string $slug): ?array
    {
        $stmt = Database::getInstance()->getConnection()->prepare(
            'SELECT id, name, nome_fantasia, cnpj, logo, logo_report, logo_boleto,
                    subdominio, email, contribution_email, city, state, site,
                    phone, fax, address, address_number, address_complement, district, zip_code
             FROM tenants
             WHERE subdominio = :subdominio
               AND status = 1
             LIMIT 1'
        );
        $stmt->execute(['subdominio' => $slug]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? $row : null;
    }

    /** @return array{status:string,company:array<string,mixed>|null,message:string} */
    public function findCompanyByDocument(int $tenantId, string $document): array
    {
        $stmt = Database::getInstance()->getConnection()->prepare(
            'SELECT companies.id, companies.razao_social, companies.cnpj,
                    cities.name AS city_name, cities.uf AS city_uf,
                    accountants.name AS accountant_name
             FROM companies
             LEFT JOIN cities ON cities.id = companies.city_id
                AND cities.tenant_id = companies.tenant_id
             LEFT JOIN accountants ON accountants.id = companies.id_contador
                AND accountants.tenant_id = companies.tenant_id
                AND accountants.deleted_at IS NULL
             WHERE companies.tenant_id = :tenant_id
               AND REPLACE(REPLACE(REPLACE(REPLACE(UPPER(companies.cnpj), ".", ""), "/", ""), "-", ""), " ", "") = :cnpj
               AND companies.deleted_at IS NULL
             LIMIT 2'
        );
        $stmt->execute([
            'tenant_id' => $tenantId,
            'cnpj' => $document,
        ]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        if (count($rows) > 1) {
            return [
                'status' => 'duplicate',
                'company' => null,
                'message' => 'Não foi possível consultar automaticamente. Entre em contato com o sindicato.',
            ];
        }

        if ($rows === []) {
            return [
                'status' => 'not_found',
                'company' => null,
                'message' => 'Não encontramos cobranças disponíveis para os dados informados.',
            ];
        }

        return [
            'status' => 'found',
            'company' => $rows[0],
            'message' => 'Contribuinte localizado.',
        ];
    }

    /** @return list<int> */
    public function availableExerciseYears(int $tenantId): array
    {
        $stmt = Database::getInstance()->getConnection()->prepare(
            'SELECT DISTINCT boletos.exercise_year
             FROM boletos
             INNER JOIN tenant_public_boleto_portal_types
                 ON tenant_public_boleto_portal_types.contribution_type_id = boletos.contribution_type_id
                AND tenant_public_boleto_portal_types.tenant_id = boletos.tenant_id
             WHERE boletos.tenant_id = :tenant_id
               AND tenant_public_boleto_portal_types.status = 1
               AND boletos.deleted_at IS NULL
               AND boletos.status NOT IN (\'cancelled\', \'voided\')
             ORDER BY boletos.exercise_year DESC'
        );
        $stmt->execute(['tenant_id' => $tenantId]);

        return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN) ?: []);
    }

    /** @return list<int> */
    public function publishedTypeIds(int $tenantId): array
    {
        $stmt = Database::getInstance()->getConnection()->prepare(
            'SELECT contribution_type_id
             FROM tenant_public_boleto_portal_types
             WHERE tenant_id = :tenant_id
               AND status = 1'
        );
        $stmt->execute(['tenant_id' => $tenantId]);

        return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN) ?: []);
    }

    /**
     * @param list<int> $publishedTypeIds
     * @return list<array<string, mixed>>
     */
    public function boletosForCompany(int $tenantId, int $companyId, array $publishedTypeIds, ?int $exerciseYear = null): array
    {
        if ($publishedTypeIds === []) {
            return [];
        }

        $params = [
            'tenant_id' => $tenantId,
            'company_id' => $companyId,
        ];
        $placeholders = [];
        foreach ($publishedTypeIds as $index => $typeId) {
            $key = 'type_' . $index;
            $placeholders[] = ':' . $key;
            $params[$key] = $typeId;
        }

        $yearClause = '';
        if ($exerciseYear !== null) {
            $yearClause = ' AND boletos.exercise_year = :exercise_year';
            $params['exercise_year'] = $exerciseYear;
        }

        $stmt = Database::getInstance()->getConnection()->prepare(
            'SELECT boletos.id, boletos.protocol, boletos.contribution_type_id,
                    contribution_types.description AS contribution_type_description,
                    boletos.exercise_year, boletos.due_date, boletos.amount_original,
                    boletos.amount_paid, boletos.total_due_amount, boletos.status,
                    boletos.bank_registration_method, boletos.paid_at
             FROM boletos
             INNER JOIN contribution_types ON contribution_types.id = boletos.contribution_type_id
                AND contribution_types.tenant_id = boletos.tenant_id
             WHERE boletos.tenant_id = :tenant_id
               AND boletos.company_id = :company_id
               AND boletos.contribution_type_id IN (' . implode(',', $placeholders) . ')
               AND boletos.deleted_at IS NULL
               AND boletos.status IN ("open", "partial", "paid")
               ' . $yearClause . '
             ORDER BY boletos.exercise_year DESC, boletos.due_date DESC, boletos.id DESC'
        );
        $stmt->execute($params);

        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /**
     * Estatísticas de consultas públicas por CNPJ (sem expor documento completo).
     *
     * @return array{
     *     period_days:int,
     *     since:string,
     *     summary:array<string, int>,
     *     by_day:array<int, array{day:string, searches:int, distinct_documents:int}>,
     *     recent:array<int, array<string, mixed>>
     * }
     */
    public function usageReport(int $tenantId, int $days = 30, int $recentLimit = 40): array
    {
        $days = max(1, min(365, $days));
        $recentLimit = max(1, min(100, $recentLimit));
        $since = (new \DateTimeImmutable('today'))->modify(sprintf('-%d days', $days - 1))->format('Y-m-d 00:00:00');

        $pdo = Database::getInstance()->getConnection();
        $baseWhere = 'tenant_id = :tenant_id AND action = "search" AND created_at >= :since';
        $params = ['tenant_id' => $tenantId, 'since' => $since];

        $summaryStmt = $pdo->prepare(
            'SELECT
                COUNT(*) AS total_searches,
                COUNT(DISTINCT CASE WHEN document_hash IS NOT NULL AND document_hash <> "" THEN document_hash END) AS distinct_documents,
                SUM(CASE WHEN status_code = 200 AND result_count > 0 THEN 1 ELSE 0 END) AS with_charges,
                SUM(CASE WHEN status_code = 200 AND result_count = 0 THEN 1 ELSE 0 END) AS without_charges,
                SUM(CASE WHEN status_code = 404 THEN 1 ELSE 0 END) AS not_found,
                SUM(CASE WHEN status_code = 409 THEN 1 ELSE 0 END) AS duplicate_document,
                SUM(CASE WHEN status_code NOT IN (200, 404, 409) THEN 1 ELSE 0 END) AS other
             FROM public_boleto_portal_access_logs
             WHERE ' . $baseWhere
        );
        $summaryStmt->execute($params);
        $summaryRow = $summaryStmt->fetch(PDO::FETCH_ASSOC) ?: [];

        $byDayStmt = $pdo->prepare(
            'SELECT DATE(created_at) AS day,
                    COUNT(*) AS searches,
                    COUNT(DISTINCT CASE WHEN document_hash IS NOT NULL AND document_hash <> "" THEN document_hash END) AS distinct_documents
             FROM public_boleto_portal_access_logs
             WHERE ' . $baseWhere . '
             GROUP BY DATE(created_at)
             ORDER BY day ASC'
        );
        $byDayStmt->execute($params);
        $byDay = [];
        foreach ($byDayStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $byDay[] = [
                'day' => (string) ($row['day'] ?? ''),
                'searches' => (int) ($row['searches'] ?? 0),
                'distinct_documents' => (int) ($row['distinct_documents'] ?? 0),
            ];
        }

        $recentStmt = $pdo->prepare(
            'SELECT created_at, document_masked, status_code, result_count, message
             FROM public_boleto_portal_access_logs
             WHERE ' . $baseWhere . '
             ORDER BY id DESC
             LIMIT ' . $recentLimit
        );
        $recentStmt->execute($params);
        $recent = [];
        foreach ($recentStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $statusCode = (int) ($row['status_code'] ?? 0);
            $resultCount = (int) ($row['result_count'] ?? 0);
            $recent[] = [
                'created_at' => (string) ($row['created_at'] ?? ''),
                'document_masked' => (string) ($row['document_masked'] ?? ''),
                'status_code' => $statusCode,
                'result_count' => $resultCount,
                'outcome' => $this->usageOutcomeKey($statusCode, $resultCount),
                'message' => (string) ($row['message'] ?? ''),
            ];
        }

        return [
            'period_days' => $days,
            'since' => $since,
            'summary' => [
                'total_searches' => (int) ($summaryRow['total_searches'] ?? 0),
                'distinct_documents' => (int) ($summaryRow['distinct_documents'] ?? 0),
                'with_charges' => (int) ($summaryRow['with_charges'] ?? 0),
                'without_charges' => (int) ($summaryRow['without_charges'] ?? 0),
                'not_found' => (int) ($summaryRow['not_found'] ?? 0),
                'duplicate_document' => (int) ($summaryRow['duplicate_document'] ?? 0),
                'other' => (int) ($summaryRow['other'] ?? 0),
            ],
            'by_day' => $byDay,
            'recent' => $recent,
        ];
    }

    private function usageOutcomeKey(int $statusCode, int $resultCount): string
    {
        if ($statusCode === 200 && $resultCount > 0) {
            return 'with_charges';
        }
        if ($statusCode === 200) {
            return 'without_charges';
        }
        if ($statusCode === 404) {
            return 'not_found';
        }
        if ($statusCode === 409) {
            return 'duplicate_document';
        }
        if ($statusCode === 422) {
            return 'invalid_document';
        }
        if ($statusCode === 429) {
            return 'rate_limited';
        }

        return 'other';
    }

    public function countRecentRequests(int $tenantId, string $ipHash, ?string $documentHash): int
    {
        $documentClause = $documentHash === null ? 'document_hash IS NULL' : 'document_hash = :document_hash';
        $params = [
            'tenant_id' => $tenantId,
            'ip_hash' => $ipHash,
        ];
        if ($documentHash !== null) {
            $params['document_hash'] = $documentHash;
        }

        $stmt = Database::getInstance()->getConnection()->prepare(
            'SELECT COUNT(*)
             FROM public_boleto_portal_access_logs
             WHERE tenant_id = :tenant_id
               AND ip_hash = :ip_hash
               AND ' . $documentClause . '
               AND created_at >= DATE_SUB(NOW(), INTERVAL 60 SECOND)'
        );
        $stmt->execute($params);

        return (int) $stmt->fetchColumn();
    }

    public const NOT_FOUND_PRINT_MAX_ROWS = 2000;

    /**
     * @return array{
     *     period_days:int,
     *     since:string,
     *     migration_applied:bool,
     *     summary:array{total_attempts:int,distinct_documents:int,with_full_document:int,without_full_document:int},
     *     rows:array<int, array{cnpj:string,cnpj_full:bool,masked:string,attempts:int,first_seen:string,last_seen:string}>,
     *     truncated:bool,
     *     total_matching:int
     * }
     */
    public function notFoundDocumentsForPrint(int $tenantId, int $days = 30, int $limit = self::NOT_FOUND_PRINT_MAX_ROWS): array
    {
        $days = max(1, min(365, $days));
        $limit = max(1, min(self::NOT_FOUND_PRINT_MAX_ROWS, $limit));
        $since = (new \DateTimeImmutable('today'))->modify(sprintf('-%d days', $days - 1))->format('Y-m-d 00:00:00');
        $migrationApplied = $this->hasDocumentEncColumn();

        $pdo = Database::getInstance()->getConnection();
        $params = ['tenant_id' => $tenantId, 'since' => $since];

        $countStmt = $pdo->prepare(
            'SELECT
                COUNT(*) AS total_attempts,
                COUNT(DISTINCT CASE WHEN document_hash IS NOT NULL AND document_hash <> "" THEN document_hash END) AS distinct_documents
             FROM public_boleto_portal_access_logs
             WHERE tenant_id = :tenant_id AND action = "search" AND status_code = 404 AND created_at >= :since'
        );
        $countStmt->execute($params);
        $countRow = $countStmt->fetch(PDO::FETCH_ASSOC) ?: [];
        $totalMatching = (int) ($countRow['distinct_documents'] ?? 0);
        $allAttempts = (int) ($countRow['total_attempts'] ?? 0);

        $encSelect = $migrationApplied
            ? "SUBSTRING_INDEX(GROUP_CONCAT(document_enc ORDER BY id DESC SEPARATOR '\x1e'), '\x1e', 1) AS document_enc"
            : 'NULL AS document_enc';

        $listStmt = $pdo->prepare(
            'SELECT document_hash,
                    MAX(document_masked) AS document_masked,
                    MIN(created_at) AS first_seen,
                    MAX(created_at) AS last_seen,
                    COUNT(*) AS attempts,
                    ' . $encSelect . '
             FROM public_boleto_portal_access_logs
             WHERE tenant_id = :tenant_id AND action = "search" AND status_code = 404 AND created_at >= :since
             GROUP BY document_hash
             ORDER BY last_seen DESC
             LIMIT ' . $limit
        );
        $listStmt->execute($params);

        $resolver = new PublicPortalNotFoundDocumentResolver();
        $rows = [];
        $withFull = 0;
        $withoutFull = 0;
        foreach ($listStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $attempts = (int) ($row['attempts'] ?? 0);
            $masked = (string) ($row['document_masked'] ?? '');
            $documentHash = (string) ($row['document_hash'] ?? '');
            $enc = trim((string) ($row['document_enc'] ?? ''));
            $encOrNull = $enc !== '' ? $enc : null;

            $normalized = $resolver->resolve(
                $encOrNull,
                $documentHash !== '' ? $documentHash : null,
                $masked
            );

            $cnpjFull = $normalized !== null;
            $cnpj = $cnpjFull ? Cnpj::format($normalized) : $masked;

            if ($cnpjFull) {
                $withFull++;
                if ($encOrNull === null && $documentHash !== '' && $migrationApplied && $normalized !== null) {
                    $this->persistDocumentEncForHash($tenantId, $documentHash, $normalized);
                }
            } else {
                $withoutFull++;
            }

            $rows[] = [
                'cnpj' => $cnpj,
                'cnpj_full' => $cnpjFull,
                'masked' => $masked,
                'attempts' => $attempts,
                'first_seen' => (string) ($row['first_seen'] ?? ''),
                'last_seen' => (string) ($row['last_seen'] ?? ''),
            ];
        }

        return [
            'period_days' => $days,
            'since' => $since,
            'migration_applied' => $migrationApplied,
            'summary' => [
                'total_attempts' => $allAttempts,
                'distinct_documents' => $totalMatching,
                'distinct_on_page' => count($rows),
                'with_full_document' => $withFull,
                'without_full_document' => $withoutFull,
            ],
            'rows' => $rows,
            'truncated' => $totalMatching > count($rows),
            'total_matching' => $totalMatching,
        ];
    }

    public function logAccess(
        int $tenantId,
        string $ipHash,
        ?string $documentHash,
        ?string $documentMasked,
        int $statusCode,
        string $message,
        int $resultCount = 0,
        ?string $documentNormalized = null
    ): void {
        $documentEnc = null;
        if (
            $statusCode === 404
            && $this->hasDocumentEncColumn()
            && $documentNormalized !== null
            && $documentNormalized !== ''
            && Cnpj::validate($documentNormalized)
        ) {
            $documentEnc = (new CredentialService())->encrypt(Cnpj::normalize($documentNormalized));
        }

        if ($this->hasDocumentEncColumn()) {
            $stmt = Database::getInstance()->getConnection()->prepare(
                'INSERT INTO public_boleto_portal_access_logs
                    (tenant_id, ip_hash, document_hash, document_masked, document_enc, action, status_code, message, result_count)
                 VALUES
                    (:tenant_id, :ip_hash, :document_hash, :document_masked, :document_enc, "search", :status_code, :message, :result_count)'
            );
            $stmt->execute([
                'tenant_id' => $tenantId,
                'ip_hash' => $ipHash,
                'document_hash' => $documentHash,
                'document_masked' => $documentMasked,
                'document_enc' => $documentEnc,
                'status_code' => $statusCode,
                'message' => mb_substr($message, 0, 255),
                'result_count' => $resultCount,
            ]);

            return;
        }

        $stmt = Database::getInstance()->getConnection()->prepare(
            'INSERT INTO public_boleto_portal_access_logs
                (tenant_id, ip_hash, document_hash, document_masked, action, status_code, message, result_count)
             VALUES
                (:tenant_id, :ip_hash, :document_hash, :document_masked, "search", :status_code, :message, :result_count)'
        );
        $stmt->execute([
            'tenant_id' => $tenantId,
            'ip_hash' => $ipHash,
            'document_hash' => $documentHash,
            'document_masked' => $documentMasked,
            'status_code' => $statusCode,
            'message' => mb_substr($message, 0, 255),
            'result_count' => $resultCount,
        ]);
    }

    public function persistDocumentEncForHash(int $tenantId, string $documentHash, string $documentNormalized): void
    {
        if (!$this->hasDocumentEncColumn() || $documentHash === '' || !Cnpj::validate($documentNormalized)) {
            return;
        }

        $documentEnc = (new CredentialService())->encrypt(Cnpj::normalize($documentNormalized));
        $stmt = Database::getInstance()->getConnection()->prepare(
            'UPDATE public_boleto_portal_access_logs
             SET document_enc = :document_enc
             WHERE tenant_id = :tenant_id
               AND document_hash = :document_hash
               AND status_code = 404
               AND (document_enc IS NULL OR document_enc = "")'
        );
        $stmt->execute([
            'document_enc' => $documentEnc,
            'tenant_id' => $tenantId,
            'document_hash' => $documentHash,
        ]);
    }

    private function hasDocumentEncColumn(): bool
    {
        $statement = Database::getInstance()->getConnection()->query(
            "SHOW COLUMNS FROM public_boleto_portal_access_logs LIKE 'document_enc'"
        );

        return $statement !== false && is_array($statement->fetch(PDO::FETCH_ASSOC));
    }

    private function hasCurrentExerciseYearColumn(): bool
    {
        static $hasColumn = null;
        if (is_bool($hasColumn)) {
            return $hasColumn;
        }

        $statement = Database::getInstance()->getConnection()->query(
            "SHOW COLUMNS FROM tenant_public_boleto_portal_settings LIKE 'current_exercise_year'"
        );
        $hasColumn = $statement !== false && is_array($statement->fetch(PDO::FETCH_ASSOC));

        return $hasColumn;
    }

    private function assertCurrentExerciseYearCanBeStored(?int $currentExerciseYear): void
    {
        if ($currentExerciseYear !== null && !$this->hasCurrentExerciseYearColumn()) {
            throw new \RuntimeException('Aplique a migration 137_public_boleto_portal_current_exercise_year.sql antes de salvar o exercício vigente.');
        }
    }

    /** @param list<int> $typeIds @return list<int> */
    private function validContributionTypeIds(int $tenantId, array $typeIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $typeIds), static fn (int $id): bool => $id > 0)));

        if ($ids === []) {
            return [];
        }

        $params = ['tenant_id' => $tenantId];
        $placeholders = [];
        foreach ($ids as $index => $id) {
            $key = 'id_' . $index;
            $placeholders[] = ':' . $key;
            $params[$key] = $id;
        }

        $stmt = Database::getInstance()->getConnection()->prepare(
            'SELECT id
             FROM contribution_types
             WHERE tenant_id = :tenant_id
               AND status = 1
               AND id IN (' . implode(',', $placeholders) . ')'
        );
        $stmt->execute($params);

        return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN) ?: []);
    }
}
