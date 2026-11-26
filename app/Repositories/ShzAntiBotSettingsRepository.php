<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use App\Security\CredentialService;
use PDO;

final class ShzAntiBotSettingsRepository
{
    /** @return array<string, mixed> */
    public function settings(bool $includeSecret = false): array
    {
        $row = $this->fetchSettings();
        if ($row === null) {
            return $this->defaults();
        }

        $defaultProviderId = isset($row['default_provider_id']) ? (int) $row['default_provider_id'] : 0;
        $providerRow = $defaultProviderId > 0 ? $this->findProvider($defaultProviderId, $includeSecret) : null;

        if ($providerRow !== null && (int) ($providerRow['status'] ?? 0) === 1) {
            return [
                'provider' => (string) $providerRow['provider'],
                'default_provider_id' => (int) $providerRow['id'],
                'default_provider_name' => (string) $providerRow['name'],
                'site_key' => (string) ($providerRow['site_key'] ?? ''),
                'secret_configured' => (bool) ($providerRow['secret_configured'] ?? false),
                'allowed_hostnames' => $providerRow['allowed_hostnames'] ?? [],
                'fail_mode' => (string) (($providerRow['fail_mode'] ?? '') ?: 'fail_closed'),
                'enabled_surfaces' => $providerRow['enabled_surfaces'] ?? ['public_boleto_portal'],
                'settings' => is_array($providerRow['settings'] ?? null) ? $providerRow['settings'] : [],
                'updated_at' => $providerRow['updated_at'] ?? null,
            ] + ($includeSecret ? ['secret_key' => (string) ($providerRow['secret_key'] ?? '')] : []);
        }

        return [
            'provider' => (string) (($row['provider'] ?? '') ?: 'simple'),
            'default_provider_id' => null,
            'default_provider_name' => '',
            'site_key' => (string) ($row['site_key'] ?? ''),
            'secret_configured' => trim((string) ($row['secret_key_enc'] ?? '')) !== '',
            'allowed_hostnames' => $this->jsonList($row['allowed_hostnames'] ?? '[]'),
            'fail_mode' => (string) (($row['fail_mode'] ?? '') ?: 'fail_closed'),
            'enabled_surfaces' => $this->jsonList($row['enabled_surfaces'] ?? '[]') ?: ['public_boleto_portal'],
            'updated_at' => $row['updated_at'] ?? null,
        ] + ($includeSecret ? ['secret_key' => $this->decrypt((string) ($row['secret_key_enc'] ?? ''))] : []);
    }

    /** @return array{settings:array<string,mixed>,providers:list<array<string,mixed>>} */
    public function configuration(): array
    {
        return [
            'settings' => $this->settings(),
            'providers' => $this->providers(),
        ];
    }

    /** @return list<array<string, mixed>> */
    public function providers(bool $activeOnly = false): array
    {
        $sql = 'SELECT * FROM shz_antibot_providers';
        if ($activeOnly) {
            $sql .= ' WHERE status = 1';
        }
        $sql .= ' ORDER BY status DESC, provider ASC, name ASC';

        $stmt = Database::getInstance()->getConnection()->query($sql);
        $rows = $stmt !== false ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];

