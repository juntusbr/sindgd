CREATE TABLE IF NOT EXISTS boleto_print_batch_marks (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    tenant_id INT UNSIGNED NOT NULL,
    scope_hash CHAR(64) NOT NULL,
    batch_index INT UNSIGNED NOT NULL,
    user_id INT UNSIGNED NOT NULL,
    item_count INT UNSIGNED NOT NULL DEFAULT 0,
    printed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_boleto_print_batch_mark (tenant_id, scope_hash, batch_index),
    KEY idx_boleto_print_batch_marks_scope (tenant_id, scope_hash)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;