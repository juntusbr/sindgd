<?php

declare(strict_types=1);

namespace App\Security;

final class DataMasker
{
    private const SECRET_EXACT_KEYS = [
        'code',
        'otp',
        'one_time_code',
        'one_time_password',
        'verification_code',
        '2fa_code',
    ];

    private const SECRET_KEY_PARTS = [
        'password',
        'senha',
        'token',
        'secret',
        'authorization',
        'cookie',
        'credential',
        'certificate',
        'certificado',
        'private_key',
        'client_secret',
        'access_token',
        'refresh_token',
        'webhook_secret',
        'hmac',
    ];

    private const DOCUMENT_KEY_PARTS = [
        'cpf',
        'cnpj',
        'document',
        'documento',
        'payer_document',
        'counterparty_document',
        'beneficiary_document',
    ];

    private const CONTACT_KEY_PARTS = [
        'email',
        'phone',
        'telefone',
    ];

    /** @param array<string|int, mixed> $values */
    public static function maskArray(array $values, bool $maskContacts = false): array
    {
        $masked = [];

        foreach ($values as $key => $value) {
            $keyText = strtolower((string) $key);

            if (
                in_array($keyText, self::SECRET_EXACT_KEYS, true)
                || self::keyContains($keyText, self::SECRET_KEY_PARTS)
            ) {
                $masked[$key] = '********';
                continue;
            }

            if (is_array($value)) {
                $masked[$key] = self::maskArray($value, $maskContacts);
                continue;
            }

            if ($value === null || is_bool($value) || is_int($value) || is_float($value)) {
                $masked[$key] = $value;
                continue;
            }

            $stringValue = (string) $value;

            if (self::keyContains($keyText, self::DOCUMENT_KEY_PARTS)) {
                $masked[$key] = self::maskDocument($stringValue);
                continue;
            }

            if ($maskContacts && self::keyContains($keyText, self::CONTACT_KEY_PARTS)) {
                $masked[$key] = str_contains($keyText, 'email')
                    ? self::maskEmail($stringValue)
                    : self::maskPhone($stringValue);
                continue;
            }

            $masked[$key] = self::maskText($stringValue);
        }

        return $masked;
    }

    public static function maskText(string $text): string
    {
        if ($text === '') {
            return '';
        }

        $text = preg_replace_callback(
            '/\b\d{3}\.?\d{3}\.?\d{3}-?\d{2}\b/',
            static fn (array $matches): string => self::maskDocument((string) $matches[0]),
            $text
        ) ?? $text;

        $text = preg_replace_callback(
            '/\b\d{2}\.?\d{3}\.?\d{3}\/?\d{4}-?\d{2}\b/',
            static fn (array $matches): string => self::maskDocument((string) $matches[0]),
            $text
        ) ?? $text;

        $text = preg_replace(
            '/(Authorization\s*[:=]\s*Bearer\s+)[A-Za-z0-9._~+\-\/=]+/i',
            '$1********',
            $text
        ) ?? $text;

        $text = preg_replace(
            '/\b(access_token|refresh_token|client_secret|webhook_secret|token|secret|senha|password|gw-dev-app-key)(["\':= ]+)([^",\s}&]+)/i',
            '$1$2********',
            $text
        ) ?? $text;

        return $text;
    }

    public static function maskDocument(?string $value): ?string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }

        if (str_contains($value, '*')) {
            return $value;
        }

        $normalized = strtoupper(preg_replace('/[^A-Z0-9]+/', '', $value) ?? '');
        if ($normalized === '') {
            return '***';
        }

        if (preg_match('/^\d{11}$/', $normalized)) {
            return substr($normalized, 0, 3) . '.***.***-' . substr($normalized, -2);
        }

        if (preg_match('/^[A-Z0-9]{12}\d{2}$/', $normalized)) {
            return substr($normalized, 0, 2) . '.***.***/****-' . substr($normalized, -2);
        }

        return strlen($normalized) <= 4
            ? '***'
            : str_repeat('*', max(0, strlen($normalized) - 4)) . substr($normalized, -4);
    }

    public static function maskEmail(?string $value): ?string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }

        if (!str_contains($value, '@')) {
            return self::maskText($value);
        }

        [$local, $domain] = explode('@', $value, 2);
        $prefix = mb_substr($local, 0, 1);

        return $prefix . '***@' . $domain;
    }

    public static function maskPhone(?string $value): ?string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }

        $digits = preg_replace('/\D/', '', $value) ?? '';
        if ($digits === '') {
            return '***';
        }

        return strlen($digits) <= 4
            ? '***'
            : '***' . substr($digits, -4);
    }

    /** @param array<int, string> $parts */
    private static function keyContains(string $key, array $parts): bool
    {
        foreach ($parts as $part) {
            if (str_contains($key, $part)) {
                return true;
            }
        }

        return false;
    }
}
