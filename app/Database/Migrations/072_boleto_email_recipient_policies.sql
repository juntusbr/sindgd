ALTER TABLE tenant_boleto_email_settings
    ADD COLUMN company_email_policy ENUM('email_1','email_2','email_3','all') NOT NULL DEFAULT 'email_1'
    AFTER email_recipient,
    ADD COLUMN accountant_email_policy ENUM('primary','general','all') NOT NULL DEFAULT 'primary'
    AFTER company_email_policy,
    ADD COLUMN include_company_copy TINYINT(1) NOT NULL DEFAULT 0
    AFTER accountant_email_policy;

ALTER TABLE tenant_mailing_settings
    ADD COLUMN company_email_policy ENUM('email_1','email_2','email_3','all') NOT NULL DEFAULT 'email_1'
    AFTER email_recipient,
    ADD COLUMN accountant_email_policy ENUM('primary','general','all') NOT NULL DEFAULT 'primary'
    AFTER company_email_policy,
    ADD COLUMN include_company_copy TINYINT(1) NOT NULL DEFAULT 0
    AFTER accountant_email_policy;
