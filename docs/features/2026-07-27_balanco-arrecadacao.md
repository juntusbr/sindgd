# Balanço de Arrecadação

**Data:** 2026-07-27  
**Status:** Entregue

## Contexto

O tenant produzia manualmente em Excel um relatório comparando dois exercícios fiscais.
Esta feature substitui esse processo com uma aba "Balanço" na página de Arrecadação.

## O que foi implementado

Nova aba **Balanço** na página Arrecadação, com dois filtros independentes de exercício
(Exercício A e Exercício B) e campos manuais para os dados de REPIS.

### Lógica de negócio

- **No prazo:** `paid_at <= due_date` — boleto liquidado até o vencimento
- **Recuperados:** `paid_at > due_date` — boleto liquidado após o vencimento
- **Total geral:** no prazo + recuperados
- Os campos REPIS (protocoladas, certificados expedidos, indeferidos) são externos ao sistema
  e preenchidos manualmente na tela, sendo incluídos via query param na impressão

### Cinco blocos do relatório

1. Até o Vencimento — Empresas e Arrecadação (A vs B, Δ%)
2. Recuperados Após Vencimento — por exercício
3. Total Geral (no prazo + recuperados) por exercício com Δ%
4. Comparativo Total Ano a Ano (A vs B, Δ%)
5. Recuperados Mês a Mês — tabela por exercício

## Arquivos modificados

| Arquivo | Mudança |
|---|---|
| `public/index.php` | +2 rotas: `GET /api/arrecadacao/collection-balance` e `GET /app/arrecadacao/print-balance` |
| `app/Controllers/ArrecadacaoController.php` | +`collectionBalance()`, `printBalance()`, `collectionBalanceData()` |
| `views/pages/arrecadacao.php` | Nova aba Bootstrap + `renderBalanco()` JS + event listeners |
| `views/arrecadacao/templates/print_balance.php` | Novo template de impressão standalone |

## Sem migração de banco

Tudo calculado em tempo real sobre `boletos.paid_at`, `boletos.due_date` e
`boletos.exercise_year` já existentes.
