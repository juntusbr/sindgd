-- Parcelamento na geração: até 3 boletos ativos na mesma faixa (contribuinte + tipo + exercício + CCT),
-- um por número de parcela. Boletos já existentes permanecem como parcela 1 de 1.

ALTER TABLE boletos
    ADD COLUMN IF NOT EXISTS installment_number TINYINT UNSIGNED NOT NULL DEFAULT 1
        COMMENT 'Número da parcela deste boleto, de 1 a 3.'
        AFTER exercise_year;

ALTER TABLE boletos
    ADD COLUMN IF NOT EXISTS installment_count TINYINT UNSIGNED NOT NULL DEFAULT 1
        COMMENT 'Quantidade de parcelas do lote que originou este boleto.'
        AFTER installment_number;

ALTER TABLE boletos
    DROP INDEX IF EXISTS uq_boletos_generation_guard;

ALTER TABLE boletos
    ADD UNIQUE INDEX uq_boletos_generation_guard (
        tenant_id,
        company_id,
        contribution_type_id,
        exercise_year,
        contribution_rate_id,
        installment_number,
        generation_guard_active
    );
