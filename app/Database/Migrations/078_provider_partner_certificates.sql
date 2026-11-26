ALTER TABLE provider_settings
    ADD COLUMN certificate_mode ENUM('tenant', 'partner_with_tenant_fallback') NOT NULL DEFAULT 'tenant' AFTER docs_url,
    ADD COLUMN partner_certificate_path VARCHAR(500) NULL DEFAULT NULL AFTER certificate_mode,
    ADD COLUMN partner_certificate_password_enc TEXT NULL DEFAULT NULL AFTER partner_certificate_path,
    ADD COLUMN partner_certificate_expires_at DATETIME NULL DEFAULT NULL AFTER partner_certificate_password_enc,
    ADD COLUMN partner_certificate_uploaded_at DATETIME NULL DEFAULT NULL AFTER partner_certificate_expires_at,
    ADD COLUMN partner_certificate_uploaded_by INT NULL DEFAULT NULL AFTER partner_certificate_uploaded_at,
    ADD COLUMN partner_certificate_notes TEXT NULL DEFAULT NULL AFTER partner_certificate_uploaded_by;

UPDATE provider_settings
   SET certificate_mode = 'tenant'
 WHERE certificate_mode IS NULL;
