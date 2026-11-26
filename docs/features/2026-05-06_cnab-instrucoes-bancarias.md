# Instruções Bancárias CNAB de Baixa/Cancelamento

Entrega da Fase 15D para gerar instruções Sicoob CNAB 240 de baixa/cancelamento.

## Objetivo
- Permitir baixa/cancelamento bancário de boletos já remetidos.
- Evitar cancelamento local antes da confirmação do banco.
- Registrar arquivo, itens, download, retorno de confirmação/rejeição e auditoria.

## Regras
- Permissão: `tenant.boletos.instructions`.
- Apenas boletos remetidos, com `nosso_numero`, `open` ou `partial`, da mesma conta e sem instrução `sent` pendente são elegíveis.
- A instrução suportada nesta fase é `cancel`.
- O boleto local só muda para `cancelled` quando retorno bancário confirma a instrução.
- Retorno que rejeita a instrução mantém o boleto inalterado e libera nova tentativa.

## Endpoints
- `GET /api/boletos/instructions/`.
- `GET /api/boletos/instructions/eligible/?bank_account_id={id}`.
- `POST /api/boletos/instructions/generate/`.
- `GET /api/boletos/instructions/download/?id={id}`.

## Auditoria
- `CNAB_INSTRUCTION_GENERATE`.
- `CNAB_INSTRUCTION_DOWNLOAD`.
- `CNAB_INSTRUCTION_CONFIRMED`.
- `CNAB_INSTRUCTION_REJECTED`.

## Próximos passos
- Homologação fina com manual/convênio real do Sicoob.
- Alteração de vencimento, abatimento, protesto e sustação em fases futuras.
