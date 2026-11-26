# Auditoria de Endpoints Bancários em Uso

**Data:** 2026-05-11  
**Escopo:** Endpoints HTTP efetivamente chamados pelos providers `SicoobApiProvider` e `BBApiProvider`.

---

## Banco Sicoob (756) — `SicoobApiProvider`

### Autenticação

| Campo | Valor |
|---|---|
| Protocolo | OAuth2 Client Credentials |
| Transport | `POST` com `application/x-www-form-urlencoded` |
| Params | `grant_type=client_credentials`, `client_id`, `client_secret`, `scope` configurável (`cobranca` por padrão) |
| Header nas chamadas | `Authorization: Bearer {token}` + `client_id: {clientId}` |
| Token em produção | `https://auth.sicoob.com.br/auth/realms/cooperado/protocol/openid-connect/token` |
| Token em sandbox | Configurável por `SICOOB_AUTH_URL_SANDBOX`; em sandbox também pode operar com token estático quando o banco fornecer Bearer pré-emitido |

> **Nota:** O Sicoob exige o header `client_id` em toda chamada à API, além do Bearer token. Ausência desse header retorna 401.

> O `scope` OAuth2 pode ser sobrescrito em `bank_api_credentials.oauth_scope` sem alteração de código.

### Endpoints de Cobrança (v3)

| Operação | Método | Rota (relativa à base) | Implementado em |
|---|---|---|---|
| Registrar boleto | `POST` | `boletos` | `registerBoleto()` |
| Cancelar boleto | `DELETE` | `boletos/{nossoNumero}` | `cancelBoleto()` |
| Consultar boleto | `GET` | `boletos/{nossoNumero}` | `queryBoletoStatus()` |

### URLs Base

| Ambiente | Base URL |
|---|---|
| Produção | `https://api.sicoob.com.br/cobranca-bancaria/v3/` |
| Sandbox | `https://sandbox.sicoob.com.br/sicoob/sandbox/cobranca-bancaria/v3/` |

### Mapeamento de Status (`codigoSituacao`)

| Código | Significado | Status interno |
|---|---|---|
| 1, 2, 3 | Em aberto | `open` |
| 4 | Liquidado | `paid` |
| 5 | Baixado | `cancelled` |

### Certificado mTLS

Obrigatório em produção. Em sandbox, pode ser omitido (OAuth2-only). O `buildHttpClient()` carrega `cert.pem` + `key.pem` de `storage/certs/` se o path estiver cadastrado; caso contrário, faz chamada sem mTLS (aceito em sandbox).

---

## Banco do Brasil (001) — `BBApiProvider`

### Nota Arquitetural — Domínios por API

Diferente do Sicoob (domínio único com path versionado), o BB usa **domínios separados por API**:

| API | Produção | Sandbox (sem mTLS) |
|---|---|---|
| Cobrança | `api.bb.com.br/cobrancas/v2` | `api.hm.bb.com.br/cobrancas/v2` |
| PIX | `api-pix.bb.com.br/pix/v2` | `api.extranet.hm.bb.com.br/pix/v2` |
| Extratos | `api-extratos.bb.com.br/extratos/v1` | `api.hm.bb.com.br/extratos/v1` |

> **Atualizado em 2026-05-14:** o provider BB usa `api.hm.bb.com.br/cobrancas/v2` em sandbox/homologação, alinhado à documentação validada nos retestes.

PIX e Extratos exigem providers separados na Fase 16 (bases e escopos OAuth diferentes).

### Autenticação

| Campo | Valor |
|---|---|
| Protocolo | OAuth2 Client Credentials com **Basic Auth** |
| Transport | `POST` com `Content-Type: application/x-www-form-urlencoded` |
| Header Authorization | `Basic base64(client_id:client_secret)` |
| Scopes Cobrança | `cobrancas.boletos-info cobrancas.boletos-requisicao` por padrão; sobrescritível por `oauth_scope` |
| Query nas chamadas | `gw-dev-app-key={app_key}` junto de `Authorization: Bearer {token}` |
| Token em produção | `https://oauth.bb.com.br/oauth/token` |
| Token em sandbox | `https://oauth.hm.bb.com.br/oauth/token` |

