ALTER TABLE companies
    ADD COLUMN IF NOT EXISTS external_code VARCHAR(60) NULL AFTER id,
    ADD INDEX IF NOT EXISTS idx_companies_external_code (tenant_id, external_code);

ALTER TABLE accountants
    ADD COLUMN IF NOT EXISTS external_code VARCHAR(60) NULL AFTER id,
    ADD COLUMN IF NOT EXISTS email_2 VARCHAR(180) NULL AFTER email,
    ADD COLUMN IF NOT EXISTS email_3 VARCHAR(180) NULL AFTER email_2,
    ADD COLUMN IF NOT EXISTS fax VARCHAR(30) NULL AFTER phone,
    ADD INDEX IF NOT EXISTS idx_accountants_external_code (tenant_id, external_code);
