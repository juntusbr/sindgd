ALTER TABLE bank_branches
    ADD COLUMN contact_name VARCHAR(120) NULL AFTER name,
    ADD COLUMN phone VARCHAR(30) NULL AFTER contact_name;

ALTER TABLE bank_accounts
    ADD COLUMN wallet_code VARCHAR(30) NULL AFTER agreement_code,
    ADD COLUMN wallet_variation VARCHAR(30) NULL AFTER wallet_code,
    ADD COLUMN next_batch_number INT UNSIGNED NOT NULL DEFAULT 1 AFTER boleto_fee,
    ADD COLUMN next_boleto_number INT UNSIGNED NOT NULL DEFAULT 1 AFTER next_batch_number;
