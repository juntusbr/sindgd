# 2026-07-03 — Sicoob API v3: Ciclo Completo em Produção (Run 1)

## Contexto

Segunda rodada de testes do Sicoob API v3 em produção para o tenant 13 (SCVA).
A [rodada anterior (2026-06-30)](2026-06-30_sicoob-tenant13-homologacao-producao-run1.md) falhou em `registerBoleto` com `5002 "Conta Corrente não pertence ao associado."` — o campo `sicoob_contract` não existia na UI, e o `numeroContratoCobranca` era preenchido pelo `agreement_code` (784656, convênio CNAB).

Nesta rodada, após a adição do campo `sicoob_contract=363793` e o campo sendo usado como `numeroContratoCobranca`, todos os 5 endpoints passaram.

---

## Configuração da Conta

| Campo | Valor |
|---|---|
| `bank_accounts.id` | 14 |
| Banco | Banco Cooperativo Sicoob S.A. (756) |
| Agência | 4493 |
| Conta | 44632-7 |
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

Script em `tasks/test_sicoob_api_producao.php` — ciclo completo com dados reais do tenant.

---

## Boleto de Teste

| Campo | Valor |
|---|---|
| Boleto ID (referência DB) | 199273 (BOL-13-2026-5A5ED6F5) |
| Empresa | MALI COSMETICOS LTDA |
| CNPJ | 65574380000113 |
| Valor | R$ 514,00 |
| Vencimento original | 2026-07-03 |
| `nosso_numero` de teste | 10001 |

> **Nota:** `nosso_numero=10001` foi usado exclusivamente no teste e **cancelado ao final** (passo 5). O boleto ID 199273 no banco de dados **não foi alterado** — não recebeu `nosso_numero`, `linha_digitavel` nem `codigo_barras`.

---

## Resultados por Endpoint

### Passo 1 — `testConnection` (OAuth2 + mTLS)

**Status: OK**

```
URL:  https://auth.sicoob.com.br/auth/realms/cooperado/protocol/openid-connect/token
HTTP: 200
```

- Token `client_credentials` obtido com sucesso.
- Certificado A1 ICP-Brasil aceito (mTLS validado pelo Sicoob).
- Token cacheado em `bank_api_credentials.access_token_enc` / `token_expires_at`.

---

### Passo 2 — `registerBoleto` (POST /cobrancas/v3/boletos)

**Status: OK**

**Payload enviado (resumo):**
```json
{
  "numeroCliente": 784656,
  "codigoModalidade": 1,
  "numeroContaCorrente": 44632,
  "nossoNumero": "10001",
  "seuNumero": "BOL-13-2026-5A5ED6F5",
  "valor": 514.0,
  "dataVencimento": "2026-07-03",
  "dataEmissao": "2026-07-03",
  "numeroParcela": 1,
  "identificacaoEmissaoBoleto": 1,
  "identificacaoDistribuicaoBoleto": 1,
  "tipoMulta": 2,
  "dataMulta": "2026-07-04",
  "valorMulta": 2.0,
  "tipoJurosMora": 0,
  "pagador": {
    "numeroCpfCnpj": "65574380000113",
    "nome": "MALI COSMETICOS LTDA",
    "endereco": "RUA 9 DE JULHO",
    "bairro": "CENTRO",
    "cidade": "ARARAQUARA",
    "cep": "14800409",
    "uf": "SP"
  },
  "numeroContratoCobranca": 363793,
  "codigoCadastrarPIX": 0
}
```

**Resposta recebida:**
```json
{
  "nosso_numero": "10001",
  "linha_digitavel": "75691449390107846560400100010016714960000051400",
  "codigo_barras": "75697149600000514001449301078465600010001001",
  "pix_txid": ""
}
```

- Boleto registrado na cooperativa Sicoob ag 4493.
- `linha_digitavel` e `codigo_barras` retornados e válidos.
- PIX não habilitado para este contrato (`pix_txid` vazio).

---

