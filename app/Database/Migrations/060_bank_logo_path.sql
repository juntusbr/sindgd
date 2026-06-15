ALTER TABLE banks
    ADD COLUMN IF NOT EXISTS logo_path VARCHAR(255) NULL AFTER name;

UPDATE banks
SET logo_path = CASE code_febraban
    WHEN '001' THEN '/assets/img/banks/bb.svg'
    WHEN '756' THEN '/assets/img/banks/sicoob.svg'
    ELSE logo_path
END
WHERE logo_path IS NULL
  AND code_febraban IN ('001', '756');
