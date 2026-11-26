ALTER TABLE bank_accounts
    ADD COLUMN IF NOT EXISTS caixa_sitcs_enabled TINYINT(1) NOT NULL DEFAULT 0 AFTER pix_expiration_seconds,
    ADD COLUMN IF NOT EXISTS caixa_sitcs_entity_type CHAR(1) NULL DEFAULT NULL AFTER caixa_sitcs_enabled,
    ADD COLUMN IF NOT EXISTS caixa_sitcs_union_code_5 CHAR(5) NULL DEFAULT NULL AFTER caixa_sitcs_entity_type,
    ADD COLUMN IF NOT EXISTS caixa_sitcs_payment_type ENUM('fixed', 'any', 'range') NOT NULL DEFAULT 'fixed' AFTER caixa_sitcs_union_code_5,
    ADD COLUMN IF NOT EXISTS caixa_sitcs_min_amount DECIMAL(14,2) NULL DEFAULT NULL AFTER caixa_sitcs_payment_type,
    ADD COLUMN IF NOT EXISTS caixa_sitcs_max_amount DECIMAL(14,2) NULL DEFAULT NULL AFTER caixa_sitcs_min_amount,
    ADD INDEX IF NOT EXISTS idx_bank_accounts_caixa_sitcs (tenant_id, caixa_sitcs_enabled);

ALTER TABLE boletos
    MODIFY COLUMN bank_registration_method ENUM('cnab', 'api', 'caixa_sitcs') NULL DEFAULT NULL;

-- Fase 29: Guias Caixa SITCS via CNAB240.
-- Caixa 104 para Contribuicao Sindical Urbana passa a ser operada como guia SITCS,
-- com transmissao manual no Conexao SITCS/Portal da Entidade.
