<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use PDO;

final class BoletoLookupRepository
{
    /**
     * @return array<string, mixed>|null
     */
    public function find(int $id, int $tenantId): ?array
    {
        if ($id <= 0) {
            return null;
        }

        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT boletos.*,
                    companies.razao_social,
                    companies.cnpj,
                    companies.city_id,
                    companies.address,
                    companies.number,
                    companies.district,
                    companies.zip_code,
                    companies.email_1,
                    cities.name AS city_name,
                    cities.uf AS city_uf,
                    contribution_types.description AS contribution_type_description
             FROM boletos
             LEFT JOIN companies ON companies.id = boletos.company_id
                AND companies.tenant_id = boletos.tenant_id
             LEFT JOIN cities ON cities.id = companies.city_id
                AND cities.tenant_id = companies.tenant_id
             LEFT JOIN contribution_types ON contribution_types.id = boletos.contribution_type_id
                AND contribution_types.tenant_id = boletos.tenant_id
             WHERE boletos.id = :id AND boletos.tenant_id = :tenant_id
             LIMIT 1'
        );
        $statement->execute(['id' => $id, 'tenant_id' => $tenantId]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);

        return $row !== false ? $row : null;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function secondCopy(int $id, int $tenantId): ?array
    {
        if ($id <= 0) {
            return null;
        }

        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT boletos.*,
                    companies.razao_social, companies.nome_fantasia, companies.cnpj,
                    companies.external_code, companies.capital_social,
                    companies.address, companies.number, companies.district, companies.complement,
                    companies.zip_code, companies.city_id,
                    accountants.id AS accountant_id,
                    accountants.name AS accountant_name,
                    activities.cnae_code AS company_cnae_code,
                    cities.name AS city_name, cities.uf AS city_uf,
                    contribution_types.description AS contribution_type_description,
                    contribution_types.fine_percent, contribution_types.monthly_interest_percent,
                    contribution_types.instruction_1, contribution_types.instruction_2,
                    contribution_types.instruction_3, contribution_types.instruction_4,
                    bank_accounts.number AS bank_account_number,
                    bank_accounts.digit AS bank_account_digit,
                    bank_accounts.agreement_code, bank_accounts.wallet_code,
                    bank_accounts.wallet_variation, bank_accounts.purpose AS bank_account_purpose,
                    bank_branches.code AS branch_code, bank_branches.digit AS branch_digit,
                    banks.code_febraban AS bank_code_febraban, banks.name AS bank_name,
                    tenants.name AS tenant_name, tenants.cnpj AS tenant_document,
                    tenants.address AS tenant_address, tenants.address_number AS tenant_address_number,
                    tenants.address_complement AS tenant_address_complement,
                    tenants.district AS tenant_district, tenants.city AS tenant_city,
                    tenants.state AS tenant_state, tenants.zip_code AS tenant_zip_code,
                    tenants.phone AS tenant_phone, tenants.fax AS tenant_fax,
                    tenants.site AS tenant_site,
                    tenants.codigo_sindical AS tenant_union_code,
                    tenants.grcsu_category AS tenant_grcsu_category,
                    tenants.email AS tenant_email,
                    tenants.contribution_email AS tenant_contribution_email,
                    COALESCE(tenants.logo_boleto, tenants.logo_report, tenants.logo) AS tenant_logo,
                    CASE
                        WHEN boleto_print_templates.template_key IS NOT NULL THEN tenant_boleto_settings.template_key
                        ELSE "legacy_a4"
                    END AS boleto_template_key,
                    tenant_boleto_settings.primary_color AS boleto_primary_color,
                    tenant_boleto_settings.header_note AS boleto_header_note,
                    tenant_boleto_settings.footer_text AS boleto_footer_text,
                    COALESCE(tenant_boleto_settings.show_logo, 1) AS boleto_show_logo,
                    COALESCE(tenant_boleto_settings.show_union_code, 1) AS boleto_show_union_code,
                    COALESCE(tenant_boleto_settings.show_contribution_email, 1) AS boleto_show_contribution_email,
                    contribution_type_boleto_settings.intro_text AS boleto_intro_text,
                    contribution_type_boleto_settings.late_payment_text AS boleto_late_payment_text,
                    contribution_type_boleto_settings.after_table_text AS boleto_after_table_text,
                    COALESCE(
                        contribution_type_boleto_settings.bank_instruction_table_text,
                        "SEGUIR TABELA DE CONTRIBUIÇÃO PARA PAGAMENTO"
                    ) AS boleto_bank_instruction_table_text,
                    COALESCE(contribution_type_boleto_settings.show_rates_table, 1) AS boleto_show_rates_table
             FROM boletos
             INNER JOIN companies ON companies.id = boletos.company_id
                AND companies.tenant_id = boletos.tenant_id
             INNER JOIN tenants ON tenants.id = boletos.tenant_id
             LEFT JOIN tenant_boleto_settings ON tenant_boleto_settings.tenant_id = boletos.tenant_id
             LEFT JOIN boleto_print_templates
                ON boleto_print_templates.template_key = tenant_boleto_settings.template_key
               AND boleto_print_templates.status = 1
             LEFT JOIN contribution_type_boleto_settings
                ON contribution_type_boleto_settings.contribution_type_id = boletos.contribution_type_id
               AND contribution_type_boleto_settings.tenant_id = boletos.tenant_id
             LEFT JOIN cities ON cities.id = companies.city_id
                AND cities.tenant_id = companies.tenant_id
             LEFT JOIN activities ON activities.id = companies.main_activity_id
                AND activities.tenant_id = companies.tenant_id
             LEFT JOIN accountants ON accountants.id = companies.id_contador
                AND accountants.tenant_id = companies.tenant_id
             INNER JOIN contribution_types ON contribution_types.id = boletos.contribution_type_id
                AND contribution_types.tenant_id = boletos.tenant_id
             INNER JOIN bank_accounts ON bank_accounts.id = boletos.bank_account_id
                AND bank_accounts.tenant_id = boletos.tenant_id
             INNER JOIN bank_branches ON bank_branches.id = bank_accounts.branch_id
                AND bank_branches.tenant_id = boletos.tenant_id
             INNER JOIN banks ON banks.id = bank_branches.bank_id
                AND banks.tenant_id = boletos.tenant_id
             WHERE boletos.id = :id AND boletos.tenant_id = :tenant_id
                AND boletos.deleted_at IS NULL
             LIMIT 1'
        );
        $statement->execute(['id' => $id, 'tenant_id' => $tenantId]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);

        return $row !== false ? $row : null;
    }
}
