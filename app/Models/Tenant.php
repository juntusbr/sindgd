<?php

declare(strict_types=1);

namespace App\Models;

final class Tenant extends Model
{
    protected string $table = 'tenants';
    protected bool $tenantScoped = false;
    protected array $fillable = [
        'uuid',
        'name',
        'cnpj',
        'logo',
        'subdominio',
        'status',
        'features',
    ];
}
