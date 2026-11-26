# Mapeamento Caixa SIGCB SOAP/XML

**Data:** 2026-05-14  
**Tipo:** documentação técnica e roadmap, sem entrega funcional.

## Objetivo

Registrar a decisão arquitetural para a futura integração Caixa Econômica Federal (Banco 104), evitando tratar o SIGCB como REST/JSON. A Caixa será implementada como WebService SOAP/XML SIBAR/SIGCB, com CNAB 240 como contingência operacional permanente.

## Decisões

- Provider futuro: `caixa_sigcb`.
- Não usar OAuth2 para Caixa SIGCB.
- Usar SSL/HTTPS conforme manual SIGCB; certificado de cliente/mTLS só deve ser exigido se a Caixa confirmar no convênio específico.
- Calcular `<AUTENTICACAO>` com SHA-256 binário + Base64.
- Usar CNAB 240 Caixa como fallback permanente.
- Não prometer webhook Caixa.
- Não implementar envio de boleto por e-mail via banco nesta fase.
- Confirmar com a Caixa a adequação do SIGCB para CNPJ alfanumérico da Receita Federal: XML, `<AUTENTICACAO>` e CNAB 240.

## Bolepix Caixa

O manual do WebService indica suporte a cobrança híbrida via `TIPO = HIBRIDO`. Quando implementado, o provider deve capturar `<QRCODE>` e `<URL_QRCODE>` e alimentar os campos Pix já existentes em `boletos`.

## Arquivos Atualizados

- `docs/roadmap/cnab-remessa-retorno-bancario.md`
- `docs/roadmap/README.md`
- `docs/roadmap/caixa-sigcb-soap-cnab.md`
- `docs/api_endpoints.md`
- `docs/database_schema.md`
- `docs/features/README.md`

## Referências Locais

- `docs/docCAIXA_webservice/WEBSERVICE-XML-COBRANCA-BANCARIA.pdf`
- `docs/docCAIXA_webservice/Manual_de_Leiaute_de_Arquivo_Eletronico_CNAB_240.pdf`
- `docs/docCAIXA_webservice/ESP_COD_BARRAS_SIGCB_COBRANCA_CAIXA.pdf`
- `docs/docCAIXA_webservice/Cartilha_Cobranca_Bancaria_Internet_Banking.pdf`
- `docs/docCAIXA_webservice/MANUAL_TRANSMISSAO_ARQUIVOS_COBRANCA_BANCARIA_IBC.pdf`

## Próximo Passo

Implementar `CaixaSigcbProvider` e `CaixaCnab240Provider` apenas quando houver convênio e credenciais reais para homologação; certificado de cliente será usado apenas se a Caixa exigir no convênio.
