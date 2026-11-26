ALTER TABLE accountants
    ADD COLUMN IF NOT EXISTS document_type ENUM('cnpj', 'cpf', 'unknown') NOT NULL DEFAULT 'unknown' AFTER document,
    ADD INDEX IF NOT EXISTS idx_accountants_document_type (tenant_id, document_type);

UPDATE accountants
SET document_type = CASE
    WHEN document IS NULL OR TRIM(document) = '' THEN 'unknown'
    WHEN CHAR_LENGTH(REGEXP_REPLACE(document, '[^0-9]', '')) = 11 THEN 'cpf'
    WHEN CHAR_LENGTH(REGEXP_REPLACE(document, '[^A-Za-z0-9]', '')) = 14 THEN 'cnpj'
    ELSE 'unknown'
END
WHERE document_type = 'unknown';
