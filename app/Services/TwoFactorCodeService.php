<?php

declare(strict_types=1);

namespace App\Services;

use RuntimeException;

final class TwoFactorCodeService
{
    private string $currentKey;

    /** @var list<string> */
    private array $verificationKeys;

    /** @param list<string> $previousKeys */
    public function __construct(?string $currentKey = null, array $previousKeys = [])
    {
        if ($currentKey === null) {
            [$currentKey, $previousKeys] = $this->keysFromEnvironment();
        }

        $this->currentKey = $this->validatedKey($currentKey, 'chave HMAC 2FA atual');
        $this->verificationKeys = [$this->currentKey];
        foreach ($previousKeys as $previousKey) {
            $this->verificationKeys[] = $this->validatedKey($previousKey, 'chave HMAC 2FA anterior');
        }
    }

    public function generate(): string
    {
        return str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    }

    public function digest(string $code): string
    {
        return hash_hmac('sha256', $this->message($code), $this->currentKey);
    }

    public function matches(string $code, string $storedDigest): bool
    {
        if (preg_match('/^\d{6}$/', $code) !== 1 || preg_match('/^[a-f0-9]{64}$/i', $storedDigest) !== 1) {
            return false;
        }

        $matches = false;
        foreach ($this->verificationKeys as $key) {
            $matches = hash_equals($storedDigest, hash_hmac('sha256', $this->message($code), $key)) || $matches;
        }

        return $matches;
    }

    private function message(string $code): string
    {
        return "sindg-auth-2fa-code-v1\0" . $code;
    }

    /** @return array{0: string, 1: list<string>} */
    private function keysFromEnvironment(): array
    {
        $current = trim((string) getenv('AUTH_2FA_HMAC_KEY_CURRENT'));
        $previous = array_values(array_filter(array_map(
            'trim',
            explode(',', (string) getenv('AUTH_2FA_HMAC_KEYS_PREVIOUS'))
        ), static fn (string $key): bool => $key !== ''));

        if ($current !== '') {
            return [$this->decodeConfiguredKey($current), array_map($this->decodeConfiguredKey(...), $previous)];
        }

        $environment = strtolower(trim((string) getenv('APP_ENV')));
        if (!in_array($environment, ['development', 'test'], true)) {
            throw new RuntimeException('AUTH_2FA_HMAC_KEY_CURRENT não configurada no ambiente publicado.');
        }

        $rootKey = trim((string) getenv('APP_ENCRYPTION_KEY'));
        if ($rootKey === '' || str_starts_with($rootKey, 'troque-por-')) {
            throw new RuntimeException('Não há chave segura para derivar o HMAC 2FA de desenvolvimento.');
        }

        // Desenvolvimento pode derivar uma subchave isolada para não exigir um
        // segundo segredo local. Ambientes publicados exigem a chave exclusiva.
        return [hash_hkdf('sha256', $rootKey, 32, 'sindg-auth-2fa-hmac-v1'), []];
    }

    private function decodeConfiguredKey(string $key): string
    {
        if (preg_match('/^[a-f0-9]{64}$/i', $key) === 1) {
            $decoded = hex2bin($key);
            if ($decoded !== false) {
                return $decoded;
            }
        }

        return $key;
    }

    private function validatedKey(string $key, string $label): string
    {
        if (strlen($key) < 32 || str_starts_with($key, 'troque-por-')) {
            throw new RuntimeException("{$label} deve possuir ao menos 32 bytes aleatórios.");
        }

        return $key;
    }
}
