-- Redesenho da Direção 2 da integração com o sistema de certificados —
-- substitui o espelho completo por linha (sindg_certificates_history_mirror,
-- migration 126) por artefatos mínimos, decisão da usuária depois de
-- revisar a primeira versão (ver docs/integrations/certificados-historico.md).
-- O SindG não deve guardar cópia da base de certificados de cada tenant, só:
--   1) contagens agregadas por tenant/tipo_processo/exercicio/status, para
--      o "Balanço REPIS" (certificados-plano.md, secao 3c) - sem vincular
--      a nenhum contribuinte especifico.
--   2) um marcador minimo por contribuinte para revogacao pos-aprovacao,
--      sem protocolo, sem codigo de verificacao, sem datas exatas.
--
-- sindg_certificates_sync_tracking existe so para resolver uma tensao
-- tecnica do job incremental (cursor em sindg_certificates_sync_cursor,
-- nunca reprocessa tudo do zero): quando um item reaparece no changes feed
-- porque seu updated_at mudou, e preciso saber o balde (tipo_processo,
-- exercise_year, status) anterior para decrementa-lo e incrementar o novo
-- - senao a contagem agregada diverge com o tempo. Guarda o minimo
-- possivel para isso: uma chave tecnica opaca do item + o ultimo
-- status/exercicio conhecido - nunca guarda protocolo/codigo_verificacao
-- como dado de negocio, so como parte da chave opaca.

CREATE TABLE IF NOT EXISTS sindg_certificates_balance_counts (
    tenant_id INT UNSIGNED NOT NULL,
    tipo_processo VARCHAR(100) NOT NULL COMMENT 'Catalogo do sistema de certificados - ADESAO_REPIS, COMPENSACAO_HORAS, etc.',
    exercise_year SMALLINT UNSIGNED NOT NULL COMMENT 'YEAR(COALESCE(data_aprovacao, updated_at)) no momento em que o item foi processado - ver SindgCertificatesSync::resolveExerciseYear()',
    status VARCHAR(50) NOT NULL COMMENT 'Valor bruto devolvido pelo sistema de certificados (aprovado, finalizado, ...) - nunca reinterpretado aqui',
    quantidade INT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Contador mantido incremental pelo job - nunca recalculado via COUNT(*), nao existe mais espelho por linha para recontar a partir dele',
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (tenant_id, tipo_processo, exercise_year, status),
    CONSTRAINT fk_sindg_certificates_balance_counts_tenant
        FOREIGN KEY (tenant_id) REFERENCES tenants(id)
        ON UPDATE CASCADE
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS sindg_certificates_revocation_markers (
    tenant_id INT UNSIGNED NOT NULL,
    external_code VARCHAR(60) NOT NULL COMMENT 'Casa com companies.external_code (migration 081) - nao o VARCHAR(50) usado no espelho antigo (126), que divergia do tipo real',
    tipo_processo VARCHAR(100) NOT NULL,
    exercise_year SMALLINT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'Primeira vez que este job detectou revogado=true para este contribuinte/tipo/exercicio - nao e a data_revogacao real, que deliberadamente nao e guardada aqui',
    PRIMARY KEY (tenant_id, external_code, tipo_processo, exercise_year),
    CONSTRAINT fk_sindg_certificates_revocation_markers_tenant
        FOREIGN KEY (tenant_id) REFERENCES tenants(id)
        ON UPDATE CASCADE
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS sindg_certificates_sync_tracking (
    tenant_id INT UNSIGNED NOT NULL,
    item_key VARCHAR(80) NOT NULL COMMENT 'cv:{codigo_verificacao} ou ep:{external_code}|{protocolo} - chave tecnica opaca so para saber que duas leituras sao o mesmo item, nunca consultada como dado de negocio',
    last_status VARCHAR(50) NOT NULL COMMENT 'status na ultima vez que este item foi processado - usado so para decrementar o balde certo em sindg_certificates_balance_counts na proxima mudanca',
    last_exercise_year SMALLINT UNSIGNED NOT NULL COMMENT 'exercise_year calculado na ultima vez que este item foi processado - mesmo motivo de last_status; precisa ser guardado porque o exercicio de um item sem data_aprovacao deriva de updated_at, que pode mudar entre leituras',
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (tenant_id, item_key),
    CONSTRAINT fk_sindg_certificates_sync_tracking_tenant
        FOREIGN KEY (tenant_id) REFERENCES tenants(id)
        ON UPDATE CASCADE
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Remove o espelho completo por linha (migration 126) e os dados ja
-- sincronizados nele - decisao explicita da usuaria, nao so uma troca de
-- schema. Nenhum controller/view do SindG le esta tabela (confirmado por
-- busca no repositorio) - seguro dropar, nada quebra. As linhas reais
-- existentes (tenant 9, sincronizadas durante o teste da primeira versao
-- desta integracao) sao removidas sem substituto - o novo desenho
-- descarta dado por linha de proposito.
DROP TABLE IF EXISTS sindg_certificates_history_mirror;

-- Reseta o cursor incremental de todos os tenants configurados. Sem isso,
-- a proxima execucao do job so buscaria itens com updated_at mais novo que
-- o ultimo cursor salvo, e as tres tabelas novas acima ficariam
-- permanentemente incompletas - nunca reveriam o historico que ja existia
-- antes desta migration. fetchCursor() em SindgCertificatesSync.php ja
-- trata ausencia de linha como "comeca do zero" (fallback 1970-01-01),
-- entao TRUNCATE basta, sem precisar reinserir linhas.
TRUNCATE TABLE sindg_certificates_sync_cursor;
