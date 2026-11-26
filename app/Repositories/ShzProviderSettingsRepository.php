<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use PDO;
use Throwable;

final class ShzProviderSettingsRepository
{
    /**
     * @return array<int, array<string, mixed>>
     */
    public function list(): array
    {
        $connection = Database::getInstance()->getConnection();
        $hasCertificateColumns = $this->hasPartnerCertificateColumns();
        $columns = $hasCertificateColumns
            ? 'provider, enabled, portal_url, portal_label, docs_url, certificate_mode,
               partner_certificate_path, partner_certificate_expires_at,
               partner_certificate_uploaded_at, partner_certificate_notes, updated_at'
            : 'provider, enabled, portal_url, portal_label, docs_url, updated_at';

        $statement = $connection->prepare(
            "SELECT {$columns}
             FROM provider_settings
             ORDER BY provider ASC"
        );
        $statement->execute();

        $rows = $statement->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as &$row) {
            $row = $this->sanitizeRow($row);
        }
        unset($row);

        return $rows;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function find(string $provider): ?array
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT *
             FROM provider_settings
             WHERE provider = :provider
             LIMIT 1'
        );
        $statement->execute(['provider' => $provider]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);

        return $row !== false ? $row : null;
    }

    public function update(
        string $provider,
        int $enabled,
        ?string $portalUrl,
        ?string $portalLabel,
        ?string $docsUrl,
        string $certificateMode,
        ?string $certificateNotes
    ): void {
        $connection = Database::getInstance()->getConnection();

        if ($this->hasPartnerCertificateColumns()) {
            $connection->prepare(
                'UPDATE provider_settings
                 SET enabled = :enabled,
                     portal_url = :portal_url,
                     portal_label = :portal_label,
                     docs_url = :docs_url,
                     certificate_mode = :certificate_mode,
                     partner_certificate_notes = :partner_certificate_notes
                 WHERE provider = :provider'
            )->execute([
                'enabled' => $enabled,
                'portal_url' => $portalUrl,
                'portal_label' => $portalLabel,
                'docs_url' => $docsUrl,
                'certificate_mode' => $certificateMode,
                'partner_certificate_notes' => $certificateNotes,
                'provider' => $provider,
            ]);
            return;
        }

        $connection->prepare(
            'UPDATE provider_settings
             SET enabled = :enabled,
                 portal_url = :portal_url,
                 portal_label = :portal_label,
                 docs_url = :docs_url
             WHERE provider = :provider'
        )->execute([
            'enabled' => $enabled,
            'portal_url' => $portalUrl,
            'portal_label' => $portalLabel,
            'docs_url' => $docsUrl,
            'provider' => $provider,
        ]);
    }

    public function updatePartnerCertificate(
        string $provider,
        string $relativePath,
        ?string $passwordEnc,
        ?string $expiresAt,
        int $uploadedBy
    ): void {
        Database::getInstance()->getConnection()->prepare(
            'UPDATE provider_settings
                SET certificate_mode = "partner_with_tenant_fallback",
                    partner_certificate_path = :path,
                    partner_certificate_password_enc = :password_enc,
                    partner_certificate_expires_at = :expires_at,
                    partner_certificate_uploaded_at = CURRENT_TIMESTAMP,
                    partner_certificate_uploaded_by = :uploaded_by
              WHERE provider = :provider'
        )->execute([
            'path' => $relativePath,
            'password_enc' => $passwordEnc,
            'expires_at' => $expiresAt,
            'uploaded_by' => $uploadedBy,
            'provider' => $provider,
        ]);
    }

    public function hasPartnerCertificateColumns(): bool
    {
        try {
            $statement = Database::getInstance()->getConnection()->query(
                "SHOW COLUMNS FROM provider_settings LIKE 'certificate_mode'"
            );

            return $statement !== false && $statement->fetch(PDO::FETCH_ASSOC) !== false;
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private function sanitizeRow(array $row): array
    {
        $path = (string) ($row['partner_certificate_path'] ?? '');
        $row['enabled'] = (bool) ($row['enabled'] ?? false);
        $row['certificate_mode'] = (string) ($row['certificate_mode'] ?? 'tenant');
        $row['has_partner_certificate'] = $path !== '';
        $row['partner_certificate_filename'] = $path !== '' ? basename($path) : null;
        $row['partner_certificate_expires_at'] = $row['partner_certificate_expires_at'] ?? null;
        $row['partner_certificate_uploaded_at'] = $row['partner_certificate_uploaded_at'] ?? null;
        $row['partner_certificate_notes'] = $row['partner_certificate_notes'] ?? null;
        unset($row['partner_certificate_path']);

        return $row;
    }
}
