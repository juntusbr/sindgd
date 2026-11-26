# 2026-06-30 — Sicoob Tenant 13: Primeira Homologação em Produção (Run 1)

## Contexto

Primeira tentativa de homologação real do fluxo de registro de boleto via Sicoob API v3 em produção, usando o tenant 13 (Sindicato do Comércio Varejista de Araraquara — SCVA). O sindicato forneceu um novo certificado A1 ICP-Brasil em 2026-06-30.

---

## 1. Instalação do Certificado e Credenciais

### Parâmetros fornecidos pelo sindicato

| Campo | Valor |
|---|---|
| Arquivo | `docs/docSICOOB_API/API.pfx` |
| Client ID | `a0f74243-b657-4f32-9142-e2b8f7b909c8` |

### Procedimento executado

1. **Leitura do certificado** via `openssl_pkcs12_read()` — confirmação bem-sucedida.
2. **INSERT** em `bank_api_credentials` para `bank_account_id=14`:
   - `provider=sicoob_api`, `environment=production`, `token_type=oauth2`, `status=configured`
   - `client_id_enc` = Client ID criptografado via `CredentialService::encrypt()`
3. **Extração e gravação** de `cert.pem` e `key.pem` em `storage/certs/13/14/` (chmod 0600).
4. **UPDATE** `bank_api_credentials`: `certificate_path=certs/13/14/cert.pem`, `certificate_expires_at`, `certificate_password_enc`.

### Metadados do certificado

| Campo | Valor |
|---|---|
| Subject CN | CNPJ do sindicato (e-CNPJ A1 ICP-Brasil) |
| Válido até | 2027-06-17 |
| Formato original | PKCS#12 `.pfx` (idêntico a `.p12`; sem conversão de conteúdo) |
| Caminho no servidor | `storage/certs/13/14/cert.pem` + `key.pem` |

### Resultado

```
bank_api_credentials.bank_account_id = 14
bank_api_credentials.status = configured
bank_api_credentials.certificate_path = certs/13/14/cert.pem
bank_api_credentials.certificate_expires_at = 2027-06-17 19:36:39
```

---

## 2. Teste de Conexão OAuth2 (Produção)

**Método:** `SicoobApiProvider::testConnection()` → `resolveToken()` → `fetchAndStoreToken()`  
**URL:** `https://auth.sicoob.com.br/auth/realms/cooperado/protocol/openid-connect/token`  
**Escopo:** `boletos_inclusao boletos_consulta boletos_alteracao` (default do provider)

### Resultado: SUCESSO

```
HTTP 200
access_token: recebido (expires_in = ~300s)
bank_api_credentials.token_expires_at = 2026-06-30 20:21:08
bank_api_credentials.last_error = (vazio)
```

O token foi cacheado corretamente no banco. A autenticação OAuth2 com mTLS (Client ID + certificado A1) funcionou como esperado em produção.

---

## 3. Teste de Registro de Boleto (Produção)

### Boleto usado

| Campo | Valor |
|---|---|
| Boleto ID | 205220 |
| Empresa | EMPRESA TESTE SINCOMERCIO (CNPJ 43975432000120, company_id=5993) |
| Tipo de contribuição | Contribuição Patronal (contribution_type_id=14) |
| Exercício | 2026 |
| Vencimento | 2026-06-18 |
| Valor | R$ 1.024,00 |
| Protocolo | BOL-13-2026-CD2FBDB8 |
| Lote | billing_batch_id=39 |

### Payload enviado ao Sicoob

```json
{
  "numeroCliente": 784656,
  "codigoModalidade": 1,
  "numeroContaCorrente": 44632,
  "nossoNumero": "0000000001",
  "seuNumero": "BOL-13-2026-CD2FBD",
  "valor": 1024.0,
  "dataVencimento": "2026-06-18",
  "numeroParcela": 1,
  "identificacaoEmissaoBoleto": 1,
  "identificacaoDistribuicaoBoleto": 1,
  "tipoMulta": 2,
  "dataMulta": "2026-06-19",
  "valorMulta": 2.0,
  "tipoJurosMora": 0,
  "pagador": {
    "numeroCpfCnpj": "43.975.432/0001-20",
    "nome": "EMPRESA TESTE SINCOMERCIO",
    "endereco": "RUA VOLUNTARIOS PATRIA 1435",
    "bairro": "CENTRO",
    "cidade": "ARARAQUARA",
    "cep": "14801320",
    "uf": "SP"
  },
  "numeroContratoCobranca": 784656,
  "codigoCadastrarPIX": 0
}
```

### Resultado: FALHA

```
HTTP 400
Código banco: 5002
Mensagem: "Conta Corrente: 44632 não pertence ao associado."
retryable: false
```

---

## 4. Análise da Falha (Erro 5002)

### Causa raiz

Os dados da conta bancária armazenados no SindG (`bank_accounts.id=14`) foram cadastrados em 2026-06-18 com base no contexto legado (CNAB). O `agreement_code=784656` era o convênio CNAB do sindicato — não foi confirmado com a cooperativa se esse mesmo número é o `numeroCliente` válido para o **contrato de Cobrança Bancária API v3**.

