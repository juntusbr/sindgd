ALTER TABLE boletos
    ADD COLUMN IF NOT EXISTS bank_registration_method ENUM('cnab', 'api') NULL DEFAULT NULL AFTER nosso_numero,
    ADD COLUMN IF NOT EXISTS linha_digitavel VARCHAR(60)  NULL DEFAULT NULL AFTER bank_registration_method,
    ADD COLUMN IF NOT EXISTS codigo_barras   VARCHAR(50)  NULL DEFAULT NULL AFTER linha_digitavel;

ALTER TABLE boletos
    MODIFY COLUMN payment_source ENUM('manual', 'bank_return', 'bank_instruction', 'bank_api') NULL DEFAULT NULL;