> **Nota crítica:** O BB exige o header `gw-dev-app-key` em toda chamada à API. Esse valor é o próprio `client_id` descriptografado. Sem esse header, o retorno é `401 Unauthorized` — mesmo com Bearer token válido.

### Roadmap de Endpoints — BB

#### Cobrança v2 — escopo definido

**Grupo: Boleto**

| Rota | Verbo | Status |
|---|---|---|
| `/boletos` | `POST` | ✅ Fase 15 |
| `/boletos/{id}` | `GET` | ✅ Fase 15 |
| `/boletos/{id}/baixar` | `POST` | ✅ Fase 15 |
| `/boletos` | `GET` | Fase 16 — listar boletos |
| `/boletos/{id}` | `PATCH` | ✅ Fase 16 — alterar vencimento via API; elimina race condition com CNAB |
| `/boletos/{id}/gerar-pix` | `POST` | Fase 16 — **exclusivo BB**: gera PIX vinculado ao boleto existente (contribuinte pode pagar por código de barras ou QR Code) |
| `/boletos/{id}/pix` | `GET` | Fase 16 — consultar PIX gerado a partir do boleto |
| `/boletos/{id}/cancelar-pix` | `POST` | Fase 16 — cancelar PIX vinculado ao boleto |

**Descartado:** `/convenios/*`, `/boletos-baixa-operacional` — gestão de convênios não é fluxo SindG. Sem grupos Pagador, Webhooks ou Apoio na API de Cobrança BB (diferença estrutural em relação ao Sicoob — esses recursos não existem nesta API do BB).

#### Extratos v1 — escopo definido

| Rota | Verbo | Status |
|---|---|---|
| `/conta-corrente/agencia/{agencia}/conta/{conta}` | `GET` | Fase 16 — extrato paginado com filtro por período (máx. 31 dias por requisição, histórico de 5 anos) |

> mTLS obrigatório em produção. Sandbox sem mTLS disponível em `api.hm.bb.com.br`. O BB não expõe endpoint de saldo separado — o extrato já retorna o saldo junto com as transações.

#### PIX v2 — escopo definido

**Grupo: Cob (cobrança imediata)**

| Rota | Verbo | Status |
|---|---|---|
| `/cob` | `POST` | Fase 16 |
| `/cob/{txid}` | `PUT` | Fase 16 |
| `/cob/{txid}` | `PATCH` | Fase 16 |
| `/cob/{txid}` | `GET` | Fase 16 |
| `/cob` | `GET` | Fase 16 |

**Grupo: CobV (cobrança com vencimento)**

| Rota | Verbo | Status |
|---|---|---|
| `/cobv/{txid}` | `PUT` | Fase 16 — tipo principal para contribuições sindicais |
| `/cobv/{txid}` | `PATCH` | Fase 16 |
| `/cobv/{txid}` | `GET` | Fase 16 |
| `/cobv` | `GET` | Fase 16 |

**Grupo: LoteCobV**

| Rota | Verbo | Status |
|---|---|---|
| `/lotecobv/{id}` | `PUT` | Fase 16 |
| `/lotecobv/{id}` | `PATCH` | Fase 16 |
| `/lotecobv/{id}` | `GET` | Fase 16 |
| `/lotecobv` | `GET` | Fase 16 |

**Grupo: Pix recebidos**

| Rota | Verbo | Status |
|---|---|---|
| `/pix/{e2eid}` | `GET` | Fase 16 |
| `/pix` | `GET` | Fase 16 |
| `/pix/{e2eid}/devolucao/{id}` | `PUT` | Fase 16 |
| `/pix/{e2eid}/devolucao/{id}` | `GET` | Fase 16 |

**Grupo: Webhook PIX**

| Rota | Verbo | Status |
|---|---|---|
| `/webhook/{chave}` | `PUT` | Fase 16 |
| `/webhook/{chave}` | `GET` | Fase 16 |
| `/webhook/{chave}` | `DELETE` | Fase 16 |
| `/webhook` | `GET` | Fase 16 |

> O BB PIX não possui endpoint `/imagem` — o QR Code é obtido diretamente pelo campo `pixCopiaECola` no payload da CobV/Cob.

