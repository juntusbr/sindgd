# Textos Institucionais de Boleto

## Objetivo
Criar uma área configurável para os textos longos do boleto, separando a carta/informativo institucional das instruções curtas de cedente/banco.

## Entrega
- Migration `056_boleto_template_settings.sql`.
- Nova aba **Boletos e Textos** em `/app/institucional/`.
- Endpoints:
  - `GET /api/settings/boleto-template/`;
  - `POST /api/settings/boleto-template/`.
- Segunda via HTML passa a renderizar:
  - logo/código sindical/e-mail de contribuição conforme configuração;
  - texto institucional de cabeçalho;
  - texto por tipo de contribuição antes da cobrança;
  - texto de multa/juros;
  - texto institucional após a área de valores;
  - rodapé institucional.

## Decisão Técnica
As linhas `instruction_1..4` de `contribution_types` continuam existindo, mas são instruções curtas do cedente/banco. Elas não devem carregar a carta longa do sindicato, textos legais extensos ou argumentos institucionais.

## Pendências
- Extrair o HTML da segunda via para templates dedicados.
- Implementar layout inicial `araraquara_legacy`.
- Renderizar tabela real de valores CCT no informativo quando `show_rates_table = 1`.
