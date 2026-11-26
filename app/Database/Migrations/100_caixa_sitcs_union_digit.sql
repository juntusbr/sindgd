ALTER TABLE bank_accounts
    ADD COLUMN IF NOT EXISTS caixa_sitcs_union_digit CHAR(1) NULL DEFAULT NULL AFTER caixa_sitcs_union_code_5;
