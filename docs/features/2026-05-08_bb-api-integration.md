# Integração Banco do Brasil via API (Fase 15G)

## Objetivo
Estender o provider pattern para o Banco do Brasil (FEBRABAN 001) usando a API BB Developers Cobrança V2, com o mesmo contrato `BankingProvider` da fase 15F.

## Entrega
- `BBApiProvider` — OAuth2 via `Authorization: Basic base64(client_id:client_secret)`; header `gw-dev-app-key`; token cacheado com auto-refresh a 60s.
- Scopes OAuth2 padrão: `cobrancas.boletos-info cobrancas.boletos-requisicao`, com sobrescrita por conta via `bank_api_credentials.oauth_scope`.
- `registerBoleto()` — `POST /boletos` sobre base BB Cobrança v2; datas em `DD.MM.YYYY`; `numeroTituloCliente` = `000` + convenio (7 dígitos) + nossoNumero (10 dígitos) = 20 caracteres.
- `cancelBoleto()` — `POST /boletos/{nossoNumero}/baixar` (BB não usa DELETE).
- `queryBoletoStatus()` — `GET /boletos/{nossoNumero}?numeroConvenio={convenio}`.
- `WebhookController::bb()` — `POST /webhook/bb/{tenant_id}`; HMAC-SHA256 via `X-BB-HMAC`; `codigoSituacaoBoleto = 6` (Liquidado normalmente).
- `WebhookController::applyBoletoPayment()` — método privado compartilhado entre Sicoob e BB; transação com `FOR UPDATE`; idempotente.
- `WebhookController::normalizeDateBB()` — converte `DD.MM.YYYY` para `YYYY-MM-DD`.
- `ProviderFactory` atualizado: `febraban = '001'` com credenciais → `BBApiProvider`; sem credenciais → exceção explicativa (BB não tem fallback CNAB implementado).
- Diretórios físicos Apache: `public/webhook/bb/`.
- `views/pages/configuracoes.php` — provider `bb_api` disponível no ENUM de credenciais.

## Regras
- BB exige credenciais API configuradas — não há fallback CNAB para FEBRABAN 001.
- Auth do BB usa `Authorization: Basic` no header do token endpoint (diferente do Sicoob que usa form params).
- `numeroTituloCliente` é obrigatório no payload de registro e segue a fórmula do convênio BB: `000` + 7 dígitos de convênio + 10 dígitos de nossoNumero.
- Datas no payload de registro devem estar em `DD.MM.YYYY`; datas recebidas no webhook podem vir em `DD.MM.YYYY` e são normalizadas para `YYYY-MM-DD` antes de gravar.
- Cancelamento via `POST /baixar` — o BB não aceita DELETE no recurso de boleto.
- Webhook BB usa `codigoSituacaoBoleto = 6` para liquidação (Sicoob usa `codigoSituacao = 4`).
- Mesma regra de idempotência e `payment_source = "bank_api"` do Sicoob.

## Arquivos Principais
- `app/Banking/BBApiProvider.php`
- `app/Banking/ProviderFactory.php`
- `app/Controllers/WebhookController.php`
- `public/webhook/bb/index.php`
- `public/index.php`
- `docs/roadmap/cnab-remessa-retorno-bancario.md`
