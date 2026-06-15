# Atenção: Homologação Bancária e Produção

Este documento registra os pontos de atenção antes de ativar cobrança bancária em produção. Ele evita confundir limitações de sandbox com bug do SindG e deixa claro o que precisa ser confirmado com credenciais, convênios e certificados reais.

## Status Atual

| Banco | Status no SindG |
|---|---|
| Banco do Brasil | Sandbox homologado para fluxo principal: conexão, registro, consulta, alteração de vencimento, baixa/cancelamento, webhook, retry e logs. |
| Sicoob | Infraestrutura homologada: conexão, consulta, alteração de vencimento, baixa/cancelamento, webhook, retry e logs. Registro real de boleto ainda limitado pelo sandbox placeholder. |

## O Que Está Pronto

- Providers separados por banco: `BBApiProvider` e `SicoobApiProvider`.
- Ambientes separados por configuração: `sandbox` e `production`.
- URLs de sandbox e produção separadas no código.
- Credenciais criptografadas no banco.
- OAuth/token cacheado.
- Logs bancários em `bank_api_logs` com payload mascarado.
- Mensagens amigáveis para falhas bancárias: a API do SindG retorna `bank_error` estruturado e não expõe JSON cru, stack técnica, cURL ou token ao operador.
- Webhooks com validação HMAC.
- Retry queue para falhas transitórias.
- Fluxos modelados: registrar, consultar, alterar vencimento e baixar/cancelar.
- Extrato bancário consultivo em Arrecadação, com token separado do produto Cobrança e snapshots em `bank_statement_queries`/`bank_statement_entries`.

## Revisão de Rotas e URLs

Revisão feita em 2026-05-13 contra os artefatos locais em `docs/docBB_API/` e `docs/docSICOOB_API/`.

| Produto | Provider | Sandbox/Homologação | Produção | Recurso usado pelo SindG | Status |
|---|---|---|---|---|---|
| BB Cobrança v2 | `BBApiProvider` | `https://api.hm.bb.com.br/cobrancas/v2/` | `https://api.bb.com.br/cobrancas/v2/` | `POST /boletos`, `GET /boletos/{id}`, `PATCH /boletos/{id}`, `POST /boletos/{id}/baixar` | Alinhado |
| BB OAuth Cobrança | `BBApiProvider` | `https://oauth.hm.bb.com.br/oauth/token` | `https://oauth.bb.com.br/oauth/token` | `client_credentials` com Basic Auth; em homologação inclui `gw-dev-app-key` na URL do token | Alinhado ao sandbox validado |
| BB Extratos v1 | `BBStatementProvider` | `https://api.hm.bb.com.br/extratos/v1/` sem mTLS | `https://api-extratos.bb.com.br/extratos/v1/` | `GET /conta-corrente/agencia/{agencia}/conta/{conta}` | Alinhado |
| BB Extratos v1 com mTLS em homologação | `BBStatementProvider` | `https://api-extratos.hm.bb.com.br/extratos/v1/` | n/a | Usado automaticamente quando a credencial sandbox tiver certificado configurado | Alinhado |
| Sicoob Cobrança v3 | `SicoobApiProvider` | `https://sandbox.sicoob.com.br/sicoob/sandbox/cobranca-bancaria/v3/` | `https://api.sicoob.com.br/cobranca-bancaria/v3/` | `POST /boletos`, `GET /boletos`, `PATCH /boletos/{nossoNumero}`, `POST /boletos/{nossoNumero}/baixar` | Alinhado |
| Sicoob Conta Corrente v4 | `SicoobStatementProvider` | `https://sandbox.sicoob.com.br/sicoob/sandbox/conta-corrente/v4/` | `https://api.sicoob.com.br/conta-corrente/v4/` | `GET /extrato/{mes}/{ano}` | Alinhado |
| Sicoob OAuth | `SicoobApiProvider` / `SicoobStatementProvider` | configurável por `SICOOB_AUTH_URL_SANDBOX`; sandbox atual usa token estático quando necessário | `https://auth.sicoob.com.br/auth/realms/cooperado/protocol/openid-connect/token` | `client_credentials` | Alinhado com ressalva de sandbox |

