ALTER TABLE companies
    ADD COLUMN IF NOT EXISTS deleted_at TIMESTAMP NULL DEFAULT NULL AFTER updated_at;

ALTER TABLE companies
    ADD INDEX IF NOT EXISTS idx_companies_deleted_at (tenant_id, deleted_at);
