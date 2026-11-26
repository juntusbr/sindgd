# CNAB, Remessa, Retorno e Ecossistema de Integração Bancária

**Status:** Fases 15A–15O entregues. Fase 29 adiciona Caixa SITCS CNAB240 como fluxo principal Caixa 104 para Guias de Contribuição Sindical Urbana. Homologação bancária externa ainda depende de convênio/canal real de cada banco.

---

## Contexto

As fases 15A–15D entregaram uma fundação sólida de CNAB 240 para o Sicoob: geração de remessa, processamento de retorno, conciliação de divergências e instruções bancárias. Toda a operação é baseada em arquivo — o operador gera o `.rem`, envia ao banco manualmente, recebe o `.ret` e faz o upload no sistema.

Para o SindG v2.0 evoluir para uma **plataforma de arrecadação de classe produtiva**, o próximo ciclo migra para registro direto via APIs dos bancos (JSON/OAuth2), eliminando o ciclo manual de arquivos. O CNAB permanece como fallback para contas sem credenciais API configuradas.

Evidência interna da contingência: [`docs/test/2026-05-22_cnab-contingencia-sicoob-run1.md`](../test/2026-05-22_cnab-contingencia-sicoob-run1.md).

---

## Entregue

### Fases 15A–15D — Sicoob CNAB 240 File-Based

| Fase | Entrega |
|---|---|
| 15A | Geração de remessa Sicoob CNAB 240; tabelas `cnab_remittance_files/items`; atribuição de `nosso_numero` |
| 15B | Importação de retorno; baixa automática segura; tabelas `cnab_return_files/items`; dedup por hash |
| 15C | Conciliação de divergências; candidatos rankeados; resolução por `apply_payment` ou `ignore` |
| 15D | Instruções bancárias de cancelamento; confirmação somente via retorno do banco |

### Fase 15E — Infraestrutura de Provedores *(2026-05-08)*

| Artefato | Detalhe |
|---|---|
| `BankingProvider` | Interface em `app/Contracts/` — contrato unificado para CNAB e API |
| `SicoobCnabProvider` | Wraps `CnabSicoob240Service/ReturnService/InstructionService`; zero regressão |
| `ProviderFactory` | Consulta `bank_api_credentials`; retorna `ApiProvider` ou `CnabProvider` por conta |
| Migration 040 | Tabela `bank_api_credentials` — credenciais por conta, criptografadas, com status e lifecycle de token |
| Migration 041 | `boletos`: `bank_registration_method`, `linha_digitavel`, `codigo_barras`; `payment_source` + `bank_api` |
| Migration 042 | Permissão `tenant.configuracoes.api_banking` + mapeamento ao `admin_sindicato` |
| `CredentialService` | AES-256-CBC; chave via Apache `SetEnv APP_ENCRYPTION_KEY`; `maskSensitive()` para logs |
| `storage/certs/` | Pasta criada com `.htaccess` `Require all denied`; `.p12` convertido via `openssl_pkcs12_read()` |
| Composer + Guzzle | `guzzlehttp/guzzle ^7.8`; `vendor/autoload.php` carregado em `public/index.php` com fallback SPL |
| `ConfiguracoesController` | CRUD de credenciais (UPSERT criptografado), upload de certificado, badge de expiração |
| `views/pages/configuracoes.php` | UI de integrações bancárias; campos mascarados após save; modal de certificado |
| Sidebar | Link "Configurações" ativo para `admin_sindicato` via `tenant.configuracoes.api_banking` |

### Fase 15F — Sicoob API *(2026-05-08)*

