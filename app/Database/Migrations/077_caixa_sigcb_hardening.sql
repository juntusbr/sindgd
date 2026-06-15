-- Hardening Caixa SIGCB: ambiente de teste Caixa e URLs Pix maiores.
-- Caixa usa as mesmas URLs em teste/producao, mas o modo pode ser controlado pelo convenio.

ALTER TABLE bank_api_credentials
    MODIFY environment ENUM('sandbox', 'testing', 'production') NOT NULL DEFAULT 'production';

ALTER TABLE boletos
    MODIFY pix_location_id VARCHAR(500) NULL
        COMMENT 'Identificador/location Pix ou URL Pix quando fornecido pelo banco';
