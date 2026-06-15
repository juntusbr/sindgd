<?php

declare(strict_types=1);

namespace App\Security;

final class Roles
{
    public const SUPER_ADMIN = 'super_admin';
    public const ADMIN_SINDICATO = 'admin_sindicato';
    public const OPERADOR_SINDICATO = 'operador_sindicato';

    public const ALL = [
        self::SUPER_ADMIN,
        self::ADMIN_SINDICATO,
        self::OPERADOR_SINDICATO,
    ];
}
