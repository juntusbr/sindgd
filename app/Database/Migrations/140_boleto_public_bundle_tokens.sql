CREATE TABLE IF NOT EXISTS boleto_public_bundle_tokens (
    id               BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    tenant_id        INT UNSIGNED    NOT NULL,
    token            CHAR(64)        NOT NULL,
    boleto_ids       JSON            NOT NULL,
    expires_at       DATETIME        NOT NULL,
    access_count     INT UNSIGNED    NOT NULL DEFAULT 0,
    last_accessed_at DATETIME        NULL,
    created_at       DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_boleto_bundle_token (token),
    INDEX idx_boleto_bundle_tenant (tenant_id, created_at),
    CONSTRAINT fk_boleto_public_bundle_tokens_tenant
        FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;