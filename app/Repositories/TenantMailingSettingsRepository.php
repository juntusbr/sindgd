<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use PDO;

final class TenantMailingSettingsRepository
{
    /**
     * @return array{
     *     email_recipient:string,
     *     company_email_policy:string,
     *     accountant_email_policy:string,
     *     include_company_copy:int
     * }
     */
    public function settings(int $tenantId): array
    {
        $statement = Database::getInstance()->getConnection()->prepare(
            'SELECT email_recipient, company_email_policy, accountant_email_policy, include_company_copy
             FROM tenant_mailing_settings
             WHERE tenant_id = :tenant_id
             LIMIT 1'
        );
        $statement->execute(['tenant_id' => $tenantId]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);

        if ($row !== false) {
            return $row;
        }

        return [
            'email_recipient' => 'company',
            'company_email_policy' => 'email_1',
            'accountant_email_policy' => 'primary',
            'include_company_copy' => 0,
        ];
    }

    /**
     * @param array<string, mixed> $values
     */
    public function save(int $tenantId, array $values): void
    {
        Database::getInstance()->getConnection()->prepare(
            'INSERT INTO tenant_mailing_settings
                (tenant_id, email_recipient, company_email_policy, accountant_email_policy, include_company_copy, updated_by)
             VALUES
                (:tenant_id, :email_recipient, :company_email_policy, :accountant_email_policy, :include_company_copy, :updated_by)
             ON DUPLICATE KEY UPDATE
                email_recipient = VALUES(email_recipient),
                company_email_policy = VALUES(company_email_policy),
                accountant_email_policy = VALUES(accountant_email_policy),
                include_company_copy = VALUES(include_company_copy),
                updated_by = VALUES(updated_by)'
        )->execute([
            'tenant_id' => $tenantId,
            'email_recipient' => $values['email_recipient'],
            'company_email_policy' => $values['company_email_policy'],
            'accountant_email_policy' => $values['accountant_email_policy'],
            'include_company_copy' => $values['include_company_copy'],
            'updated_by' => $values['updated_by'],
        ]);
    }
}
