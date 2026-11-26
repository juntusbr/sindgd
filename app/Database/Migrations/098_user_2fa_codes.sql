CREATE TABLE IF NOT EXISTS user_2fa_codes (
    id                   INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id              INT UNSIGNED NOT NULL,
    code_hash            CHAR(64) NOT NULL,
    expires_at           TIMESTAMP NOT NULL,
    used_at              TIMESTAMP NULL DEFAULT NULL,
    resend_count         TINYINT UNSIGNED NOT NULL DEFAULT 0,
    resend_blocked_until TIMESTAMP NULL DEFAULT NULL,
    created_at           TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_u2fa_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    UNIQUE KEY uq_u2fa_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
