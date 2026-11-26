# 2026-05-05 - Validação de Gaps entre Faixas CCT

## Objetivo
Alertar operadores quando tabelas progressivas de CCT possuem lacunas entre faixas de capital social ou não possuem faixa final aberta.

## Entregue
- `GET /api/contribution-rates/` retorna `gap_status` e `gaps[]`.
- `/app/cct/` exibe badges por linha: `Gaps` ou `Incompleta`.
- `/app/cct/` exibe alerta agregado com os intervalos descobertos.
- Salvamento continua permitido; a validação é consultiva nesta fase.

## Regras
- Apenas tipos `progressive` são analisados.
- Tipos `fixed_by_size` retornam `gap_status = not_applicable`.
- Uma faixa `0.00 -> NULL` é considerada completa.
- Uma tabela sem faixa aberta final é considerada incompleta.

## Próximos Passos
- Avaliar bloqueio de geração de boletos quando houver gaps.
- Avaliar exceções explícitas por política operacional.
