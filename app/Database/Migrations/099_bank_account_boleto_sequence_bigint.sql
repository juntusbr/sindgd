-- Migration 099: sequencial bancario acima do limite INT.
-- Caixa SITCS pode herdar Nosso Numero legado com 12+ digitos no identificador.

ALTER TABLE bank_accounts
    MODIFY COLUMN next_boleto_number BIGINT UNSIGNED NOT NULL DEFAULT 1;
