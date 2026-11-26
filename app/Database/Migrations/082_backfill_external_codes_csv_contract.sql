UPDATE companies
SET external_code = CAST(id AS CHAR)
WHERE external_code IS NULL OR external_code = '';

UPDATE accountants
SET external_code = CAST(id AS CHAR)
WHERE external_code IS NULL OR external_code = '';
