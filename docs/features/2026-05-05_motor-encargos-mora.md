# 2026-05-05 - Motor de Encargos de Mora

## Objetivo
Implementar a base oficial de multa e juros por atraso em boletos, sem depender de texto livre nas instruções bancárias.

## Entregue
- Migration `030_late_fee_interest_rules.sql`.
- `contribution_types.fine_percent` e `contribution_types.monthly_interest_percent`.
- Campos de rastreabilidade em `boletos`: multa, juros, total devido, dias de atraso e data do cálculo.
- `CalculationService::calculateCharges()` com multa fixa e juros pro-rata mensal/30.
- Baixa manual em `/api/boletos/payment/` calculando encargos por `paid_at`.
- UI de Tipos de Contribuição com campos de multa e juros.
- UI de Boletos exibindo total devido, base e encargos quando aplicados.

## Decisões
- Percentuais oficiais vivem em `contribution_types`.
- Instruções do boleto são texto operacional, não regra de cálculo.
- Na geração, `total_due_amount` nasce igual a `amount_original`.
- Na baixa, o pagamento é comparado contra `total_due_amount`.

## Próximos Passos
- Segunda via/impressão bancária recalculando encargos antes da emissão.
- Integração CNAB/remessa/retorno usando os campos financeiros persistidos.
