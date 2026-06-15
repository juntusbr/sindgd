-- Migration 030: Regras oficiais de multa/juros e rastreabilidade de encargos.
-- Percentuais vivem no tipo de contribuição; o boleto persiste o resultado calculado na baixa.

ALTER TABLE contribution_types
    ADD COLUMN IF NOT EXISTS fine_percent DECIMAL(9,6) NOT NULL DEFAULT 0.000000
        COMMENT 'Percentual fixo de multa por atraso. Ex.: 10.000000 = 10%.' AFTER include_bank_fee,
    ADD COLUMN IF NOT EXISTS monthly_interest_percent DECIMAL(9,6) NOT NULL DEFAULT 0.000000
        COMMENT 'Percentual mensal de juros de mora. Juros pro-rata mensal/30.' AFTER fine_percent;

ALTER TABLE boletos
    ADD COLUMN IF NOT EXISTS fine_amount DECIMAL(14,2) NOT NULL DEFAULT 0.00
        COMMENT 'Valor de multa calculado na ultima baixa/calculo de mora.' AFTER amount_original,
    ADD COLUMN IF NOT EXISTS interest_amount DECIMAL(14,2) NOT NULL DEFAULT 0.00
        COMMENT 'Valor de juros calculado na ultima baixa/calculo de mora.' AFTER fine_amount,
    ADD COLUMN IF NOT EXISTS total_due_amount DECIMAL(14,2) NOT NULL DEFAULT 0.00
        COMMENT 'Valor total devido na ultima data de calculo: nominal + multa + juros.' AFTER interest_amount,
    ADD COLUMN IF NOT EXISTS days_late INT UNSIGNED NOT NULL DEFAULT 0
        COMMENT 'Dias de atraso considerados na ultima data de calculo.' AFTER total_due_amount,
    ADD COLUMN IF NOT EXISTS charges_calculated_at TIMESTAMP NULL
        COMMENT 'Data/hora do ultimo calculo de encargos.' AFTER days_late;

UPDATE boletos
SET total_due_amount = amount_original
WHERE total_due_amount = 0.00;
