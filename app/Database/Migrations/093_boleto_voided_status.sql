-- Fase 29B: desconsideração auditada de boletos baixados em duplicidade.
-- Não apaga boletos pagos; preserva histórico e remove o item dos totais financeiros.

ALTER TABLE boletos
    MODIFY COLUMN status ENUM('open', 'paid', 'partial', 'cancelled', 'voided') NOT NULL DEFAULT 'open',
    ADD COLUMN IF NOT EXISTS voided_at TIMESTAMP NULL
        COMMENT 'Data/hora em que o boleto foi desconsiderado da arrecadação.' AFTER payment_notes,
    ADD COLUMN IF NOT EXISTS voided_by INT UNSIGNED NULL
        COMMENT 'Usuário que desconsiderou o boleto.' AFTER voided_at,
    ADD COLUMN IF NOT EXISTS void_reason VARCHAR(500) NULL
        COMMENT 'Justificativa da desconsideração/anulação auditada.' AFTER voided_by,
    ADD COLUMN IF NOT EXISTS voided_original_status ENUM('open', 'paid', 'partial', 'cancelled') NULL
        COMMENT 'Status anterior, usado para reversão auditada.' AFTER void_reason,
    ADD INDEX IF NOT EXISTS idx_boletos_voided (tenant_id, voided_at);
