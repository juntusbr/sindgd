<?php

declare(strict_types=1);

namespace App\Services;

final class RecentAuthenticationService
{
    public const TTL_SECONDS = 900;
    public const PENDING_TTL_SECONDS = 600;

    /** @param array<string, mixed> $actor @param array<string, mixed> $state */
    public static function isRecent(array $actor, array $state, ?int $now = null): bool
    {
        $now ??= time();
        $verifiedAt = (int) ($state['verified_at'] ?? 0);

        return (int) ($actor['id'] ?? 0) > 0
            && (int) ($state['user_id'] ?? 0) === (int) ($actor['id'] ?? 0)
            && (int) ($state['credential_version'] ?? -1) === (int) ($actor['credential_version'] ?? 0)
            && $verifiedAt > 0
            && $verifiedAt <= $now
            && $verifiedAt >= $now - self::TTL_SECONDS;
    }

    /** @param array<string, mixed> $actor @return array{user_id: int, credential_version: int, verified_at: int} */
    public static function verifiedState(array $actor, ?int $verifiedAt = null): array
    {
        return [
            'user_id' => (int) ($actor['id'] ?? 0),
            'credential_version' => (int) ($actor['credential_version'] ?? 0),
            'verified_at' => $verifiedAt ?? time(),
        ];
    }
}
