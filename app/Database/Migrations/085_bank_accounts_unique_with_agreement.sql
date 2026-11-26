ALTER TABLE bank_accounts
    DROP INDEX uq_bank_accounts_tenant_branch_number_digit,
    ADD UNIQUE KEY uq_bank_accounts_tenant_branch_number_digit_agreement
        (tenant_id, branch_id, number, digit, agreement_code);
