ALTER TABLE accountants
    ADD COLUMN IF NOT EXISTS deleted_at TIMESTAMP NULL DEFAULT NULL AFTER updated_at,
    ADD INDEX IF NOT EXISTS idx_accountants_deleted_at (tenant_id, deleted_at),
    ADD INDEX IF NOT EXISTS idx_accountants_active (tenant_id, status, deleted_at);
