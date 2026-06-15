-- Fase 15O: Conciliação automática por extrato bancário.

ALTER TABLE boletos
    MODIFY COLUMN payment_source ENUM('manual', 'bank_return', 'bank_instruction', 'bank_api', 'bank_reconciliation') NULL DEFAULT NULL;

CREATE TABLE IF NOT EXISTS bank_reconciliation_runs (
    id                INT UNSIGNED NOT NULL AUTO_INCREMENT,
    tenant_id         INT UNSIGNED NOT NULL,
    bank_account_id   INT UNSIGNED NOT NULL,
    provider          VARCHAR(40) NOT NULL,
    date_from         DATE NOT NULL,
    date_to           DATE NOT NULL,
    status            ENUM('completed', 'error') NOT NULL DEFAULT 'completed',
    total_entries     INT UNSIGNED NOT NULL DEFAULT 0,
    matched_count     INT UNSIGNED NOT NULL DEFAULT 0,
    possible_count    INT UNSIGNED NOT NULL DEFAULT 0,
    unmatched_count   INT UNSIGNED NOT NULL DEFAULT 0,
    fee_count         INT UNSIGNED NOT NULL DEFAULT 0,
    refund_count      INT UNSIGNED NOT NULL DEFAULT 0,
    direct_count      INT UNSIGNED NOT NULL DEFAULT 0,
    error_message     TEXT NULL,
    created_by        INT UNSIGNED NULL,
    created_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    PRIMARY KEY (id),
    INDEX idx_bank_reconciliation_runs_tenant (tenant_id, created_at),
    INDEX idx_bank_reconciliation_runs_account (tenant_id, bank_account_id, date_from, date_to),
    CONSTRAINT fk_bank_reconciliation_runs_tenant
        FOREIGN KEY (tenant_id) REFERENCES tenants (id) ON DELETE CASCADE,
    CONSTRAINT fk_bank_reconciliation_runs_account
        FOREIGN KEY (bank_account_id) REFERENCES bank_accounts (id) ON DELETE RESTRICT,
    CONSTRAINT fk_bank_reconciliation_runs_user
        FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS bank_reconciliation_items (
    id                          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    tenant_id                   INT UNSIGNED NOT NULL,
    reconciliation_run_id        INT UNSIGNED NOT NULL,
    bank_statement_entry_id      INT UNSIGNED NOT NULL,
    boleto_id                   INT UNSIGNED NULL,
    status                      ENUM('matched', 'possible_match', 'unmatched', 'fee', 'refund', 'direct_deposit', 'ignored') NOT NULL,
    match_score                 INT UNSIGNED NOT NULL DEFAULT 0,
    match_reason                VARCHAR(255) NULL,
    action                      VARCHAR(40) NULL,
    resolution_reason           TEXT NULL,
    resolved_by                 INT UNSIGNED NULL,
    resolved_at                 DATETIME NULL,
    created_at                  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at                  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    PRIMARY KEY (id),
    UNIQUE KEY uq_bank_reconciliation_item_entry (reconciliation_run_id, bank_statement_entry_id),
    INDEX idx_bank_reconciliation_items_tenant (tenant_id, status),
    INDEX idx_bank_reconciliation_items_boleto (tenant_id, boleto_id),
    CONSTRAINT fk_bank_reconciliation_items_run
        FOREIGN KEY (reconciliation_run_id) REFERENCES bank_reconciliation_runs (id) ON DELETE CASCADE,
    CONSTRAINT fk_bank_reconciliation_items_entry
        FOREIGN KEY (bank_statement_entry_id) REFERENCES bank_statement_entries (id) ON DELETE RESTRICT,
    CONSTRAINT fk_bank_reconciliation_items_boleto
        FOREIGN KEY (boleto_id) REFERENCES boletos (id) ON DELETE SET NULL,
    CONSTRAINT fk_bank_reconciliation_items_user
        FOREIGN KEY (resolved_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO permissions (slug, name, scope, is_assignable)
VALUES ('tenant.arrecadacao.reconcile', 'Executar e resolver conciliação bancária por extrato', 'tenant', 1)
ON DUPLICATE KEY UPDATE name = VALUES(name), scope = VALUES(scope), is_assignable = VALUES(is_assignable);

INSERT INTO role_permissions (role, permission_id)
SELECT 'admin_sindicato', id FROM permissions
WHERE slug = 'tenant.arrecadacao.reconcile'
ON DUPLICATE KEY UPDATE role = VALUES(role);

INSERT INTO role_permissions (role, permission_id)
SELECT 'super_admin', id FROM permissions
WHERE slug = 'tenant.arrecadacao.reconcile'
ON DUPLICATE KEY UPDATE role = VALUES(role);
