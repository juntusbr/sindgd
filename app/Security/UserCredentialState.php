<?php

declare(strict_types=1);

namespace App\Security;

final class UserCredentialState
{
    public const PENDING_INVITATION = 'pending_invitation';
    public const EXPIRED_INVITATION = 'expired_invitation';
    public const ACTIVE = 'active';
    public const INACTIVE = 'inactive';

    /** @param array<string, mixed> $user @return array<string, mixed> */
    public static function enrich(array $user): array
    {
        $activated = ($user['credential_activated_at'] ?? null) !== null;
        $expiresAt = $user['invitation_expires_at'] ?? null;
        $expiresTimestamp = is_string($expiresAt) ? strtotime($expiresAt) : false;
        $invitationValid = !$activated && $expiresTimestamp !== false && $expiresTimestamp > time();

        $user['status'] = (int) ($user['status'] ?? 0);
        $user['invitation_pending'] = !$activated;
        $user['invitation_expires_at'] = is_string($expiresAt) && $expiresAt !== ''
            ? date(DATE_ATOM, $expiresTimestamp ?: time())
            : null;
        $user['credential_state'] = !$activated
            ? ($invitationValid ? self::PENDING_INVITATION : self::EXPIRED_INVITATION)
            : ($user['status'] === 1 ? self::ACTIVE : self::INACTIVE);

        unset($user['credential_activated_at']);

        return $user;
    }
}
