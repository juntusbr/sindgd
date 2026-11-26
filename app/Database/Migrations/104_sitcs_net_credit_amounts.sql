ALTER TABLE boletos
    ADD COLUMN IF NOT EXISTS sitcs_net_credit_amount DECIMAL(14,2) NULL AFTER amount_paid,
    ADD COLUMN IF NOT EXISTS sitcs_distribution_amount DECIMAL(14,2) NOT NULL DEFAULT 0.00 AFTER sitcs_net_credit_amount;

ALTER TABLE cnab_return_items
    ADD COLUMN IF NOT EXISTS gross_paid_amount DECIMAL(14,2) NULL AFTER paid_amount,
    ADD COLUMN IF NOT EXISTS net_credit_amount DECIMAL(14,2) NULL AFTER gross_paid_amount,
    ADD COLUMN IF NOT EXISTS distribution_amount DECIMAL(14,2) NOT NULL DEFAULT 0.00 AFTER net_credit_amount;