Observação BB: a OpenAPI define `gw-dev-app-key` como query param obrigatório nos recursos de Cobrança e Extratos. O SindG foi ajustado para enviar a chave na query em Cobrança e já enviava assim em Extratos.

Reteste após o ajuste BB Cobrança:
- OAuth: OK.
- Registro: OK.
- Consulta: OK.
- Alteração de vencimento e baixa/cancelamento: `PENDING` apenas pela regra do BB de aguardar 30 minutos após o registro do boleto recém-criado.

## Banco do Brasil

O sandbox BB passou no fluxo principal. Antes de produção, confirmar:

- `client_id` e `client_secret` de produção.
- `gw-dev-app-key` de produção.
- Escopos OAuth liberados no Portal BB Developers.
- Escopo de Extrato liberado separadamente (`extrato-info`) quando a conta for usada na aba Extrato Bancário.
- Convênio/carteira reais da conta.
- Eventual exigência de certificado/mTLS conforme contrato real.
- URL pública definitiva para webhooks.

## Sicoob

O provider Sicoob foi alinhado ao contrato local em `docs/docSICOOB_API/Cobranca_Bancaria.md`. O reteste confirmou:

- token OK;
- consulta OK;
- alteração de vencimento OK;
- baixa/cancelamento OK;
- webhook OK;
- registro ainda retorna placeholder de sandbox:

```json
{"mensagens":[{"mensagem":"string","codigo":"string"}]}
```

Antes de produção ou homologação formal, confirmar com o Sicoob:

- `numeroCliente` real.
- `numeroContratoCobranca` real.
- modalidade/carteira correta.
- faixa de `nossoNumero`.
- cooperativa/agência/conta válidas para cobrança API.
- certificado/mTLS obrigatório em produção, quando aplicável.
- se o ambiente de homologação/sandbox fornecido executa registro real ou apenas payload placeholder.
- escopo/produto de Conta Corrente liberado para `GET /conta-corrente/v4/extrato/{mes}/{ano}` quando a conta for usada em Extrato Bancário.

## Critério Para Considerar Produção Liberada

Não basta trocar `environment` para `production`. A liberação deve acontecer somente quando:

- credenciais reais estiverem configuradas por conta;
- convênio/carteira/modalidade forem confirmados pelo banco;
- certificado/mTLS estiver instalado quando exigido;
- ao menos um boleto real de homologação tiver sido registrado, consultado, alterado e baixado/cancelado por banco;
- webhook público estiver validado com assinatura real;
- `bank_api_logs` continuar sem expor CPF/CNPJ, tokens ou segredos.
- telas de Configurações, Boletos e Arrecadação continuarem exibindo erros bancários em linguagem operacional, com código/dica de ação e sem payload bruto.

## Decisão Operacional

Cobrança API pode ser considerada pronta para MVP com a seguinte ressalva:

- **BB:** homologado no sandbox.
- **Sicoob:** pronto em infraestrutura e manutenção de boleto, mas registro real depende de massa/convênio de homologação que não retorne placeholder.
- **Extrato BB/Sicoob:** pronto em infraestrutura consultiva; produção depende de escopos/produtos de conta corrente liberados e, quando exigido, mTLS real.

Essa pendência deve ser tratada como **homologação fina bancária**, não como bloqueio arquitetural do módulo.

## Próximos Pilares Bancários

- **PIX/Bolepix:** boleto híbrido com código de barras e QR Code PIX, com confirmação por webhook quando o banco disponibilizar o produto.
- **Conciliação automática por extrato:** cruzar lançamentos bancários com boletos, taxas, estornos e depósitos diretos.
- **Fora de escopo por decisão operacional:** protesto/negativação automática, alteração de valor nominal em boleto registrado e desconto/abatimento por API.
