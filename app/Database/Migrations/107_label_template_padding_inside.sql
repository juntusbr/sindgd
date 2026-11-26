ALTER TABLE mailing_label_templates
    ADD COLUMN padding_inside_y_mm DECIMAL(5,2) NOT NULL DEFAULT 7.00
        COMMENT 'Padding vertical interno da etiqueta (mm)' AFTER gap_y_mm,
    ADD COLUMN padding_inside_x_mm DECIMAL(5,2) NOT NULL DEFAULT 6.00
        COMMENT 'Padding horizontal interno da etiqueta (mm)' AFTER padding_inside_y_mm;
