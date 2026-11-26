-- Migration 062: configuração SMTP por tenant para envios institucionais/mala direta.

CREATE TABLE IF NOT EXISTS tenant_smtp_settings (
    tenant_id INT UNSIGNED NOT NULL PRIMARY KEY,
    enabled TINYINT(1) NOT NULL DEFAULT 0,
    allow_mailing TINYINT(1) NOT NULL DEFAULT 0,
    from_name VARCHAR(150) NULL,
    from_email VARCHAR(180) NULL,
    reply_to_email VARCHAR(180) NULL,
    smtp_host VARCHAR(255) NULL,
    smtp_port SMALLINT UNSIGNED NULL,
    smtp_username VARCHAR(180) NULL,
    smtp_password_enc TEXT NULL,
    encryption ENUM('none', 'ssl', 'tls') NOT NULL DEFAULT 'tls',
    auth_required TINYINT(1) NOT NULL DEFAULT 1,
    last_test_status ENUM('not_tested', 'success', 'error') NOT NULL DEFAULT 'not_tested',
    last_test_message VARCHAR(255) NULL,
    last_tested_at DATETIME NULL,
    updated_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_tenant_smtp_settings_tenant
        FOREIGN KEY (tenant_id) REFERENCES tenants(id)
        ON UPDATE CASCADE
        ON DELETE CASCADE,
    CONSTRAINT fk_tenant_smtp_settings_user
        FOREIGN KEY (updated_by) REFERENCES users(id)
        ON UPDATE CASCADE
        ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