**Descartado:** `PIXBB` (consultas avançadas exclusivas BB — não necessárias na Fase 16), `REC`/`SOLICREC`/`COBR`/`LOCREC`/`WEBHOOKREC`/`WEBHOOKCOBR`/`WEBHOOKSOLICREC` (PIX recorrente — fora do escopo SindG), `/openapi`.

### Mapeamento de Status (`codigoSituacaoBoleto`)

| Código(s) | Significado | Status interno |
|---|---|---|
| 1, 2, 3 | Em aberto | `open` |
| 4, 6, 7 | Pago | `paid` |
| 5, 9 | Baixado | `cancelled` |

---

## Infraestrutura de Suporte (Entregue)

| Componente | Arquivo | Status |
|---|---|---|
| Log dedicado por chamada | `app/Banking/ApiLogger.php` → `bank_api_logs` | ✅ Ativo |
| Webhook Sicoob | `app/Controllers/WebhookController::sicoob()` — `POST /webhook/sicoob/{tenant_id}` | ✅ Ativo |
| Webhook BB | `app/Controllers/WebhookController::bb()` — `POST /webhook/bb/{tenant_id}` | ✅ Ativo |
| Fila idempotente de webhooks | `webhook_queue` (migration 043) — `INSERT IGNORE` + UNIQUE `(provider, bank_transaction_id)` | ✅ Ativo |
| Retry queue | `api_retry_queue` (migration 045) | ✅ Criado |
| Sync manual por boleto | `POST /api/boletos/sync-bank-status` — `BoletoController::syncBankStatus()` | ✅ Ativo |

### Segurança dos Logs

- CPF/CNPJ mascarados via `CredentialService::maskSensitive()` antes de gravar em `bank_api_logs`
- `request_payload` e `response_payload` armazenados como JSON mascarado (`MEDIUMTEXT`)
- Secrets (client_secret, tokens, senhas de cert) nunca gravados em log

---

## Gaps Operacionais (Fase 15 — pendentes)

| Gap | Impacto | Fase |
|---|---|---|
| Reconciliação em lote automática | Boletos pagos ficam `open` se webhook falhar até sync manual | **15K** |
| UI para `bank_api_logs` | Erros só visíveis via SQL direto | **15L** |

---

## Roadmap de Endpoints — Sicoob

Princípio: implementar os 20% de rotas que resolvem 80% dos problemas operacionais do Sindicato. Rotas não listadas foram explicitamente descartadas.

### Cobrança Bancária v3 — escopo definido

**Grupo: Boleto**

| Rota | Verbo | Status |
|---|---|---|
| `/boletos` | `POST` | ✅ Fase 15 |
| `/boletos` | `GET` | ✅ Fase 15 |
| `/boletos/{nossoNumero}/baixar` | `POST` | ✅ Fase 15 |
| `/boletos/{nossoNumero}` | `PATCH` | ✅ Fase 16 — altera vencimento via API; elimina race condition com CNAB |
| `/boletos/faixas-nosso-numero` | `GET` | Fase 16 — consultar faixas de nosso número disponíveis |
| `/boletos/segunda-via` | `GET` | Fase 16 — fallback para segunda via gerada pelo banco |
| `/pagadores/{numeroCpfCnpj}/boletos` | `GET` | Fase 16 — listar boletos por contribuinte |

**Grupo: Pagador**

| Rota | Verbo | Status |
|---|---|---|
| `/pagadores` | `PUT` | Fase 16 — sincronizar razão social e endereço do contribuinte em boletos já registrados |

> Pagador = contribuinte no SindG. A atualização impacta o boleto impresso mas não a compensação bancária. Implementar acionado automaticamente ao salvar edição de contribuinte, apenas para contas com API ativa.

**Grupo: Webhooks**

| Rota | Verbo | Status |
|---|---|---|
| `/webhooks` | `POST` | Fase 16 — registrar webhook programaticamente |
| `/webhooks` | `GET` | Fase 16 — listar webhooks cadastrados |
| `/webhooks/{idWebhook}` | `PATCH` | Fase 16 — atualizar webhook |
| `/webhooks/{idWebhook}` | `DELETE` | Fase 16 — remover webhook |
| `/webhooks/{idWebhook}/reativar` | `PATCH` | Fase 16 — reativar webhook inativo |
| `/webhooks/{idWebhook}/solicitacoes` | `GET` | Fase 16 — inspecionar solicitações enviadas ao webhook |