| Artefato | Detalhe |
|---|---|
| `SicoobApiProvider` | OAuth2 Client Credentials; auto-refresh a 60s do vencimento; certificado A1 do cooperado suportado para o modelo padrão Sicoob |
| `registerBoleto()` | `POST /cobranca-bancaria/v3/boletos`; retorna `nosso_numero`, `linha_digitavel`, `codigo_barras` |
| `cancelBoleto()` | `POST /cobranca-bancaria/v3/boletos/{nossoNumero}/baixar` |
| `queryBoletoStatus()` | `GET /cobranca-bancaria/v3/boletos` com filtros de conta/contrato/nosso número |
| `BoletoController::generate()` | Bloco pós-commit: registra via API para contas com `supportsApiRegistration()`; falhas logadas sem rollback do boleto |
| `BoletoController::generateInstruction()` | Branch API: cancela diretamente via `cancelBoleto()`; boleto marcado `cancelled` sem arquivo CNAB |
| `eligibleApiCancellationBoletos()` | Query sem `INNER JOIN cnab_remittance_items`; filtra `bank_registration_method = 'api'` |
| `activeContributionTypes()` | LEFT JOIN `bank_api_credentials`; retorna `has_api_credentials` por conta |
| `WebhookController::sicoob()` | `POST /webhook/sicoob/{tenant_id}`; HMAC-SHA256 via `X-Sicoob-Hmac-SHA256`; idempotente |

**Segurança Sicoob:** a documentação de padrões de segurança do Sicoob informa que APIs com fluxo `client_credentials` concedem permissões por Client ID e certificado digital. No modelo atual do SindG, o certificado A1/e-CNPJ do sindicato deve ser cadastrado quando o cooperado operar diretamente pelo Portal Developers Sicoob. A alternativa de SHZ/SindG como parceiro homologado Sicoob pode dispensar certificado por tenant, mas depende de parceria e homologação futura.

### Fase 15M — Mensagens amigáveis para erros bancários *(2026-05-14)*

| Artefato | Detalhe |
|---|---|
| `BankApiErrorTranslator` | Classifica erros BB/Sicoob em `credential`, `permission_scope`, `processing_window`, `validation`, `not_found`, `sandbox_limit`, `bank_unavailable`, `network` ou `unknown` |
| `BankingApiException` | Carrega mensagem ao usuário, diagnóstico técnico, provider, operação, código bancário, retry e dica de ação |
| Controllers bancários | Respostas JSON incluem `data.bank_error` e não expõem corpo bruto do banco |
| UI | Configurações, Boletos e Arrecadação exibem mensagem operacional com código/dica de ação |

### Fase 15G — Banco do Brasil API *(2026-05-08)*

| Artefato | Detalhe |
|---|---|
| `BBApiProvider` | OAuth2 Basic Auth (`Authorization: Basic base64(id:secret)`); header `gw-dev-app-key` |
| Auth scope | `cobrancas.boletos-info cobrancas.boletos-requisicao` por padrão; sobrescrever com o escopo exatamente liberado no Portal BB Developers quando necessário |
| `registerBoleto()` | `POST /boletos` sobre base BB Cobrança v2; datas em `DD.MM.YYYY`; `numeroTituloCliente` = `000` + convenio(7) + nossoNumero(10) |
| `cancelBoleto()` | `POST /boletos/{nossoNumero}/baixar` (BB não usa DELETE) |
| `queryBoletoStatus()` | `GET /boletos/{nossoNumero}?numeroConvenio={convenio}` |
| `ProviderFactory` | `febraban = '001'` → `BBApiProvider` se credenciais ativas; exceção explicativa se não configurado |
| `WebhookController::bb()` | `POST /webhook/bb/{tenant_id}`; HMAC-SHA256 via `X-BB-HMAC`; `codigoSituacaoBoleto = 6` |
| `applyBoletoPayment()` | Método privado compartilhado entre Sicoob e BB; transação com `FOR UPDATE` |

### Fase 15I — Retorno Automático por Webhook *(2026-05-08)*

| Artefato | Detalhe |
|---|---|
| Migration 043 | Tabela `webhook_queue` — `provider`, `bank_transaction_id`, `tenant_id`, `raw_payload`, `status`, `processed_at`, `error_message` |
| UNIQUE constraint | `(provider, bank_transaction_id)` — idempotência garantida no nível do banco; reenvios ignorados silenciosamente |
| `WebhookController::enqueue()` | `INSERT IGNORE`; retorna ID ou null se duplicata |
| `WebhookController::markQueue*()` | `markQueueProcessed()`, `markQueueFailed()`, `markQueueIgnored()` atualizam status após processamento |
| Sicoob + BB | `processPaymentEvent()` e `processBBPaymentEvent()` passam pelo enqueue antes de aplicar pagamento |
| Eventos não-pagamento | `codigoSituacao ≠ 4` (Sicoob) ou `codigoSituacaoBoleto ≠ 6` (BB) entram na fila com `status = ignored` — rastreáveis |
| Upload manual `.ret` | Permanece disponível para contas CNAB; não necessário para contas com API ativa |

