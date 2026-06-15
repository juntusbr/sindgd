<?php

declare(strict_types=1);

namespace App\Core;

use App\Security\DataMasker;
use DateTimeImmutable;
use DateTimeZone;
use Throwable;

final class Logger
{
    private const SENSITIVE_KEYS = [
        'password',
        'new_password',
        'admin_password',
        'token',
        'secret',
        'senha',
        'authorization',
        'cookie',
    ];

    private const MAX_CONTEXT_LENGTH = 4000;

    public static function write(string $message, string $level = 'INFO', array $context = [], string $channel = 'sindg'): void
    {
        try {
            $logDir = self::logDirectory();

            if (!is_dir($logDir)) {
                mkdir($logDir, 0775, true);
            }

            @chmod($logDir, 0775);

            $logFile = self::logFile($logDir, $channel);

            if (!is_file($logFile) && !is_writable($logDir)) {
                return;
            }

            if (!is_file($logFile)) {
                @touch($logFile);
                @chmod($logFile, 0664);
            }

            if (!is_writable($logFile)) {
                @chmod($logFile, 0664);
            }

            if (!is_writable($logFile)) {
                @chmod($logFile, 0666);
            }

            if (!is_writable($logFile)) {
                return;
            }

            $line = sprintf(
                '[%s] [%s] [USER_ID: %d] [IP: %s] - %s%s%s',
                self::now()->format('Y-m-d H:i:s'),
                strtoupper($level),
                self::currentUserId(),
                self::clientIp(),
                $message,
                $context !== [] ? ' ' . self::encodeContext(self::sanitize($context)) : '',
                PHP_EOL
            );

            file_put_contents($logFile, $line, FILE_APPEND | LOCK_EX);
        } catch (Throwable) {
            return;
        }
    }

    public static function sanitize(array $values): array
    {
        return DataMasker::maskArray($values, true);
    }

    public static function operationalRequestContext(string $rawInput = ''): array
    {
        $context = [
            'method' => (string) ($_SERVER['REQUEST_METHOD'] ?? ''),
            'uri' => (string) ($_SERVER['REQUEST_URI'] ?? ''),
            'query' => $_GET,
        ];

        if ($_POST !== []) {
            $context['post'] = $_POST;
        }

        if ($rawInput !== '') {
            $decoded = json_decode($rawInput, true);
            $context['body'] = is_array($decoded) ? $decoded : mb_substr($rawInput, 0, self::MAX_CONTEXT_LENGTH);
        }

        return self::sanitize($context);
    }

    private static function logDirectory(): string
    {
        $basePath = defined('BASE_PATH') ? BASE_PATH : dirname(__DIR__, 2);

        return $basePath . '/storage/logs';
    }

    private static function logFile(string $logDir, string $channel = 'sindg'): string
    {
        $now = self::now();

        return sprintf('%s/%s_week_%s_%s.log', $logDir, $channel, $now->format('W'), $now->format('Y'));
    }

    private static function now(): DateTimeImmutable
    {
        return new DateTimeImmutable('now', new DateTimeZone(self::timezone()));
    }

    private static function timezone(): string
    {
        $timezone = (string) (getenv('APP_TIMEZONE') ?: getenv('TZ') ?: 'America/Sao_Paulo');

        return in_array($timezone, timezone_identifiers_list(), true) ? $timezone : 'America/Sao_Paulo';
    }

    private static function currentUserId(): int
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            @session_start();
        }

        return (int) ($_SESSION['user']['id'] ?? 0);
    }

    private static function clientIp(): string
    {
        $ip = (string) ($_SERVER['HTTP_X_FORWARDED_FOR'] ?? $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');

        if (str_contains($ip, ',')) {
            $ip = trim(explode(',', $ip)[0]);
        }

        return $ip !== '' ? $ip : '0.0.0.0';
    }

    private static function encodeContext(array $context): string
    {
        $encoded = json_encode($context, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        if (!is_string($encoded)) {
            return '{}';
        }

        if (strlen($encoded) > self::MAX_CONTEXT_LENGTH) {
            return substr($encoded, 0, self::MAX_CONTEXT_LENGTH) . '...';
        }

        return $encoded;
    }
}