**Grupo: Apoio**

| Rota | Verbo | Status |
|---|---|---|
| `/health` | `GET` | Fase 16 — health check para monitoramento de disponibilidade da API |

**Descartado (fora do escopo SindG):**
- `/negativacoes`, `/protestos` — risco jurídico; o Sindicato aciona manualmente pelo portal do banco
- `/movimentacoes` — download de arquivo de retorno via API; redundante com webhooks e sync individual

---

### Conta Corrente v4 — escopo definido

| Rota | Verbo | Status |
|---|---|---|
| `/saldo` | `GET` | Fase 16 — saldo atual exibido no dashboard |
| `/extrato/{mes}/{ano}` | `GET` | Fase 16 — conciliação bancária automática |

**Descartado:** `POST /transferencias` — SindG não faz transferências; responsabilidade de pagamento permanece no portal do banco.

---

### API PIX v2 — escopo definido

**Grupo: Cob (cobrança imediata)**

| Rota | Verbo | Status |
|---|---|---|
| `/cob` | `POST` | Fase 16 |
| `/cob/{txid}` | `PUT` | Fase 16 |
| `/cob/{txid}` | `PATCH` | Fase 16 |
| `/cob/{txid}` | `GET` | Fase 16 |
| `/cob/{txid}/imagem` | `GET` | Fase 16 — QR Code para exibir/enviar ao contribuinte |
| `/cob` | `GET` | Fase 16 — listar cobranças imediatas |

**Grupo: CobV (cobrança com vencimento)**

| Rota | Verbo | Status |
|---|---|---|
| `/cobv/{txid}` | `PUT` | Fase 16 — tipo principal para contribuições sindicais (têm vencimento) |
| `/cobv/{txid}` | `PATCH` | Fase 16 |
| `/cobv/{txid}` | `GET` | Fase 16 |
| `/cobv/{txid}/imagem` | `GET` | Fase 16 — QR Code com vencimento |
| `/cobv` | `GET` | Fase 16 — listar cobranças com vencimento |

**Grupo: LoteCobV (lote de cobranças com vencimento)**

| Rota | Verbo | Status |
|---|---|---|
| `/lotecobv/{id}` | `PUT` | Fase 16 — criar/alterar lote |
| `/lotecobv/{id}` | `PATCH` | Fase 16 — revisar cobranças dentro do lote |
| `/lotecobv/{id}` | `GET` | Fase 16 — consultar lote específico |
| `/lotecobv` | `GET` | Fase 16 — listar lotes |

**Grupo: Pix recebidos**

| Rota | Verbo | Status |
|---|---|---|
| `/pix/{e2eid}` | `GET` | Fase 16 — consultar Pix recebido específico |
| `/pix` | `GET` | Fase 16 — listar Pix recebidos |
| `/pix/{e2eid}/devolucao/{id}` | `PUT` | Fase 16 — solicitar devolução |
| `/pix/{e2eid}/devolucao/{id}` | `GET` | Fase 16 — consultar devolução |

**Grupo: Webhook PIX**

| Rota | Verbo | Status |
|---|---|---|
| `/webhook/{chave}` | `PUT` | Fase 16 — configurar webhook para chave PIX |
| `/webhook/{chave}` | `GET` | Fase 16 — exibir informações do webhook |
| `/webhook/{chave}` | `DELETE` | Fase 16 — cancelar webhook |
| `/webhook` | `GET` | Fase 16 — listar webhooks cadastrados |

**Descartado:** `CobPayload` (endpoints abertos para PSP pagador — infraestrutura do Bacen, não do recebedor) e `PayloadLocation` (gerenciamento interno de locations PIX).

---

## ✅ Race Condition Eliminada (Fase 16 — 2026-05-12)

### O Problema (resolvido)

O registro de boleto é feito via API (instantâneo). A alteração de vencimento dependia de **instrução CNAB** (arquivo `.rem`, processamento noturno), criando uma janela de até 24h. Se o contribuinte tentasse pagar com a nova data antes do lote noturno ser processado, o banco poderia rejeitar por "data divergente".

