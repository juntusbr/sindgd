# Fase 15K — Segunda Via, Alteração de Vencimento e Webhooks (2026-05-13)

**Ambiente:** sandbox/local homologação  
**Tenant:** `9` — Teste de Boleto  
**Usuário:** `boleto@email.test`  
**Boleto progressivo BB:** `id=23`  

---

## Objetivo

Continuar a bateria pós-geração progressiva:

- validar segunda via com encargos de mora;
- testar alteração de vencimento via endpoint da UI;
- validar webhooks BB e Sicoob com HMAC válido, inválido, duplicado, ignorado e inexistente.

---

## Segunda Via — Boleto Progressivo BB

Endpoint testado:

```http
GET /api/boletos/second-copy/?id=23&reference_date=2035-07-17
```

Resultado:

```json
{
  "success": true,
  "message": "Segunda via calculada com sucesso.",
  "data": {
    "reference_date": "2035-07-17",
    "charges": {
      "base_amount": 1000,
      "fine_amount": 20,
      "interest_amount": 5,
      "total_amount": 1025,
      "days_late": 15
    },
    "balance_due": 1025,
    "is_updated_copy": true
  }
}
```

Conclusão:

- multa de 2% aplicada: `20,00`;
- juros de 1% ao mês pro-rata 15/30: `5,00`;
- total atualizado: `1.025,00`;
- preview não persistiu encargos no boleto, conforme regra da segunda via.

---

## Alteração de Vencimento

Endpoint testado:

```http
PATCH /api/boletos/due-date/?id=23
```

Payload:

```json
{"new_due_date": "2035-08-15"}
```

### Correção de Infra Aplicada

A primeira tentativa retornou HTML `405 Method Not Allowed` do Apache. A rota existia no `Router`, mas faltava diretório físico para o vhost sem `AllowOverride All`.

Correção:

- criado `public/api/boletos/due-date/index.php`;
- validado com `php -l public/api/boletos/due-date/index.php`.

### Resultado após correção

O endpoint passou a chegar no controller e no provider BB. O BB recusou por regra operacional de sandbox:

```json
{
  "success": false,
  "message": "Erro na comunicação com o banco: BB API erro ao alterar vencimento 00031285570000883526: {\"errors\":[{\"code\":\"4923876.1\",\"message\":\"Boleto em processamento (registrado há menos de 30 minutos), instrução não realizada.\",\"action\":\"Aguarde ao menos 30 minutos após o registro para tentar realizar a instrução novamente.\"}]}"
}
```

Classificação: `PENDING` por janela bancária, não bug de código.

### Retry após janela de 30 minutos

Após a janela operacional, foi testado primeiro o boleto `id=22`:

```http
PATCH /api/boletos/due-date/?id=22
```

Payload:

```json
{"new_due_date": "2033-07-30"}
```

Resultado:

```json
{
  "success": false,
  "message": "Erro na comunicação com o banco: BB API erro 5xx ao alterar vencimento 00031285570000883525"
}
```

`bank_api_logs` registrou HTTP `503` do sandbox BB:

```json
{
  "code": "4125718.1",
  "message": "Aconteceu um problema técnico.",
  "action": "Tente novamente em alguns minutos."
}
```

Classificação: instabilidade/indisponibilidade temporária do sandbox BB.

Em seguida, foi testado outro boleto BB aberto já fora da janela, `id=20`:

```http
PATCH /api/boletos/due-date/?id=20
```

Payload:

```json
{"new_due_date": "2032-07-30"}
```

Resultado:

```json
{
  "success": true,
  "data": {
    "new_due_date": "2032-07-30"
  },
  "message": "Vencimento atualizado com sucesso via API bancária."
}
```

Persistência confirmada:

| Campo | Valor |
|---|---|
| `boletos.id` | `20` |
| `status` | `open` |
| `due_date` | `2032-07-30` |
| `nosso_numero` | `00031285570000882420` |

Conclusão: alteração de vencimento BB via UI/API homologada. O erro do `id=22` foi tratado como 503 transitório do sandbox.

---

## Webhook BB

Pré-requisito aplicado:

- configurado `webhook_secret_enc` de homologação nas credenciais API do tenant 9;
- corrigido `tasks/test_webhook.php` para aceitar providers salvos como `bb_api`/`sicoob_api`;
- adicionadas rotas exatas com query string:
  - `POST /webhook/bb/?tenant_id=9`;
  - `POST /webhook/sicoob/?tenant_id=9`.

Comando:

```bash
php tasks/test_webhook.php --provider bb --tenant 9
```

Resultado:

