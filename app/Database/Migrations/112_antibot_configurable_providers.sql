CREATE TABLE IF NOT EXISTS shz_antibot_providers (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name VARCHAR(120) NOT NULL,
    provider ENUM('recaptcha', 'turnstile') NOT NULL,
    site_key VARCHAR(255) NULL,
    secret_key_enc TEXT NULL,
    allowed_hostnames JSON NULL,
    fail_mode ENUM('fail_open', 'fail_closed') NOT NULL DEFAULT 'fail_closed',
    enabled_surfaces JSON NULL,
    status TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_shz_antibot_providers_status (status),
    KEY idx_shz_antibot_providers_provider (provider)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE shz_antibot_settings
    ADD COLUMN IF NOT EXISTS default_provider_id INT UNSIGNED NULL AFTER provider,
    ADD CONSTRAINT fk_shz_antibot_settings_default_provider
        FOREIGN KEY (default_provider_id) REFERENCES shz_antibot_providers(id)
        ON DELETE SET NULL;

ALTER TABLE tenant_public_boleto_portal_settings
    ADD COLUMN IF NOT EXISTS anti_bot_provider_id INT UNSIGNED NULL AFTER anti_bot_provider,
    ADD CONSTRAINT fk_public_boleto_portal_antibot_provider
        FOREIGN KEY (anti_bot_provider_id) REFERENCES shz_antibot_providers(id)
        ON DELETE SET NULL;

INSERT INTO shz_antibot_providers
    (name, provider, site_key, secret_key_enc, allowed_hostnames, fail_mode, enabled_surfaces, status)
SELECT
    CASE provider
        WHEN 'recaptcha' THEN 'reCAPTCHA principal'
        WHEN 'turnstile' THEN 'Cloudflare Turnstile principal'
        ELSE 'Provedor anti-bot principal'
    END,
    provider,
    site_key,
    secret_key_enc,
    allowed_hostnames,
    fail_mode,
    enabled_surfaces,
    1
FROM shz_antibot_settings
WHERE provider IN ('recaptcha', 'turnstile')
  AND default_provider_id IS NULL
  AND NOT EXISTS (
      SELECT 1
      FROM shz_antibot_providers
      WHERE shz_antibot_providers.provider = shz_antibot_settings.provider
        AND COALESCE(shz_antibot_providers.site_key, '') = COALESCE(shz_antibot_settings.site_key, '')
      LIMIT 1
  );

UPDATE shz_antibot_settings
SET default_provider_id = (
        SELECT id
        FROM shz_antibot_providers
        WHERE shz_antibot_providers.provider = shz_antibot_settings.provider
          AND shz_antibot_providers.status = 1
        ORDER BY id ASC
        LIMIT 1
    )
WHERE provider IN ('recaptcha', 'turnstile')
  AND default_provider_id IS NULL;
