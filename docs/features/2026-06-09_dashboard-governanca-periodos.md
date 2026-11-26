# 2026-06-09 - Dashboard de Governança com Períodos e Drilldowns

## Objetivo
Refinar o dashboard do tenant em `/app/dashboard/` para apoiar leitura gerencial da operação: filtros por período, nomenclatura correta de Contribuintes e análises rápidas por cards clicáveis.

## Entrega
- Card `CCT Ativas` substituído por `Contribuintes pagantes`.
- Filtros de período adicionados:
  - ano;
  - mês;
  - semana.
- Cards financeiros e gráfico principal passam a respeitar o período selecionado.
- `Contribuintes ativos` permanece uma fotografia atual da base ativa.
- Gráfico principal passa a variar por granularidade:
  - ano: arrecadação por mês;
  - mês: arrecadação por dia;
  - semana: arrecadação por dia da semana.

## Drilldowns
- Card `Contribuintes ativos` abre modal com:
  - evolução cadastral usando `companies.registered_at`;
  - expansão territorial por cidade/base.
- Card `Contribuintes pagantes` abre modal comparando o período atual com o período anterior equivalente:
  - continuaram pagando;
  - começaram ou retornaram a pagar;
  - pararam de pagar.

## API
`GET /api/dashboard/stats/` aceita filtros opcionais:

| Parâmetro | Exemplo | Uso |
| --- | --- | --- |
| `period=year` | `period=year&year=2026` | Visão anual. |
| `period=month` | `period=month&year=2026&month=6` | Visão mensal. |
| `period=week` | `period=week&date=2026-06-09` | Visão semanal pela data de referência. |

Sem parâmetros, a API usa o ano atual.

## Regras de Métrica
- `Total arrecadado`: soma `amount_paid` de boletos `paid` ou `partial` no período.
- `Contribuintes pagantes`: conta contribuintes distintos com boleto `paid` ou `partial`, `amount_paid > 0` e `paid_at` dentro do período.
- `Boletos emitidos`: conta boletos não cancelados criados no período.
- Boletos cancelados ficam fora das métricas financeiras.

## UX
- Dashboard recebeu ajuda contextual global.
- Selects curtos e longos passam a usar a mesma aparência visual no dropdown:
  - listas curtas funcionam como seletor;
  - listas longas funcionam como busca.
- Tudo funciona sem reload e sem `window.alert()`.

## Arquivos Modificados
- `app/Controllers/DashboardController.php`
- `views/pages/tenant_dashboard.php`
- `public/assets/js/page_help.js`
- `public/assets/js/searchable_select.js`