### Fase 15J — Resiliência e Monitoramento *(2026-05-08)*

| Artefato | Detalhe |
|---|---|
| Migration 044 | Tabela `bank_api_logs` — tenant, conta, provider, operation, boleto_id, request/response mascarados, http_status, duration_ms, success |
| Migration 045 | Tabela `api_retry_queue` — status escalonado, next_attempt_at, attempt_count, max_attempts |
| `BankingApiException` | Exceção com `getHttpStatus()` e `isRetryable()` — distingue 4xx (falha definitiva) de 5xx/timeout (retentável) |
| `ApiLogger` | Persiste cada chamada; aplica `CredentialService::maskSensitive()` antes de gravar; falha silenciosa para não cascatear |
| `SicoobApiProvider` | Lança `BankingApiException` para 4xx/5xx/timeout; loga via `ApiLogger`; `parseBoletoStatus()` mapeia `codigoSituacao`; `testConnection()` valida OAuth2 |
| `BBApiProvider` | Mesmo padrão; `parseBoletoStatus()` mapeia `codigoSituacaoBoleto` |
| `BankingProvider` interface | Adicionados `testConnection()` e `parseBoletoStatus()` |
| `SicoobCnabProvider` | Stubs de `testConnection()` e `parseBoletoStatus()` lançando `BadMethodCallException` |
| `BoletoController::generate()` | Falhas `isRetryable()` → enfileira em `api_retry_queue`; falhas 4xx → apenas log |
| `BoletoController::processApiRetryQueue()` | `POST /api/boletos/retry-queue/process`; delays 5min→15min→60min; marca `exhausted` após `max_attempts` |
| `BoletoController::retryQueuePending()` | `GET /api/boletos/retry-queue/pending`; lista itens pendentes/esgotados do tenant |
| `BoletoController::syncBankStatus()` | `POST /api/boletos/sync-bank-status`; consulta banco, normaliza status, atualiza boleto se mudou |
| `ConfiguracoesController::testConnection()` | `POST /api/configuracoes/banking-test`; testa OAuth2, atualiza `status = active/error` em `bank_api_credentials` |
| Configurações UI | Botão "Testar conexão" por conta; banner `#certExpiryBanner` alerta certificados expirando em ≤ 60 dias |
| Boletos UI | Botão ⟳ por linha (boletos `open`/`partial` com `bank_registration_method = api`); chama `syncBankStatus` |

### Fase 15K — Homologação End-to-End das APIs Bancárias *(próxima etapa)*

Objetivo: transformar as integrações Sicoob API e Banco do Brasil API de "implementadas" para "homologadas com evidência", cobrindo o fluxo real do SindG e os endpoints externos dos bancos.

**Escopo principal:**
- Executar matriz Sicoob x BB para conexão, registro, consulta, alteração de vencimento, cancelamento/baixa, webhooks, retry e logs.
- Testar pelo script `tasks/test_banking_sandbox.php` e também pela UI real de `/app/boletos/` e `/app/configuracoes/`.
- Registrar evidências em `docs/test/` seguindo a convenção documentada em `docs/test/README.md`.
- Classificar resultados como `OK`, `PENDING`, `SANDBOX-LIMIT` ou `FAIL`, separando bug de código de limitação de sandbox.

**Matriz mínima de aceite:**

