# Atenção: Homologação Bancária e Produção

> **Ambiente:** esta instalação (`/var/www/shzdev/sindG`, sindgd.shz.com.br) **já é produção** — dados e boletos reais. Testes bancários aqui afetam clientes; seguir as proibições em [Ambiente operacional](../AMBIENTE-OPERACIONAL.md).

Este documento registra os pontos de atenção antes de ativar cobrança bancária em produção. Ele evita confundir limitações de sandbox com bug do SindG e deixa claro o que precisa ser confirmado com credenciais, convênios e certificados reais.

## Status Atual

| Banco | Status no SindG |
|---|---|
| Banco do Brasil | Sandbox homologado para fluxo principal: conexão, registro, consulta, alteração de vencimento, baixa/cancelamento, webhook, retry e logs. |
| Sicoob | **Produção (tenant 13):** certificado A1 instalado em 2026-06-30; OAuth2 com mTLS OK em produção; registro de boleto bloqueado por erro 5002 ("Conta Corrente não pertence ao associado") — dados de conta/contrato precisam ser confirmados com a cooperativa. Ver `docs/test/2026-06-30_sicoob-tenant13-homologacao-producao-run1.md`. |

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

**UI (2026-06-30):** Sicoob opera exclusivamente via API no SindG. A aba "Guias Caixa" não aparece para tenants que têm apenas conta Sicoob — ela é filtrada a `caixa_sitcs_enabled = 1`. Não há CNAB remessa/retorno/instrução para Sicoob na UI.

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

### Segurança Sicoob: certificado digital e modelos operacionais

Atualização de 2026-06-15, a partir da documentação de padrões de segurança do Sicoob e conversa operacional com TI Sicoob 4493:

- As APIs Sicoob usam OAuth 2.0 `client_credentials` para autenticação/autorização.
- No modelo padrão por cooperado, as permissões do aplicativo são concedidas por **Client ID + certificado digital**.
- O certificado deve ser ICP-Brasil, A1, e-CNPJ ou e-CPF emitido para o cooperado, conforme o vínculo cadastrado no Portal Developers Sicoob.
- Algumas APIs usam mTLS; para as APIs cujo fluxo é `client_credentials`, o certificado digital faz parte da proteção, autenticação e integridade da integração.
- A documentação Sicoob registra que o certificado deve ser usado corretamente em todas as requisições, incluindo **geração do token de autenticação** e consumo das APIs protegidas.
- O SindG deve continuar suportando upload, expiração e uso de certificado por conta Sicoob.

Há dois caminhos comerciais/técnicos possíveis:

| Modelo | Certificado do tenant | Impacto |
| --- | --- | --- |
| Vínculo pelo certificado digital da entidade | Necessário quando exigido pelo fluxo Sicoob do cooperado | Caminho atual para Sincomércio/SindG; exige renovação anual e suporte operacional do A1. |
| SHZ/SindG como parceiro homologado Sicoob | Pode dispensar certificado digital do cliente, conforme orientação TI Sicoob | Roadmap estratégico; depende de parceria/homologação formal com Sicoob e governança própria de credenciais. |

Decisão atual: seguir com o modelo por certificado digital da entidade para o primeiro cliente, mantendo suporte técnico ao modelo de parceria no SHZ Master. Quando houver parceria formal, a SHZ poderá cadastrar certificado global por provider; o certificado do tenant continuará como fallback operacional.

### Tenant 13 — Resultado Run 1 (2026-06-30)

Certificado A1 instalado e OAuth2 validado em produção. Registro de boleto retornou erro 5002:
`"Conta Corrente: 44632 não pertence ao associado."` O `agreement_code=784656` foi configurado com base no legado CNAB e pode não ser o `numeroContratoCobranca` habilitado para API v3 pela cooperativa.

**Pendência:** confirmar com gerente da cooperativa ag 4493:
- Se `44632-7` é a conta corrente correta no convênio de API.
- Qual é o `numeroCliente` / `numeroContratoCobranca` para a API de Cobrança v3.
- Se carteira `1` / variação `01` está habilitada no convênio.

**6.377 boletos gerados sem registro bancário** (lotes 38 e 39, criados antes da instalação das credenciais):
- Lote 39: 6.372 `open` + 2 `paid` + 2 `cancelled`, R$ 4.240.545,00, vencimento 2026-06-18.
- Lote 38: 1 boleto `open`, R$ 514,00, vencimento 2026-07-03.
- Nenhum tem `nosso_numero` ou `linha_digitavel`. Aguardam confirmação dos dados bancários para registro em lote via API.

