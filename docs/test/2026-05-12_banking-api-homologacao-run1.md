# Fase 15K — Homologação API Bancária Run 1 (2026-05-12)

**Executor:** `tasks/test_banking_sandbox.php`  
**Ambiente:** sandbox  
**APP_ENCRYPTION_KEY:** carregada via `.env`  
**Data/hora:** 2026-05-12 17:00-17:04  

---

## Objetivo

Validar comunicação real do SindG com as APIs bancárias de sandbox para Sicoob e Banco do Brasil, usando o stack de produção do sistema:

- `ProviderFactory`;
- providers `SicoobApiProvider` e `BBApiProvider`;
- credenciais criptografadas em `bank_api_credentials`;
- logs em `bank_api_logs`.

---

## Comandos

```bash
php tasks/test_banking_sandbox.php --account 5
php tasks/test_banking_sandbox.php --account 6
```

---

## Sicoob (account_id=5) — `756 · sandbox · token_type=static`

| Passo | Resultado | Observação |
|---|---|---|
| 1. testConnection | OK | Token estático aceito pelo provider |
| 2. registerBoleto | SANDBOX-LIMIT | Sandbox retornou placeholder `mensagem=string/codigo=string`; comunicação chegou ao endpoint |
| 3. queryBoletoStatus | OK | HTTP 200; status normalizado como `unknown` pela resposta mínima |
| 4. alterarVencimento | OK | HTTP 204; vencimento alterado para `2026-06-26` |
| 5. cancelBoleto | SANDBOX-LIMIT | Sandbox retornou placeholder `mensagem=string/codigo=string`; comunicação chegou ao endpoint |

**Conclusão Sicoob:** comunicação, autenticação, consulta e alteração de vencimento estão funcionando. Registro e cancelamento dependem de sandbox mais fiel ou credenciais/convênio que executem a operação real; classificado como limitação do sandbox, não bug de código.

---

## Banco do Brasil (account_id=6) — `001 · sandbox · token_type=oauth2`

| Passo | Resultado | Observação |
|---|---|---|
| 1. testConnection | OK | OAuth2 aceito com escopo Cobranças v2 |
| 2. registerBoleto | OK | Boleto registrado com sucesso |
| 3. queryBoletoStatus | OK | HTTP 200; status normalizado como `unknown` pela resposta vazia/minimalista do sandbox |
| 4. alterarVencimento | PENDING | BB recusou por boleto registrado há menos de 30 minutos |
| 5. cancelBoleto | PENDING | Mesma regra de processamento inicial do BB |

**Nosso número gerado:** `00031285570000220039`

**Mensagem BB para retry:**

```json
{
  "code": "4923876.1",
  "message": "Boleto em processamento (registrado há menos de 30 minutos), instrução não realizada.",
  "action": "Aguarde ao menos 30 minutos após o registro para tentar realizar a instrução novamente."
}
```

**Retry sugerido:** após 17:31.

**Retry executado:** [2026-05-12_banking-api-homologacao-bb-retry.md](2026-05-12_banking-api-homologacao-bb-retry.md) — alteração de vencimento e cancelamento concluídos com sucesso.

```bash
php tasks/test_banking_sandbox.php \
  --account 6 \
  --nosso-numero 00031285570000220039
```

---

## Evidência de Logs

Consulta resumida em `bank_api_logs` confirmou registros das operações:

| Provider | Operação | HTTP | Resultado |
|---|---|---:|---|
| `sicoob_api_v3` | `registerBoleto` | 400 | `SANDBOX-LIMIT` por placeholder |
| `sicoob_api_v3` | `queryBoletoStatus` | 200 | OK |
| `sicoob_api_v3` | `alterarVencimento` | 204 | OK |
| `sicoob_api_v3` | `cancelBoleto` | 400 | `SANDBOX-LIMIT` por placeholder |
| `bb_api_v2` | `registerBoleto` | 201 | OK |
| `bb_api_v2` | `queryBoletoStatus` | 200 | OK |
| `bb_api_v2` | `alterarVencimento` | 400 | PENDING por janela de 30 min |
| `bb_api_v2` | `cancelBoleto` | 400 | PENDING por janela de 30 min |

---

## Pendências da 15K

