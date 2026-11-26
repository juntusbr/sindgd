<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use App\Support\Cnpj;
use PDO;

final class PublicBoletoPortalRepository
{
    /** @return array<string, mixed> */
    public function settings(int $tenantId): array
    {
        $stmt = Database::getInstance()->getConnection()->prepare(
            'SELECT enabled, captcha_enabled, anti_bot_provider, anti_bot_provider_id, privacy_link_enabled,
                    contact_email_mode, show_address, show_phone, show_mobile
             FROM tenant_public_boleto_portal_settings
             WHERE tenant_id = :tenant_id
             LIMIT 1'
        );
        $stmt->execute(['tenant_id' => $tenantId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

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
    public function saveSettings(int $tenantId, bool $enabled, bool $captchaEnabled, bool $privacyLinkEnabled, array $typeIds, string $antiBotProvider = 'global', ?int $antiBotProviderId = null): void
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

        $pdo->beginTransaction();
        try {
            $pdo->prepare(
                'INSERT INTO tenant_public_boleto_portal_settings (tenant_id, enabled, captcha_enabled, anti_bot_provider, anti_bot_provider_id, privacy_link_enabled)
                 VALUES (:tenant_id, :enabled, :captcha_enabled, :anti_bot_provider, :anti_bot_provider_id, :privacy_link_enabled)
                 ON DUPLICATE KEY UPDATE
                    enabled = VALUES(enabled),
                    captcha_enabled = VALUES(captcha_enabled),
                    anti_bot_provider = VALUES(anti_bot_provider),
                    anti_bot_provider_id = VALUES(anti_bot_provider_id),
                    privacy_link_enabled = VALUES(privacy_link_enabled)'
            )->execute([
                'tenant_id' => $tenantId,
                'enabled' => $enabled ? 1 : 0,
                'captcha_enabled' => $captchaEnabled ? 1 : 0,
                'anti_bot_provider' => $antiBotProvider,
                'anti_bot_provider_id' => $antiBotProviderId,
                'privacy_link_enabled' => $privacyLinkEnabled ? 1 : 0,
            ]);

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
        bool $showMobile
    ): void {
        $contactEmailMode = in_array($contactEmailMode, ['none', 'institutional', 'contribution', 'both'], true)
            ? $contactEmailMode
            : 'contribution';

        Database::getInstance()->getConnection()->prepare(
            'INSERT INTO tenant_public_boleto_portal_settings
                (tenant_id, enabled, captcha_enabled, privacy_link_enabled, contact_email_mode, show_address, show_phone, show_mobile)
             VALUES
                (:tenant_id, 0, 1, 0, :contact_email_mode, :show_address, :show_phone, :show_mobile)
             ON DUPLICATE KEY UPDATE
                contact_email_mode = VALUES(contact_email_mode),
                show_address = VALUES(show_address),
                show_phone = VALUES(show_phone),
                show_mobile = VALUES(show_mobile)'
        )->execute([
            'tenant_id' => $tenantId,
            'contact_email_mode' => $contactEmailMode,
            'show_address' => $showAddress ? 1 : 0,
            'show_phone' => $showPhone ? 1 : 0,
            'show_mobile' => $showMobile ? 1 : 0,
        ]);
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

    public function logAccess(int $tenantId, string $ipHash, ?string $documentHash, ?string $documentMasked, int $statusCode, string $message, int $resultCount = 0): void
    {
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
