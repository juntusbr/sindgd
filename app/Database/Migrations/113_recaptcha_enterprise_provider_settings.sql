ALTER TABLE shz_antibot_providers
    ADD COLUMN IF NOT EXISTS settings_json JSON NULL AFTER enabled_surfaces;
