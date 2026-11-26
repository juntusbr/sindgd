ALTER TABLE companies
    ADD COLUMN IF NOT EXISTS cnpj_duplicate_group VARCHAR(14) NULL AFTER quality_flags;

ALTER TABLE companies
    ADD INDEX IF NOT EXISTS idx_companies_cnpj_dup_group (tenant_id, cnpj_duplicate_group);
