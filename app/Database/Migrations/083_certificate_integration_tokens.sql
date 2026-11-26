CREATE TABLE IF NOT EXISTS tenant_integration_tokens (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id INT UNSIGNED NOT NULL,
    name VARCHAR(120) NOT NULL,
    scope VARCHAR(120) NOT NULL DEFAULT 'certificates.read',
    token_hash CHAR(64) NOT NULL,
    token_prefix VARCHAR(16) NULL,
    status TINYINT(1) NOT NULL DEFAULT 1,
    expires_at DATETIME NULL,
    last_used_at DATETIME NULL,
    revoked_at DATETIME NULL,
    created_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_tenant_integration_tokens_hash (token_hash),
    KEY idx_tenant_integration_tokens_tenant_scope (tenant_id, scope, status),
    KEY idx_tenant_integration_tokens_last_used (tenant_id, last_used_at),
    CONSTRAINT fk_tenant_integration_tokens_tenant
        FOREIGN KEY (tenant_id) REFERENCES tenants(id)
        ON UPDATE CASCADE
        ON DELETE CASCADE,
    CONSTRAINT fk_tenant_integration_tokens_created_by
        FOREIGN KEY (created_by) REFERENCES users(id)
        ON UPDATE CASCADE
        ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS integration_api_logs (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id INT UNSIGNED NULL,
    token_id INT UNSIGNED NULL,
    integration VARCHAR(80) NOT NULL DEFAULT 'certificates',
    endpoint VARCHAR(180) NOT NULL,
    ip_address VARCHAR(80) NULL,
    params_json JSON NULL,
    status_code SMALLINT UNSIGNED NOT NULL,
    response_count INT UNSIGNED NULL,
    duration_ms INT UNSIGNED NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_integration_api_logs_tenant_created (tenant_id, created_at),
    KEY idx_integration_api_logs_token_created (token_id, created_at),
    KEY idx_integration_api_logs_endpoint (integration, endpoint),
    CONSTRAINT fk_integration_api_logs_tenant
        FOREIGN KEY (tenant_id) REFERENCES tenants(id)
        ON UPDATE CASCADE
        ON DELETE SET NULL,
    CONSTRAINT fk_integration_api_logs_token
        FOREIGN KEY (token_id) REFERENCES tenant_integration_tokens(id)
        ON UPDATE CASCADE
        ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
