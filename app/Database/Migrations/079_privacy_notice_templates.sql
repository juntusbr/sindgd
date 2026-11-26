CREATE TABLE IF NOT EXISTS privacy_notice_templates (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    scope ENUM('global', 'tenant') NOT NULL DEFAULT 'global',
    tenant_id INT UNSIGNED NULL,
    title VARCHAR(160) NOT NULL DEFAULT 'Aviso público de tratamento de dados',
    body_html MEDIUMTEXT NOT NULL,
    status TINYINT(1) NOT NULL DEFAULT 1,
    created_by INT NULL DEFAULT NULL,
    updated_by INT NULL DEFAULT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_privacy_notice_scope_tenant (scope, tenant_id),
    KEY idx_privacy_notice_status (status),
    CONSTRAINT fk_privacy_notice_tenant
        FOREIGN KEY (tenant_id) REFERENCES tenants(id)
        ON DELETE CASCADE
);
