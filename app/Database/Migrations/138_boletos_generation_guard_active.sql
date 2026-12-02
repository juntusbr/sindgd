-- A unicidade da faixa (contribuinte + tipo + exercício + CCT) passa a valer só
-- para boleto vigente na plataforma. Cancelados/anulados e removidos (deleted_at)
-- permanecem no histórico e não impedem nova emissão na mesma faixa.

ALTER TABLE boletos
    ADD COLUMN IF NOT EXISTS generation_guard_active TINYINT(1) AS (
        IF(
            deleted_at IS NULL
            AND status NOT IN ('cancelled', 'voided'),
            1,
            NULL
        )
    ) STORED
    COMMENT '1 enquanto ocupa a faixa; NULL libera nova geração mantendo o registro.'
    AFTER deleted_by;

ALTER TABLE boletos
    DROP INDEX IF EXISTS uq_boletos_generation_guard;

ALTER TABLE boletos
    ADD UNIQUE INDEX uq_boletos_generation_guard (
        tenant_id,
        company_id,
        contribution_type_id,
        exercise_year,
        contribution_rate_id,
        generation_guard_active
    );