-- Detalhe item a item das tarifas bancárias somadas em boletos.bank_fee.
-- Mesmo "Carimbo de Tarifa" imutável de bank_fee (ver
-- docs/01_historico_tarifas_bancarias.md): gravado junto com bank_fee no
-- momento da liquidação, a partir de listaHistorico da resposta da API do
-- banco (queryBoletoStatus) ou do arquivo de movimentação Sicoob — nunca
-- recalculado retroativamente por job de manutenção.

ALTER TABLE boletos
    ADD COLUMN IF NOT EXISTS bank_fee_breakdown JSON NULL
        COMMENT 'Detalhe item a item (descricao/valor/data) das tarifas somadas em bank_fee. NULL quando bank_fee veio de configuração (bank_accounts.boleto_fee) ou de um total agregado sem composição conhecida.' AFTER bank_fee;