| Banco | Operação | Critério |
|---|---|---|
| Sicoob | Testar conexão | OAuth/token aceito ou token estático sandbox válido |
| Sicoob | Registrar boleto | Retorna `nosso_numero`, `linha_digitavel` e/ou evidência formal de limitação do sandbox |
| Sicoob | Consultar status | Provider comunica com API e normaliza status |
| Sicoob | Alterar vencimento | API aceita PATCH/alteração ou registra limitação documentada |
| Sicoob | Cancelar boleto | API aceita cancelamento ou registra limitação documentada |
| Sicoob | Webhook | HMAC válido processa; HMAC inválido rejeita; repetição é idempotente |
| BB | Testar conexão | OAuth2 com escopo Cobranças v2 aceito |
| BB | Registrar boleto | Retorna `nosso_numero`, linha digitável e código de barras |
| BB | Consultar status | Provider comunica com API e normaliza status |
| BB | Alterar vencimento | Retry após janela bancária confirma alteração ou documenta restrição |
| BB | Cancelar/baixar boleto | Retry após janela bancária confirma baixa ou documenta restrição |
| BB | Webhook | HMAC válido processa; HMAC inválido rejeita; repetição é idempotente |
| Ambos | UI SindG | Geração por `/app/boletos/` grava `bank_registration_method = api` e dados bancários |
| Ambos | Retry | Falhas 5xx/timeout entram em `api_retry_queue`; 4xx não entram |
| Ambos | Logs | `bank_api_logs`, log semanal e erros mascaram dados sensíveis |

**Pendências conhecidas antes de iniciar:**
- Sicoob sandbox pode retornar payload placeholder em registro/cancelamento; classificar como `SANDBOX-LIMIT` se confirmado.
- BB pode impedir alteração/cancelamento de boleto recém-registrado por janela operacional; classificar como `PENDING` e repetir depois.
- Testes com pagamento real/baixa efetiva dependem de ambiente bancário que simule liquidação ou de webhook de sandbox.

**Entregáveis da 15K:**
- `docs/test/YYYY-MM-DD_banking-api-homologacao-runN.md`
- atualização deste roadmap com status por banco/operação;
- feature doc de homologação;
- lista objetiva de bugs ou limitações remanescentes.

**Run 1 — 2026-05-12:** evidência registrada em `docs/test/2026-05-12_banking-api-homologacao-run1.md`.

| Banco | Resultado Run 1 |
|---|---|
| Sicoob | Conexão, consulta e alteração de vencimento OK; registro/cancelamento classificados como `SANDBOX-LIMIT` por placeholder do sandbox |
| Banco do Brasil | Run 1: conexão, registro e consulta OK; alteração/cancelamento `PENDING` por janela de 30 minutos. Retry 2026-05-12: alteração de vencimento e cancelamento OK |

**UI/API Run 1 — 2026-05-12:** evidência registrada em `docs/test/2026-05-12_banking-api-ui-generation-run1.md`.

| Banco | Resultado UI/API |
|---|---|
| Sicoob | `/api/boletos/generate/` gerou boleto local e tentou API; sandbox retornou placeholder (`SANDBOX-LIMIT`) |
| Banco do Brasil | `/api/boletos/generate/` gerou boleto local e registrou no BB usando CNPJ oficial do sandbox; `nosso_numero`, linha digitável e código de barras persistidos |

---

## Estado Atual (pós-15J)

| Problema original | Situação |
|---|---|
| Ciclo de 3 ações manuais por remessa | Resolvido para contas com API ativa (15F/15G); CNAB permanece para contas sem API |
| Zero visibilidade em tempo real | Resolvido via webhooks Sicoob e BB (15F/15G); idempotência garantida por `webhook_queue` (15I) |
| Apenas Sicoob (756) implementado | BB (001) entregue em 15G; Caixa (104) tem SIGCB SOAP/XML implementado para boleto comum e SITCS CNAB240 entregue tecnicamente para Guias Sindicais |
| Sem mecanismo de credenciais por tenant | Resolvido em 15E — UI de configurações + `bank_api_credentials` criptografadas |
| Sem diagnóstico de falhas API | Resolvido em 15J — `bank_api_logs` registra cada chamada com payload mascarado |
| Falhas transitórias marcavam boleto como erro | Resolvido em 15J — `api_retry_queue` com 3 tentativas escalonadas; 4xx falham imediatamente |
| Status local podia divergir da verdade do banco | Resolvido em 15J — `syncBankStatus` reconcilia boleto individual sob demanda |
| Credencial errada descoberta apenas na emissão | Resolvido em 15J — botão "Testar conexão" valida OAuth2 e atualiza status antes do uso |

