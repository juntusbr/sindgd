# 2026-08-03 — Relatório Mês a Mês: Resumo por Mês

**Data:** 2026-08-03  
**Status:** Entregue

## Contexto

No modo "Mês a Mês" do Relatório de Contribuições Pagas, o bloco "Resumo" exibia os
mesmos KPI tiles agregados de todos os outros modos (Total empresas, Valor total, Juros,
Desconto, Total Líquido). Isso era redundante: a tabela abaixo já estava dividida em
grupos de mês com subtotal e total geral. O resumo deveria espelhar essa estrutura.

## O que foi implementado

### Tela (`views/pages/relatorios.php`)

- Novo elemento `<div id="paymentsMonthSummary">` com tabela de duas colunas
  (Mês / Valor recebido) e linha de total geral no `<tfoot>`, adicionado como irmão
  do `#paymentsTotalsBar` dentro do mesmo card.
- Nova função `renderMonthSummary(rows)`: agrupa por `paid_at.substring(0, 7)`,
  soma `amount_paid` por mês usando `monthLabel()` para formatar "Janeiro/2026",
  preenche o tbody e o total geral.
- `renderPayments()` no branch `mode === 'month'`: esconde `#paymentsTotalsBar`,
  mostra `#paymentsMonthSummary` e chama `renderMonthSummary(rows)`. Não chama
  `renderPaymentsTotals()` — os KPI tiles não são relevantes nesse modo.
- `renderPaymentsTotals()` (branch `totals === null`) e `clearPaymentsExtras()`:
  também ocultam `#paymentsMonthSummary` para garantir limpeza ao trocar de modo.

### Impressão (`app/Controllers/RelatoriosController.php`)

- `reportSummaryMetrics()`: novo branch para `report === 'payments'` e
  `payment_mode === 'month'`. Agrupa as linhas do print pelo índice da coluna
  "Dt. Pagto" (primeiros 7 caracteres), soma "Pago pelo Contribuinte" por mês,
  e retorna uma métrica por mês + "Total Geral". O branch tem precedência sobre o
  bloco de KPIs agregados.

## Arquivos modificados

| Arquivo | Mudança |
|---|---|
| `views/pages/relatorios.php` | HTML `#paymentsMonthSummary`; `renderMonthSummary()`; ajustes em `renderPayments()`, `renderPaymentsTotals()` e `clearPaymentsExtras()` |
| `app/Controllers/RelatoriosController.php` | `reportSummaryMetrics()` — branch month-mode antes do bloco de KPIs |
