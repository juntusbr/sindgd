ALTER TABLE tenant_public_boleto_portal_settings
    ADD COLUMN IF NOT EXISTS privacy_link_enabled TINYINT(1) NOT NULL DEFAULT 0 AFTER captcha_enabled;

UPDATE tenant_public_boleto_portal_settings
SET privacy_link_enabled = 0
WHERE privacy_link_enabled IS NULL;
