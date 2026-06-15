<?php

declare(strict_types=1);

namespace App\Models;

final class Company extends Model
{
    protected string $table = 'companies';
    protected array $fillable = [
        'tenant_id',
        'cnpj',
        'ie',
        'nire',
        'razao_social',
        'nome_fantasia',
        'phone',
        'email_1',
        'email_2',
        'email_3',
        'zip_code',
        'address',
        'number',
        'district',
        'complement',
        'address_data',
        'id_contador',
        'status_repis',
        'registered_at',
        'cancelled_at',
        'cancellation_reason',
        'notes',
        'direct_mail_enabled',
        'city_id',
        'regime_id',
        'company_size_id',
        'main_activity_id',
        'capital_social',
        'quality_flags',
        'certificate_blocked',
        'status',
        'updated_at',
    ];
}
