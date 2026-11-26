<?php

declare(strict_types=1);

namespace App\Banking;

use App\Core\Database;
use PDO;
use Throwable;

final class ProviderCertificateResolver
{
    /** @param array<string, mixed> $credentials @return array<string, mixed> */
    public function applyPartnerFallback(array $credentials, string $provider): array
    {
        $settings = $this->settings($provider);
        $credentials['certificate_source'] = 'tenant';

        if (($settings['certificate_mode'] ?? 'tenant') !== 'partner_with_tenant_fallback') {
            return $credentials;
        }

        $partnerPath = trim((string) ($settings['partner_certificate_path'] ?? ''));
        if ($partnerPath === '') {
            return $credentials;
        }

        $certAbs = dirname(__DIR__, 2) . '/storage/' . ltrim($partnerPath, '/');
        $keyAbs = dirname($certAbs) . '/key.pem';

        if (!is_file($certAbs) || !is_file($keyAbs)) {
            return $credentials;
        }

        $credentials['certificate_path'] = $partnerPath;
        $credentials['certificate_password_enc'] = $settings['partner_certificate_password_enc'] ?? null;
        $credentials['certificate_expires_at'] = $settings['partner_certificate_expires_at'] ?? null;
        $credentials['certificate_source'] = 'partner';

        return $credentials;
    }

    /** @return array<string, mixed> */
    private function settings(string $provider): array
    {
        try {
            $pdo = Database::getInstance()->getConnection();
            if (!$this->hasPartnerColumns($pdo)) {
                return [];
            }

            $statement = $pdo->prepare(
                'SELECT certificate_mode,
                        partner_certificate_path,
                        partner_certificate_password_enc,
                        partner_certificate_expires_at
                   FROM provider_settings
                  WHERE provider = :provider
                  LIMIT 1'
            );
            $statement->execute(['provider' => $provider]);
            $row = $statement->fetch(PDO::FETCH_ASSOC);

            return is_array($row) ? $row : [];
        } catch (Throwable) {
            return [];
        }
    }

    private function hasPartnerColumns(PDO $pdo): bool
    {
        $statement = $pdo->query("SHOW COLUMNS FROM provider_settings LIKE 'certificate_mode'");
        return $statement !== false && $statement->fetch(PDO::FETCH_ASSOC) !== false;
    }
}
