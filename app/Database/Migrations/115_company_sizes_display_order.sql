ALTER TABLE company_sizes
    ADD COLUMN IF NOT EXISTS display_order INT NOT NULL DEFAULT 500 AFTER name;

UPDATE company_sizes
SET display_order = CASE UPPER(acronym)
    WHEN 'MEI' THEN 10
    WHEN 'ME' THEN 20
    WHEN 'EPP' THEN 30
    WHEN 'DEMAIS' THEN 40
    WHEN 'INDEF' THEN 900
    ELSE display_order
END
WHERE display_order = 500;
