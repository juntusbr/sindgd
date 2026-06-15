-- Fase 19: Extrato Bancário BB e Sicoob.
-- Consulta operacional de extratos bancários com snapshots persistidos.

CREATE TABLE IF NOT EXISTS bank_api_token_cache (
    id                 INT UNSIGNED NOT NULL AUTO_INCREMENT,
    credential_id      INT UNSIGNED NOT NULL,
    product            ENUM('cobranca', 'extrato') NOT NULL,
    scope              VARCHAR(255) NULL,
    access_token_enc   TEXT NOT NULL,
    token_expires_at   DATETIME NOT NULL,
    created_at         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    PRIMARY KEY (id),
    UNIQUE KEY uq_bank_api_token_cache_product (credential_id, product, scope),
    CONSTRAINT fk_bank_api_token_cache_credential
        FOREIGN KEY (credential_id) REFERENCES bank_api_credentials (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE bank_api_credentials
    ADD COLUMN IF NOT EXISTS statement_oauth_scope VARCHAR(255) NULL
        COMMENT 'Escopo OAuth2 usado apenas pela API de Extratos; NULL usa padrão do provider'
        AFTER oauth_scope;

CREATE TABLE IF NOT EXISTS bank_statement_queries (
    id                 INT UNSIGNED NOT NULL AUTO_INCREMENT,
    tenant_id          INT UNSIGNED NOT NULL,
    bank_account_id    INT UNSIGNED NOT NULL,
    provider           VARCHAR(40) NOT NULL,
    date_from          DATE NOT NULL,
    date_to            DATE NOT NULL,
    status             ENUM('success', 'error') NOT NULL DEFAULT 'success',
    saldo_atual        DECIMAL(14,2) NULL,
    saldo_anterior     DECIMAL(14,2) NULL,
    saldo_bloqueado    DECIMAL(14,2) NULL,
    total_credit       DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    total_debit        DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    entry_count        INT UNSIGNED NOT NULL DEFAULT 0,
    error_message      TEXT NULL,
    created_by         INT UNSIGNED NULL,
    created_at         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    PRIMARY KEY (id),
    INDEX idx_bank_statement_queries_tenant (tenant_id, created_at),
    INDEX idx_bank_statement_queries_account (tenant_id, bank_account_id, date_from, date_to),
    CONSTRAINT fk_bank_statement_queries_tenant
        FOREIGN KEY (tenant_id) REFERENCES tenants (id) ON DELETE CASCADE,
    CONSTRAINT fk_bank_statement_queries_account
        FOREIGN KEY (bank_account_id) REFERENCES bank_accounts (id) ON DELETE RESTRICT,
    CONSTRAINT fk_bank_statement_queries_user
        FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS bank_statement_entries (
    id                          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    tenant_id                   INT UNSIGNED NOT NULL,
    statement_query_id           INT UNSIGNED NOT NULL,
    bank_account_id              INT UNSIGNED NOT NULL,
    provider                    VARCHAR(40) NOT NULL,
    transaction_id               VARCHAR(120) NULL,
    posted_at                   DATE NULL,
    movement_at                 DATE NULL,
    description                 VARCHAR(255) NULL,
    document_number             VARCHAR(80) NULL,
    direction                   ENUM('credit', 'debit', 'unknown') NOT NULL DEFAULT 'unknown',
    raw_type                    VARCHAR(80) NULL,
    amount                      DECIMAL(14,2) NOT NULL DEFAULT 0.00,
    counterparty_document_masked VARCHAR(32) NULL,
    complement                  VARCHAR(255) NULL,
    payload_normalized          JSON NULL,
    created_at                  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

    PRIMARY KEY (id),
    UNIQUE KEY uq_bank_statement_entry_transaction (tenant_id, bank_account_id, provider, transaction_id),
    INDEX idx_bank_statement_entries_query (statement_query_id),
    INDEX idx_bank_statement_entries_account_date (tenant_id, bank_account_id, posted_at),
    CONSTRAINT fk_bank_statement_entries_query
        FOREIGN KEY (statement_query_id) REFERENCES bank_statement_queries (id) ON DELETE CASCADE,
    CONSTRAINT fk_bank_statement_entries_account
        FOREIGN KEY (bank_account_id) REFERENCES bank_accounts (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO permissions (slug, name, scope, is_assignable)
VALUES
    ('tenant.arrecadacao.bank_statement', 'Consultar e exportar extratos bancários', 'tenant', 1)
ON DUPLICATE KEY UPDATE name = VALUES(name), scope = VALUES(scope), is_assignable = VALUES(is_assignable);

INSERT INTO role_permissions (role, permission_id)
SELECT 'admin_sindicato', id FROM permissions
WHERE slug IN ('tenant.arrecadacao.bank_statement')
ON DUPLICATE KEY UPDATE role = VALUES(role);

INSERT INTO role_permissions (role, permission_id)
SELECT 'super_admin', id FROM permissions
WHERE slug IN ('tenant.arrecadacao.bank_statement')
ON DUPLICATE KEY UPDATE role = VALUES(role);

