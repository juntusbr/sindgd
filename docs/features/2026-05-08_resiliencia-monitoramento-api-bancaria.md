# Resiliência e Monitoramento — API Bancária (Fase 15J)

## Objetivo
Adicionar observabilidade, tratamento diferenciado de erros, retentativa automática e sincronização de estado para operações de boleto via API bancária, tornando o sistema resiliente a falhas transitórias e diagnosticável em caso de erros permanentes.

## Entrega
- Migration `044_bank_api_logs.sql` — tabela para log de cada chamada à API bancária.
- Migration `045_api_retry_queue.sql` — fila de retentativa com escalonamento de delays.
- `BankingApiException` em `app/Banking/` — exceção tipada com `getHttpStatus()` e `isRetryable()`; 4xx = falha definitiva; 5xx/timeout = retentável.
- `ApiLogger` em `app/Banking/` — persiste request/response mascarados por `CredentialService::maskSensitive()` em `bank_api_logs`; falha silenciosa para não cascatear.
- `BankingProvider` interface — novos métodos `testConnection()` e `parseBoletoStatus(array $bankResponse): string`.
- `SicoobApiProvider` e `BBApiProvider` — lançam `BankingApiException` para 4xx/5xx/timeout; medem `duration_ms` via `hrtime()`; implementam `parseBoletoStatus()` e `testConnection()`.
- `SicoobCnabProvider` — stubs `testConnection()` e `parseBoletoStatus()` lançando `BadMethodCallException`.
- `BoletoController::generate()` — falhas retentáveis enfileiradas em `api_retry_queue`; falhas 4xx apenas logadas.
- `BoletoController::processApiRetryQueue()` — `POST /api/boletos/retry-queue/process`; delays 5min → 15min → 60min; após `max_attempts` = `exhausted`.
- `BoletoController::retryQueuePending()` — `GET /api/boletos/retry-queue/pending`; lista itens do tenant.
- `BoletoController::syncBankStatus()` — `POST /api/boletos/sync-bank-status`; consulta banco via `queryBoletoStatus()`, normaliza via `parseBoletoStatus()`, atualiza boleto se o status mudou.
- `ConfiguracoesController::testConnection()` — `POST /api/configuracoes/banking-test`; testa OAuth2, atualiza `bank_api_credentials.status` para `active` ou `error`.
- Configurações UI — botão "Testar conexão" por conta; banner `#certExpiryBanner` alerta certificados expirando em ≤ 60 dias.
- Boletos UI — botão ⟳ por boleto `open`/`partial` com `bank_registration_method = api`; chama `syncBankStatus`.
- `bank_registration_method` e `bank_account_id` adicionados ao SELECT da listagem de boletos.

## Regras
- `ApiLogger` nunca lança exceção — falha de log não deve impedir a operação principal.
- CPF/CNPJ são substituídos por `***` antes de gravar em `bank_api_logs` (via `maskSensitive()`).
- Erros 4xx (credencial inválida, boleto rejeitado) não entram na fila de retry — falham imediatamente.
- Erros 5xx e timeout/rede entram na fila com até 3 tentativas; após esgotamento o item fica como `exhausted` para auditoria.
- `syncBankStatus` só aceita boletos com `bank_registration_method = api` e `nosso_numero` preenchido.
- `testConnection()` atualiza `bank_api_credentials.status` em caso de sucesso (`active`) ou falha (`error`).
- `parseBoletoStatus()` retorna `'paid'`, `'cancelled'`, `'open'` ou `'unknown'` — o controller só age se `paid` ou `cancelled`.

## Arquivos Principais
- `app/Banking/BankingApiException.php`
- `app/Banking/ApiLogger.php`
- `app/Contracts/BankingProvider.php`
- `app/Banking/SicoobApiProvider.php`
- `app/Banking/BBApiProvider.php`
- `app/Banking/SicoobCnabProvider.php`
- `app/Controllers/BoletoController.php`
- `app/Controllers/ConfiguracoesController.php`
- `views/pages/configuracoes.php`
- `views/pages/boletos.php`
- `app/Database/Migrations/044_bank_api_logs.sql`
- `app/Database/Migrations/045_api_retry_queue.sql`
