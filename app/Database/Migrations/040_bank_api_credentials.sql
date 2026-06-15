CREATE TABLE IF NOT EXISTS bank_api_credentials (
    id                       INT UNSIGNED NOT NULL AUTO_INCREMENT,
    bank_account_id          INT UNSIGNED NOT NULL,
    provider                 ENUM('sicoob_api', 'bb_api', 'caixa_sigcb') NOT NULL,
    client_id_enc            TEXT         NOT NULL,
    client_secret_enc        TEXT         NOT NULL,
    certificate_path         VARCHAR(500) NULL DEFAULT NULL,
    certificate_expires_at   DATETIME     NULL DEFAULT NULL,
    certificate_password_enc TEXT         NULL DEFAULT NULL,
    access_token_enc         TEXT         NULL DEFAULT NULL,
    token_expires_at         DATETIME     NULL DEFAULT NULL,
    webhook_secret_enc       TEXT         NULL DEFAULT NULL,
    status                   ENUM('configured', 'testing', 'active', 'error') NOT NULL DEFAULT 'configured',
    last_error               TEXT         NULL DEFAULT NULL,
    created_at               DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at               DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_bank_api_credentials_account (bank_account_id),
    CONSTRAINT fk_bank_api_credentials_account
        FOREIGN KEY (bank_account_id) REFERENCES bank_accounts (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
