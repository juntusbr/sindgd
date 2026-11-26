# Conciliação de Divergências CNAB

Entrega da Fase 15C para resolver divergências de retorno Sicoob CNAB 240 dentro de `/app/boletos/`.

## Objetivo
- Transformar itens divergentes de retorno em uma fila operacional.
- Permitir que o admin vincule manualmente o item ao boleto correto e aplique baixa auditada.
- Permitir ignorar divergências sem impacto financeiro, sempre com justificativa.

## Regras
- Permissão: `tenant.boletos.reconcile`.
- Apenas itens `divergent` com `resolution_status = pending` podem ser resolvidos.
- `apply_payment` exige boleto `open` ou `partial` da mesma conta bancária do retorno.
- `ignore` não altera boleto e encerra a divergência.
- Não há aprovação dupla, estorno ou reprocessamento de arquivo nesta fase.

## Endpoints
- `GET /api/boletos/returns/divergences/`.
- `GET /api/boletos/returns/candidates/?return_item_id={id}`.
- `POST /api/boletos/returns/reconcile/?item_id={id}`.

## Auditoria
- `CNAB_RETURN_RECONCILE_APPLY`.
- `CNAB_RETURN_RECONCILE_IGNORE`.
- Logs técnicos semanais para resolução, rejeições e erros.

## Próximos passos
- Instruções bancárias de baixa/cancelamento.
- Homologação fina por manual/convênio real do banco.
