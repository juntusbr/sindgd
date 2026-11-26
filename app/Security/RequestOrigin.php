<?php

declare(strict_types=1);

namespace App\Security;

final class RequestOrigin
{
    public static function clientIp(): string
    {
        $remoteAddress = self::validIp((string) ($_SERVER['REMOTE_ADDR'] ?? '')) ?? '0.0.0.0';
        if (!self::isTrustedProxy($remoteAddress)) {
            return $remoteAddress;
        }

        $forwarded = self::forwardedIps();
        if ($forwarded === []) {
            return $remoteAddress;
        }

        $chain = [...$forwarded, $remoteAddress];
        for ($index = count($chain) - 1; $index >= 0; $index--) {
            if (!self::isTrustedProxy($chain[$index])) {
                return $chain[$index];
            }
        }

        return $forwarded[0];
    }

    public static function forwardedForHeader(): string
    {
        $header = trim((string) ($_SERVER['HTTP_X_FORWARDED_FOR'] ?? ''));
        $header = preg_replace('/[\x00-\x1F\x7F]/', '?', $header) ?? '';

        return mb_substr($header, 0, 512);
    }

    public static function isSecureRequest(): bool
    {
        $https = strtolower(trim((string) ($_SERVER['HTTPS'] ?? '')));
        if ($https !== '' && !in_array($https, ['off', '0', 'false'], true)) {
            return true;
        }

        $environment = strtolower(trim((string) getenv('APP_ENV')));
        if (in_array($environment, ['production', 'staging', 'homologation'], true)) {
            return true;
        }

        $configured = trim((string) getenv('SESSION_COOKIE_SECURE'));
        if ($configured !== '') {
            return filter_var($configured, FILTER_VALIDATE_BOOLEAN);
        }

        $remoteAddress = self::validIp((string) ($_SERVER['REMOTE_ADDR'] ?? ''));
        if ($remoteAddress === null || !self::isTrustedProxy($remoteAddress)) {
            return false;
        }

        $forwardedProto = strtolower(trim(explode(',', (string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? ''))[0]));

        return $forwardedProto === 'https';
    }

    public static function isTrustedProxy(string $ip): bool
    {
        if (self::validIp($ip) === null) {
            return false;
        }

        $configured = preg_split('/[\s,]+/', trim((string) getenv('TRUSTED_PROXY_CIDRS'))) ?: [];
        foreach ($configured as $cidr) {
            if ($cidr !== '' && self::ipMatchesCidr($ip, $cidr)) {
                return true;
            }
        }

        return false;
    }

    /** @return list<string> */
    private static function forwardedIps(): array
    {
        $ips = [];
        foreach (explode(',', self::forwardedForHeader()) as $candidate) {
            $ip = self::validIp(trim($candidate));
            if ($ip !== null) {
                $ips[] = $ip;
            }
        }

        return $ips;
    }

    private static function validIp(string $ip): ?string
    {
        return filter_var($ip, FILTER_VALIDATE_IP) !== false ? $ip : null;
    }

    private static function ipMatchesCidr(string $ip, string $cidr): bool
    {
        if (!str_contains($cidr, '/')) {
            return hash_equals($cidr, $ip);
        }

        [$network, $prefixText] = array_pad(explode('/', $cidr, 2), 2, '');
        $ipBinary = @inet_pton($ip);
        $networkBinary = @inet_pton($network);
        if ($ipBinary === false || $networkBinary === false || strlen($ipBinary) !== strlen($networkBinary)) {
            return false;
        }

        if (!ctype_digit($prefixText)) {
            return false;
        }
        $prefix = (int) $prefixText;
        $maxBits = strlen($ipBinary) * 8;
        if ($prefix < 0 || $prefix > $maxBits) {
            return false;
        }

        $wholeBytes = intdiv($prefix, 8);
        $remainingBits = $prefix % 8;
        if ($wholeBytes > 0 && substr($ipBinary, 0, $wholeBytes) !== substr($networkBinary, 0, $wholeBytes)) {
            return false;
        }
        if ($remainingBits === 0) {
            return true;
        }

        $mask = (0xFF << (8 - $remainingBits)) & 0xFF;

        return (ord($ipBinary[$wholeBytes]) & $mask) === (ord($networkBinary[$wholeBytes]) & $mask);
    }
}
