# 2026-08-03 — Porte PREF e Taxas Históricas para Tenant 13

**Data:** 2026-08-03  
**Status:** Entregue

## Contexto

O sistema legado SCVA do tenant 13 (Araraquara) possuía uma linha CCT chamada
`AUTÔNOMOS, FEIRANTES e VENDEDORES AMBULANTES (Prefeitura)` com valor `VLRPREFMUN`.
Esse valor nunca gerou boletos no SCVA — não havia flag ou campo no contribuinte que
o vinculasse à linha — mas o sindicato queria poder categorizar e cobrar esse segmento
no SindG com histórico de taxas retroativo.

## O que foi implementado

### Novo porte

Inserido em `company_sizes` (tenant 13):

| id | acronym | name | display_order |
|----|---------|------|---------------|
| 37 | PREF | Autônomos, Feirantes e Vendedores Ambulantes (Prefeitura) | 50 |

Vínculo criado em `contribution_type_company_sizes` entre o tipo 14 (Contribuição
Patronal, `fixed_by_size`) e o porte 37.

### Taxas históricas

Inseridas em `contribution_rates` 17 linhas (ids 168–184), cobrindo 2010–2026 com os
valores fornecidos pelo sindicato para a linha PREF:

| Exercício | Valor (R$) |
|-----------|-----------|
| 2010–2015 | 51,00 |
| 2016–2018 | 56,10 |
| 2019–2020 | 61,71 |
| 2021 | 67,88 |
| 2022 | 74,67 |
| 2023 | 82,14 |
| 2024 | 90,35 |
| 2025 | 99,39 |
| 2026 | 109,32 |

## Limitação conhecida

No SCVA o valor `VLRPREFMUN` não estava vinculado a nenhum contribuinte via flag ou
campo dedicado — era uma linha da CCT sem mecanismo de disparo. Contribuintes CPF
(pessoa física) que poderiam ser desse segmento não foram migrados na fase 20, pois
a migração cobriu apenas CNPJ. A operacionalização via SindG exige que o sindicato
atribua manualmente o porte PREF a cada contribuinte elegível.

## Arquivos modificados

| Arquivo | Mudança |
|---|---|
| DB `company_sizes` | INSERT id=37 (PREF) |
| DB `contribution_type_company_sizes` | INSERT type_id=14 ↔ size_id=37 |
| DB `contribution_rates` | INSERT ids 168–184 (PREF 2010–2026) |
