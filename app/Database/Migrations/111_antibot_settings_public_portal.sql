CREATE TABLE IF NOT EXISTS shz_antibot_settings (
    id TINYINT UNSIGNED NOT NULL PRIMARY KEY DEFAULT 1,
    provider ENUM('none', 'simple', 'recaptcha', 'turnstile') NOT NULL DEFAULT 'simple',
    site_key VARCHAR(255) NULL,
    secret_key_enc TEXT NULL,
    allowed_hostnames TEXT NULL,
    fail_mode ENUM('fail_open', 'fail_closed') NOT NULL DEFAULT 'fail_closed',
    enabled_surfaces TEXT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO shz_antibot_settings
    (id, provider, site_key, secret_key_enc, allowed_hostnames, fail_mode, enabled_surfaces)
VALUES
    (1, 'simple', NULL, NULL, JSON_ARRAY('sindgd.shz.com.br'), 'fail_closed', JSON_ARRAY('public_boleto_portal'))
ON DUPLICATE KEY UPDATE id = id;

ALTER TABLE tenant_public_boleto_portal_settings
    ADD COLUMN IF NOT EXISTS anti_bot_provider ENUM('global', 'none', 'simple', 'recaptcha', 'turnstile') NOT NULL DEFAULT 'global' AFTER captcha_enabled;

UPDATE tenant_public_boleto_portal_settings
SET anti_bot_provider = CASE WHEN captcha_enabled = 1 THEN 'global' ELSE 'none' END
WHERE anti_bot_provider IS NULL OR anti_bot_provider = 'global';