---

## Estratégia v2.0 — Arquitetura API-First com Fallback CNAB

### Provider Pattern

```
BankingProvider (interface — app/Contracts/)
├── SicoobCnabProvider    ← refatoração do CnabSicoob240Service existente (sem regressão)
├── SicoobApiProvider     ← OAuth2 + Sicoob Developers API
├── BBApiProvider         ← OAuth2 + BB Developers Cobrança V2
├── CaixaSigcbProvider    ← WebService SIGCB SOAP/XML para boleto Caixa comum
├── CaixaSitcsCnabProvider← Guias SITCS CNAB240 (Contribuição Sindical Urbana)
└── CaixaCnab240Provider  ← CNAB 240 Caixa genérico fora do fluxo padrão SITCS

ProviderFactory::for(array $bankAccount): BankingProvider
  → conta com API habilitada e credenciais → ApiProvider
  → caso contrário → CnabProvider (comportamento atual intacto)
```

Cada operação (`registerBoleto`, `cancelBoleto`, `queryStatus`) é delegada ao provider. O `BoletoController` não sabe qual provider está ativo — a fábrica resolve transparentemente.

---

### Matriz de Integração Bancária

| Banco | Modelo | Protocolo | Maturidade |
|---|---|---|---|
| Sicoob (756) | API RESTful V2 | JSON + OAuth2 + mTLS opcional | Alta — melhor documentação, registro em milissegundos, webhooks robustos |
| Banco do Brasil (001) | API RESTful V2 | JSON + OAuth2 + `gw-dev-app-key` | Alta — padrão corporativo rigoroso, muito estável |
| Caixa (104) | Guias SITCS | CNAB240 + Conexão SITCS/Portal da Entidade | Entregue tecnicamente — fluxo principal para Contribuição Sindical Urbana deste sindicato |
| Caixa (104) | WebService SIGCB | SOAP/XML SIBAR | Implementado tecnicamente — trilha separada para boleto Caixa comum |
| Fallback (todos) | CNAB 240 | Arquivo TXT posicional | Legado — processamento em lote, depende de ação manual do operador |

#### Diferenciação estratégica por modelo

**Modelo API (Sicoob e BB)** — é a "ponta de lança" do SindG v2.0.
- Comunicação síncrona: envia JSON, recebe confirmação imediata.
- Segurança baseada em tokens temporários com auto-refresh e chaves criptografadas em repouso.
- O boleto "nasce" registrado — o contribuinte pode pagar no minuto seguinte à geração.

**Modelo WebService (Caixa)** — integração de geração anterior.
- Requer montagem de envelopes XML SOAP complexos, sem REST.
- Usa barramento SIBAR/SIGCB, credencial de serviço e transporte seguro com certificado digital A1 do sindicato.
- Não usa OAuth2 e não deve ser tratada como REST/JSON.
- Sem promessa de webhooks Caixa nesta fase — reconciliação depende de consulta online e/ou retorno CNAB 240.
- **Estratégia SindG:** implementação já mapeada, mas só deve avançar com convênio, credencial e certificado reais para homologação.

**Modelo CNAB (fallback de segurança)** — redundância crítica, não tecnologia obsoleta.
- Ativado automaticamente se credenciais API estiverem ausentes ou se o banco sofrer indisponibilidade prolongada.
- Independe de conectividade constante — o sindicato nunca para de emitir, mesmo sem internet estável.

> **Nota de arquitetura:** A escolha pelo `BankingProvider` pattern nas fases 15E–15J permitiu que o sistema abstraísse essas diferenças. Para o `BoletoController`, não importa se o banco fala JSON ou XML — o provider normaliza a resposta, garantindo que a lógica de negócio do sindicato (multas, juros e baixas) permaneça íntegra e agnóstica ao banco.

---

### Segurança e Credenciais

**Princípio:** Cada sindicato cadastra suas próprias chaves no portal do banco. O software não conhece nem fornece essas credenciais — elas pertencem ao tenant. A plataforma fornece apenas o mecanismo de criptografia.

**Tabela `bank_api_credentials`** (migration 040):

