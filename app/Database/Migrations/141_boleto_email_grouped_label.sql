ALTER TABLE tenant_boleto_email_settings
    MODIFY COLUMN send_grouped_pdf TINYINT(1) NOT NULL DEFAULT 0
        COMMENT '1 = agrupa boletos ao escritório em link público por pacote (até 100), em vez de vários e-mails ou PDF';