ALTER TABLE tenants
    ADD COLUMN IF NOT EXISTS shift_due_date_to_business_day TINYINT(1) NOT NULL DEFAULT 0;
