ALTER TABLE user_2fa_codes
    ADD COLUMN flow_started_at TIMESTAMP NULL DEFAULT NULL AFTER expires_at;

UPDATE user_2fa_codes
SET flow_started_at = created_at
WHERE flow_started_at IS NULL;

ALTER TABLE user_2fa_codes
    MODIFY COLUMN flow_started_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP AFTER expires_at;