| Campo | Tipo | Descrição |
|---|---|---|
| `bank_account_id` | INT UNSIGNED UNIQUE FK | Conta bancária do tenant |
| `provider` | ENUM(sicoob_api, bb_api, caixa_sigcb) | Provider ativo |
| `client_id_enc` | TEXT | AES-256-CBC |
| `client_secret_enc` | TEXT | AES-256-CBC |
| `certificate_path` | VARCHAR(500) NULL | Relativo a `storage/certs/` |
| `certificate_expires_at` | DATETIME NULL | Extraído via `openssl_x509_parse()` no upload |
| `certificate_password_enc` | TEXT NULL | AES-256-CBC |
| `access_token_enc` | TEXT NULL | Token OAuth2 cacheado |
| `token_expires_at` | DATETIME NULL | Para auto-refresh |
| `webhook_secret_enc` | TEXT NULL | HMAC validation |
| `status` | ENUM(configured, testing, active, error) | |
| `last_error` | TEXT NULL | Último erro registrado |

**`CredentialService`** (novo em `app/Security/`):
- `encrypt(string $plain): string` — AES-256-CBC com IV aleatório
- `decrypt(string $enc): string`
- `maskSensitive(array $payload): array` — substitui CPF/CNPJ por `***` antes de salvar em logs
- Chave mestra: `APP_ENCRYPTION_KEY` via Apache `SetEnv` no servidor da plataforma (nunca no banco ou em arquivo versionado)

**Certificados mTLS:**
- Pasta: `storage/certs/{tenant_id}/{account_id}/`
- Upload pelo `admin_sindicato` → backend valida extensão `.pem`/`.p12`, salva fora do webroot, chmod 0600
- `.p12` é convertido via `openssl_pkcs12_read()` em dois arquivos separados (`cert.pem` + `key.pem`) — Guzzle/cURL exige caminhos distintos para certificado e chave privada

**UI — Seção "Integrações Bancárias" em `/app/configuracoes/`** *(entregue em 15E)*:
- Uma entrada por conta bancária com `boleto_registration_enabled = 1`
- Campos: `client_id` (text), `client_secret` (type=password), upload de certificado `.pem`/`.p12`, webhook secret
- Badge de status (`configured` / `testing` / `active` / `error`) e alerta de expiração de certificado
- Permissão: `tenant.configuracoes.api_banking` — exclusiva para `admin_sindicato`
- Botão "Testar Conexão" — *planejado para 15J* (valida OAuth2 e atualiza status visual)

### Matriz de providers por FEBRABAN

O SindG não trata CNAB ou API bancária como integração genérica. Cada banco tem variações próprias de layout, endpoints, credenciais, erros, homologação e comportamento operacional. Por isso, toda conta bancária limita o provider permitido pelo código FEBRABAN do banco vinculado.

| FEBRABAN | Banco | Provider API/WebService | Contingência CNAB | Estado |
|---|---|---|---|---|
| `001` | Banco do Brasil | `bb_api` | A definir por demanda/homologação | API Cobrança/Extrato entregue; CNAB BB não implementado |
| `104` | Caixa Econômica Federal | `caixa_sigcb` para boleto Caixa comum | `CaixaSitcsCnabProvider` quando a conta tiver Guias SITCS habilitadas | SITCS CNAB240 entregue tecnicamente para Guias de Contribuição Sindical Urbana; SIGCB preservado para boleto Caixa comum |
| `756` | Sicoob | `sicoob_api` | `SicoobCnabProvider` | API e CNAB Sicoob entregues/testados internamente |

Regras de segurança:
- A UI de Configurações exibe somente o provider compatível com a conta selecionada.
- O backend bloqueia salvamento de credenciais quando o provider não corresponde ao FEBRABAN da conta.
- `ProviderFactory` também bloqueia credenciais antigas/incompatíveis antes de instanciar um provider, evitando que uma conta Sicoob use credenciais BB ou vice-versa.
- `ProviderFactory::forCnab()` resolve contingência por arquivo separadamente de `ProviderFactory::for()`, então uma conta Sicoob/Caixa com API ou WebService ativo ainda pode gerar CNAB quando o operador optar pela contingência.
- A aba de remessa/retorno CNAB mostra somente contas com provider CNAB suportado nesta fase.
- Um novo banco só entra no fluxo de remessa/retorno quando existir provider CNAB próprio e teste de contingência registrado.
- A matriz evita que “CNAB 240” seja tratado como arquivo universal. O padrão é FEBRABAN, mas a homologação e várias posições/códigos continuam variando por banco.

