ALTER TABLE tenant_boleto_email_settings
    ADD COLUMN send_grouped_pdf TINYINT(1) NOT NULL DEFAULT 0
        COMMENT '1 = envia PDFs agrupados ao escritório (destinatário accountant)'
        AFTER include_company_copy;