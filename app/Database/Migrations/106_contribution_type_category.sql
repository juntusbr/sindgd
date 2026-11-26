ALTER TABLE contribution_types
    ADD COLUMN IF NOT EXISTS category ENUM('sindical', 'patronal', 'outro') NULL DEFAULT NULL
    AFTER is_required_for_certificate;