---

## Auditoria Pré-15E (2026-05-08)

Levantamento do estado atual das páginas boletos, CCT, tabela de valores e cadastros base (banco, agência, conta, feriados) para garantir alinhamento antes da Fase 15E.

### Boletos — estado e gaps

**Sólido:**
- Fluxo 15A–15D funcional (remessa, retorno, conciliação, instruções)
- Permissões granulares por operação
- `payment_source` já existe no banco (`manual`, `bank_return`, `bank_instruction`)

**Ajustes necessários antes de 15E:**
1. Labels "Conta Sicoob" e "Fundação Sicoob CNAB 240" hardcoded em `boletos.php` (3+ lugares) + filtro JS `bank_code_febraban === '756'` — precisam ser provider-agnósticos
2. Subtitle "Retorno bancário e conciliação entram em fase posterior" desatualizado — retorno já está entregue
3. `payment_source` existe no banco mas não aparece na listagem — operador não distingue origem do pagamento

### CCT e Tabela de Valores — estado

Bem construído, não bloqueia 15E. Gaps menores sem impacto imediato:
- Tipo com estratégia `fixed_by_size` pode ser criado sem nenhum porte vinculado — geração de boleto falharia em runtime sem aviso antecipado
- Campos imutáveis (`calculation_strategy`, `bank_account_id`) não estão visualmente indicados como não-editáveis no modal de edição
- `row_description` é opcional mas deveria ser obrigatório em faixas progressivas para conformidade CCT

### Cadastros Base — estado

Prontos para 15E sem bloqueios:
- Seção **"Integração bancária"** já existe na conta como divisor `<hr>` — reservada exatamente para os campos que 15E adiciona, sem conflito
- Campos CNAB presentes: `wallet_code`, `agreement_code`, `next_batch_number`, `next_boleto_number`
- `storage/.htaccess` já tem `Deny from all` — `storage/certs/` ficará protegido automaticamente ao ser criado
- `/app/configuracoes/` não existe — será criado em 15E para a UI de credenciais
- `settings.php` existe mas é mínimo (info do tenant) — manter separado da UI de credenciais bancárias
- Feriados: `SindGSearchableSelect` + banner de replicação operacionais

### Pré-requisitos para 15E — concluídos

| # | Ajuste | Arquivo |
|---|---|---|
| 1 | Labels "Conta Sicoob" / "Fundação Sicoob CNAB 240" → provider-agnóstico; filtro JS `bank_code_febraban === '756'` removido | `views/pages/boletos.php` |
| 2 | Subtitle "fase posterior" removido | `views/pages/boletos.php` |
| 3 | Coluna `payment_source` com label legível adicionada à listagem | `views/pages/boletos.php` |

---

## Fases Planejadas

### Fase 15H / Fase 29 — Caixa 104: SIGCB preservado, SITCS prioritário

A Caixa Econômica Federal (Banco 104) tem dois caminhos distintos no SindG:

| Trilha | Uso | Observação |
|---|---|---|
| WebService SIGCB SOAP/XML | Boleto Caixa comum | `CaixaSigcbProvider` implementado tecnicamente e preservado para convênios de boleto comum. Não é o fluxo operacional das Guias SITCS deste sindicato. |
| Guias SITCS CNAB240 | Contribuição Sindical Urbana | `CaixaSitcsCnabProvider` é o caminho prioritário Caixa 104 para este sindicato. O operador transmite a remessa manualmente no Conexão SITCS/Portal da Entidade, importa LOG de pré-crítica e depois o retorno D+1/banco de guias. |

**Endpoints oficiais mapeados no manual SIGCB:**

| Operação | Endpoint |
|---|---|
| Manutenção/inclusão/baixa | `/sibar/ManutencaoCobrancaBancaria/Boleto/Externo` |
| Consulta | `/sibar/ConsultaCobrancaBancaria/Boleto` |

