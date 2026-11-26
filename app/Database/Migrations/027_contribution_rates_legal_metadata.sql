ALTER TABLE contribution_rates
    ADD COLUMN decision_date     DATE         NULL AFTER version,
    ADD COLUMN standard_due_date DATE         NULL AFTER decision_date,
    ADD COLUMN row_description   VARCHAR(150) NULL AFTER standard_due_date;
