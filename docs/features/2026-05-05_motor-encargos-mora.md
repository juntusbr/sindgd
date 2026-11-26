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

## Atualização 2026-07-08 — Prévia de baixa manual e legado

- Criado `GET /api/boletos/payment-preview/?id={id}&paid_at=YYYY-MM-DD` para calcular a baixa manual antes de salvar, sem usar a auditoria de segunda via.
- O modal de baixa manual passa a mostrar base, encargos, dias de atraso e total calculado para a data informada.
- Enquanto o operador não altera manualmente o campo **Valor pago**, o modal sugere automaticamente o total recalculado.
- Adicionada opção auditada **Quitar pelo valor informado**: quando marcada, o boleto é gravado como `paid` pelo valor informado e os encargos recalculados não transformam a baixa em `partial`. Uso previsto para legado/acordo, com justificativa obrigatória e registro em audit/log.

## Próximos Passos
- Segunda via/impressão bancária recalculando encargos antes da emissão.
- Integração CNAB/remessa/retorno usando os campos financeiros persistidos.