**Autenticação e integridade:**
- Caixa SIGCB não usa OAuth2.
- O transporte deve usar mTLS com certificado digital A1/e-CNPJ do sindicato.
- A credencial de serviço mapeada no manual é `SGCBS02P`.
- Cada requisição exige a tag `<AUTENTICACAO>` com hash SHA-256 convertido para Base64.
- A string de entrada do hash deve concatenar rigidamente:
  - Código do Beneficiário com 7 dígitos;
  - Nosso Número com 17 dígitos;
  - vencimento no formato `DDMMAAAA`;
  - valor nominal com 15 dígitos, sem vírgula, preenchido com zeros à esquerda;
  - CNPJ do beneficiário com 14 dígitos.
- O resultado deve ser o SHA-256 binário convertido para Base64, não o hexadecimal textual.

**Bolepix Caixa:**
- O manual do WebService suporta cobrança híbrida.
- Na inclusão, `TIPO = HIBRIDO` deve solicitar boleto com Pix.
- A resposta pode trazer `<QRCODE>` e `<URL_QRCODE>`.
- Esses dados devem alimentar os campos Pix já existentes em `boletos`: `pix_qr_code`, `pix_copy_paste`, `pix_location_id`, `pix_status` e correlatos quando aplicável.

**Artefatos técnicos mapeados:**
- `docs/docCAIXA_webservice/SITCS.md`: fluxo de Guias SITCS, LOG de pré-crítica, remessa/retorno e transmissão manual.
- `docs/docCAIXA_webservice/WEBSERVICE-XML-COBRANCA-BANCARIA.pdf`: envelopes SOAP/XML, `<HEADER>`, `<AUTENTICACAO>`, inclusão, consulta e baixa.
- `docs/docCAIXA_webservice/Manual_de_Leiaute_de_Arquivo_Eletronico_CNAB_240.pdf`: remessa/retorno de contingência, ocorrências e rejeições.
- `docs/docCAIXA_webservice/ESP_COD_BARRAS_SIGCB_COBRANCA_CAIXA.pdf`: linha digitável, código de barras SIGCB e dígitos verificadores.
- `docs/docCAIXA_webservice/Cartilha_Cobranca_Bancaria_Internet_Banking.pdf`: documentação de processo humano, não código core.
- `docs/docCAIXA_webservice/MANUAL_TRANSMISSAO_ARQUIVOS_COBRANCA_BANCARIA_IBC.pdf`: documentação operacional de contingência, não código core.

**Regras documentadas:**
- Não tratar Caixa como REST/JSON.
- Não usar OAuth2 para Caixa SIGCB.
- Não prometer webhook Caixa.
- Não implementar envio de boleto por e-mail via banco.
- Guias SITCS não são boleto SIGCB; a linguagem operacional da UI deve usar “guia” quando `bank_registration_method = caixa_sitcs`.
- CNAB 240 Caixa/SITCS permanece operação assistida por arquivo, mesmo com SIGCB preservado para outros convênios.
- Cartilhas de Internet Banking/IBC não viram código core.
- Produção só pode ser prometida após homologação com convênio, credencial e certificado reais.

**Critério de aceite externo:** homologação em conta Caixa real, com remessa SITCS aceita no Conexão SITCS/Portal da Entidade, LOG de pré-crítica importado, retorno D+1/banco de guias conciliado e payloads/logs mascarados.

---

## Fora do Escopo

- Débito automático, DOC, TED, PIX — fora do escopo do motor de cobrança sindical
- Emissão de cheques — roadmap separado
- Bancos descontinuados do legado: Bamerindus, Banespa, Nossa Caixa
- Eventos recorrentes ou agendamento automático de geração de boletos

---

## Impacto Esperado

- Ciclo de arrecadação reduzido de 3 ações manuais para zero (com API ativa)
- Visibilidade em tempo real do status de pagamento
- Suporte a múltiplos bancos com arquitetura extensível
- Credenciais 100% sob controle do sindicato, criptografadas em repouso
- Base para futura homologação REPIS e certificados externos com dados financeiros confiáveis
