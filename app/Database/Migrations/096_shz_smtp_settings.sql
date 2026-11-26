-- Migration 096: SMTP global SHZ para envios de autenticação (recuperação de senha, 2FA).

CREATE TABLE IF NOT EXISTS shz_smtp_settings (
    id                INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    smtp_host         VARCHAR(255) NOT NULL,
    smtp_port         SMALLINT UNSIGNED NOT NULL DEFAULT 587,
    smtp_encryption   ENUM('tls', 'ssl', 'none') NOT NULL DEFAULT 'tls',
    smtp_user         VARCHAR(255) NOT NULL,
    smtp_password_enc TEXT NOT NULL,
    smtp_from_email   VARCHAR(255) NOT NULL,
    smtp_from_name    VARCHAR(150) NOT NULL DEFAULT 'SindG',
    last_test_status  ENUM('not_tested', 'success', 'error') NOT NULL DEFAULT 'not_tested',
    last_test_message VARCHAR(255) NULL,
    last_tested_at    DATETIME NULL,
    updated_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
