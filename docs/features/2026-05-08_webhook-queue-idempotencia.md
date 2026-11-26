# Webhook Queue — Idempotência Garantida (Fase 15I)

## Objetivo
Garantir que eventos de pagamento recebidos via webhook nunca sejam aplicados duas vezes, mesmo que o banco reenvie o mesmo evento. Adiciona rastreabilidade de todos os eventos recebidos.

## Entrega
- Migration `043_webhook_queue.sql` — tabela `webhook_queue` com `UNIQUE (provider, bank_transaction_id)`.
- `WebhookController::enqueue()` — `INSERT IGNORE`; retorna ID da linha ou null se evento já registrado.
- `WebhookController::markQueueProcessed/Failed/Ignored()` — atualiza status da fila após processamento.
- `processPaymentEvent()` e `processBBPaymentEvent()` atualizados: passam pelo enqueue antes de aplicar pagamento; eventos duplicados são ignorados com log INFO.
- Eventos não-pagamento (codigoSituacao diferente de liquidado) entram na fila com `status = ignored` — rastreáveis sem poluir logs de erro.
- Upload manual de arquivo `.ret` permanece disponível para contas CNAB sem alteração.

## Regras
- Idempotência em dois níveis: UNIQUE constraint no banco (primeira barreira) + `status IN ("open","partial")` no `applyBoletoPayment()` (segunda barreira).
- `bank_transaction_id` para Sicoob = `nosso_numero` com 10 dígitos (zero-padded); para BB = `numeroBoletoBB`.
- Falha ao aplicar pagamento grava `status = failed` + `error_message` na fila — diagnosticável sem reprocessar.
- `raw_payload` armazena o JSON do evento individual (não o body completo, que pode conter múltiplos eventos).
- Banco pode reenviar o mesmo evento; o segundo INSERT retorna `rowCount() = 0` e é ignorado silenciosamente.

## Arquivos Principais
- `app/Controllers/WebhookController.php`
- `app/Database/Migrations/043_webhook_queue.sql`
- `docs/roadmap/cnab-remessa-retorno-bancario.md`
