-- CNPJ completo criptografado apenas para consultas "não cadastrado" (404),
-- para relatório interno do sindicato (prospecção de cadastro). Não exposto na API pública.
ALTER TABLE public_boleto_portal_access_logs
    ADD COLUMN document_enc TEXT NULL AFTER document_masked;