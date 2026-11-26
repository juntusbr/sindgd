CREATE TABLE IF NOT EXISTS tenant_public_boleto_portal_settings (
    tenant_id INT UNSIGNED NOT NULL PRIMARY KEY,
    enabled TINYINT(1) NOT NULL DEFAULT 0,
    captcha_enabled TINYINT(1) NOT NULL DEFAULT 1,
    privacy_link_enabled TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_public_boleto_portal_settings_tenant
        FOREIGN KEY (tenant_id) REFERENCES tenants(id)
        ON UPDATE CASCADE ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS tenant_public_boleto_portal_types (
    tenant_id INT UNSIGNED NOT NULL,
    contribution_type_id INT UNSIGNED NOT NULL,
    status TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (tenant_id, contribution_type_id),
    INDEX idx_public_boleto_portal_types_status (tenant_id, status),
    CONSTRAINT fk_public_boleto_portal_types_tenant
        FOREIGN KEY (tenant_id) REFERENCES tenants(id)
        ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_public_boleto_portal_types_type
        FOREIGN KEY (contribution_type_id) REFERENCES contribution_types(id)
        ON UPDATE CASCADE ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS public_boleto_portal_access_logs (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id INT UNSIGNED NULL,
    ip_hash CHAR(64) NOT NULL,
    document_hash CHAR(64) NULL,
    document_masked VARCHAR(32) NULL,
    action VARCHAR(40) NOT NULL DEFAULT 'search',
    status_code SMALLINT UNSIGNED NOT NULL,
    message VARCHAR(255) NULL,
    result_count INT UNSIGNED NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_public_boleto_portal_rate (tenant_id, ip_hash, document_hash, created_at),
    INDEX idx_public_boleto_portal_created (tenant_id, created_at),
    CONSTRAINT fk_public_boleto_portal_access_tenant
        FOREIGN KEY (tenant_id) REFERENCES tenants(id)
        ON UPDATE CASCADE ON DELETE SET NULL
);

INSERT INTO tenant_public_boleto_portal_settings (tenant_id, enabled, captcha_enabled, privacy_link_enabled)
SELECT id, 0, 1, 0
FROM tenants
WHERE id = 13
ON DUPLICATE KEY UPDATE captcha_enabled = VALUES(captcha_enabled);

INSERT INTO tenant_public_boleto_portal_types (tenant_id, contribution_type_id, status)
SELECT tenant_id, id, 1
FROM contribution_types
WHERE tenant_id = 13
  AND status = 1
  AND UPPER(description) LIKE '%PATRONAL%'
ON DUPLICATE KEY UPDATE status = VALUES(status);