        return array_values(array_map(fn (array $row): array => $this->providerPayload($row, false), $rows ?: []));
    }

    /** @return array<string, mixed>|null */
    public function findProvider(int $id, bool $includeSecret = false): ?array
    {
        $stmt = Database::getInstance()->getConnection()->prepare(
            'SELECT * FROM shz_antibot_providers WHERE id = :id LIMIT 1'
        );
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? $this->providerPayload($row, $includeSecret) : null;
    }

    /** @param array<string, mixed> $values */
    public function saveGlobal(array $values): void
    {
        $provider = $this->validGlobalProvider((string) ($values['provider'] ?? 'simple'));
        $providerId = isset($values['default_provider_id']) ? (int) $values['default_provider_id'] : 0;

        if ($provider === 'configured') {
            $configured = $providerId > 0 ? $this->findProvider($providerId) : null;
            if ($configured === null || (int) ($configured['status'] ?? 0) !== 1) {
                throw new \InvalidArgumentException('Provedor configurado inválido ou inativo.');
            }
            $provider = (string) $configured['provider'];
        } else {
            $providerId = 0;
        }

        Database::getInstance()->getConnection()->prepare(
            'INSERT INTO shz_antibot_settings
                (id, provider, default_provider_id, site_key, secret_key_enc, allowed_hostnames, fail_mode, enabled_surfaces)
             VALUES
                (1, :provider, :default_provider_id, NULL, NULL, JSON_ARRAY("sindgd.shz.com.br"), "fail_closed", JSON_ARRAY("public_boleto_portal"))
             ON DUPLICATE KEY UPDATE
                provider = VALUES(provider),
                default_provider_id = VALUES(default_provider_id)'
        )->execute([
            'provider' => $provider,
            'default_provider_id' => $providerId > 0 ? $providerId : null,
        ]);
    }

    /** @param array<string, mixed> $values */
    public function saveProvider(array $values): int
    {
        $pdo = Database::getInstance()->getConnection();
        $id = isset($values['id']) ? (int) $values['id'] : 0;
        $current = $id > 0 ? $this->rawProvider($id) : null;
        $secretEnc = (string) ($current['secret_key_enc'] ?? '');
        $plainSecret = trim((string) ($values['secret_key'] ?? ''));

        if ($plainSecret !== '') {
            $secretEnc = (new CredentialService())->encrypt($plainSecret);
        }
        if (!empty($values['clear_secret'])) {
            $secretEnc = '';
        }

        $payload = [
            'name' => $this->nullIfEmpty((string) ($values['name'] ?? '')) ?? 'Provedor anti-bot',
            'provider' => $this->validExternalProvider((string) ($values['provider'] ?? 'turnstile')),
            'site_key' => $this->nullIfEmpty((string) ($values['site_key'] ?? '')),
            'secret_key_enc' => $secretEnc !== '' ? $secretEnc : null,
            'allowed_hostnames' => json_encode($this->normalizeList($values['allowed_hostnames'] ?? []), JSON_UNESCAPED_UNICODE),
            'fail_mode' => in_array((string) ($values['fail_mode'] ?? ''), ['fail_open', 'fail_closed'], true)
                ? (string) $values['fail_mode']
                : 'fail_closed',
            'enabled_surfaces' => json_encode($this->normalizeList($values['enabled_surfaces'] ?? ['public_boleto_portal']) ?: ['public_boleto_portal'], JSON_UNESCAPED_UNICODE),
            'settings_json' => json_encode($this->normalizeSettings($values['settings'] ?? []), JSON_UNESCAPED_UNICODE),
            'status' => !empty($values['status']) ? 1 : 0,
        ];

        if ($id > 0 && $current !== null) {
            $pdo->prepare(
                'UPDATE shz_antibot_providers
                 SET name = :name,
                     provider = :provider,
                     site_key = :site_key,
                     secret_key_enc = :secret_key_enc,
                     allowed_hostnames = :allowed_hostnames,
                     fail_mode = :fail_mode,
                     enabled_surfaces = :enabled_surfaces,
                     settings_json = :settings_json,
                     status = :status
                 WHERE id = :id'
            )->execute($payload + ['id' => $id]);

            return $id;
        }

        $pdo->prepare(
            'INSERT INTO shz_antibot_providers
                (name, provider, site_key, secret_key_enc, allowed_hostnames, fail_mode, enabled_surfaces, settings_json, status)
             VALUES
                (:name, :provider, :site_key, :secret_key_enc, :allowed_hostnames, :fail_mode, :enabled_surfaces, :settings_json, :status)'
        )->execute($payload);

        return (int) $pdo->lastInsertId();
    }

    public function deleteProvider(int $id): void
    {
        $pdo = Database::getInstance()->getConnection();
        $pdo->beginTransaction();
        try {
            $pdo->prepare(
                'UPDATE tenant_public_boleto_portal_settings
                 SET anti_bot_provider_id = NULL, anti_bot_provider = "global"
                 WHERE anti_bot_provider_id = :id'
            )->execute(['id' => $id]);
            $pdo->prepare(
                'UPDATE shz_antibot_settings
                 SET default_provider_id = NULL, provider = "simple"
                 WHERE default_provider_id = :id'
            )->execute(['id' => $id]);
            $pdo->prepare('DELETE FROM shz_antibot_providers WHERE id = :id')->execute(['id' => $id]);
            $pdo->commit();
        } catch (\Throwable $exception) {
            $pdo->rollBack();
            throw $exception;
        }
    }

    /** @return array<string, mixed>|null */
    private function fetchSettings(): ?array
    {
        $statement = Database::getInstance()->getConnection()->query(
            'SELECT * FROM shz_antibot_settings WHERE id = 1 LIMIT 1'
        );
        $row = $statement !== false ? $statement->fetch(PDO::FETCH_ASSOC) : false;

        return is_array($row) ? $row : null;
    }

    /** @return array<string, mixed>|null */
    private function rawProvider(int $id): ?array
    {
        $stmt = Database::getInstance()->getConnection()->prepare(
            'SELECT * FROM shz_antibot_providers WHERE id = :id LIMIT 1'
        );
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? $row : null;
    }

    /** @param array<string, mixed> $row @return array<string, mixed> */
    private function providerPayload(array $row, bool $includeSecret): array
    {
        $payload = [
            'id' => (int) ($row['id'] ?? 0),
            'name' => (string) ($row['name'] ?? ''),
            'provider' => (string) ($row['provider'] ?? 'turnstile'),
            'site_key' => (string) ($row['site_key'] ?? ''),
            'secret_configured' => trim((string) ($row['secret_key_enc'] ?? '')) !== '',
            'allowed_hostnames' => $this->jsonList($row['allowed_hostnames'] ?? '[]'),
            'fail_mode' => (string) (($row['fail_mode'] ?? '') ?: 'fail_closed'),
            'enabled_surfaces' => $this->jsonList($row['enabled_surfaces'] ?? '[]') ?: ['public_boleto_portal'],
            'settings' => $this->jsonObject($row['settings_json'] ?? '{}'),
            'status' => (int) ($row['status'] ?? 0),
            'created_at' => $row['created_at'] ?? null,
            'updated_at' => $row['updated_at'] ?? null,
        ];

        if ($includeSecret) {
            $payload['secret_key'] = $this->decrypt((string) ($row['secret_key_enc'] ?? ''));
        }

        return $payload;
    }

    /** @return array<string, mixed> */
    private function defaults(): array
    {
        return [
            'provider' => 'simple',
            'default_provider_id' => null,
            'default_provider_name' => '',
            'site_key' => '',
            'secret_configured' => false,
            'allowed_hostnames' => ['sindgd.shz.com.br'],
            'fail_mode' => 'fail_closed',
            'enabled_surfaces' => ['public_boleto_portal'],
            'updated_at' => null,
        ];
    }

    private function validGlobalProvider(string $provider): string
    {
        return in_array($provider, ['none', 'simple', 'configured'], true) ? $provider : 'simple';
    }

    private function validExternalProvider(string $provider): string
    {
        return in_array($provider, ['recaptcha', 'turnstile'], true) ? $provider : 'turnstile';
    }

    /** @return array<string, mixed> */
    private function normalizeSettings(mixed $value): array
    {
        if (!is_array($value)) {
            return [];
        }

        $credentialMode = (string) ($value['credential_mode'] ?? 'service_account_json');
        if (!in_array($credentialMode, ['service_account_json', 'api_key'], true)) {
            $credentialMode = 'service_account_json';
        }

        $projectId = trim((string) ($value['project_id'] ?? ''));
        $expectedAction = trim((string) ($value['expected_action'] ?? 'public_boleto_search'));
        $minScore = (float) ($value['min_score'] ?? 0.5);
        if ($minScore < 0) {
            $minScore = 0.0;
        }
        if ($minScore > 1) {
            $minScore = 1.0;
        }

        return [
            'credential_mode' => $credentialMode,
            'project_id' => $projectId,
            'expected_action' => $expectedAction !== '' ? $expectedAction : 'public_boleto_search',
            'min_score' => $minScore,
        ];
    }

    /** @return list<string> */
    private function jsonList(mixed $value): array
    {
        if (is_array($value)) {
            return array_values(array_filter(array_map('strval', $value)));
        }

        $decoded = json_decode((string) $value, true);

        return is_array($decoded) ? array_values(array_filter(array_map('strval', $decoded))) : [];
    }

    /** @return array<string, mixed> */
    private function jsonObject(mixed $value): array
    {
        if (is_array($value)) {
            return $value;
        }

        $decoded = json_decode((string) $value, true);

        return is_array($decoded) ? $decoded : [];
    }

    /** @return list<string> */
    private function normalizeList(mixed $value): array
    {
        if (is_string($value)) {
            $value = preg_split('/[\r\n,]+/', $value) ?: [];
        }

        if (!is_array($value)) {
            return [];
        }

        $items = [];
        foreach ($value as $item) {
            $item = trim((string) $item);
            if ($item !== '') {
                $items[] = $item;
            }
        }

        return array_values(array_unique($items));
    }

    private function decrypt(string $encrypted): string
    {
        if (trim($encrypted) === '') {
            return '';
        }

        try {
            return (new CredentialService())->decrypt($encrypted);
        } catch (\Throwable) {
            return '';
        }
    }

    private function nullIfEmpty(string $value): ?string
    {
        $value = trim($value);

        return $value !== '' ? $value : null;
    }
}