```text
Webhook test bb tenant 9
Boleto alvo: #23 / BOL-9-2035-56BA6972 / nosso_numero 00031285570000883526

[OK] HMAC valido aplica pagamento - HTTP 200, status=paid
[OK] HMAC invalido rejeitado sem fila - HTTP 401, queue_delta=0
[OK] Evento duplicado idempotente - HTTP 200, queue_delta=0
[OK] Evento nao-pagamento ignorado - HTTP 200, queue=ignored
[OK] Nosso numero inexistente registrado como falha - HTTP 200, queue=failed

Resumo: 5/5 OK, 0/5 FAIL
```

Conclusão:

- boleto BB progressivo foi liquidado por webhook;
- idempotência por `webhook_queue` confirmada;
- HMAC inválido não gera fila;
- evento não financeiro fica `ignored`;
- nosso número inexistente fica `failed`.

---

## Webhook Sicoob

Como o sandbox Sicoob não registrou boleto real na fase anterior, foi criado boleto local controlado apenas para validar o receptor webhook:

| Campo | Valor |
|---|---|
| `boletos.id` | `25` |
| `protocol` | `BOL-9-2037-SICOOBHOOK` |
| `nosso_numero` | `0000999911` |
| `bank_account_id` | `5` |
| `status` inicial | `open` |

Comando:

```bash
php tasks/test_webhook.php --provider sicoob --tenant 9
```

Resultado:

```text
Webhook test sicoob tenant 9
Boleto alvo: #25 / BOL-9-2037-SICOOBHOOK / nosso_numero 0000999911

[OK] HMAC valido aplica pagamento - HTTP 200, status=paid
[OK] HMAC invalido rejeitado sem fila - HTTP 401, queue_delta=0
[OK] Evento duplicado idempotente - HTTP 200, queue_delta=0
[OK] Evento nao-pagamento ignorado - HTTP 200, queue=ignored
[OK] Nosso numero inexistente registrado como falha - HTTP 200, queue=failed

Resumo: 5/5 OK, 0/5 FAIL
```

Conclusão:

- receptor webhook Sicoob validado;
- limitação segue apenas no registro de boleto pelo sandbox Sicoob, não no webhook.

---

## Correções Aplicadas

- `public/api/boletos/due-date/index.php`: entrypoint físico para `PATCH`.
- `public/index.php`: rotas webhook exatas com `tenant_id` via query string para compatibilidade com Apache.
- `tasks/test_webhook.php`: aceita credenciais `bb_api` e `sicoob_api`, mas mantém endpoint de produto `bb`/`sicoob`.
- `tasks/test_api_retry_queue.php`: teste transacional para falha transitória controlada em `api_retry_queue`.
- `tasks/audit_bank_api_logs.php`: auditoria local de payloads sensíveis em `bank_api_logs`.

---

## Retry Queue

Comando:

```bash
php tasks/test_api_retry_queue.php --tenant 9 --bank-account 5
```

Estratégia:

- cria boleto e item de fila dentro de transação;
- força falha transitória no OAuth Sicoob sandbox com `SICOOB_AUTH_URL_SANDBOX=http://127.0.0.1:9/token`;
- chama `BoletoController::processApiRetryQueue()`;
- confirma que o item retorna para `pending`;
- executa `ROLLBACK` ao final.

Resultado:

```text
Resposta: Fila processada: 0 concluídos, 1 reagendados, 0 esgotados.
Status: pending
Tentativas: 1
Erro: Falha ao obter token OAuth2 Sicoob: cURL error 7: Failed to connect...
[OK] api_retry_queue reagendou falha transitoria controlada.
```

Conclusão:

- falhas transitórias entram no ciclo de retry;
- `attempt_count` foi incrementado;
- `next_attempt_at` foi reagendado;
- o teste não deixou boleto/fila persistidos.

---

## Auditoria de Logs Bancários

Comando:

```bash
php tasks/audit_bank_api_logs.php
```

Resultado:

```text
Registros auditados: 54
Achados: 0
```

Conclusão:

- não foram encontrados CPF/CNPJ expostos nos payloads auditados;
- não foram encontrados termos de segredo como `client_secret`, `access_token`, `Authorization`, `Bearer` ou `Basic`;
- `ApiLogger` + `CredentialService::maskSensitive()` estão adequados para a massa testada.

---

## Status

| Item | Status |
|---|---|
| Segunda via com encargos | OK |
| Endpoint de alteração de vencimento | OK |
| Alteração de vencimento BB | OK no boleto `id=20`; `id=22` retornou 503 transitório do sandbox |
| Webhook BB | OK |
| Webhook Sicoob | OK com boleto local controlado |
| Retry queue API | OK |
| Mascaramento `bank_api_logs` | OK |