### Passo 3 — `queryBoletoStatus` (GET /cobrancas/v3/boletos/10001)

**Status: OK**

- Endpoint respondeu com HTTP 200.
- Status normalizado: `unknown` — a resposta do Sicoob retornou estrutura válida, mas os campos `codigoSituacao`/`codigoSituacaoBoleto` vieram vazios imediatamente após o registro. Comportamento esperado para boleto recém-registrado (Sicoob pode ter latência de índice).

**Pendência:** mapear o status de boleto recém-registrado no `parseBoletoStatus()` — verificar qual código o Sicoob usa para "Em aberto" e garantir que o normalizador cobre esse caso.

---

### Passo 4 — `alterarVencimento` (PATCH /cobrancas/v3/boletos/10001)

**Status: OK**

```
Nova data de vencimento: 2026-07-18
HTTP: 200
```

- Alteração de vencimento aceita pelo Sicoob.
- Endpoint PATCH funcionou corretamente.

---

### Passo 5 — `cancelBoleto` (POST /cobrancas/v3/boletos/10001/baixar)

**Status: OK**

```
HTTP: 200
```

- Boleto de teste baixado/cancelado com sucesso.
- Ambiente limpo — nenhum boleto de teste ativo no Sicoob.

---

## Lições Aprendidas

### 1. `nosso_numero` deve estar no range do contrato

Tentativas com `nosso_numero=9999` (fora do range) retornaram `5001 HTTP 500 "Não foi possível realizar operação."` — mesmo erro genérico do Sicoob para requisições fora do range alocado. O range produtivo do contrato 363793 começa em **10001**.

### 2. `nosso_numero` cancelado não pode ser reutilizado

Após cancelar o boleto 10001, uma nova tentativa de registrar 10001 retorna `5001 HTTP 500`. O Sicoob não permite reutilização de `nosso_numero` após baixa.

**Consequência:** `bank_accounts.next_boleto_number` foi atualizado de 10001 → **10002** na mesma sessão.

### 3. Diferença entre `agreement_code` e `sicoob_contract`

| Campo | Uso | Valor |
|---|---|---|
| `agreement_code` | `numeroCliente` (identificador do beneficiário) | 784656 |
| `sicoob_contract` | `numeroContratoCobranca` (contrato de cobrança API v3) | 363793 |

São números diferentes para o mesmo associado. O erro anterior (`5002 "Conta Corrente não pertence ao associado."`) ocorria porque `numeroContratoCobranca` era preenchido com 784656 (agreement_code). Após separar os dois campos, o registro passou.

---

## Comparativo com Run Anterior (2026-06-30)

| Endpoint | 2026-06-30 | 2026-07-03 |
|---|---|---|
| `testConnection` | OK | OK |
| `registerBoleto` | **FAIL** — `5002 "Conta Corrente não pertence ao associado."` | **OK** — linha digitável retornada |
| `queryBoletoStatus` | não testado | OK |
| `alterarVencimento` | não testado | OK |
| `cancelBoleto` | não testado | OK |

---

## Estado Atual

| Item | Status |
|---|---|
| `bank_accounts.next_boleto_number` (id=14) | **10002** (10001 consumido no teste) |
| Boleto 199273 no DB | `nosso_numero IS NULL` — aguarda geração real |
| Contrato 363793 ativo para API | Confirmado em produção |
| Certificado A1 | Válido até 2027-06-17 |

---

## Próximos Passos

1. **Gerar os 495 boletos pendentes** via modal "Gerar Boletos" na tela de Boletos (os que o diagnóstico mostra como `missing` para Contribuição Patronal 2026).
2. **Investigar `queryBoletoStatus` retornando `unknown`** — verificar qual `codigoSituacao` o Sicoob usa para "Em aberto" e atualizar `parseBoletoStatus()`.
3. **PIX:** confirmar com a cooperativa se o contrato 363793 pode ser habilitado para cobrança PIX (`codigoCadastrarPIX=1`).
