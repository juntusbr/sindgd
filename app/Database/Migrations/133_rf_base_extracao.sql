-- Data de extração da base de CNPJ da Receita Federal por competência.
-- Lida do nome dos arquivos publicados pela Receita (ex.: ...D61010.CNAECSV = 10/10/2026)
-- e exibida na Prospecção RF ("Dados extraídos em ...").
CREATE TABLE IF NOT EXISTS rf_base_extracao (
    competencia CHAR(7) NOT NULL PRIMARY KEY,
    extraido_em DATE NOT NULL,
    arquivo VARCHAR(120) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);