Antes de produção ou homologação formal, confirmar com o Sicoob:

- `numeroCliente` real.
- `numeroContratoCobranca` real.
- modalidade/carteira correta.
- faixa de `nossoNumero`.
- cooperativa/agência/conta válidas para cobrança API.
- certificado digital A1 ICP-Brasil vinculado ao cooperado, quando o modelo não for parceria homologada SHZ/SindG.
- se o ambiente de homologação/sandbox fornecido executa registro real ou apenas payload placeholder.
- escopo/produto de Conta Corrente liberado para `GET /conta-corrente/v4/extrato/{mes}/{ano}` quando a conta for usada em Extrato Bancário.
- limites de requisições por segundo do produto usado. Exemplo conforme `docs/docSICOOB_API/docPortal.md`: `POST Incluir Boletos` 5/s, `PATCH Alterar dados de boleto` 5/s, Conta Corrente 2/s.

## Caixa Federal (SITCS)

O fluxo Caixa Federal usa **SITCS CNAB240** — não há API direta. A aba **"Guias Caixa"** é o ponto de entrada no SindG; ela só aparece quando existe ao menos uma conta com `caixa_sitcs_enabled = 1`.

Fluxo operacional:
1. "Gerar guias" → cria boletos/guias localmente (modo `cnab`)
2. "Gerar remessa" → gera arquivo CNAB240 para download
3. Upload manual no Portal da Entidade / Conexão SITCS da Caixa
4. Importar LOG de pré-crítica (~15 min após transmissão): aceites e rejeições registradas
5. Importar Retorno D+1 / Banco de Guias: baixa automática de pagamentos
6. Divergências não matchadas → Conciliação de Guias

Para ativar SITCS em uma conta: `bank_accounts.caixa_sitcs_enabled = 1` e demais campos `caixa_sitcs_*` preenchidos.

### Tenant 13 — Ajuste por remessa legado SCVA (2026-07-08)

A hipótese de 2026-07-04/06 sobre gerar código de barras local com modalidade `14` foi superada pela remessa real do SCVA. Para inclusão SITCS (`movimento 01`), o arquivo legado usa:

- convênio CNAB `0099096`, derivado do convênio confirmado `0990965`;
- campo exclusivo CAIXA `2447200`, derivado do código sindical `02447-2`;
- modalidade `00`;
- Nosso Número zerado;
- primeiro Segmento P com sequência `00001`.

O código completo informado pelo sindicato (`002127.02447-2`) é decomposto para o CNAB SITCS: `C105=1`, `C106=02447` e dígito `2`. O prefixo `002127` não aparece em campo próprio no leiaute nem na remessa SCVA.

O SindG foi ajustado para seguir esse padrão. O campo `Aceite` do Segmento P fica como `A`, conforme a validação C016 da documentação SITCS. Na geração de remessa SITCS, `boletos.nosso_numero`, `codigo_barras` e `linha_digitavel` permanecem vazios até haver cadastro/retorno confiável da Caixa. Os arquivos SITCS são gravados/baixados com extensão `.REM.bin`, como no legado SCVA; o conteúdo permanece CNAB240 texto com CRLF.

### Status Atual (2026-07-08)

- Conta Caixa tenant 13 configurada com código sindical `02447-2`.
- O log do SM-EDI mostra remessas anteriores até `000064`; a próxima remessa operacional do tenant 13 deve ser `000065`.
- Guia de teste anterior removida.
- Remessa de teste gerada: `storage/cnab/remessas/13/2026/sindg_remessa_caixa_sitcs_cnab240_13_000063_20260708_162828.rem`. Como o log mostrou que `000064` já havia sido enviada antes, esta remessa deve ser descartada/substituída por nova `000065`.
- A remessa `000063` foi gerada antes do ajuste de `Aceite = A`; não deve ser usada para validar esse campo.
- A remessa contém duas guias: uma normal (`R$ 338,50`) e uma baixa (`R$ 2,50`) para validar pré-crítica/rejeição por valor.
- `SUPE1E63G260708REM.RET` foi confirmado como espelho exato da remessa, sem códigos de pré-crítica no fim das linhas. Não deve ser importado como LOG/retorno Caixa.
- `bank_accounts.next_batch_number` da conta SITCS tenant 13 foi ajustado para `65`.
- Detalhes completos em `docs/features/2026-07-08_caixa-sitcs-legado-scva-ajuste-remessa.md`.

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
