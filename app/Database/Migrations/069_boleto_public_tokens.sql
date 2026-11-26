CREATE TABLE IF NOT EXISTS boleto_public_tokens (
    id               BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    tenant_id        INT UNSIGNED    NOT NULL,
    boleto_id        BIGINT UNSIGNED NOT NULL,
    token            CHAR(64)        NOT NULL,
    expires_at       DATETIME        NOT NULL,
    access_count     INT UNSIGNED    NOT NULL DEFAULT 0,
    last_accessed_at DATETIME        NULL,
    created_at       DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_token (token),
    INDEX idx_tenant_boleto (tenant_id, boleto_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
