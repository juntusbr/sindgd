# 2026-06-30 — Boleto Desconsiderado por Duplicidade Run 1

## Escopo
Implementação e validação do fluxo para boleto baixado/pago em duplicidade. A regra adotada é **não excluir fisicamente** o boleto: ele passa para o status `voided`/“Desconsiderado”, sai dos totais financeiros e permanece no histórico para auditoria.

## Alterações
- Migration `093_boleto_voided_status.sql`:
  - adiciona status `voided` em `boletos.status`;
  - adiciona `voided_at`, `voided_by`, `void_reason` e `voided_original_status`;
  - adiciona índice `idx_boletos_voided`.
- Backend:
  - `PATCH /api/boletos/void/?id={id}` desconsidera boleto `paid` ou `partial` com justificativa obrigatória;
  - `PATCH /api/boletos/void/restore/?id={id}` restaura boleto desconsiderado para o status anterior;
  - ações registram auditoria: `BOLETO_PAYMENT_VOIDED` e `BOLETO_PAYMENT_VOID_RESTORED`.
- UI de Boletos:
  - novo filtro/status “Desconsiderado”;
  - badge “Desconsiderado”;
  - ação “Desconsiderar baixa duplicada” para boletos pagos/parciais;
  - modal de confirmação com justificativa;
  - ação de restauração com modal próprio;
  - sem `alert()`/`confirm()`.
- Totais financeiros:
  - dashboard, arrecadação e relatórios deixam de contar `voided` como previsto/emitido/recebido.

## Teste Transacional
Comando:

```bash
php tasks/test_boleto_voided_status.php --tenant=13
```

Resultado:

```json
{
  "tenant_id": 13,
  "boleto_id": 205549,
  "original_status": "paid",
  "amount_original": 514,
  "amount_paid": 514,
  "received_delta_after_void": 514,
  "forecast_delta_after_void": 514,
  "received_delta_after_restore": 0,
  "forecast_delta_after_restore": 0,
  "errors": []
}
```

Interpretação:
- Ao desconsiderar, `valor_recebido` reduziu exatamente `514,00`.
- Ao desconsiderar, `valor_previsto` reduziu exatamente `514,00`.
- Ao restaurar, os totais voltaram ao valor original.
- O teste roda em transação e executa `ROLLBACK`, sem persistir alteração no boleto usado.

## Validações Técnicas
- `php -l app/Controllers/BoletoController.php`: OK.
- `php -l app/Repositories/BoletoListRepository.php`: OK.
- `php -l app/Controllers/RelatoriosController.php`: OK.
- `php -l app/Controllers/ArrecadacaoController.php`: OK.
- `php -l app/Controllers/DashboardController.php`: OK.
- `php -l app/Core/OpenApiSchemas.php`: OK.
- `php -l public/index.php`: OK.
- `php -l views/pages/boletos.php`: OK.
- `php -l tasks/test_boleto_voided_status.php`: OK.
- `node --check /tmp/sindg_boletos_inline.js`: OK.

## Conclusão
O cenário “boleto baixado em duplicidade, preciso excluir um” agora deve ser tratado por desconsideração auditada. O boleto não é apagado, mas deixa de impactar arrecadação, dashboard e relatórios.
