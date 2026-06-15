<?php

declare(strict_types=1);

namespace App\Models;

use App\Security\Roles;
use InvalidArgumentException;

final class User extends Model
{
    protected string $table = 'users';
    protected array $fillable = [
        'tenant_id',
        'name',
        'email',
        'password',
        'role',
        'status',
    ];

    public function save(): bool
    {
        $this->validateIdentityScope();

        $passwordInfo = password_get_info((string) ($this->attributes['password'] ?? ''));

        if (!empty($this->attributes['password']) && ($passwordInfo['algo'] === 0 || $passwordInfo['algo'] === null)) {
            // Senhas são sempre gravadas usando o hash padrão seguro do PHP.
            $this->attributes['password'] = password_hash((string) $this->attributes['password'], PASSWORD_DEFAULT);
        }

        return parent::save();
    }

    private function validateIdentityScope(): void
    {
        $role = (string) ($this->attributes['role'] ?? '');
        $tenantId = $this->attributes['tenant_id'] ?? null;
        $hasTenant = $tenantId !== null && (int) $tenantId > 0;

        if ($role === Roles::SUPER_ADMIN && $hasTenant) {
            throw new InvalidArgumentException('Super Admin deve ser uma identidade global sem tenant.');
        }

        if ($role !== '' && $role !== Roles::SUPER_ADMIN && !$hasTenant) {
            throw new InvalidArgumentException('Usuário de sindicato deve possuir tenant.');
        }
    }
}
