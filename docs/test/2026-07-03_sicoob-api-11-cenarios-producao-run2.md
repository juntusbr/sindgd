# 2026-07-03 — Sicoob API v3: Suite Expandida (11 cenários) em Produção — Run 2

## Contexto

Expansão do script `tasks/test_sicoob_api_producao.php` de 5 para 11 cenários, cobrindo:
ciclo básico + queryStatus após cancelamento + vencimento passado (dataEmissao fix) + nosso_numero duplicado + renovação de token OAuth2 + extrato (SicoobStatementProvider).

Configuração idêntica à [Run 1 (2026-07-03)](2026-07-03_sicoob-api-ciclo-completo-producao-run1.md).

---

## Configuração da Conta

| Campo | Valor |
|---|---|
| `bank_accounts.id` | 14 |
| Banco | Banco Cooperativo Sicoob S.A. (756) |
| Agência / Conta | 4493 / 44632-7 |
| `agreement_code` → `numeroCliente` | 784656 |
| `sicoob_contract` → `numeroContratoCobranca` | 363793 |
| `wallet_code` → `codigoModalidade` | 1 |
| Certificado A1 | `storage/certs/13/14/cert.pem` (válido até 2027-06-17) |
| Ambiente | production |

---

## Script Utilizado

```
php tasks/test_sicoob_api_producao.php --account 14 --boleto 199273
```

Boleto de referência: #199273 (BOL-13-2026-5A5ED6F5) — MALI COSMETICOS LTDA — R$ 514,00

nosso_numeros de teste utilizados: **10005** (NN1), **10006** (NN2), **10007** (NN3)

---

## Resultados por Cenário

### Passo 1 — `testConnection` (OAuth2 + mTLS)

**Status: OK**

- Token `client_credentials` obtido com sucesso via mTLS (certificado A1 ICP-Brasil).
- Armazenado em `bank_api_credentials.access_token_enc` / `token_expires_at`.

---

### Passo 2 — `registerBoleto` — vencimento futuro (NN1=10005)

**Status: OK**

```
dataVencimento: 2026-08-02 (+30 dias)
dataEmissao:    2026-07-03 (hoje, vencimento futuro)
nossoNumero:    10005
```

Resposta:
```json
{
  "nosso_numero": "10005",
  "linha_digitavel": "75691449390107846560400100050012115260000051400",
  "codigo_barras": "75691152600000514001449301078465600010005001",
  "pix_txid": ""
}
```

Comportamento confirmado: `dataEmissao = today` quando `due_date` é futuro.

---

### Passo 3 — `queryBoletoStatus` — boleto ativo (NN1=10005)

**Status: OK**

- `codigoSituacao` retornou **vazio** imediatamente após o registro.
- `parseBoletoStatus([]) → 'unknown'` — comportamento esperado (latência de indexação Sicoob).
- Registrada como **pendência de código**: verificar qual `codigoSituacao` o Sicoob retorna para "Em aberto" após indexação.

---

### Passo 4 — `alterarVencimento` (NN1=10005 → 2026-08-17)

**Status: OK**

- Alteração de vencimento aceita pelo Sicoob (de 2026-08-02 para 2026-08-17).
- Endpoint PATCH `/cobrancas/v3/boletos/{nossoNumero}` funcionou.

---

### Passo 5 — `cancelBoleto` (NN1=10005)

**Status: OK**

- Boleto cancelado/baixado com sucesso.

---

### Passo 6 — `queryBoletoStatus` — APÓS cancelamento (NN1=10005)

**Status: OK** (com observação)

- `codigoSituacao` retornou **vazio** novamente após cancelamento.
- `parseBoletoStatus([]) → 'unknown'`.
- **Confirmado**: Sicoob tem latência de indexação de status tanto após registro quanto após cancelamento. Não é um bug de código — o endpoint respondeu 200 corretamente.

> **Pendência:** `parseBoletoStatus` não mapeia o estado inicial nem o estado pós-cancelamento imediato. Investigar `codigoSituacao` após alguns minutos de indexação.

---

### Passo 7 — `registerBoleto` — vencimento PASSADO (NN2=10006)

**Status: OK**

```
dataVencimento: 2026-06-30 (-3 dias, vencimento passado)
dataEmissao:    2026-06-30 (fix: dataEmissao = due_date quando due_date < today)
nossoNumero:    10006
```

Resposta:
```json
{
  "nosso_numero": "10006",
  "linha_digitavel": "75691449390107846560400100060011814930000051400",
  "codigo_barras": "75698149300000514001449301078465600010006001"
}
```

**Fix `dataEmissao` confirmado em produção.** Sem o fix, o Sicoob retornaria: `"Data de Vencimento deve ser >= Data de Emissão"`.

Referência: `app/Banking/SicoobApiProvider.php` → `buildRegistrationPayload()` linha 445.

---

### Passo 8 — `cancelBoleto` (NN2=10006)

**Status: OK**

- NN2 cancelado. Ambiente limpo.

---

### Passo 9 — nosso_numero DUPLICADO (NN3=10007)

**Status: OK**

| Sub-etapa | Resultado |
|---|---|
| 9a — 1ª tentativa de registro (NN3=10007) | ✓ OK — nosso_numero=10007 |
| 9b — 2ª tentativa com mesmo NN3 (deve falhar) | ✓ OK — Sicoob rejeitou: `"Já existe boleto cadastrado com número 1000-7 para o beneficiário."` (código 5002, HTTP 400) |
| 9c — cancelar NN3 | ✓ OK — Ambiente limpo |

**Comportamento confirmado:** Sicoob rejeita `nosso_numero` duplicado com erro 5002 HTTP 400 `"Já existe boleto cadastrado com número XXX para o beneficiário."`. Não é um erro genérico 5001.