### Solução Implementada

`alterarVencimento()` adicionado à interface `BankingProvider` e implementado nos dois providers:

| Provider | Endpoint | Payload | Resposta |
|---|---|---|---|
| Sicoob v3 | `PATCH /boletos/{nossoNumero}` | `BoletoAlteracao` com `prorrogacaoVencimento.dataVencimento` (YYYY-MM-DD) | HTTP 204 |
| BB v2 | `PATCH /boletos/{nossoNumero}` | `indicadorNovaDataVencimento: "S"` + `alteracaoData.novaDataVencimento` (DD.MM.YYYY) | HTTP 200 |

Exposto via `PATCH /api/boletos/due-date?id={id}` no `BoletoController::updateDueDate()`.

> **Constraint BB:** a API BB rejeita alterações em boletos com menos de 30 minutos de vida. O erro é repassado diretamente ao operador (HTTP 502 com mensagem do banco) para que o mesmo aguarde e tente novamente.

---

## Guardrail Operacional — Cancelamento e Reabertura API (2026-07-07)

Para boletos registrados via API, o SindG não pode apresentar uma situação local diferente da situação bancária.

### Cancelamento

- A ação **Cancelar** na tabela de boletos chama primeiro o provider bancário (`cancelBoleto()`).
- O status local só muda para `cancelled` depois de sucesso do banco.
- Se o banco rejeitar a baixa/cancelamento, por exemplo Sicoob `5002` com boleto em processo de baixa/liquidação, o boleto permanece com o status anterior e a mensagem bancária é exibida ao operador.
- O tradutor de erros classifica mensagens como `processo de baixa`/`liquidação` como `processing_window`, orientando nova tentativa após a janela operacional.

### Alteração de vencimento

- Permanece API-first: `PATCH /api/boletos/due-date/?id={id}` chama `alterarVencimento()` e só atualiza `boletos.due_date` depois de resposta positiva do banco.
- A UI não deve alterar vencimento localmente em boleto API sem confirmação do provider.

### Reabertura

- Reabrir boleto registrado via API é bloqueado.
- Motivo: reabrir apenas no SindG forjaria um boleto aberto que pode estar baixado/cancelado no banco.
- Para cobrar novamente, deve-se gerar um novo boleto.

### Identificação de boleto API

Além de `bank_registration_method = 'api'`, o backend trata como API registros legados que têm `nosso_numero` e conta bancária com credencial API ativa/configurada para providers como `sicoob_api`, `bb_api` ou `caixa_sigcb`. A listagem expõe essa decisão como `is_api_registered` para a UI esconder/bloquear ações incompatíveis.

---

## Como o Ambiente é Selecionado

```
bank_api_credentials.environment = 'sandbox' | 'production'
          │
          ▼
SicoobApiProvider::authUrl()   → SICOOB_AUTH_URL_SANDBOX/token estático             | auth.sicoob.com.br
SicoobApiProvider::apiBase()   → sandbox.sicoob.com.br/sicoob/sandbox/cobranca-...  | api.sicoob.com.br/cobranca-bancaria/v3/
          │
BBApiProvider::authUrl()       → oauth.hm.bb.com.br | oauth.bb.com.br
BBApiProvider::apiBase()       → api.hm.bb.com.br/cobrancas/v2 | api.bb.com.br/cobrancas/v2
```

O seletor é configurado por conta bancária na tela Configurações (`/app/configuracoes/`). Contas em sandbox exibem badge "Sandbox" nas cards e nas telas de boleto.

---

## Arquivos de Referência

- [app/Banking/SicoobApiProvider.php](../../app/Banking/SicoobApiProvider.php)
- [app/Banking/BBApiProvider.php](../../app/Banking/BBApiProvider.php)
- [app/Contracts/BankingProvider.php](../../app/Contracts/BankingProvider.php)
- [app/Banking/ProviderFactory.php](../../app/Banking/ProviderFactory.php)
- [app/Database/Migrations/040_bank_api_credentials.sql](../../app/Database/Migrations/040_bank_api_credentials.sql)
- [app/Database/Migrations/047_bank_api_credentials_environment.sql](../../app/Database/Migrations/047_bank_api_credentials_environment.sql)
