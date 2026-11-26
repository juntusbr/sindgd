-- Fase 15N: Fundação Bolepix BB/Sicoob.
-- Boleto segue como entidade principal; Pix fica vinculado ao boleto quando a conta permitir.

ALTER TABLE bank_accounts
    ADD COLUMN IF NOT EXISTS bolepix_enabled TINYINT(1) NOT NULL DEFAULT 0
        COMMENT 'Quando ativo, boletos API desta conta solicitam QR Code Pix/Bolepix ao banco'
        AFTER boleto_registration_enabled,
    ADD COLUMN IF NOT EXISTS pix_key VARCHAR(140) NULL
        COMMENT 'Chave Pix operacional da conta, validada de forma leve'
        AFTER bolepix_enabled,
    ADD COLUMN IF NOT EXISTS pix_key_type VARCHAR(20) NULL
        COMMENT 'cpf, cnpj, email, phone ou random'
        AFTER pix_key,
    ADD COLUMN IF NOT EXISTS pix_expiration_seconds INT UNSIGNED NOT NULL DEFAULT 86400
        COMMENT 'Expiração operacional sugerida para Pix dinâmico quando suportada pelo banco'
        AFTER pix_key_type;

ALTER TABLE boletos
    ADD COLUMN IF NOT EXISTS pix_txid VARCHAR(35) NULL
        COMMENT 'Identificador Pix vinculado ao boleto/Bolepix'
        AFTER codigo_barras,
    ADD COLUMN IF NOT EXISTS pix_qr_code TEXT NULL
        COMMENT 'Payload QR Code Pix retornado pelo banco'
        AFTER pix_txid,
    ADD COLUMN IF NOT EXISTS pix_copy_paste TEXT NULL
        COMMENT 'Pix copia-e-cola retornado pelo banco'
        AFTER pix_qr_code,
    ADD COLUMN IF NOT EXISTS pix_location_id VARCHAR(80) NULL
        COMMENT 'Identificador de location Pix quando fornecido pelo banco'
        AFTER pix_copy_paste,
    ADD COLUMN IF NOT EXISTS pix_status VARCHAR(20) NOT NULL DEFAULT 'none'
        COMMENT 'none, active, paid, error'
        AFTER pix_location_id,
    ADD COLUMN IF NOT EXISTS pix_paid_at DATETIME NULL
        COMMENT 'Data/hora de confirmação de pagamento Pix via webhook'
        AFTER pix_status,
    ADD COLUMN IF NOT EXISTS pix_end_to_end_id VARCHAR(40) NULL
        COMMENT 'EndToEndId Pix confirmado pelo banco'
        AFTER pix_paid_at;

SET @idx_boletos_pix_txid := (
    SELECT COUNT(*) FROM information_schema.statistics
    WHERE table_schema = DATABASE()
      AND table_name = 'boletos'
      AND index_name = 'idx_boletos_pix_txid'
);
SET @sql_boletos_pix_txid := IF(
    @idx_boletos_pix_txid = 0,
    'CREATE INDEX idx_boletos_pix_txid ON boletos (tenant_id, pix_txid)',
    'DO 0'
);
PREPARE stmt_boletos_pix_txid FROM @sql_boletos_pix_txid;
EXECUTE stmt_boletos_pix_txid;
DEALLOCATE PREPARE stmt_boletos_pix_txid;

SET @idx_boletos_pix_e2eid := (
    SELECT COUNT(*) FROM information_schema.statistics
    WHERE table_schema = DATABASE()
      AND table_name = 'boletos'
      AND index_name = 'idx_boletos_pix_e2eid'
);
SET @sql_boletos_pix_e2eid := IF(
    @idx_boletos_pix_e2eid = 0,
    'CREATE INDEX idx_boletos_pix_e2eid ON boletos (tenant_id, pix_end_to_end_id)',
    'DO 0'
);
PREPARE stmt_boletos_pix_e2eid FROM @sql_boletos_pix_e2eid;
EXECUTE stmt_boletos_pix_e2eid;
DEALLOCATE PREPARE stmt_boletos_pix_e2eid;