- Reexecutar BB `alterarVencimento` e `cancelBoleto` após a janela de 30 minutos. **Concluído em** [2026-05-12_banking-api-homologacao-bb-retry.md](2026-05-12_banking-api-homologacao-bb-retry.md).
- Executar geração real pela UI/API `/app/boletos/`, não apenas pelo provider isolado. **Concluído em** [2026-05-12_banking-api-ui-generation-run1.md](2026-05-12_banking-api-ui-generation-run1.md).
- Validar motor de cálculo CCT além de `fixed_by_size`. **Concluído em** [2026-05-13_motor-calculo-cct-run1.md](2026-05-13_motor-calculo-cct-run1.md).
- Gerar boleto end-to-end com tipo `progressive`. **Concluído em** [2026-05-13_banking-api-progressive-ui-generation-run1.md](2026-05-13_banking-api-progressive-ui-generation-run1.md).
- Simular webhooks Sicoob e BB com HMAC válido, inválido e duplicado. **Concluído em** [2026-05-13_segunda-via-due-date-webhooks-run1.md](2026-05-13_segunda-via-due-date-webhooks-run1.md).
- Testar alteração de vencimento BB via endpoint da UI após janela bancária. **Concluído em** [2026-05-13_segunda-via-due-date-webhooks-run1.md](2026-05-13_segunda-via-due-date-webhooks-run1.md), boleto `id=20`.
- Testar `api_retry_queue` com falha transitória controlada. **Concluído em** [2026-05-13_segunda-via-due-date-webhooks-run1.md](2026-05-13_segunda-via-due-date-webhooks-run1.md).
- Confirmar mascaramento de payloads sensíveis em `bank_api_logs`. **Concluído em** [2026-05-13_segunda-via-due-date-webhooks-run1.md](2026-05-13_segunda-via-due-date-webhooks-run1.md).

## Status Geral

| Banco | Status |
|---|---|
| Sicoob | Parcialmente homologado no Run 1; ver reteste de 2026-05-13 abaixo |
| Banco do Brasil | Homologado pelo script: conexão, registro, consulta, alteração de vencimento e cancelamento OK após retry |

> Nota posterior: a massa de homologação BB foi alinhada com os documentos oficiais do sandbox em `docs/docBB_API/Cobrancas.md`, usando `74910037000193` (`TECIDOS FARIA DUARTE`) nos scripts auxiliares.

## Reteste BB após revisão de rotas (2026-05-13)

O `BBApiProvider` foi revisado contra `docs/docBB_API/OpenAPI_BB_cobrancas_v2.json`.

Ajuste aplicado:
- `gw-dev-app-key` passou a ser enviada como query param nos recursos de Cobrança (`POST /boletos`, `GET /boletos/{id}`, `PATCH /boletos/{id}` e `POST /boletos/{id}/baixar`), conforme OpenAPI.

Comando:

```bash
php tasks/test_banking_sandbox.php --account 6
```

Resultado:

| Passo | Status | Observação |
|---|---|---|
| `testConnection` | OK | Token obtido e armazenado |
| `registerBoleto` | OK | Boleto registrado com `nossoNumero=00031285570000255846` |
| `queryBoletoStatus` | OK | Endpoint respondeu; status normalizado como `unknown` por resposta vazia/minimalista do sandbox |
| `alterarVencimento` | PENDING | Regra BB `4923876.1`: boleto registrado há menos de 30 minutos |
| `cancelBoleto` | PENDING | Mesma regra BB `4923876.1` |

Conclusão: a alteração para query param manteve o fluxo funcional e deixou as chamadas alinhadas à documentação. Os dois `PENDING` são janela operacional do sandbox BB, não falha de rota.

## Reteste Sicoob após alinhamento de payload (2026-05-13)

O `SicoobApiProvider` foi alinhado ao contrato local de `docs/docSICOOB_API/Cobranca_Bancaria.md`:

- registro passou a enviar `numeroCliente`, `codigoModalidade`, `numeroContaCorrente`, `codigoEspecieDocumento`, `identificacaoEmissaoBoleto`, `identificacaoDistribuicaoBoleto`, `tipoJurosMora`, `valorJurosMora` e `pagador.numeroCpfCnpj`;
- consulta passou a usar `GET /boletos` com query string `numeroCliente`, `codigoModalidade`, `nossoNumero` e `numeroContratoCobranca`;
- baixa passou a enviar body com `numeroCliente`, `codigoModalidade` e `numeroContratoCobranca`;
- retry de registro via API passou a carregar também dados cadastrais do contribuinte, evitando payload sem CNPJ/endereço.

Comando:

```bash
php tasks/test_banking_sandbox.php --account 5
```

Resultado:

| Passo | Status | Observação |
|---|---|---|
| `testConnection` | OK | Token obtido e armazenado |
| `registerBoleto` | `SANDBOX-LIMIT` | Continua retornando placeholder `{"mensagens":[{"mensagem":"string","codigo":"string"}]}` |
| `queryBoletoStatus` | OK | Endpoint respondeu; status normalizado como `unknown` por resposta vazia/placeholder |
| `alterarVencimento` | OK | PATCH aceito pelo sandbox |
| `cancelBoleto` | OK | Baixa/cancelamento aceito pelo sandbox |

Payload mascarado registrado em `bank_api_logs` confirma que o registro agora usa os campos da documentação Sicoob. O único ponto ainda pendente é o `400` placeholder no registro real de boleto.

Status atualizado:

| Banco | Status |
|---|---|
| Sicoob | Infraestrutura, token, consulta, alteração e baixa OK; registro real segue limitado pelo sandbox placeholder |
| Banco do Brasil | Homologado pelo script: conexão, registro, consulta, alteração de vencimento e cancelamento OK após retry |
