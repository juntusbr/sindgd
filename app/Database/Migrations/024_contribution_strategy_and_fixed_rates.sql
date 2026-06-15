ALTER TABLE contribution_types
    ADD COLUMN calculation_strategy ENUM('progressive', 'fixed_by_size') NOT NULL DEFAULT 'progressive'
    AFTER periodicity;

ALTER TABLE contribution_rates
    ADD COLUMN company_size_id INT UNSIGNED NULL DEFAULT NULL AFTER contribution_type_id,
    ADD CONSTRAINT fk_rates_company_size
        FOREIGN KEY (company_size_id) REFERENCES company_sizes(id)
        ON DELETE RESTRICT ON UPDATE CASCADE;
