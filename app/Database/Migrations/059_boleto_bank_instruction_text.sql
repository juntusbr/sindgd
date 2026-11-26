ALTER TABLE contribution_type_boleto_settings
    ADD COLUMN IF NOT EXISTS bank_instruction_table_text VARCHAR(160) NULL
        AFTER after_table_text;

UPDATE contribution_type_boleto_settings
SET bank_instruction_table_text = 'SEGUIR TABELA DE CONTRIBUIÇÃO PARA PAGAMENTO'
WHERE bank_instruction_table_text IS NULL;
