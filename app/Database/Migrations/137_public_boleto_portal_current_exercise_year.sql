ALTER TABLE tenant_public_boleto_portal_settings
    ADD COLUMN IF NOT EXISTS current_exercise_year SMALLINT UNSIGNED NULL DEFAULT NULL AFTER show_mobile;
