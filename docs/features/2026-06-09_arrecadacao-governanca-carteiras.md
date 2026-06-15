# Arrecadacao com Governanca por Carteiras

## Objetivo
Refinar a pagina `/app/arrecadacao/` como painel operacional de tesouraria e governanca, alinhando-a aos filtros adicionados em Boletos e ao dashboard gerencial.

## Entrega
- Novos filtros operacionais:
  - escritorio;
  - contribuinte;
  - cidade/base.
- Novos indicadores nos cards:
  - contribuintes pagantes;
  - contribuintes inadimplentes;
  - taxa de recebimento.
- Novas abas:
  - Por Escritorio;
  - Por Cidade/Base.
- Lotes passam a respeitar filtros que dependem dos boletos vinculados ao lote, como escritorio, contribuinte, cidade, status e pagamento.

## Decisoes
- Arrecadacao permanece painel operacional, nao substitui Relatorios.
- Extrato Bancario e Conciliacao continuam com filtros proprios por conta e periodo.
- Escritório representa carteira operacional do contador responsavel, usando `companies.id_contador`.
- Cidade/Base usa a cidade vinculada ao contribuinte para leitura territorial.
- Contribuintes pagantes contam contribuintes distintos com boleto `paid` ou `partial` e `amount_paid > 0`.
- Contribuintes inadimplentes contam contribuintes distintos com boletos `open` ou `partial` vencidos.

## Arquivos Principais
- `app/Controllers/ArrecadacaoController.php`
- `views/pages/arrecadacao.php`
- `public/index.php`
- `public/assets/js/page_help.js`
- `docs/api_endpoints.md`
- `docs/test/2026-05-25_roteiro-homologacao-funcionalidades.md`
