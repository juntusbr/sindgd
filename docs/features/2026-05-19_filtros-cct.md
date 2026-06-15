# Filtros em CCT e Tabelas de Valores

## Objetivo
Melhorar a navegação da tela `/app/cct/` após o agrupamento por tabela lógica, permitindo encontrar rapidamente linhas por tipo, exercício, versão, status, uso e alertas.

## Entrega
- Adicionados filtros client-side:
  - busca livre por tipo, porte ou descrição impressa;
  - tipo de contribuição com campo pesquisável;
  - exercício por digitação com sugestões;
  - versão;
  - status;
  - uso em boletos;
  - alertas de gaps/incompletude.
- Adicionado botão **Limpar**.
- A tela mostra contador de linhas exibidas versus total carregado.

## Decisão
- Os filtros são locais nesta fase, usando os dados já retornados por `GET /api/contribution-rates/`.
- Não houve alteração de banco nem API.