A autenticação OAuth2 + mTLS funcionou (token obtido com sucesso). O erro ocorre na chamada de registro do boleto, indicando que os dados da conta/contrato não batem com o que está cadastrado na cooperativa para o CNPJ do certificado.

### Dados que precisam ser confirmados com a cooperativa Sicoob

| Campo no SindG | Valor atual | O que confirmar |
|---|---|---|
| `bank_accounts.number` | 44632 | Nº da conta corrente na cooperativa |
| `bank_accounts.digit` | 7 | Dígito verificador da conta |
| `bank_branches.code` | 4493 | Código da agência/cooperativa |
| `bank_accounts.agreement_code` | 784656 | **Nº do Cliente / Nº do Contrato de Cobrança API v3** |
| `bank_accounts.wallet_code` | 1 | Carteira habilitada para cobrança API |
| `bank_accounts.wallet_variation` | 01 | Variação da carteira (codigoModalidade) |

**Pergunta para o gerente da cooperativa:**
> "Qual é o **Número do Cliente** (ou Número do Contrato de Cobrança) habilitado para uso na **API de Cobrança Bancária v3**? É o mesmo `784656` do CNAB remessa, ou há um número de contrato separado habilitado especificamente para API?"

---

## 5. Situação dos Boletos Gerados Sem Registro Bancário

O lote principal de Contribuição Patronal 2026 foi gerado em **2026-06-30 11:20:46** — antes da instalação do certificado e credenciais Sicoob (instalados no mesmo dia às ~16:55).

### Lote 39 (principal — Contribuição Patronal 2026)

| Campo | Valor |
|---|---|
| `billing_batches.id` | 39 |
| Tipo | Contribuição Patronal (contribution_type_id=14) |
| Exercício | 2026 |
| Vencimento do lote | 2026-06-18 |
| Total de boletos | 6.376 |
| Total em valor | R$ 4.240.545,00 |
| Gerado em | 2026-06-30 11:20:46 |
| `bank_registration_method` | vazio em todos |

**Breakdown por status:**

| Status | Quantidade | `nosso_numero` |
|---|---|---|
| `open` | 6.372 | vazio (não registrado) |
| `paid` | 2 | vazio (baixa manual pré-API) |
| `cancelled` | 2 | vazio |

### Lote 38

| Campo | Valor |
|---|---|
| `billing_batches.id` | 38 |
| Boleto ID | 199273 |
| Vencimento | 2026-07-03 |
| Valor | R$ 514,00 |
| Gerado em | 2026-06-29 11:36:02 |
| `nosso_numero` | vazio |
| `bank_registration_method` | vazio |

### Consequência

Esses 6.377 boletos existem no SindG com valores e vencimentos corretos calculados pela engine de contribuição, mas **não têm `nosso_numero`, `linha_digitavel` nem `codigo_barras` reais do Sicoob**. Não podem ser impressos/enviados ao contribuinte como boleto bancário funcional enquanto não forem registrados.

### Plano de ação (após confirmação do contrato bancário)

Uma vez que os dados da conta sejam corrigidos na cooperativa e atualizados no SindG:

1. Atualizar `bank_accounts.agreement_code` (e demais campos se necessário) em **Cadastros Base → Contas Bancárias**.
2. Registrar os 6.372 boletos `open` do lote 39 via API — o fluxo de registro em lote pode chamar `BoletoBankRegistrationService::registerGeneratedBoletos()` diretamente para os boletos sem `nosso_numero`, ou pode ser feito por um script controlado com logging e paginação para respeitar o rate limit da API Sicoob (`POST /boletos`: 5 req/s).
3. Validar ao menos 3 boletos antes de iniciar o lote completo.
4. Os 2 boletos `paid` e 2 `cancelled` do lote 39 ficam sem registro (já têm baixa; não faz sentido registrá-los retroativamente).

---

## 6. O Que Está Funcionando

| Componente | Status |
|---|---|
| Instalação de certificado `.pfx` via script | OK |
| Armazenamento criptografado em `bank_api_credentials` | OK |
| `cert.pem` + `key.pem` em `storage/certs/13/14/` | OK |
| OAuth2 `client_credentials` com mTLS em produção | OK — token obtido |
| `SicoobApiProvider` resolvido por `ProviderFactory::for()` | OK |
| Payload de `registerBoleto()` estruturalmente correto | OK |
| Logs em `bank_api_logs` com dados mascarados | OK |
| Resposta de erro tratada via `BankingApiException` | OK |

---

## 7. Pendências

- [ ] Confirmar `numeroCliente` / `numeroContratoCobranca` correto para API v3 com o gerente da cooperativa Sicoob ag 4493.
- [ ] Confirmar se conta corrente `44632-7` e carteira `1/01` estão habilitadas no convênio de API.
- [ ] Atualizar `bank_accounts.agreement_code` (e outros campos se necessário) após confirmação.
- [ ] Reexecutar teste de registro com boleto EMPRESA TESTE SINCOMERCIO.
- [ ] Após validação, registrar em lote os 6.372 boletos `open` do lote 39.
- [ ] Decidir tratamento para o lote 38 (boleto 199273, R$ 514,00, vencimento 2026-07-03).
- [ ] Configurar data de vencimento padrão para novos lotes (o lote 39 foi gerado com vencimento 2026-06-18, que já está vencido).
