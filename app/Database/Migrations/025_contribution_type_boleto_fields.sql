ALTER TABLE contribution_types
    DROP INDEX uq_contribution_types_tenant_code,
    DROP COLUMN code;

ALTER TABLE contribution_types
    ADD COLUMN include_bank_fee TINYINT(1) NOT NULL DEFAULT 0 AFTER calculation_strategy,
    ADD COLUMN boleto_instructions TEXT NULL AFTER include_bank_fee;

ALTER TABLE bank_accounts
    ADD COLUMN boleto_fee DECIMAL(14,2) NOT NULL DEFAULT 0.00 AFTER purpose;
