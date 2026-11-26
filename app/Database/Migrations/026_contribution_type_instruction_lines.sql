ALTER TABLE contribution_types
    DROP COLUMN boleto_instructions,
    ADD COLUMN instruction_1 VARCHAR(80) NULL AFTER include_bank_fee,
    ADD COLUMN instruction_2 VARCHAR(80) NULL AFTER instruction_1,
    ADD COLUMN instruction_3 VARCHAR(80) NULL AFTER instruction_2,
    ADD COLUMN instruction_4 VARCHAR(80) NULL AFTER instruction_3;
