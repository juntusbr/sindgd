-- Soft delete de boletos só na plataforma.
-- A linha permanece. O status não muda. O título no banco não é cancelado
-- e nenhuma instrução CNAB é gerada por esta coluna.
-- uq_boletos_generation_guard NÃO é alterada: boleto com deleted_at continua
-- impedindo nova emissão para o mesmo contribuinte + tipo + exercício + faixa.

ALTER TABLE boletos
    ADD COLUMN IF NOT EXISTS deleted_at DATETIME NULL DEFAULT NULL
        COMMENT 'Remoção apenas na plataforma. NULL = visível. O título no banco não é cancelado.' AFTER updated_at,
    ADD COLUMN IF NOT EXISTS deleted_by INT UNSIGNED NULL
        COMMENT 'Usuário que removeu o boleto da plataforma.' AFTER deleted_at,
    ADD INDEX IF NOT EXISTS idx_boletos_deleted_at (tenant_id, deleted_at);
