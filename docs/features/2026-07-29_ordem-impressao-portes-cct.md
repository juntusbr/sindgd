# Ordem de Impressao dos Portes na Tabela CCT

**Data:** 2026-07-29

## Objetivo

Permitir que o sindicato controle a sequencia dos portes exibidos na tabela de valores do boleto, evitando ordenacao alfabetica indesejada como `DEMAIS`, `EPP`, `ME`, `MEI`.

## Implementacao

- Adicionado `company_sizes.display_order`.
- **Cadastros Base > Portes** passa a exibir e editar **Ordem de impressao**.
- O boleto passa a ordenar linhas fixas por porte usando `display_order`, depois sigla/nome como desempate.
- Detalhes de Tipos de Contribuicao e selects operacionais tambem passam a respeitar a ordem configurada.

## Padrao Inicial

| Porte | Ordem |
| --- | ---: |
| MEI | 10 |
| ME | 20 |
| EPP | 30 |
| DEMAIS | 40 |
| INDEF | 900 |

Novos portes criados manualmente usam ordem `500` por padrao, ate o operador ajustar.

## Observacao

A ordem fica no cadastro do porte, nao na linha CCT. Assim, o sindicato configura uma vez e a sequencia passa a valer para todas as tabelas impressas que usem esses portes.
