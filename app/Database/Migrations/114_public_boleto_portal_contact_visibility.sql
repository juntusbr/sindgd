ALTER TABLE tenant_public_boleto_portal_settings
    ADD COLUMN IF NOT EXISTS contact_email_mode ENUM('none', 'institutional', 'contribution', 'both') NOT NULL DEFAULT 'contribution' AFTER privacy_link_enabled,
    ADD COLUMN IF NOT EXISTS show_address TINYINT(1) NOT NULL DEFAULT 0 AFTER contact_email_mode,
    ADD COLUMN IF NOT EXISTS show_phone TINYINT(1) NOT NULL DEFAULT 0 AFTER show_address,
    ADD COLUMN IF NOT EXISTS show_mobile TINYINT(1) NOT NULL DEFAULT 0 AFTER show_phone;

UPDATE tenant_public_boleto_portal_settings
SET contact_email_mode = COALESCE(contact_email_mode, 'contribution'),
    show_address = COALESCE(show_address, 0),
    show_phone = COALESCE(show_phone, 0),
    show_mobile = COALESCE(show_mobile, 0);