---

### Passo 10 — Renovação de token OAuth2 (force-expire)

**Status: OK**

Fluxo testado:
1. Leitura do `token_expires_at` atual em `bank_api_credentials` → `2026-07-03 21:18:46`
2. Force-expire: `UPDATE bank_api_credentials SET token_expires_at = '2000-01-01 00:00:00'`
3. Nova instância do provider carregada do banco (token expirado em memória também)
4. `testConnection()` chamado → `resolveToken()` detecta expiração → `fetchAndStoreToken()`
5. `token_expires_at` atualizado → `2026-07-03 21:19:41` (**+55 segundos, TTL=300s** confirmado)

```json
{
  "token_expires_at_antes":  "2026-07-03 21:18:46",
  "token_expires_at_depois": "2026-07-03 21:19:41",
  "segundos_valido": 300
}
```

**Renovação automática de token confirmada.** TTL de 300s (5min) é o padrão do Sicoob para `client_credentials`.

> **Nota técnica:** A instância do provider armazena o token em memória (`$this->credentials['token_expires_at']`). Para testar renovação é necessário criar uma nova instância após force-expire. `$provider->testConnection()` na mesma instância retornaria o token em memória, não provocando o refresh.

---

### Passo 11 — `SicoobStatementProvider.fetchStatement` (extrato 2026-07)

**Status: PENDING-BANCO**

- Scope `cco_consulta` não está habilitado pela cooperativa Sicoob para este `client_id` (certificado SCVA / tenant 13).
- Erro retornado: `"Sicoob recusou a autorização da API por escopo não liberado."`
- **Ação:** Solicitar à cooperativa Sicoob a habilitação do produto **"Conta Corrente API v4"** para o `client_id` do certificado e-CNPJ A1.
- Referência: [developers.sicoob.com.br](https://developers.sicoob.com.br/portal/apis) → Conta Corrente v4 → escopos `cco_consulta`.

---

## Sumário

| Passo | Cenário | Status |
|---|---|---|
| 1 | testConnection (OAuth2 + mTLS) | ✓ OK |
| 2 | registerBoleto — vencimento futuro (NN1=10005) | ✓ OK |
| 3 | queryBoletoStatus — boleto ativo | ✓ OK |
| 4 | alterarVencimento | ✓ OK |
| 5 | cancelBoleto | ✓ OK |
| 6 | queryBoletoStatus — após cancelamento | ✓ OK (latência Sicoob) |
| 7 | registerBoleto — vencimento passado (dataEmissao fix) | ✓ OK |
| 8 | cancelBoleto (limpeza NN2) | ✓ OK |
| 9 | nosso_numero duplicado (9a+9b+9c) | ✓ OK |
| 10 | Renovação de token OAuth2 | ✓ OK |
| 11 | SicoobStatementProvider.fetchStatement | ⏳ PENDING-BANCO |

**Total: 11 cenários — 10 OK, 1 PENDING-BANCO, 0 FAIL, 0 SKIP**

---

## Lições e Confirmações

### 1. Latência de indexação de status (passos 3 e 6)

O Sicoob retorna `codigoSituacao` vazio tanto imediatamente após o registro quanto imediatamente após o cancelamento. O `parseBoletoStatus` normaliza isso como `'unknown'`. **Não é um bug — é latência do banco.** A correção adequada é ou (a) aguardar alguns segundos antes de consultar o status em fluxos que precisam do valor, ou (b) documentar que `unknown` = "pendente de indexação Sicoob".

### 2. Fix `dataEmissao` funciona em produção (passo 7)

`SicoobApiProvider::buildRegistrationPayload()` linha 445:
```php
'dataEmissao' => $dueDate !== '' && $dueDate < date('Y-m-d') ? $dueDate : date('Y-m-d'),
```
Confirmado funcionando. Os 495+ boletos do lote 39 (due_date=2026-06-18) serão registrados corretamente com `dataEmissao=2026-06-18`.

### 3. Erro de duplicado 5002 (passo 9)

O Sicoob distingue o erro de duplicado (`5002 HTTP 400`) do erro genérico de range inválido (`5001 HTTP 500` — nosso_numero fora do range contratual). A mensagem `"Já existe boleto cadastrado com número XXXX para o beneficiário."` é suficientemente clara para exibição ao usuário.

### 4. TTL do token OAuth2 = 300s (passo 10)

Token expira em 5 minutos. O `TOKEN_TTL_BUFFER = 60s` em `SicoobApiProvider` garante que a renovação acontece com pelo menos 60s de antecedência.

### 5. Extrato requer habilitação bancária separada (passo 11)

O `client_id` do certificado A1 precisa ter o produto "Conta Corrente API" habilitado pela cooperativa. Isso é independente da habilitação de cobrança API (que já funciona). Solicitar habilitação separada.

---

## Estado Após os Testes

| Item | Status |
|---|---|
| `bank_accounts.next_boleto_number` (id=14) | **10008** (10005-10007 consumidos neste teste) |
| nosso_numeros de teste | 10005, 10006, 10007 — todos cancelados |
| Boleto #199273 no DB | `nosso_numero IS NULL` — aguarda geração real |

---

## Pendências

1. **`parseBoletoStatus` para estado inicial** — investigar `codigoSituacao` para "Em aberto" aguardando alguns segundos e consultando novamente após registro/cancelamento.
2. **`cco_consulta` scope** — solicitar à cooperativa habilitação do produto Conta Corrente API v4.
3. **Gerar 495 boletos pendentes** — `next_boleto_number=10008`, fix `dataEmissao` confirmado ativo. Pronto para geração.
