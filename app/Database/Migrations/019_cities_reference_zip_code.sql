ALTER TABLE cities
    ADD COLUMN IF NOT EXISTS reference_zip_code VARCHAR(9) NULL COMMENT 'CEP de referência operacional do município; não delimita abrangência territorial' AFTER code_ibge;
