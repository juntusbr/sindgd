-- Flag opt-in por tenant: quando 1, o endpoint de exercício atual
-- (GET /api/integrations/certificates/exercise/current) também retorna
-- decision_date (data da assembleia/CCT, de contribution_rates) para o
-- sistema de Certificados sincronizar
-- configuracoes_anuais.data_convencao_geral. exercise_year é sempre
-- retornado nesse endpoint, independente desta flag — só a data de
-- convenção é opcional, já que nem todo tenant necessariamente quer
-- sincronizar esse dado.

ALTER TABLE sindg_certificates_credentials
    ADD COLUMN IF NOT EXISTS sincronizar_data_convencao TINYINT(1) NOT NULL DEFAULT 0
        COMMENT 'Quando 1, o endpoint de exercicio atual tambem retorna decision_date (data da assembleia/CCT) para o sistema de Certificados sincronizar configuracoes_anuais.data_convencao_geral.';
