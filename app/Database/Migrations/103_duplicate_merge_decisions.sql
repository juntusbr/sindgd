CREATE TABLE IF NOT EXISTS duplicate_merge_decisions (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id       INT UNSIGNED NOT NULL,
    group_cnpj      VARCHAR(20)  NOT NULL,
    canonical_id    INT UNSIGNED NOT NULL,
    placeholder_ids JSON         NOT NULL,
    decision        ENUM('merge', 'no_merge') NOT NULL,
    notes           TEXT         NULL DEFAULT NULL,
    decided_by      INT UNSIGNED NOT NULL,
    decided_at      TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    created_at      TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,

    UNIQUE KEY uq_dmd_tenant_group (tenant_id, group_cnpj),
    KEY idx_dmd_tenant_decision   (tenant_id, decision),

    CONSTRAINT fk_dmd_decided_by FOREIGN KEY (decided_by) REFERENCES users (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
