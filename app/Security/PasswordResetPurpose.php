<?php

declare(strict_types=1);

namespace App\Security;

final class PasswordResetPurpose
{
    public const PASSWORD_RECOVERY = 'password_recovery';
    public const ADMINISTRATIVE_RESET = 'administrative_reset';
    public const USER_INVITATION = 'user_invitation';
    public const SUPER_ADMIN_INVITATION = 'super_admin_invitation';
    public const TENANT_ADMIN_INVITATION = 'tenant_admin_invitation';

    /** @var list<string> */
    public const INVITATIONS = [
        self::USER_INVITATION,
        self::SUPER_ADMIN_INVITATION,
        self::TENANT_ADMIN_INVITATION,
    ];

    /** @var list<string> */
    public const ALL = [
        self::PASSWORD_RECOVERY,
        self::ADMINISTRATIVE_RESET,
        ...self::INVITATIONS,
    ];

    public static function isInvitation(string $purpose): bool
    {
        return in_array($purpose, self::INVITATIONS, true);
    }
}
