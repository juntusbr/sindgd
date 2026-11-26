<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use InvalidArgumentException;
use PDO;

final class TenantSettingsRepository
{
    /**
     * @return array<string, mixed>
     */
    public function profileData(int $tenantId): array
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT tenants.id, tenants.name, tenants.nome_fantasia, tenants.cnpj,
                    tenants.codigo_sindical, tenants.grcsu_category, tenants.subdominio, tenants.status, tenants.features,
                    logo, logo_report, logo_boleto,
                    address, address_number, address_complement, district, city, state, zip_code,
                    inscricao_estadual, phone, fax, site, email, contribution_email,
                    tenant_limits.subscription_expires_at
             FROM tenants
             LEFT JOIN tenant_limits ON tenant_limits.tenant_id = tenants.id
             WHERE tenants.id = :tenant_id
             LIMIT 1'
        );
        $statement->execute(['tenant_id' => $tenantId]);

        return $statement->fetch(PDO::FETCH_ASSOC) ?: [];
    }

    /**
     * @return array<string, mixed>
     */
    public function profileSnapshot(int $tenantId): array
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT name, nome_fantasia, cnpj, codigo_sindical, grcsu_category, subdominio,
                    logo, logo_report, logo_boleto, address, address_number,
                    address_complement, district, city, state, zip_code,
                    inscricao_estadual, phone, fax, site, email,
                    contribution_email
             FROM tenants
             WHERE id = :tenant_id
             LIMIT 1'
        );
        $statement->execute(['tenant_id' => $tenantId]);

        return $statement->fetch(PDO::FETCH_ASSOC) ?: [];
    }

    /**
     * @param array<string, mixed> $values
     */
    public function updateProfile(int $tenantId, array $values): void
    {
        Database::getInstance()->getConnection()->prepare(
            'UPDATE tenants SET
                name                    = :name,
                nome_fantasia           = :nome_fantasia,
                codigo_sindical         = :codigo_sindical,
                grcsu_category          = :grcsu_category,
                logo                    = :logo,
                logo_report             = :logo_report,
                logo_boleto             = :logo_boleto,
                address                 = :address,
                address_number          = :address_number,
                address_complement      = :address_complement,
                district                = :district,
                city                    = :city,
                state                   = :state,
                zip_code                = :zip_code,
                inscricao_estadual      = :inscricao_estadual,
                phone                   = :phone,
                fax                     = :fax,
                site                    = :site,
                email                   = :email,
                contribution_email      = :contribution_email
             WHERE id = :tenant_id'
        )->execute([
            'name' => $values['name'],
            'nome_fantasia' => $values['nome_fantasia'],
            'codigo_sindical' => $values['codigo_sindical'],
            'grcsu_category' => $values['grcsu_category'],
            'logo' => $values['logo'],
            'logo_report' => $values['logo_report'],
            'logo_boleto' => $values['logo_boleto'],
            'address' => $values['address'],
            'address_number' => $values['address_number'],
            'address_complement' => $values['address_complement'],
            'district' => $values['district'],
            'city' => $values['city'],
            'state' => $values['state'],
            'zip_code' => $values['zip_code'],
            'inscricao_estadual' => $values['inscricao_estadual'],
            'phone' => $values['phone'],
            'fax' => $values['fax'],
            'site' => $values['site'],
            'email' => $values['email'],
            'contribution_email' => $values['contribution_email'],
            'tenant_id' => $tenantId,
        ]);
    }

    public function updateLogoPath(int $tenantId, string $slot, string $relativePath): void
    {
        if (!in_array($slot, ['logo', 'logo_report', 'logo_boleto'], true)) {
            throw new InvalidArgumentException('Invalid logo slot.');
        }

        Database::getInstance()->getConnection()->prepare(
            "UPDATE tenants SET {$slot} = :path WHERE id = :tenant_id"
        )->execute([
            'path' => $relativePath,
            'tenant_id' => $tenantId,
        ]);
    }
}
