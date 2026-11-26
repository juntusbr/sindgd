ALTER TABLE tenants
    ADD COLUMN IF NOT EXISTS grcsu_category ENUM('patronal', 'empregados', 'prof_liberal', 'autonomos') NULL AFTER codigo_sindical;
