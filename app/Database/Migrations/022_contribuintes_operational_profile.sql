ALTER TABLE companies
    ADD COLUMN IF NOT EXISTS phone VARCHAR(30) NULL AFTER nome_fantasia,
    ADD COLUMN IF NOT EXISTS email_1 VARCHAR(180) NULL AFTER phone,
    ADD COLUMN IF NOT EXISTS email_2 VARCHAR(180) NULL AFTER email_1,
    ADD COLUMN IF NOT EXISTS email_3 VARCHAR(180) NULL AFTER email_2,
    ADD COLUMN IF NOT EXISTS zip_code VARCHAR(9) NULL AFTER email_3,
    ADD COLUMN IF NOT EXISTS address VARCHAR(180) NULL AFTER zip_code,
    ADD COLUMN IF NOT EXISTS number VARCHAR(20) NULL AFTER address,
    ADD COLUMN IF NOT EXISTS district VARCHAR(120) NULL AFTER number,
    ADD COLUMN IF NOT EXISTS complement VARCHAR(80) NULL AFTER district,
    ADD COLUMN IF NOT EXISTS registered_at DATE NULL AFTER status_repis,
    ADD COLUMN IF NOT EXISTS cancelled_at DATE NULL AFTER registered_at,
    ADD COLUMN IF NOT EXISTS cancellation_reason TEXT NULL AFTER cancelled_at,
    ADD COLUMN IF NOT EXISTS notes TEXT NULL AFTER cancellation_reason,
    ADD COLUMN IF NOT EXISTS direct_mail_enabled TINYINT(1) NOT NULL DEFAULT 0 AFTER notes,
    ADD INDEX IF NOT EXISTS idx_companies_registered_at (tenant_id, registered_at),
    ADD INDEX IF NOT EXISTS idx_companies_cancelled_at (tenant_id, cancelled_at);

UPDATE companies
SET registered_at = DATE(created_at)
WHERE registered_at IS NULL;
