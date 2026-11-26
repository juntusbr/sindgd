# Integração SindG ↔ Sistema de Certificados — Plano

## Contexto

O SindG (gestão sindical) e o Sistema de Certificados
(`/var/www/shzprod/sindicato`, nome interno "Sistema de Requerimentos do
Sindicato") mantêm hoje cadastros duplicados de contribuintes e
escritórios. O objetivo da integração é:

1. O sistema de certificados passar a consumir do SindG os dados de
   contribuintes e escritórios, eliminando o cadastro duplicado.
2. O SindG passar a consultar, no sistema de certificados, o histórico de
   certificados emitidos por contribuinte, para alimentar métricas de
   balanço (módulo de destino é decisão de UX posterior).

Este documento é o resultado do mapeamento dos dois sistemas e da proposta
de desenho da integração — desenho e justificativa de cada decisão, não
estado de implementação. Para o que foi de fato construído/testado, em
ordem cronológica, ver [`certificados-historico.md`](certificados-historico.md).

### Achado central

A direção 1 (certificados consumindo dados do SindG) já está **parcialmente
construída em produção**. O SindG entregou, em 17/06/2026 ("Fase 21B/21C"),
uma API machine-to-machine completa — token técnico, rate limit, auditoria,
sincronização incremental — especificamente desenhada para o sistema de
certificados consumir (`docs/roadmap/api-consultiva-certificados.md`).
Porém, o código do sistema de certificados **não tem nenhuma referência ao
SindG** (busca por "sindg" em todo o repositório: zero ocorrências) — ele
ainda não consome essa API. Isso não é um trabalho esquecido: é estratégia
deliberada e documentada
(`docs/roadmap/integracao-sindg-certificados.md:4`): *"a estratégia atual
é não alterar o sistema de certificados"* nesta fase — o SindG construiu o
lado de oferta primeiro; conectar o lado consumidor é trabalho futuro que
ainda não começou.

Isso dá a este plano duas naturezas diferentes por direção:

- **Direção 1 (certificados ← SindG):** em grande parte é avaliar e
  estender o que já existe, mais construir o lado consumidor no sistema de
  certificados (do zero).
- **Direção 2 (SindG ← certificados):** desenho novo dos dois lados — nada
  existe hoje.

Ao longo do mapeamento surgiram mais duas dimensões que não estavam no
escopo original do pedido, mas que se mostraram necessárias:

- O cadastro em `clientes`/`contadores` não é só dado informativo no
  sistema de certificados — ele resolve, por match de e-mail, o acesso a
  um portal de autoatendimento onde a própria empresa ou escritório loga.
  Sincronizar cadastro não basta: é preciso decidir também o que
  sincronizar de **estado de acesso** (seções 2.6 e 3b).
- O cadastro também alimenta a geração do certificado (documento legal) e
  existe um fluxo — hoje incompleto — de solicitação de alteração
  cadastral pelo próprio portal (seções 2.7/2.8), o que deu origem a uma
  terceira direção de integração: escrita de volta ao SindG, com
  aprovação humana obrigatória (seção 3d).

### Decisões de desenho adotadas

- **CNPJ na API existente:** a implementação atual mascara o documento
  incondicionalmente (`DataMasker::maskDocument()`, sem bypass —
  `app/Controllers/CertificateIntegrationController.php:1074`), mas a spec
  original previa CNPJ completo ao integrador técnico. A decisão adotada é
  propor CNPJ completo para este integrador específico, via escopo
  dedicado — ver Etapa 3(a).
- **Topologia multi-tenant:** confirmado que o sistema de certificados é
  uma instalação por sindicato (não uma instalação atendendo vários
  tenants do SindG simultaneamente). O modelo de token já implementado
  (um token por tenant + sistema consumidor) resolve isso sem trabalho
  extra.
- **CSV como via permanente:** nem todo sindicato que usa o sistema de
  certificados usa o SindG. Para esses, CSV/cadastro manual não é um
  fallback — é a única via possível, permanente, sem relação com esta
  integração. A adoção da API é por tenant, opcional (ver 3b).
- **Preservação de histórico e contas:** histórico de requerimentos
  (`registros_requerimentos`) e contas de login
  (`usuarios`/`cliente_usuario`) vinculados a `clientes`/`contadores`
  existentes não têm proteção de FK — dependem só do `autoIncrem`/`id`
  continuar estável. A estratégia de sincronização precisa ser `UPDATE`
  sempre, nunca `DELETE`+`INSERT` (detalhado em 3b, risco em 3e).

**Aviso sobre a fonte da Etapa 2:** todo o mapeamento do sistema de
certificados neste documento foi feito lendo o código-fonte e o banco em
`/var/www/shzprod/sindicato` — que se revelou uma instalação de **testes**,
não o banco de produção do tenant 13. Achados de código/lógica (schema,
funções de cascata, regras de import, mecanismo de pré-preenchimento)
presumivelmente valem para produção também (mesma aplicação, banco
diferente), mas isso não foi confirmado de forma independente. Achados de
dado específico foram, ou precisam ser, reconfirmados contra produção
antes de implementar — a chave-ponte `external_code`/`codigoCliente` já
foi (seção 3b, 15/15 contra produção real); outros números/valores
citados neste documento que vieram de consulta ao banco de testes ainda
não.

---

## Etapa 1 — Mapeamento SindG (fonte de contribuintes/escritórios)

### 1.1 Terminologia e mecanismo geral

| Termo de negócio | Tabela | Controller | Rotas |
|---|---|---|---|
| Contribuintes | `companies` | `app/Controllers/CompanyController.php` | `/api/contribuintes/*` |
| Escritórios | `accountants` | `app/Controllers/EscritorioController.php` | `/api/escritorios/*` |

**Dois mecanismos de auth coexistem, sem sobreposição:**

1. **Sessão de navegador** (cookie `PHPSESSID`, HttpOnly/SameSite=Lax, TTL 6h,
   `app/Core/Session.php`) + CSRF (`X-CSRF-Token` contra `$_SESSION['csrf_token']`,
   `app/Controllers/Controller.php:189-201`) — usado por **todos** os
   endpoints tenant-facing de CRUD/listagem/relatório abaixo.
2. **Bearer token técnico** (`Authorization: Bearer sit_...`) — usado
   **apenas** pelos 5 endpoints de `CertificateIntegrationController.php`
   (seção 1.4). Este é o único mecanismo M2M que existe hoje no SindG.

**Tenant scoping:** não há proteção estrutural automática via ORM — cada
controller escreve SQL manualmente e aplica `WHERE tenant_id = :tenant_id`
caso a caso, sempre a partir da sessão (`Controller::tenantId()`,
`Controller.php:236-239`) ou, no fluxo Bearer, do token (nunca de query
string/body/header do cliente). Cada query foi auditada individualmente;
não há garantia de framework, então qualquer endpoint novo precisa repetir
esse padrão manualmente.

### 1.2 Contribuintes — `CompanyController.php`

| Endpoint | Auth | Paginação/filtros |
|---|---|---|
| `GET /api/contribuintes/` (lista + `?id=` detalhe) | `TENANT_CONTRIBUINTES_VIEW` | `page`/`per_page` (10-100), filtros `q`, `status`, `legacy_import`, `quality_flag`, `email_status`; `order_by`/`order_dir` |
| `GET /api/contribuintes/form-data/` | idem | metadados para formulário (escritórios, cidades, atividades, regimes, portes) |
| `POST /api/contribuintes/` | `TENANT_CONTRIBUINTES_MANAGE` | — |
| `PUT /api/contribuintes/?id=` | idem | — |
| `PATCH /api/contribuintes/status/?id=` | idem | — |
| `DELETE /api/contribuintes/?id=` (soft delete) | idem | — |

Schema de resposta da lista: **42 campos** (`CompanyController.php:247-265`
+ pós-processamento `appendRelationsAndFallbacks()`), incluindo dados
próprios (`cnpj, ie, nire, razao_social, nome_fantasia, telefones, emails,
endereço completo, capital_social, quality_flags, status, is_legacy_import,
certificate_blocked`), relacionamentos resolvidos (`escritorio_nome,
city_name/uf, regime_name, company_size, main_activity`) e arrays de junção
(`secondary_activity_ids[], contribution_type_ids[]`). `tenant_id` e
`external_code` **não** são retornados aqui. **`updated_at` existe na
tabela mas não é retornado por este endpoint** — é retornado apenas pela
API de certificados (seção 1.4).

### 1.3 Escritórios — `EscritorioController.php`

| Endpoint | Auth | Observação |
|---|---|---|
| `GET /api/escritorios/` (lista, sem `?id=`) | `TENANT_ESCRITORIOS_VIEW` | **Sem paginação, sem busca textual** — retorna todos os escritórios do tenant de uma vez |
| `GET /api/escritorios/?id=` (detalhe) | idem | Retorna objeto **diferente e mais amplo**: `{accountant, contacts[], metrics, companies[]}` |
| `GET /api/escritorios/active-companies/?id=` | idem | Carteira ativa do escritório |
| `POST` / `PUT` / `PATCH status` / `DELETE` | `TENANT_ESCRITORIOS_MANAGE` | `DELETE` bloqueado (409) se houver contribuinte vinculado |
| `POST /api/escritorios/reassign-companies/?id=` | idem | Reatribuição em massa de carteira |

Lista: 20 campos (inclui contadores agregados como `total_contribuintes`,
`contribuintes_ativos`, `certificados_bloqueados`). **Inconsistência real
de schema:** o detalhe (`?id=`) usa `SELECT *` e por isso expõe `tenant_id`,
`external_code`, `created_at`, `updated_at` — campos que a lista omite.
Nenhum dos dois filtra por texto livre.

### 1.4 API já existente para consumo externo — `CertificateIntegrationController.php`

Já existe um mecanismo de token técnico para consumo M2M, construído
especificamente para este caso de uso (Fase 21B/21C, Milestones 1-3
entregues 17/06/2026):

| Endpoint | Uso |
|---|---|
| `GET /api/integrations/certificates/companies?external_code=\|document=` | Detalhe pontual de contribuinte |
| `GET /api/integrations/certificates/accountants?external_code=\|document=` | Detalhe pontual de escritório |
| `GET /api/integrations/certificates/companies/changes?updated_since=&limit=&after_id=` | **Sincronização incremental** de contribuintes (cursor `(updated_at, id)`, `limit` até 500) |
| `GET /api/integrations/certificates/accountants/changes?updated_since=&limit=&after_id=` | idem para escritórios |
| `GET /api/integrations/certificates/repis/eligibility?external_code=\|document=&year=` | Elegibilidade REPIS/adimplência (reaproveita `ComplianceService::evaluateRepis()`) |

**Autenticação:** header `Authorization: Bearer sit_{64 hex}`; hash SHA-256
armazenado em `tenant_integration_tokens` (nunca o valor em claro); tenant
sempre resolvido pelo token, nunca por parâmetro do cliente; escopo único
por token (hoje só `certificates.read`); expiração opcional; **rate limit
30 req/60s por token** (configurável); toda chamada auditada em
`integration_api_logs` (tenant, token, endpoint, IP, params mascarados,
status, contagem, duração). Gestão de token é exclusiva da SHZ Master via
sessão humana (`/admin/shz/api/sindicato/{tenant_id}/integration-tokens*`),
nunca self-service pelo tenant.

✅ **Corrigido** (era: `document` mascarado incondicionalmente em toda
resposta, sem bypass, contrariando a spec original que previa CNPJ
completo ao integrador técnico — `docs/roadmap/api-consultiva-certificados.md:66`).
Implementado conforme proposta da Etapa 3(a): novo escopo
`certificates.read.pii` (`CertificateIntegrationController.php:21-29`),
`authenticateTechnicalToken()` passou a aceitar lista de escopos válidos e
devolver o escopo concedido; `companyChangePayload()`,
`companyDetailPayload()`, `companyPayload()` (usado em
`repisEligibility`/pendência de saneamento) mascaram ou não condicionado
a esse escopo. `tokensStore`/`tokensRotate` ajustados para permitir emitir
e devolver corretamente o escopo elevado (antes hardcoded em
`self::SCOPE`, o que impedia qualquer token de ter o escopo novo mesmo
depois de criado). Escritório (`accountantChangePayload`/
`accountantDetailPayload`) permanece sempre mascarado, sem mudança — nunca
precisou disso (seção 2.7). Testado funcionalmente contra a API real em
produção (tenant 13, token de teste criado direto no banco e apagado ao
final — não via tela, que não deve emitir esse escopo antes da auditoria,
item 6 de 3e): `companies?external_code=30` com token `certificates.read.pii`
retornou `"document":"64.820.855/0001-41"` (completo); o mesmo request
com token `certificates.read` retornou `"document":"64.***.***/****-41"`
(mascarado, comportamento inalterado); `companies/changes` com o token
elevado também retornou documento sem máscara, confirmando que o caminho
do feed incremental (`array_map`) propaga a flag corretamente. Os dois
tokens de teste foram apagados após a checagem.

**Gap de sincronização:** `accountants.updated_at` foi criado nullable,
sem default no INSERT (`018_accountants_operational_entities.sql`) — um
escritório legado nunca atualizado desde essa migration tem `updated_at
IS NULL` e **nunca aparece** em `accountants/changes` (comparação
`> :since` com NULL é sempre falsa). `companies.updated_at` não tem esse
problema (default `CURRENT_TIMESTAMP` desde a criação da coluna).

### 1.5 Outras superfícies com dado equivalente (não centrais, mas existem)

- `GET /api/relatorios/contribuintes/` e `/escritorios/` — schema próprio,
  sem paginação real (teto fixo de 10.000), sem `updated_at`.
- `GET /api/csv-import/export/?type=contribuintes_certificados|escritorios_certificados` —
  **este é o mecanismo de sincronização de curto prazo já em uso hoje**
  (ver Etapa 3b): aliases criados especificamente para o layout que o
  importador do sistema de certificados já lê, confirmados compatíveis em
  17/06/2026 (`docs/roadmap/integracao-sindg-certificados.md:31-58`).
- `POST /api/public/boletos/search/` — único endpoint sem autenticação
  alguma; expõe fração mascarada de dado de contribuinte mediante CNPJ
  exato + captcha + rate limit; não é relevante para esta integração, mas
  vale saber que existe como padrão de exposição pública mínima.

### 1.6 Status na fila de segurança (relevante para Etapa 3e)

De `docs/security/00-inventario.md` (24 de 385 itens concluídos no total;
único volume fechado é auth/identidade):

- `CompanyController` e `EscritorioController`: **100% pendente** (13
  endpoints somados, todos `[ ] Pendente`, nenhum achado registrado ainda).
- **`CertificateIntegrationController` — a própria API M2M que este plano
  pretende estender — também está 100% pendente de auditoria**
  (`00-inventario.md:76-81` e `:124-133`), apesar de já estar em produção.

---

## Etapa 2 — Mapeamento Sistema de Certificados

Código-fonte completo acessível em `/var/www/shzprod/sindicato`. Stack: PHP
≥8.0 sem framework (roteamento manual via `$_GET['tp']`), MySQLi puro,
gateway central `public/api.php` (`?service=admin/xxx|empresa/xxx`).

### 2.1 Cadastro de contribuintes — tabela `clientes`

PK é `autoIncrem` (não `id`). Campos-chave: `nome, nome_fantasia,
numeroDocumento (CNPJ), email, statusAtivo ('S'/'N'), escritorio_codigo`
(vínculo lógico com `contadores.codigo`, sem FK declarada). Dois campos de
código legado coexistem: `codigo_empresa` está **morto** (zero referências
em todo o repositório, nem em import/export); `codigoCliente` é o campo
efetivamente usado como chave de upsert no import/export CSV
(`import_logic.php`) e corresponde ao `CODIGO` do layout compatível — é
esse, não `codigo_empresa`, o equivalente a `companies.external_code`.
Confirmado com dado real de produção (tenant 13, 15/15 contribuintes
comparados por CNPJ — seção 3b) que essa correspondência é confiável.
Existe uma falha latente na tela de upload de CSV self-service do SindG
que, se usada para *criar* contribuintes novos, descartaria o código
informado (detalhe em 3b) — não afeta o dado já existente, mas vale
verificar por amostragem em cada tenant integrado antes de confiar sem
checar. Nenhuma das duas colunas tem qualquer papel em
autenticação/autorização (ver seção 2.6) — o campo com relevância de
acesso é o **e-mail**, não o código externo.

**Divergência de schema relevante:**

- SindG tem estrutura normalizada (FK para `cities/regimes/activities/company_sizes`);
  certificados tem campos denormalizados legados (`cidade_nomeCidade`,
  `cidade_siglaEstado` como texto solto) mais um segundo conjunto de campos
  de endereço em paralelo — provável duplicação histórica.
- Certificados tem campos que o SindG não tem: `rg`, `data_nascimento`,
  `tipo_documento`, `perfil_tributario` — possivelmente vestígios de
  suporte a pessoa física (CPF) além de CNPJ; verificar se o sindicato
  atende contribuinte pessoa física antes de assumir que o modelo
  `companies` (só CNPJ) do SindG cobre 100% dos casos.
- `Docs/DATABASE.md` do sistema de certificados documenta `cidade_id`,
  `tipo_empresa_id` e `escritorio_id` como FKs ativas, mas nenhuma das três
  é referenciada em nenhum lugar do código real — a documentação local
  desse sistema não é confiável para schema; qualquer implementação deve
  validar direto no banco (`DESCRIBE clientes`).
- **Armadilha real, confirmada no código (não é erro de leitura):** as
  colunas `clientes.cidade_codigoCidade`, `cidade_codigoCorreios`,
  `cidade_codigoIbge`, `cidade_nomeCidade`, `cidade_siglaEstado`,
  `cidade_cep` **não guardam dado de cidade** apesar do nome — são
  reaproveitadas para guardar número, complemento, bairro, cidade, UF e
  CEP do endereço. É intencional e comentado no próprio código
  (`app/admin/service/fetch_cliente_detalhes.php:41,47-49`: *"ATENÇÃO:
  Ajuste os nomes das colunas..."*, `cidade_codigoCidade AS numero`, etc.).
  Qualquer leitura direta dessas colunas (inclusive na reconciliação da
  Etapa 3b) precisa usar o mesmo mapeamento de alias que o código já usa —
  nunca o nome literal da coluna.

### 2.2 Cadastro de escritórios — tabela `contadores`

Schema confirmado como preciso (bate com a documentação local). Chave
`codigo` (varchar, UNIQUE) é o vínculo com `clientes.escritorio_codigo` —
corresponde ao `accountants.external_code` do SindG. Existe tabela legada
`escritorios_contabeis`, hoje vazia, não confundir com `contadores`.

### 2.3 Certificados emitidos — não existe tabela `certificados`

Um certificado é uma linha de **`registros_requerimentos`** com
`status='aprovado'`/`'finalizado'`. Campos relevantes para o endpoint de
histórico (Etapa 3c): `protocolo` (UNIQUE, formato `REQ-YYYYMMDDHHmmss-XXXXX`),
`cliente_id` (→ `clientes.autoIncrem`, sem FK), `tipo_processo` (catálogo:
`ADESAO_REPIS`, `COMPENSACAO_HORAS`, `TRABALHO_DOMINGO_FERIADO_GERAL`,
`INFORMA_DOMINGO`, `TRABALHO_FERIADO_SUPERMERCADO`, `JORNADAS_ESPECIAIS`),
`status`, `data_aprovacao`, `codigo_verificacao` (chave pública, usada no
QR code), `revogado`, `data_revogacao`, `justificativa_revogacao`.
Verificação pública hoje: `public/verificar-certificado.php?codigo=...`
(sem login, CNPJ/razão social mascarados).

> **Nota (2026-09):** a partir desta data, o Modo 2 (changes feed, seção
> 3c) também propaga o desfecho indeferido (`rejeitada sincomercio`/
> `rejeitada sincomerciario`) — não porque isso vire um certificado, mas
> porque o Balanço REPIS do lado SindG precisa do desfecho completo de
> toda solicitação protocolada para reproduzir o relatório manual
> (protocoladas = expedidos + indeferidos). Ver
> `app/service/sindg_certificates_history_changes.php` (repositório
> Certificados). O Modo 1 (consulta pontual) continua restrito a
> aprovado/finalizado.

### 2.4 Autenticação existente para expor API nova

**Não existe nenhuma.** Único modelo hoje é sessão de navegador + CSRF via
`public/api.php`. Não há API key, JWT nem OAuth em lugar nenhum do
sistema. O endpoint novo de histórico (Etapa 3c) precisa ser construído
com mecanismo de auth do zero neste sistema — não há nada para reaproveitar
aqui (diferente do SindG, que já tem o padrão pronto).

### 2.5 Confirmação: nenhuma referência ao SindG no código

Busca case-insensitive por "sindg" em todo `app/`, `shz-bin/`, `public/`,
`scr/`, `Docs/`, migrations e dumps SQL: **zero ocorrências**. Consistente
com o achado do Contexto — a API já pronta do lado SindG ainda não foi
conectada aqui, por decisão de fase, não por tentativa frustrada.

### 2.6 Camada de acesso/login — como o cadastro se relaciona com contas de usuário

Existe um portal de autoatendimento onde a própria empresa (`clientes`) ou
o escritório contábil (`contadores`) faz login (`app/view/login_cliente.php`,
roteado por `app/index.php:6-13`). As credenciais **não** ficam em
`clientes`/`contadores` — ficam em uma tabela separada `usuarios`
(`usuario_email`, `usuario_senha` hash, `usuario_status`, `admin=4` para
usuário externo, `cl=1` para "é contador"). **Não há FK entre `usuarios`
e `clientes`/`contadores`** — o vínculo é resolvido por match de e-mail em
tempo de cadastro (`clientes.email` ou `contadores.email/email2/email3`) e
materializado em uma tabela de junção `cliente_usuario` (N:N, soft-delete
via `deleted_at`, sem FK declarada, sem UNIQUE — integridade só em nível
de aplicação). Essa tabela é o que o portal lê
(`listar_clientes_para_select.php`) para decidir quais empresas o usuário
logado pode selecionar/atuar. Não existe tabela equivalente
`contador_usuario` — o acesso de um contador a várias empresas também
passa só por linhas em `cliente_usuario`, pré-computadas em tempo de
escrita, não por um JOIN ao vivo.

**Implicação direta para a integração:** o campo com relevância de
autorização é o **e-mail do cadastro**, não o código externo. Um e-mail
sincronizado incorretamente (ou reciclado) via SindG poderia reatribuir
silenciosamente o acesso de uma empresa/escritório a outra pessoa.

**A verificação de e-mail no auto-cadastro continua sendo consulta
local, nunca uma chamada ao vivo ao SindG.** `verificar_autorizacao_email.php`
e `verificar_e_criar_usuario.php` continuam consultando
`clientes.email`/`contadores.email[123]` na cópia local — a integração
muda só de onde o *valor* desses campos vem (antes CSV, agora
sincronizado do SindG via `companies/changes`/`accountants/changes`,
seção 3b), nunca o mecanismo de checagem em si. Mesmo motivo do risco de
volume/performance em 3(e): cadastro de usuário não pode depender de uma
chamada síncrona a outro sistema — se o SindG estivesse lento ou fora do
ar no momento exato de alguém tentar se cadastrar, ninguém conseguiria
criar conta.

Consequência aceita, não um problema a resolver: existe uma folga entre
um e-mail mudar no SindG e essa mudança chegar na cópia local — do
tamanho do intervalo de sincronização (5 min para campos sensíveis a
acesso, seção 3b). Alguém tentando se cadastrar com o e-mail novo nesse
intervalo ainda veria o e-mail antigo como autorizado. É uma folga menor
que a de hoje (via CSV, a folga é de dias, não minutos) — melhoria, não
regressão.

**Cascata hoje — só dentro do próprio sistema de certificados, tudo em
código de aplicação, nenhum trigger de banco:**

| Evento | Cascateia para `usuarios`/`cliente_usuario`? |
|---|---|
| `contadores.ativo` 1→0 (toggle admin ou CSV) | **Sim** — `usuario_status=0, cl=0` + soft-delete de `cliente_usuario` (bloqueia próximo login) |
| `contadores.ativo` 0→1 | **Sim** — reverte e recria vínculos |
| `clientes.escritorio_codigo` reatribuído (só via reimportação CSV — não há form de edição individual) | **Sim** — revoga vínculos do escritório antigo, cria vínculos do novo |
| `clientes.statusAtivo` 'S'→'N' (empresa desativada) | **Não** — usuário vinculado continua logando normalmente; único efeito é bloquear a criação de *novo* requerimento (`salva_requerimento.php:394-402`), não revoga acesso já concedido |
| Edição individual de escritório via formulário admin (`salvar_contador.php`, fora do fluxo CSV) | **Inconsistente** — seta `cl=1` mas não popula `cliente_usuario`; só a reimportação de CSV ou o toggle de status fazem isso de fato (bug pré-existente do sistema de certificados, não causado por esta integração) |

Achado tangencial, não auditado a fundo (algo a verificar, não fato
confirmado): `salva_requerimento.php` recebe `cliente_id` do POST e não
parece reconfirmar contra `cliente_usuario` que aquele `cliente_id`
pertence ao usuário da sessão — o controle de acesso de escrita parece
depender do frontend só oferecer os IDs corretos. Vale checar antes de
aumentar a superfície de dados sincronizados por essa via.

**Separação de responsabilidades (esclarecimento explícito, generalizado
para toda a integração — não só `usuarios`/`cliente_usuario` — para não
haver ambiguidade em revisão futura): o SindG nunca tem acesso de escrita
direto a NENHUMA tabela do sistema de certificados — nem `clientes`/
`contadores`, nem `usuarios`/`cliente_usuario`.** O único canal entre os
dois sistemas é a API HTTP (seção 3a/3c/3d); do lado do sistema de
certificados, é sempre código próprio dele — a construir, seção 3b — que
lê essa API e executa o `UPDATE` na sua própria base. O SindG é fonte de
verdade do *dado* (cadastral e, indiretamente, de acesso via e-mail/status
— seção acima), nunca o executor da escrita local. Essa regra vem
inclusive do próprio roadmap do SindG, que já lista "acessar banco de
produção do sistema de certificados diretamente" como fora de escopo.

Aplicando essa regra a cada tabela: quem decide e executa "quem de fato
tem conta" e "quem de fato acessa qual empresa" é o sistema de
certificados, através do mesmo mecanismo que já existe hoje (auto-cadastro
por match de e-mail, tabelas `usuarios`/`cliente_usuario`, seção 2.6). O
SindG só emite o dado cadastral e o sistema de certificados é quem traduz
esse dado em mudança de acesso, rodando as funções de cascata descritas
em 3(b), e é também quem grava `clientes`/`contadores` a partir do que
recebeu da API. A única peça nova que roda fisicamente dentro do SindG,
nesta integração, é a tela de aprovação de correção cadastral (Direção 3,
seção 3d) — e mesmo essa aprova dado de cadastro (endereço, telefone,
e-mail) via o `PUT /api/contribuintes/?id=` já existente no próprio
SindG, não escreve em nada do sistema de certificados.

### 2.7 Geração de documento — quais campos do cadastro realmente importam

`app/gerar_certificado.php` busca **apenas 2 campos de `clientes`**:
`nome` (→ razão social) e `numeroDocumento` (→ CNPJ)
(`gerar_certificado.php:46-49`). **`contadores` nunca é referenciada** na
geração do certificado — o escritório é 100% invisível no documento final,
existe só como mecanismo de controle de acesso (seção 2.6).

`shz-bin/core/TemplateHelper.php` define **9 placeholders**:
`[RAZAO_SOCIAL]`, `[CNPJ]`, `[PROTOCOLO_NUMERO]`, `[PROTOCOLO_DATA]`,
`[DATA_EMISSAO]`, `[NOME_FANTASIA]`, `[CATEGORIA_REPIS]`,
`[DOMINGOS_INFORMADOS]`, `[FERIADOS_AUTORIZADOS]`. Só **2 vêm de
`clientes`** (`RAZAO_SOCIAL`, `CNPJ`); o resto vem de
`registros_requerimentos` ou do JSON `dados_formulario` preenchido a cada
submissão (inclusive `[NOME_FANTASIA]` — **não** vem da coluna de
cadastro).

**Validação de completude antes de emitir: não existe.** Nenhum ponto do
fluxo (`gerar_certificado.php`, `salva_requerimento.php`,
`RequerimentoManager.php`) bloqueia geração/aprovação por campo de
`clientes`/`contadores` vazio. O único gate real contra `clientes` é
`statusAtivo` (empresa ativa/inativa) — nunca completude de dado.

**Conclusão prática para a integração:** o campo crítico para documento
legal se resume, hoje, a **razão social e CNPJ** — esses dois precisam
estar corretos no SindG antes de qualquer coisa, porque vão parar
impressos num documento com validade legal. Endereço, NIRE, telefone,
e-mail e todo o cadastro de `contadores` **nunca aparecem no certificado**
— são relevantes para outros fins (elegibilidade REPIS, formulário
preenchido a cada requerimento, controle de acesso), mas não têm a mesma
urgência de qualidade de dado que razão social/CNPJ.

Não existe coluna `inscricao_estadual` (IE) em `clientes` — a única
ocorrência do termo no sistema é um rótulo de campo de formulário
(`shz-bin/core/CamposFormularioHelper.php:70`), não um campo de cadastro
real.

**Pré-preenchimento do formulário de requerimento — quarto motivo para
manter `clientes` sincronizada localmente (além de histórico, contas de
login e certificado impresso):** ao selecionar a empresa no formulário de
novo requerimento, `buscarDetalhesEmpresa()`
(`public/assets/js/empresa/requisicao_emp.js:453-483`) busca os dados de
`clientes` via AJAX e pré-preenche automaticamente `nome_fantasia`,
`telefone`, `endereco`, `numero`, `bairro`, `cidade`, `uf`, `cep`,
`complemento`. Como a integração mantém a cópia local de `clientes`
sincronizada (nunca elimina as tabelas — seção 3b), esse pré-preenchimento
continua funcionando sem código novo, desde que os campos usados aqui
permaneçam no escopo do que é sincronizado. **Exceção confirmada: `nire`
nunca é pré-preenchido** (só lido do campo pelo JS ao coletar o
formulário, `requisicao_emp.js:635`) — o usuário digita manualmente a
cada requerimento, o que explica por que esse campo especificamente entra
na comparação de "alteração cadastral" da seção 2.8 (o sistema não confia
no valor salvo, só compara com o que foi digitado).

**Complemento: existe no SindG, não é lacuna de schema.** Confirmado via
`SHOW COLUMNS FROM companies` que `complement` (varchar(80)) existe e é
sincronizável — se hoje o formulário não pré-preenche complemento pra
alguma empresa, é porque o dado local (`clientes.cidade_codigoCorreios`,
seção 2.1) está vazio, um problema de completude do dado legado, não de
schema faltando. A sincronização pode inclusive melhorar isso, se o SindG
tiver o dado que o cadastro legado não tem.

**Campos do formulário sem nenhuma fonte no SindG — vão continuar sendo
digitados manualmente, independente da integração.** Cruzando a lista
completa de `coletarDadosComunsEmpresa()` (seção 2.7) contra o schema real
de `companies` (`SHOW COLUMNS`): `ramo_comercio` (o mais próximo é
`main_activity_id`/CNAE, categoria formal diferente de um "ramo"
descritivo), `faturamento_anual`, `nome_responsavel`,
`numero_empregados`, `socio_responsavel_nome`, `socio_responsavel_rg`,
`socio_responsavel_cpf` — nenhum desses sete tem equivalente em
`companies`. Estender o schema do SindG para cobri-los é decisão de
produto à parte, fora do escopo deste plano — só registrando aqui para
não gerar expectativa de que a integração reduz digitação manual nesses
campos especificamente.

### 2.8 Fluxo de alteração cadastral pelo portal

**Existe, mas é mais frágil do que uma "solicitação de alteração" sugere
— e hoje nem a aprovação aplica dado real.** Dois mecanismos distintos,
numa tabela própria `solicitacoes` (não `registros_requerimentos` — não é
um novo `tipo_processo`; o catálogo de 6 tipos já mapeado na Etapa 2.3 é
exaustivo e fechado por `validators.php:69-86`):

- **Fluxo A (automático/implícito):** ao submeter um requerimento normal
  (`ADESAO_REPIS`, `COMPENSACAO_HORAS`, `JORNADAS_ESPECIAIS`,
  `TRABALHO_DOMINGO_FERIADO_GERAL`, `TRABALHO_FERIADO_SUPERMERCADO` — não
  `INFORMA_DOMINGO`), o backend compara os valores digitados no formulário
  contra o que está salvo em `clientes` e, se houver diferença, cria
  sozinho uma linha em `solicitacoes` com título fixo `'Alteração
  Cadastral via Formulário de Requerimento'` (`salva_requerimento.php:404-509`).
  O usuário não pede conscientemente — é inferido a cada submissão.
  Campos cobertos variam por tipo, mas a união é: `telefone`, endereço
  completo (via as colunas mal-nomeadas da seção 2.1), `nire`,
  `nome_fantasia`. **Nunca cobertos:** `email`, razão social (só
  `nome_fantasia` é comparado), `escritorio_codigo`, e nada de
  `contadores`. ⚠️ `telefone` especificamente é o campo mais ruidoso desse
  mecanismo — quem preenche o formulário é geralmente o escritório
  contábil, não a empresa, e tende a digitar o telefone dele mesmo;
  confirmado com dado real, ver heurística em 3(d).
- **Fluxo B (manual/texto livre):** formulário "Alterações de Cadastro"
  (`app/view/solicitacao_emp.php` → `enviar_solicitacao_email.php`) sem
  nenhuma estrutura de campo — só título+descrição livre, sem parsing.
  Não entra no relatório de alterações (título não bate com o filtro fixo
  do Fluxo A); é canal de comunicação humano-a-humano, não dado
  estruturado.

**Achado central — a "aprovação" de hoje não aplica nada:** as ações de
"resolver" uma linha de `solicitacoes` (`marcar_campo_corrigido.php`,
`update_solicitacao_status.php`) só atualizam o `status`/`metadados` da
própria tabela `solicitacoes` — **nunca leem nem escrevem
`clientes`/`contadores`**. As únicas formas de o dado realmente mudar hoje
são (1) a próxima reimportação da planilha CSV, ou (2) um Super Admin (N1)
rodando SQL manual via `exec_sql.php`. Ou seja: mesmo dentro do próprio
sistema de certificados, "marcar como corrigido" é hoje um checklist, não
um gatilho de atualização — isso é relevante para o desenho da Etapa 3(d),
que passa a ser não uma substituição de um fluxo que funciona, mas o
fechamento de um loop que hoje fica aberto.

Não confundir com `app/empresa/service/solicitar_reanalise.php`, que
também deixa a empresa "corrigir campos" — mas ali o `UPDATE` é só no
JSON `dados_formulario` daquele requerimento pendente específico, nunca em
`clientes`/`contadores`.

---

## Etapa 3 — Desenho da integração (proposta)

### 3(a) Autenticação entre sistemas

**Direção 1 (certificados consome SindG):** reaproveitar o mecanismo já
implementado (`tenant_integration_tokens` + Bearer + hash SHA-256 + escopo
+ rate limit + `integration_api_logs`) — não criar nada novo. Ação
concreta proposta: adicionar CNPJ completo à resposta para este
integrador. Caminho recomendado: **não** remover a máscara globalmente
(outros futuros consumidores desse mesmo padrão de token podem não
precisar do dado completo); em vez disso, condicionar o campo `document`
ao escopo do token — reservar `certificates.read` para o comportamento
atual (mascarado) e introduzir um escopo adicional explícito (ex.:
`certificates.read.pii` ou equivalente) que o token do sistema de
certificados recebe, com essa decisão registrada no roadmap/OpenAPI como
exceção justificada (LGPD: minimização de dados — só este consumidor
específico recebe o campo completo, e a razão é operacional: precisa do
CNPJ para emitir o documento legal). Alternativa mais simples, se não
quiser bifurcar por escopo: manter o campo sempre mascarado na API e
aceitar que `numeroDocumento` no sistema de certificados continua vindo do
cadastro local/CSV para sempre, nunca da API — isso reduz a eliminação de
duplicidade a um único campo residual, o que é uma concessão razoável se
simplifica a auditoria.

**Direção 2 (SindG consulta certificados):** construir do zero,
espelhando o mesmo modelo já validado em produção no SindG (token opaco
com prefixo, hash SHA-256, sem valor em claro após emissão, escopo
dedicado tipo `sindg.certificates.read`, expiração opcional, rate limit,
log de auditoria de toda chamada). Não inventar um mecanismo diferente —
copiar o padrão reduz risco e retrabalho de revisão de segurança.

**Escopo por tenant vs. credencial mestra:** a instalação do sistema de
certificados é uma por sindicato. Um token por par (tenant, sistema
consumidor), já implementado do lado SindG, é suficiente; do lado
certificados (direção 2), como a instalação atende um único sindicato, o
token novo não precisa de lógica de multi-tenant — só precisa identificar
"é o SindG daquele sindicato específico" de forma única e revogável.

**Armazenamento da credencial:** nunca hardcoded, nunca versionado, em
ambos os sistemas. SindG já tem `CredentialService` (AES-256-GCM) para
segredos que precisa reapresentar a terceiros — mas os tokens
`tenant_integration_tokens` usam hash unidirecional (não precisam ser
reapresentados). Para a direção 2, o SindG vai *guardar* uma credencial
para *chamar* o sistema de certificados — esse caso é o inverso e deve
usar `CredentialService`, análogo ao que já é feito para credenciais
bancárias em `bank_api_credentials`. Do lado certificados, sem equivalente
pronto — implementar guarda de segredo em `.env` (já usam `EnvLoader`
próprio) e hash unidirecional para o token recebido do SindG.

### 3(b) Estratégia de sincronização

Já existem, de fato, dois caminhos decididos e parcialmente implementados
no próprio roadmap do SindG (`docs/roadmap/integracao-sindg-certificados.md`):

| Caminho | Status | Natureza |
|---|---|---|
| CSV compatível (`type=contribuintes_certificados`/`escritorios_certificados`) | **Já em produção**, confirmado compatível 17/06/2026 | Cópia periódica/manual — via permanente para quem não usa o SindG, e alternativa sempre disponível para quem usa |
| API consultiva (`companies/changes`, `accountants/changes`) | **Já implementada no SindG**, não consumida ainda pelo certificados | Consulta incremental sob demanda — sem cópia local persistente além de cache operacional |

**CSV não é descontinuado, nem é só contingência de indisponibilidade.**
Nem todo sindicato que usa o sistema de certificados usa o SindG — para
esses, CSV (ou cadastro manual direto no sistema de certificados) não é
um fallback, é a única via possível, permanente, sem nenhuma relação com
esta integração. A adoção da API é **por tenant, opcional, nunca
obrigatória** — o sistema de certificados precisa continuar 100% operável
de forma standalone, independente de esta integração existir.

Para o sindicato que opta por usar os dois sistemas integrados: API como
via primária (mais completa, incremental, sem trabalho manual) e CSV como
via alternativa sempre disponível — não removida, só com menor prioridade
no dia a dia desse tenant específico. O sistema de certificados deve
chamar `companies/changes`/`accountants/changes` periodicamente — intervalo
único de **5 minutos** via cron para as duas entidades (revisado: ver nota
em 3e sobre por que não vale separar cadência por sensibilidade de campo),
bem dentro do rate limit de 30 req/60s — com CSV manual disponível a
qualquer momento,
não só se o SindG cair. O que não compensa, só para quem já adotou a API,
é manter os dois como fonte de verdade editada em paralelo sem
reconciliação — isso recria a duplicidade que a integração busca eliminar
para esse tenant; usar CSV pontualmente, sabendo que a próxima
sincronização incremental via API continua sendo a referência, é
diferente e está OK.

**Confiabilidade da chave-ponte para contribuintes — checado com dado
real de produção, não só leitura de código.** O SindG tem um tipo de
importação CSV dedicado (`contribuintes_legado`/`escritorios_legado`,
expostos como `contribuintes_certificados`/`escritorios_certificados` —
`app/Services/CsvImportCatalog.php:179-241`), com a coluna "código"
mapeada para `external_code` (`CsvImportCatalog.php:11-12,47-48`). Lendo
só o código de aplicação desse caminho (`CsvCompanyImportService.php`),
uma empresa nova grava `external_code => null` no `INSERT` (linha 278) e
depois recebe um valor **auto-gerado por `nextExternalCode()`**
(sequencial, `MAX(external_code)+1` — linhas 308-311, 819-822),
descartando o que veio no CSV — diferente de
`CsvAccountantImportService.php`, que preserva corretamente o código do
CSV tanto no `INSERT` (linha 166) quanto no `UPDATE` (linha 204) para
escritórios.

Isso levantou a suspeita de que `companies.external_code` não
corresponderia a `clientes.codigoCliente` na prática — **checagem com
dado real derrubou essa suspeita, em duas rodadas.** Primeira rodada:
comparação contra a instalação em `/var/www/shzprod/sindicato`, 15/15
contribuintes batendo por CNPJ — mas essa instalação se revelou **um
ambiente puramente de testes**, não o banco que o tenant 13 usa em
produção (achado à parte, ver nota abaixo). Segunda rodada, decisiva:
mesma comparação, mesmos 15 contribuintes, agora **contra o banco de
produção real** do tenant 13 — **15/15 de novo**, `external_code` do
SindG batendo exatamente com `codigoCliente` do sistema de certificados.
O motivo provável: o tenant 13 foi migrado de um banco precursor ("scva")
por um caminho direto, não pela tela de upload de CSV — o trecho de
código lido acima é real, mas não é como este tenant (nem provavelmente
outros migrados da mesma forma) foi de fato populado. **Conclusão
confirmada com produção: `external_code` é a chave de join correta para
contribuintes, igual a escritórios — não trocar por CNPJ como estratégia
padrão.**

**Achado à parte, sobre a confiabilidade do restante deste mapeamento:**
a instalação em `/var/www/shzprod/sindicato`, usada em toda a Etapa 2
deste plano para ler schema, lógica de cascata de acesso, comportamento
do import CSV e mecanismo de pré-preenchimento de formulário, está
configurada para um **banco de dados de testes** — não o banco de
produção do tenant 13. O código-fonte explorado é presumivelmente o mesmo
que roda em produção (mesma aplicação, `.env` diferente só na conexão de
banco), o que sustentaria os achados de *comportamento/lógica* deste
plano — mas isso não foi confirmado de forma independente, só inferido.
Achados de *dado* (esquema de valores reais, como o match acima) foram ou
precisam ser reconfirmados contra o banco de produção antes de
implementar; achados de *código/lógica* (schema de colunas, funções de
cascata, regras do import) devem valer para produção também, mas
recomendo uma confirmação rápida (ex.: `SHOW COLUMNS FROM clientes` em
produção comparado com o que este documento descreve) antes de apostar
neles sem checar.

**Mas o gap de código em si é real e vale corrigir — pré-requisito desta
integração, não observação independente.** `CsvCompanyImportService::apply()`
descarta o `external_code` do CSV ao criar contribuinte novo (auto-gera
via `nextExternalCode()` em vez de usar o valor informado); ao atualizar,
nem chega a olhar o campo. Isso é seguro *hoje* porque o tenant 13 (e
presumivelmente outros já migrados) não passou por esse caminho — mas
esta integração muda o cenário: qualquer sindicato novo que venha a ser
integrado ao sistema de certificados no futuro, se for cadastrado via
essa tela de upload (em vez de uma migração direta como a do tenant 13),
vai ter `external_code` de contribuintes silenciosamente errado — sem
nenhum erro aparecer, quebrando exatamente a chave de join que a
sincronização inteira (3b) depende para funcionar. Correção recomendada,
espelhando o que `CsvAccountantImportService` já faz certo: se a linha do
CSV trouxer `external_code` não vazio, usar esse valor (validando
duplicidade dentro do tenant antes de gravar, mesmo tratamento que CNPJ
duplicado já recebe no arquivo) tanto no `create` quanto no `update`; só
auto-gerar quando a coluna vier vazia. **Tratar como pré-requisito antes
de integrar qualquer tenant novo ao sistema de certificados que não passe
por migração direta equivalente à do tenant 13** — não bloqueia o
tenant 13 em si, mas bloqueia a confiabilidade da integração para o
próximo tenant.

**Migração dos dados já cadastrados em `clientes`/`contadores`:**
reconciliação, não descarte nem manutenção indefinida: usar
`codigoCliente`/`contadores.codigo` como chave de join contra
`companies.external_code`/`accountants.external_code` para os dois
(confirmado confiável para ambos, achado acima), gerar relatório de
divergências (registros em certificados sem correspondência no SindG, e
vice-versa) antes de qualquer corte. Mesmo com a chave-ponte confirmada
para o tenant 13, **verificar por amostragem em cada tenant que for
integrado** antes de confiar cegamente — nem todo tenant necessariamente
veio do mesmo processo de migração do scva, e `Docs/DATABASE.md` do
sistema de certificados já se mostrou não confiável em outros pontos
(seção 2.1). Tratar a reconciliação como um projeto de saneamento de
dados à parte, anterior ao corte definitivo do cadastro duplicado.

**Mecanismo concreto da reconciliação inicial — quem chama quem:** não é
o SindG acessando o banco do sistema de certificados (fora de escopo,
seção acima) nem o sistema de certificados expondo algo novo. É o sistema
de certificados (que já tem acesso direto à própria base `clientes`/
`contadores`) chamando a API que o SindG **já tem em produção hoje**
(Direção 1, seção 1.4) e comparando localmente. Concretamente, reaproveitar
`companies/changes`/`accountants/changes` com `updated_since` numa data
antiga (ex.: 1970, ou a fundação do tenant) — o mesmo endpoint que serve o
pull incremental do dia a dia, chamado uma vez com um `since` velho o
suficiente, devolve todo o cadastro do tenant no SindG, paginado. Isso é
melhor que consulta pontual por `external_code` conhecido
(`companies?external_code=`/`accountants?external_code=`), porque também
descobre empresas que existem no SindG e nunca existiram no sistema de
certificados (consulta pontual só acha o inverso). Consequência prática:
essa reconciliação **pode ser
construída e rodada isoladamente agora**, sem esperar o resto da Direção 1
(o sincronizador contínuo) — vale rodar primeiro, como projeto separado
mais barato, pra medir o tamanho real da divergência antes de investir no
sincronizador completo. O mesmo mecanismo (`changes` com `since` antigo)
também serve à reconciliação periódica de segurança proposta abaixo — não
precisa de endpoint novo para nenhuma das duas.

**Dois mecanismos diferentes, não confundir — divergência (uma vez) vs.
sincronização (contínua):** a reconciliação acima é uma comparação
completa dos dois lados, feita **uma vez**, antes do corte, para validar
que a chave-ponte (`codigoCliente`/`codigo` ↔ `external_code`, confirmada
confiável para os dois — achado acima) realmente liga os registros
certos. Depois disso, o dia a dia **não** é uma checagem de divergência —
é um pull incremental: o sistema de certificados pergunta "o que mudou
desde `X`" via `companies/changes`/`accountants/changes`
(`updated_since`+cursor), o SindG responde só o que tem `updated_at` mais
recente que `X` (ele que rastreia isso, não o sistema de certificados), e
o consumidor aplica esse delta direto, casado por `codigoCliente`/`codigo`
— sem nunca comparar os dois conjuntos completos.

**Rede de segurança recomendada (proposta nova, não coberta antes):** um
mecanismo só incremental pode desviar silenciosamente com o tempo — evento
perdido por bug, sincronização fora do ar num momento ruim, ou edição
direta em `clientes`/`contadores` via console SQL do Super Admin
(`exec_sql.php`, seção 2.8), que contorna a sincronização inteira. Recomendo
uma reconciliação completa **periódica** (ex.: mensal — bem mais rara que
o pull incremental de minutos), repetindo a mesma comparação de conjunto
inteiro da migração inicial, gerando relatório de divergência (não
aplicando correção automática, mesmo motivo de cautela da reconciliação
inicial) — funciona como detector de desvio, não como o mecanismo de
sincronização do dia a dia.

**Preservação de histórico e contas existentes:** histórico de
requerimentos e contas de login vinculados a `clientes`/`contadores`
existentes não têm proteção de FK — `registros_requerimentos.cliente_id`
aponta para `clientes.autoIncrem` sem FK declarada (seção 2.3, confirmado
também pelo JOIN direto em `gerar_certificado.php:46-49`);
`cliente_usuario.cliente_id` também não tem FK (seção 2.6). Todo o
histórico de certificados emitidos e todo login/acesso concedido hoje
dependem só de `clientes.autoIncrem` continuar existindo com o mesmo
valor — nada no banco impede ou avisa se esse valor sumir ou for
reaproveitado para outra empresa.

**Regra dura para a sincronização (Direção 1): sempre `UPDATE` na linha
existente de `clientes`/`contadores`, casada pelo `codigoCliente`/`codigo`
(seção 2.1), nunca `DELETE`+`INSERT`.** Isso preserva `autoIncrem`/`id`
intactos, o que preserva automaticamente todo `registros_requerimentos` e
todo `cliente_usuario` já existentes para aquele contribuinte/escritório.
Para contribuintes/escritórios sem correspondência no SindG (`codigoCliente`
sem match em `companies.external_code`, ou que nunca existiram no SindG):
nunca excluir, mesmo que pareçam órfãos — só marcar para revisão manual
(mesmo relatório de divergências acima). Ficam exatamente como estão hoje,
histórico e acesso intactos, só fora do alcance da sincronização
automática — comportamento seguro por padrão.

Esse também é o motivo para **não** eliminar as tabelas locais
`clientes`/`contadores` do sistema de certificados em favor de consulta
direta ao SindG a cada emissão de certificado: mesmo com o SindG como
fonte de verdade, o sistema de certificados continua precisando de uma
cópia local sincronizada, porque é ela (via PKs estáveis) que ancora o
histórico e as contas já existentes. A integração muda quem edita o valor
dos campos, não onde as linhas moram nem a identidade de cada uma.

**Sincronização de estado de acesso:** como o SindG passa a ser fonte de
verdade do cadastro, mudanças lá podem precisar propagar para o acesso do
portal de autoatendimento no sistema de certificados — hoje isso só
acontece parcialmente, e só dentro do próprio sistema de certificados
(seção 2.6). Três eventos do lado SindG merecem tratamento explícito, não
coberto por apenas sincronizar campos cosméticos:

1. **Contribuinte desativado no SindG** (soft delete em `companies`,
   refletido como `status: 0` no payload de `companies/changes`) → hoje,
   mesmo dentro do próprio sistema de certificados, isso **não** revoga
   acesso (seção 2.6), e **não existe função pronta para reaproveitar**
   neste caso específico (diferente dos itens 2 e 3 abaixo). Precisa ser
   construída — estruturalmente simples, seguindo o mesmo padrão das
   demais funções de cascata: soft-delete de **todas** as linhas de
   `cliente_usuario` daquele `cliente_id` (não só as de contador, já que a
   empresa toda deixou de existir para fins de acesso, não só o escritório
   que a atende). ✅ **Feito, ponta a ponta** —
   `_revogarAcessoCliente($conn, $clienteId)` em
   `app/admin/components/access_cascade.php`, chamada por
   `scripts/sindg_sync.php` sempre que `status: 0` chega no `changes`
   feed para uma empresa (idempotente — só afeta vínculos ainda ativos,
   seguro chamar mesmo fora de uma transição real).
2. **Escritório com carteira reatribuída no SindG**
   (`EscritorioController::reassignCompanies`) → mapeia diretamente para o
   cenário que o sistema de certificados já trata bem via CSV, através de
   `_vincularClienteComEscritorio($conn, $clienteId, $codigoEscritorio)`
   (`app/admin/components/import_logic.php:67`) — já recebe **um cliente
   por chamada**, sem depender de nenhum contexto de arquivo/planilha.
   ✅ **Feito, ponta a ponta** — `companies/changes` inclui
   `accountant_external_code`, e `sindg_sync.php` chama
   `_vincularClienteComEscritorio()` para toda empresa ativa com
   escritório. Lacuna original (empresa desvinculada de todo escritório
   não revogava o vínculo antigo, já que aquela função só troca/atribui)
   fechada com `_revogarVinculoEscritorio($conn, $clienteId)`
   (`app/admin/components/access_cascade.php`) — remove só os vínculos
   `cl=1` (contador), preserva o vínculo direto da empresa. Testado com
   dado sintético: revoga o vínculo de contador, preserva o direto, nos
   dois caminhos (função direta e via `sindgSyncAplicarItem` com
   `accountant_external_code` vazio).
3. **E-mail de contribuinte/escritório alterado no SindG** → como o e-mail
   é o campo que resolve autorização (seção 2.6), uma mudança de e-mail
   sincronizada precisa do mesmo tratamento que hoje só a reimportação de
   CSV dá. Para e-mail de contribuinte:
   `_vincularUsuarioAoCliente($conn, $clienteId, $email)`
   (`import_logic.php:17`). Para e-mail de escritório:
   `_inativarRelacionamentosContador($conn, $emails)` (e-mail antigo) +
   `_reativarRelacionamentosContador($conn, $codigoContador, $emails)`
   (e-mail novo) — ambas em
   `app/admin/service/cadastros/importar_contadores.php:44,123`. Nunca só
   sobrescrever o campo silenciosamente — risco real: herdar acesso de
   outra pessoa se o e-mail antigo for reciclado para outro contribuinte.
   ✅ **Feito para contribuinte** — `email` chegou em `companies/changes`
   (mapeamento 1:1, sem ambiguidade: `companies.email_1` →
   `clientes.email` via `_vincularUsuarioAoCliente`).
   ✅ **Feito para escritório também — a "ambiguidade" era premissa
   errada, corrigida com a leitura do schema real do SindG.** `accountants.email`
   é só um campo legado; o SindG na verdade modela **N contatos por
   escritório** numa tabela própria, `accountant_contacts` (`name, email,
   phone, role, is_primary, status`), já usada por
   `EscritorioController` (`contacts[]` no detalhe), envio de boletos e
   mala direta. Não havia decisão de produto pendente — havia dado que a
   primeira leitura da API de integração não tinha ido buscar.
   `companies/changes`/`accountants/changes` e o detalhe de escritório
   agora expõem `emails` (array, contato principal primeiro,
   `is_primary DESC, id ASC`, só `status=1`); `sindg_sync.php` mapeia os
   3 primeiros para `email`/`email2`/`email3` (os slots que existem
   localmente — o SindG continua permitindo N, o corte em 3 é só do lado
   certificados) e aciona a cascata completa: diff de e-mails
   removidos/adicionados, desativação de escritório revoga tudo,
   reativação reconstrói tudo. Ver `certificados-historico.md` para
   detalhe da implementação e do teste.

**Achado novo, descoberto ao implementar (não estava mapeado nas versões
anteriores deste plano) — corrigido na mesma rodada:** os itens 2 e 3
acima assumiam que o payload de `companies/changes`/`accountants/changes`
traria e-mail e vínculo de escritório. **Não trazia.** Lendo
`CertificateIntegrationController::companyChangePayload()` e
`accountantChangePayload()` diretamente, o payload original do `changes`
feed era só `{external_code, document, name, status, updated_at}` — sem
`email`, sem `id_contador`/vínculo de escritório. Esses dois campos só
existiam no endpoint de **detalhe pontual**
(`GET .../companies?external_code=`, via `companyDetailPayload()`), que
exigiria uma chamada HTTP extra **por item alterado** — não escalaria
dentro do rate limit de 30 req/60s do SindG para qualquer lote maior que
uns poucos registros por página.

✅ **Corrigido** — opção (a) foi implementada: `companyChangePayload()`
ganhou `email` (já era coluna de `companies`, só não estava no payload) e
`accountant_external_code` (novo `LEFT JOIN accountants` em
`buildChangesQuery()`, casado por `id_contador`, filtrando
`accountants.deleted_at IS NULL` — mesmo critério que
`companyDetailPayload()` já usava); `accountantChangePayload()` ganhou
`email`. `php -l` validado. **Não testado ao vivo** (mesma cautela desta
fase — sem chamada real contra tenant 13 sem autorização explícita).
`scripts/sindg_sync.php`, do lado certificados, foi atualizado no mesmo
passo para consumir os dois campos novos — mas com um limite real em
cada um, detalhado nos próprios itens 2 e 3 acima (não repetido aqui):
reatribuição de escritório funciona só no sentido "atribuir/trocar", não
"desvincular de todos"; e-mail de escritório continua não sincronizado,
por causa de um mismatch de cardinalidade (`accountants.email` é único no
SindG, `contadores` local tem três slots) que não existia no radar até
esta implementação.

**Atualização posterior — o "mismatch de cardinalidade" acima era
diagnóstico errado, corrigido na mesma sessão:** `accountants.email` não
é a única fonte de e-mail de escritório no SindG — existe
`accountant_contacts` (N contatos, com `is_primary`), que a API de
integração simplesmente não expunha ainda. Corrigido: `emails` (array)
substituiu o `email` singular nos dois payloads de escritório, e
`sindg_sync.php` passou a mapear os 3 primeiros para
`email`/`email2`/`email3` com cascata completa (diff, desativação,
reativação). Testado com dado sintético (34 asserções) e ao vivo contra
tenant 9. Ver item 3 de "Sincronização de estado de acesso" acima e
`certificados-historico.md` para o detalhe.

**Mecanismo de reuso — chamada direta por evento, nunca simulação de
planilha.** Verificação no código confirma que as quatro funções acima
recebem sempre um registro por vez (`clienteId`, ou `codigoContador` +
lista de e-mails) — nenhuma delas contém lógica de "comparar com o
arquivo inteiro e desativar o que estiver ausente". Essa comparação em
massa (usada para detectar escritórios que sumiram de uma planilha
reimportada) vive só na orquestração externa de `importar_contadores.php`,
fora dessas quatro funções. Por isso, o consumidor da API do SindG deve
**chamar essas funções diretamente, uma vez por evento recebido do
`changes` feed** — nunca montar uma "linha de planilha" simulada e
reprocessá-la pelo caminho de importação existente. Simular importação
acionaria por engano a lógica de "tudo que não veio nesta leva deve ser
desativado", pensada para uma planilha completa — e como a leva simulada
teria só o registro do evento, isso desativaria o acesso de todo o resto
por engano.

Pré-requisito técnico antes de reusar: hoje essas funções estão
declaradas dentro de arquivos que também executam código de topo de
arquivo específico do fluxo de upload (checagem de sessão, `$_FILES`,
headers HTTP) — `require`-ar esses arquivos diretamente de um consumidor
de API executaria esse código indevidamente.

**"Fazer isso na forma de API" — duas perguntas diferentes, resposta
diferente para cada uma:**

- *A cascata de acesso em si, dentro do sistema de certificados:* extrair
  as quatro (futuramente cinco, com a de desativação) funções para um
  **serviço interno único** (ex.: uma classe `AccessCascadeService` em
  `app/admin/components/access_cascade.php`), com um contrato definido,
  chamado igualmente pelos três gatilhos que vão coexistir — importação
  de CSV, toggle manual do admin, e o novo consumidor da API do SindG.
  **Não** transformar isso em chamada HTTP interna (o sistema de
  certificados chamando a si mesmo pela rede): é o mesmo processo e o
  mesmo código-fonte, HTTP não traz benefício aqui, só adiciona latência
  e mais um ponto de falha. Esse refactor tem um ganho colateral direto:
  as três origens hoje se comportam de forma inconsistente (seção 2.6 —
  edição individual de escritório não popula `cliente_usuario`); unificar
  numa implementação só corrige isso sem ser trabalho à parte.
  ✅ **Feito, parcialmente** — as quatro funções originais
  (`_vincularUsuarioAoCliente`, `_vincularClienteComEscritorio`,
  `_atualizarFlagContador`, `_inativarRelacionamentosContador`,
  `_removerAcessoEscritorio`, `_reativarRelacionamentosContador` — seis,
  não quatro, contando as que vieram de `importar_contadores.php`) foram
  movidas verbatim para `app/admin/components/access_cascade.php`, com
  `import_logic.php` e `importar_contadores.php` agora fazendo
  `require_once` do arquivo novo em vez de declarar as funções
  localmente — comportamento idêntico, `php -l` validado nos três
  arquivos. **Não** é ainda a classe de serviço proposta acima (ficou
  como funções soltas no mesmo arquivo, só centralizadas) — suficiente
  para o consumidor da API poder reusá-las sem duplicar lógica, mas o
  refactor para uma camada de serviço de verdade continua em aberto.
  `_revogarAcessoCliente` (a quinta/sexta função, para desativação de
  contribuinte) foi escrita nova, não extraída — ver item 1 da
  "Sincronização de estado de acesso" acima. Pré-requisito técnico da
  seção anterior (funções presas a arquivos com código de topo de
  upload) está resolvido: `access_cascade.php` não tem `$_FILES`, sessão
  nem headers HTTP, só as declarações de função — pode ser incluído com
  segurança por um consumidor de API.
- *A comunicação SindG↔certificados em si:* já é uma API, por desenho,
  mas no modelo **pull** (o sistema de certificados busca o que mudou,
  periodicamente via `companies/changes`/`accountants/changes`), não
  **push** (o SindG avisando a cada mudança). Isso deixa uma folga —do
  tamanho do intervalo de polling — entre um evento sensível a acesso
  (contribuinte desativado, e-mail trocado) acontecer no SindG e o
  sistema de certificados de fato revogar/realocar o acesso. Push seria
  mais rápido, mas exige infraestrutura nova nos dois lados que não
  existe hoje (fila com retry caso o destino esteja fora do ar, endpoint
  de recebimento, garantia de entrega) — não recomendado agora. Mitigação
  mais barata: intervalo de polling curto. **Revisão desta seção:** a
  versão anterior deste plano propunha cadência separada (5 min só para
  campos sensíveis a acesso, 15-30 min para o resto) — simplificado para
  **um único job a cada 5 minutos, para as duas entidades e todos os
  campos**. `companies/changes`/`accountants/changes` já retornam o
  registro inteiro numa única chamada por página (não dá pra separar
  "só os campos de acesso" da API sem inventar um terceiro modo de
  endpoint); rodar dois jobs com cursores separados para o mesmo dado
  duplicaria complexidade (duas tabelas de cursor, duas execuções cron)
  sem ganho real — o custo de chamar a cada 5 min para tudo é
  desprezível dentro do rate limit de 30 req/60s.

**Sobre escopo:** a arquitetura do sistema de certificados tem problemas
reais de manutenção, confirmados repetidamente neste mapeamento (funções
soltas em arquivos que também tratam upload de planilha, nenhuma camada
de serviço, comportamento inconsistente entre fluxos equivalentes,
colunas com nome trocado — seção 2.1). A melhoria proposta acima fica
restrita à peça que esta integração já precisa tocar (a cascata de
acesso). Modernizar a arquitetura do sistema de certificados de forma
mais ampla é um projeto separado e bem maior — misturá-lo a esta
integração aumenta risco e prazo sem necessidade, e o comportamento já
encontrado nesta base de código (schema documentado incorretamente,
inconsistências entre fluxos equivalentes) não dá confiança para um
refactor amplo fora de um projeto dedicado de saneamento.

**Implementação concreta do consumidor — mecânica de conexão, não só
contrato de dados.** Faltava especificar como o sistema de certificados
efetivamente conecta na API do SindG: onde o token fica, o que faz a
chamada HTTP, onde/como o job roda, onde o cursor incremental persiste.
O sistema de certificados já tem os três padrões necessários em produção
— reaproveitar, não inventar:

- **Chamada HTTP de saída:** `curl_init()` puro (sem Guzzle/biblioteca) é
  o padrão já usado para consumir API externa — precedente direto em
  `shz-bin/feriados_api.php:61-69` (`CURLOPT_URL`, `CURLOPT_RETURNTRANSFER`,
  `CURLOPT_TIMEOUT`, `CURLOPT_SSL_VERIFYPEER`, checa
  `CURLINFO_HTTP_CODE`, `json_decode` a resposta, `error_log` em falha).
  O novo consumidor só acrescenta `CURLOPT_HTTPHEADER` com
  `Authorization: Bearer {token}`.
- **Credencial de saída — editável pela tela, não hardcoded em `.env`
  (revisão: decisão sua, incorporada).** `CHATSHZ_API_TOKEN` (`.env`
  puro, sem UI) deixou de ser o precedente certo aqui, porque essa
  integração roda numa instalação por sindicato (seção 3a) — exigir
  acesso ao servidor para configurar o token toda vez que um tenant
  novo entrar não escala, e o pedido explícito é evitar hardcoded.
  Desenho:
  - Token editável por campo **write-only** na tela "Configurações do
    Sistema" (aceita colar um valor novo; nunca reexibe o valor atual,
    só indica "configurado"/"não configurado" — mesmo princípio de
    nunca devolver segredo em claro que o próprio SindG já aplica aos
    tokens que ele emite, seção 1.4).
  - Guardado **cifrado** em tabela nova e dedicada (não em
    `configuracoes_globais`, que é texto puro e serve para configuração
    inofensiva como `enabled`/`interval_minutos` — um bearer token real,
    com acesso a CNPJ completo pela decisão da Etapa 3a, não deveria
    dividir a mesma proteção fraca). Não é caso de inventar mecanismo
    novo: o SindG já resolveu exatamente esse problema para credenciais
    bancárias (`app/Security/CredentialService.php`, AES-256-GCM, chave
    de criptografia em `.env`, segredo cifrado no banco, editável pela
    tela) — portar o mesmo padrão para o sistema de certificados, que
    hoje não tem equivalente (achado da seção 2.4/3a). ✅ **Feito** —
    `shz-bin/core/CredentialService.php`, porte simplificado (sem
    namespace, sem o fallback de formato legado AES-256-CBC do original —
    não existe segredo antigo aqui para migrar), `php -l` validado. Ainda
    **não** testado funcionalmente (encrypt/decrypt não rodou contra
    dado real) nem consumido por nenhum código — só a classe existe.
    Tabela `sindg_integration_credential` (armazenamento cifrado, uma
    linha) escrita em
    `database/migrations/2026_08_19_sindg_sync_schema.sql`, **mas ainda
    não executada em nenhum banco** — deliberado, para não alterar dado
    de tenant real sem autorização explícita nesta fase.
  - A **única** coisa que permanece em `.env` é a chave de criptografia
    em si (variável nova, ex. `APP_ENCRYPTION_KEY`), configurada **uma
    vez** na instalação de cada tenant — não toda vez que o token
    precisar ser definido ou rotacionado. O token em si (que varia por
    sindicato e pode precisar trocar) fica cifrado no banco, editável
    pela tela sem tocar em arquivo nem fazer deploy.
  - `CHATSHZ_API_TOKEN` continua correto como está (`.env` puro) — é uma
    credencial única, de uma integração que não se repete por tenant;
    não precisa do mesmo tratamento. A diferença de tratamento entre os
    dois é proposital, não inconsistência.
- **Agendamento (cron) — configurável pela tela, não hardcoded:** decisão
  sua, incorporada. O intervalo e o liga/desliga da sincronização não
  devem ficar fixos no crontab (mudar exigiria acesso ao servidor); ficam
  numa configuração administrável pela tela "Configurações do Sistema"
  já existente (`app/admin/view/sincomercio/configuracoes.php`). O
  sistema de certificados já tem exatamente o mecanismo certo para isso,
  em produção, sem precisar de tabela nova:
  - Tabela `configuracoes_globais` (chave/valor genérico — `config_chave`,
    `config_valor`) + helper `shz-bin/core/ConfigHelper.php`, já usado
    para outras configurações do sistema (ex.: `getPrazosRequerimentos()`,
    `getUrlWebmailAtivo()`). Duas chaves novas: `sindg_sync_enabled`
    (`'1'`/`'0'`) e `sindg_sync_interval_minutos` (ex.: `'5'`, com valor
    padrão sugerido de 5 min — mínimo recomendado 1 min, o rate limit de
    30 req/60s do SindG absorve isso tranquilamente mesmo no piso).
    **O token não entra aqui** — `configuracoes_globais` é texto puro,
    apropriado para configuração operacional, não para segredo. O token
    é editável pela mesma tela, mas guardado cifrado numa tabela
    dedicada (item de credencial de saída revisado acima — portando o
    padrão `CredentialService` do SindG). O valor em si nasce na SHZ
    Master, pela tela de Integrações do SindG (`tenant_integration_tokens`
    já existente), e é colado no campo write-only da tela de
    Configurações do sistema de certificados — self-service, sem exigir
    acesso ao servidor, diferente do `CHATSHZ_API_TOKEN` (que continua
    só em `.env`, por ser credencial única e não repetida por tenant).
  - Novo método `ConfigHelper::getSindgSyncConfig()`, mesmo padrão dos
    métodos já existentes na classe (lê via `getSystemConfigValue()` +
    cache estático da própria classe). ✅ **Feito** — retorna
    `{enabled, interval_minutos, token_configured}`; `token_configured`
    é lido direto de `sindg_integration_credential` (nunca cacheado
    junto do resto de `configuracoes_globais`, e o token em si nunca sai
    daqui — só se está configurado ou não).
  - Salvamento pela tela: novo card em `configuracoes.php` (toggle
    habilitado/desabilitado + campo de intervalo), gravando via o mesmo
    padrão de upsert já usado em `configuracoes_service.php`
    (`INSERT ... ON DUPLICATE KEY UPDATE config_valor = VALUES(config_valor),
    ultima_modificacao = CURRENT_TIMESTAMP`) — nenhum mecanismo novo de
    salvamento, só mais duas chaves na mesma tabela. ✅ **Feito** — card
    "Sincronização de Cadastro com o SindG" em
    `app/admin/view/sincomercio/configuracoes.php` (visível só para
    Admin 1/N1, mesma trava do painel de Prazos e do SQL exec), campo de
    token **write-only** (nunca reexibe o valor salvo, só um badge
    "configurado"/"não configurado"), ação nova
    `salvar_configuracoes_gerais&tipo=sindg_sync` em
    `configuracoes_service.php` — grava `enabled`/`interval_minutos` em
    `configuracoes_globais`, e só toca a credencial cifrada
    (`CredentialService::encrypt()` + upsert em
    `sindg_integration_credential`) quando o campo de token vier
    preenchido; em branco preserva o token já salvo. Log de auditoria
    via `SystemLogger::n1SindgSyncConfigurado()` (novo, nunca loga o
    valor do token, só se foi rotacionado). `php -l` e `node --check`
    validados nos arquivos PHP/JS tocados. **Não testado
    funcionalmente** — a tabela `sindg_integration_credential` só existe
    depois que a migration (item anterior) rodar; até lá, salvar um
    token nesta tela falha com erro de tabela inexistente. As duas
    chaves de config (`sindg_sync_enabled='0'`,
    `sindg_sync_interval_minutos='5'`) já existem como seed na mesma
    migration.
  - **O cron em si roda com uma cadência fixa e curta** (ex.:
    `* * * * *`, todo minuto — script novo em `scripts/sindg_sync.php`,
    mesmo padrão físico dos três jobs já em produção,
    `scripts/finaliza_requerimentos.php` é o precedente mais próximo:
    bootstrap via `shz-bin/config_secure.php` + `shz-bin/CronLogger.php`,
    `new CronLogger('sindg-sync')`, tudo dentro de `try/catch`). **O
    script é quem decide se faz alguma coisa a cada execução**: lê
    `ConfigHelper::getSindgSyncConfig()` no início — se desabilitado,
    loga e encerra; se habilitado, compara o tempo desde a última
    execução bem-sucedida (guardado junto com o cursor, ver abaixo)
    contra o intervalo configurado, e só executa a sincronização de fato
    se já tiver passado tempo suficiente. Isso desacopla a frequência
    real de sincronização da frequência do cron — mudar o intervalo (ou
    desligar) é só salvar a tela, sem alterar crontab nem fazer deploy.
- **Persistência do cursor incremental:** tabela nova, pequena —
  `sindg_sync_cursor(entidade, updated_at, last_id, atualizado_em)`, uma
  linha por entidade (`companies`/`accountants`). Gravar o cursor a cada
  página processada com sucesso (não só no fim do job inteiro), para que
  uma falha no meio da execução retome da última página aplicada na
  próxima rodada, sem reprocessar nem perder progresso — mesmo espírito
  de resiliência do modelo pull já escolhido em 3(b). ✅ **Feito** —
  `sindg_sync_cursor` (mais campos que o desenho original:
  `last_run_at`/`last_run_status`, para o script decidir se já passou o
  `interval_minutos` configurado sem depender da cadência do cron, ver
  item anterior) escrita na mesma migration, seedada com uma linha para
  `companies` e uma para `accountants`. **Ainda não executada em nenhum
  banco.**
- **Fluxo do script:** para cada entidade → lê cursor → chama
  `.../changes?updated_since=&after_id=&limit=200` com o Bearer token →
  para cada item, resolve o registro local por `codigoCliente`/`codigo`
  (chave confirmada confiável, seção 3b) e aplica via as funções de
  cascata de acesso (`access_cascade.php`, mesma seção) — nunca
  `DELETE`+`INSERT` → grava `next_cursor` → repete enquanto `has_more` →
  loga resumo (criados/atualizados/erros) via `CronLogger`. Falha em uma
  entidade não deve interromper a outra. ✅ **Feito** —
  `scripts/sindg_sync.php`. Detalhe completo do que sincroniza (e do que
  ainda não) no item 4 de "Próximos passos", que é a versão mais
  atualizada desta descrição.

### 3(c) Novo endpoint no sistema de certificados — histórico de emissão

**Propósito real, mais específico do que "histórico" sugere** (correção
do enunciado original deste plano): não é uma tela de consulta genérica —
é o dado que fecha o loop do REPIS Gatekeeper e alimenta o "Balanço
REPIS"/Arrecadação, hoje montado manualmente (planilha de referência:
`docs/ref/1784897913789_Balanço REPIS - Julho 2026.xlsx.xlsx`). Essa
planilha confirma exatamente os campos que este endpoint precisa
expor: "Adesões Protocoladas" (475) vs "Certificados Expedidos" (225) vs
"Certificados Indeferidos" (250) — ou seja, o `status` de cada
`protocolo` —, agrupados por `tipo_processo` ("REPIS, DOMINGOS E
FERIADOS, BANCO DE HORAS e OUTRAS"), para calcular "Arrecadação após
vencimento — Recuperados": quanto da receita veio de contribuintes que
estavam em atraso e só regularizaram depois de solicitar/obter o
certificado. O SindG já tem o lado de pagamento/adimplência (é dono de
boletos e arrecadação); o que falta é o lado de emissão/indeferimento do
sistema de certificados — é isso, não um histórico navegável, que este
endpoint entrega. Os campos já desenhados abaixo (`protocolo`,
`tipo_processo`, `status`, `data_aprovacao`) já cobrem o que a planilha
precisa; não é necessário redesenhar o contrato, só deixar o propósito
correto documentado.

Proposta de contrato, espelhando as convenções já estabelecidas no SindG
(paginação por cursor, tenant/consumidor sempre resolvido pelo token,
nunca por parâmetro). **Dois modos, para dois usos diferentes** — a
primeira versão deste plano só tinha o primeiro, o que deixava sem
contrato real a recomendação de "espelhar localmente" do risco de
volume/performance (seção 3e):

**Modo 1 — consulta pontual** (uso: alguém no SindG olhando o histórico
de uma empresa específica, ex. numa tela de detalhe do contribuinte):

```
GET /api/integrations/sindg/certificates/history
    ?external_code={codigo}          (prioridade sobre document)
    &document={cnpj}
    &from={data}&to={data}           (filtro por data de emissão)
    &tipo_processo={catalogo}        (opcional)
    &limit={n}&after_id={cursor}     (paginação obrigatória, default/máx a definir)
Authorization: Bearer {token do SindG}
```

**Modo 2 — incremental** (uso: job periódico no SindG populando a tabela
local de espelho recomendada em 3e — mesmo padrão de
`companies/changes`/`accountants/changes`, cursor por `(updated_at, id)`,
onde `updated_at` é o maior entre `data_aprovacao` e `data_revogacao`,
para que uma revogação depois da emissão também apareça):

```
GET /api/integrations/sindg/certificates/history/changes
    ?updated_since={datetime}
    &limit={n}&after_id={cursor}     (paginação obrigatória)
Authorization: Bearer {token do SindG}
```

Resposta proposta (schema baseado nos campos reais de
`registros_requerimentos`, seção 2.3 — mesmo shape para os dois modos,
Modo 2 acrescenta só `updated_at`, `has_more` e `next_cursor` no formato
de cursor composto):

```json
{
  "success": true,
  "data": {
    "items": [{
      "protocolo": "REQ-20260617103000-00234",
      "external_code": "234",
      "tipo_processo": "ADESAO_REPIS",
      "tipo_processo_label": "Certificado REPIS",
      "status": "finalizado",
      "data_aprovacao": "2026-06-17T10:00:00-03:00",
      "codigo_verificacao": "AB12CD34EF56",
      "revogado": false,
      "data_revogacao": null,
      "updated_at": "2026-06-17T10:00:00-03:00"
    }],
    "has_more": false,
    "next_cursor": { "updated_at": "2026-06-17T10:00:00-03:00", "id": 234 }
  }
}
```

Regras (mesmo padrão já aplicado no SindG):

- Read-only; nunca retorna dado de outro sindicato (não é relevante aqui
  como filtro de query, já que a instalação é 1:1 por sindicato — mas o
  token em si já restringe "isso é o SindG certo chamando").
- Erros sem stack trace nem detalhe de banco — verificar antes de
  implementar se os handlers de erro atuais do sistema de certificados
  (`public/api.php` e afins) já seguem essa regra ou se precisam de ajuste
  como pré-requisito.
- Log de auditoria de todo acesso (quem/quando/filtro usado) — não existe
  tabela equivalente a `integration_api_logs` no sistema de certificados
  hoje; precisa ser criada.
- Não expor `dados_formulario` (JSON interno) nem justificativas de
  pendência. Modo 1: nunca requerimentos fora de aprovado/finalizado.
  Modo 2 (a partir de 2026-09): também requerimentos com status de
  indeferimento (`rejeitada sincomercio`/`rejeitada sincomerciario`) —
  ver seção 2.3.

### 3(d) Direção 3 — alteração cadastral do sistema de certificados alimentando o SindG

Diferente das direções 1 e 2, esta é **escrita** entrando na fonte de
verdade — por isso o desenho abaixo é deliberadamente mais conservador,
com aprovação humana obrigatória, não escrita automática.

**Escopo:** só o Fluxo A (seção 2.8) é candidato a automação — é o único
estruturado (campo→valor, não texto livre). Campos elegíveis: telefone,
endereço completo, NIRE, nome_fantasia — o mesmo conjunto que
`salva_requerimento.php` já compara hoje. Fora de escopo: e-mail e razão
social (Fluxo A nunca os compara — e razão social/CNPJ, por aparecerem no
documento legal per seção 2.7, merecem tratamento mais cauteloso que uma
correção automática de qualquer forma), tudo de `contadores` (o mecanismo
de origem não toca escritórios), e o Fluxo B inteiro (texto livre,
permanece canal humano-a-humano, não dá para tratar como dado
estruturado).

**Por que isso não é substituir um fluxo que funciona:** hoje, como a
seção 2.8 mostrou, nem a "aprovação" dentro do próprio sistema de
certificados aplica a correção em `clientes` — fica pendente de
reimportação de CSV ou SQL manual por Super Admin, indefinidamente. Um
desenho com aprovação no SindG fecha um loop que hoje fica aberto, não
troca um caminho confiável por um mais lento.

**Desenho proposto:**

1. **Contrato do endpoint no sistema de certificados:** o sistema de
   certificados expõe um endpoint novo, sob o mesmo token/mecanismo de
   auth já desenhado para a Direção 2 (3a) — o SindG já vai guardar uma
   credencial para chamar o sistema de certificados; este endpoint usa a
   mesma credencial, com um escopo adicional dedicado, em vez de inventar
   um segundo mecanismo:

   ```
   GET /api/integrations/sindg/cadastro-pendencias
       ?status=pendente               (default; aceita 'todos' para auditoria)
       &since={datetime}              (created_at > since, sincronização incremental)
       &limit={n}&after_id={cursor}   (paginação obrigatória, cursor (created_at, id))
   Authorization: Bearer {token do SindG}
   Scope: sindg.cadastro.read (novo escopo, mesma tabela de token da Direção 2)
   ```

   Resposta proposta (a partir do schema real de `solicitacoes` + JOIN em
   `clientes`, seção 2.8):

   ```json
   {
     "success": true,
     "data": {
       "items": [{
         "id": 4821,
         "protocolo_origem": "REQ-20260617103000-00234",
         "cliente_external_code": "234",
         "cliente_document": "01.379.960/0001-77",
         "descricao_bruta": "Campo: Endereço\n - De: 'Rua Antiga, 100'\n - Para: 'Rua Nova, 200'",
         "status": "pendente",
         "created_at": "2026-06-17T10:00:00-03:00"
       }],
       "has_more": false,
       "next_cursor": { "created_at": "2026-06-17T10:00:00-03:00", "id": 4821 }
     }
   }
   ```

   Regras: `cliente_external_code` vem de `clientes.codigoCliente` (não
   `codigo_empresa` — seção 2.1) e é o campo usado pelo SindG para
   resolver a empresa correspondente em `companies.external_code`
   (confiável, confirmado com dado real em 3b); `cliente_document` viaja
   junto como campo de checagem/exibição secundário, não como chave
   primária. Filtra só `titulo = 'Alteração Cadastral via Formulário de
   Requerimento'` (Fluxo A da seção 2.8) —
   Fluxo B nunca aparece aqui; `descricao_bruta` é o texto livre tal como
   salvo — o parsing estruturado (campo/de/para) acontece do lado SindG,
   replicando a mesma extração por regex que
   `fetch_relatorio_alteracoes.php:110` já faz, sem exigir mudança no
   modelo de dado do sistema de certificados. Sem endpoint de "marcar
   como consumido": o SindG controla seu próprio cursor (`since`) e sua
   própria deduplicação (passo 6 abaixo) — o sistema de certificados não
   precisa saber que algo já foi revisado.

2. **Pré-filtro de qualidade antes de entrar na fila visível** (evita que
   a fila vire ruído e treine o revisor a aprovar sem olhar):
   - **Descarte automático, sem mostrar ao revisor** — não é dado a
     revisar, é ruído do próprio mecanismo de detecção: sugestão com
     valor "novo" vazio, ou idêntica ao valor já cadastrado em
     `companies`.
   - **Validação leve de formato por campo, sinaliza mas não bloqueia**
     (pode ser dado legítimo em formato incomum — não descartar por conta
     disso): CEP (8 dígitos, com/sem hífen), telefone (10-11 dígitos após
     remover máscara, rejeitar sequência de dígito repetido), NIRE (só
     dígitos, tamanho plausível — a especificação oficial exata do
     formato NIRE não foi confirmada nesta exploração, validar antes de
     travar regra definitiva). Sugestão fora do padrão esperado continua
     na fila, só marcada como "formato suspeito" para o revisor priorizar
     com mais atenção — nunca escondida.
   - Seguir o padrão já usado no SindG para esse tipo de validação
     (`app/Support/Cnpj.php` é o precedente — helper dedicado por tipo de
     campo); criar equivalentes (`Cep.php`, validação de telefone) em vez
     de regex solto dentro do controller.
   - **Heurística de telefone escritório-vs-empresa (achado confirmado
     com dado real de produção do tenant 13, não hipótese):** amostra de
     25 submissões reais mostrou que o telefone enviado no formulário
     bate com o telefone do **escritório contábil atendente** (não da
     empresa) em pelo menos 40% dos casos exatos, e provavelmente mais —
     alguns escritórios submetem consistentemente o mesmo número em
     múltiplos requerimentos de clientes diferentes, número esse
     diferente do que está cadastrado como telefone da empresa (quando
     existe — em 88% da amostra, `clientes.telefone1` estava vazio, então
     qualquer telefone digitado "diverge" por padrão). Antes de colocar
     uma sugestão de troca de telefone na fila do SindG: comparar o valor
     sugerido contra o telefone do escritório vinculado ao contribuinte
     (`contadores.telefone`/`fone` via `escritorio_codigo`) — se bater
     (ou for muito parecido), marcar como **confiança baixa** de forma
     explícita ("provável telefone do escritório, não da empresa"), não
     tratar como sugestão normal. Não descartar automaticamente (o
     escritório pode legitimamente ser o contato correto em alguns
     casos), mas essa é a barra mais alta de escrutínio do pré-filtro —
     telefone é o campo com maior taxa de ruído encontrada, dos quatro
     que o Fluxo A compara.
   - **Normalização de "placeholder para vazio" em complemento — lista
     construída com dado real de produção, não suposição** (amostra de
     valores distintos submetidos, ordenados por frequência): **131
     submissões vazias + ~53 placeholders textuais, ~62% do total**
     efetivamente significam "sem complemento": `NA`, `N/A` (e variações
     de espaço/pontuação), `NÃO TEM`/`não tem`/`nao tem`/`na tem`/
     `NÃOA TEM` (typos do mesmo sentido), `NÃO CONSTA`/`N/CONSTA`,
     `SEM COMPLEMENTO`, `N/T`, e sequências só de asteriscos (`***`,
     `****`, qualquer quantidade). Normalizar (maiúsculas + remover
     acentos + trim) e comparar contra esse conjunto.
     **Achado importante que só apareceu com dado real:** palavras curtas
     e genéricas como `LOJA`, `SALA`, `TERREO`, `CASA`, `RUA`, `AV`,
     `MERCADO`, `COMERCIAL` **não são placeholder — são dado real, só
     impreciso** (indicam o tipo de unidade, sem número específico). Uma
     heurística que tratasse "palavra curta/genérica" como placeholder
     teria suprimido dado válido; ficaram de fora da lista de
     normalização de propósito.
     Regra de aplicação: **normalizar os dois lados antes de comparar** —
     não só o valor sugerido, também o valor já salvo em `companies` — e
     se os dois normalizarem para "vazio", tratar como sem mudança (mesmo
     descarte automático do tier 1), mesmo que as strings literais sejam
     diferentes (ex.: salvo="NDA", sugerido="não tem" → sem mudança real).
     Só sinalizar como sugestão de verdade quando a normalização revelar
     diferença substantiva (vazio/placeholder → valor real ou genérico
     tipo "LOJA", ou valor real → vazio/placeholder — esse último vale
     mostrar, pode ser remoção legítima de um complemento que não existe
     mais).

3. No SindG, as sugestões que passaram pelo pré-filtro aparecem como fila
   de pendência revisável (anexar à tela de Contribuintes existente, não
   uma tela nova) — campo, valor atual, valor sugerido, indicador de
   "formato suspeito"/"confiança baixa" quando aplicável, protocolo/data
   de origem.
4. Um usuário do tenant com `TENANT_CONTRIBUINTES_MANAGE` aprova ou
   rejeita por campo (não em lote cego).
5. Aprovação aplica via o `PUT /api/contribuintes/?id=` já existente
   (Etapa 1.2) — nenhum caminho de escrita novo direto em `companies`.
6. Deduplicação: múltiplas sugestões pendentes para o mesmo
   campo/contribuinte (podem se acumular entre submissões antes de
   alguém revisar) — mostrar só a mais recente por campo, não empilhar.
   Combinado com o cursor `since` do passo 1, isso dispensa qualquer
   callback de "marcar como consumido" no sistema de certificados.

**Riscos específicos desta direção** (além dos já listados em 3e): não há
validação de formato/completude no lado certificados antes do dado entrar
em `solicitacoes` (seção 2.7) — o valor "sugerido" pode ser lixo digitado
pelo próprio usuário. A extração por regex de texto livre é frágil a
mudanças de formatação. Por isso a aprovação humana no SindG não é
opcional neste desenho — é a única validação de qualidade que existe em
todo o pipeline.

### 3(e) Riscos e dependências a sinalizar

1. **Sincronizar cadastro sem sincronizar acesso é o maior risco novo
   identificado** (seções 2.6 e 3b): hoje, mesmo dentro do próprio
   sistema de certificados, desativar um `clientes` não revoga acesso do
   usuário vinculado — só reatribuição de escritório e (des)ativação de
   contador cascateiam para `usuarios`/`cliente_usuario`. Se a integração
   só sincronizar campos cadastrais cosméticos (nome, endereço, status
   exibido) sem replicar essa cascata de acesso, o SindG vira fonte de
   verdade de *dado* mas não de *autorização* — alguém desativado no
   SindG continuaria com acesso pleno ao portal de certificados. Tratar
   como requisito de primeira classe do desenho, não como detalhe de
   implementação posterior.
2. ✅ **Corrigido** — `CsvCompanyImportService::apply()` descartava o
   `external_code` do CSV ao criar contribuinte novo; era pré-requisito
   antes de integrar qualquer tenant futuro que não venha de migração
   direta (seção 3b, detalhe da correção nos Próximos Passos, item 3):
   confirmado no código que, ao criar uma empresa via upload de CSV,
   `external_code` é auto-gerado sequencialmente (`nextExternalCode()`),
   descartando o "código" informado no arquivo — diferente de
   `CsvAccountantImportService`, que preserva corretamente. **Checado com
   dado real do tenant 13 (15/15 contribuintes batendo por CNPJ) que isso
   não afeta tenants já migrados diretamente** (não passaram por essa
   tela) — `external_code` continua sendo a chave de join correta, tanto
   para contribuintes quanto escritórios. O risco é só para o **próximo**
   tenant a ser integrado: se for cadastrado via essa tela de upload em
   vez de migração direta, `external_code` de contribuintes sairia
   silenciosamente errado, quebrando a sincronização. Corrigir a função
   para preservar o código do CSV (com checagem de duplicidade) antes
   disso acontecer.
3. **Sincronização precisa ser `UPDATE` casado por `codigoCliente`/`codigo`
   (contribuintes/escritórios — chave confirmada confiável com dado real
   de produção, seção 3b), nunca `DELETE`+`INSERT`, para não quebrar
   histórico/acesso existentes** (seção 3b): `registros_requerimentos.cliente_id`
   e `cliente_usuario.cliente_id` apontam para `clientes.autoIncrem` sem
   FK declarada — recriar uma linha (em vez de atualizar a existente)
   orfaniza silenciosamente todo o histórico de certificados e todas as
   contas de login daquele contribuinte, sem erro nenhum aparecer no
   banco. Contribuinte/escritório sem correspondência no SindG nunca deve
   ser excluído, só marcado para revisão manual.
4. **Colunas de endereço com nome enganoso em `clientes`** (seção 2.1):
   `cidade_codigoCidade`/`cidade_codigoCorreios`/`cidade_codigoIbge`/
   `cidade_nomeCidade`/`cidade_siglaEstado`/`cidade_cep` guardam
   número/complemento/bairro/cidade/UF/CEP, não o que o nome sugere. É
   uma armadilha silenciosa para qualquer código de
   integração/reconciliação que leia essas colunas pelo nome em vez de
   usar o mesmo alias que o código do sistema de certificados já usa —
   risco de gravar endereço errado no SindG sem erro nenhum aparecer.
5. **O campo crítico para o documento legal é mais estreito do que
   parecia** (seção 2.7, achado que reduz urgência em outros pontos): só
   razão social e CNPJ aparecem impressos no certificado — endereço,
   NIRE, telefone e todo o cadastro de `contadores` nunca aparecem em
   nenhum documento emitido. Vale priorizar qualidade de dado nesses dois
   campos acima dos demais ao planejar a migração/reconciliação (Etapa 3b).
6. **A própria API que esta integração vai estender (`CertificateIntegrationController`)
   ainda não passou pela auditoria de segurança** — está listada como
   100% pendente em `docs/security/00-inventario.md`, junto com
   `CompanyController`/`EscritorioController`. Recomendo priorizar a
   auditoria desses três antes de ampliar escopo/uso em produção. **Nota
   após implementação:** o código do escopo `certificates.read.pii`
   (CNPJ completo) já está pronto (seção 1.4), mas isso é diferente de
   *ativar* — nenhum token com esse escopo deve ser efetivamente emitido
   pela SHZ Master até a auditoria acontecer. A capacidade existir no
   código não é permissão para usá-la em produção antes da revisão.
   **Nota em 2026-08-24 (token elevado `.pii`, depois revertida em
   2026-08-25 — ver nota seguinte):** chegou a ser implementado um token
   `.pii` separado, usado só sob demanda na aprovação de um contribuinte
   específico. Essa auditoria (agora concluída, ver nota de 2026-08-25)
   cobriu exatamente essa superfície — emissão/rotação/revogação de
   token — antes de qualquer token `.pii` real ter sido gerado em
   produção.

   **Nota em 2026-08-25 (decisão revisada — a distinção `.pii` foi
   removida):** ao revisar a real necessidade da máscara com a usuária,
   ficou claro que CNPJ de contribuinte é **dado público** (Receita
   Federal, Consulta CNPJ gratuita e sem autenticação) — mascará-lo não
   protegia nada que já não estivesse disponível de outra forma, *e* o
   mesmo endpoint, no escopo básico, já sempre devolveu razão social e
   e-mail completos sem máscara (ver `DADOS-075` em
   `docs/security/02-dados-pessoais.md`) — um dado mais identificador que
   o próprio CNPJ. Ou seja, a arquitetura de dois tokens protegia o dado
   mais fácil de obter em outro lugar, enquanto o dado mais sensível já
   passava livre. Decisão: `companyChangePayload()`/`companyPayload()`/
   `companyDetailPayload()` agora sempre devolvem CNPJ sem máscara,
   qualquer escopo — elimina a necessidade de gerenciar um segundo token
   só para isso, relevante porque contribuinte novo é um fluxo que
   transita constantemente (toda semana/mês), não um evento raro que
   justificasse essa fricção operacional. **O que não mudou**: CPF de
   escritório (`accountantChangePayload`) continua sempre mascarado,
   incondicionalmente — é dado pessoal de verdade (contador autônomo),
   decisão completamente independente desta. A auditoria de segurança
   ampla do item 6 (auth/IDOR/injeção/etc. do `CertificateIntegrationController`
   como um todo) segue como recomendação válida, só deixou de ser
   pré-requisito bloqueante especificamente para a emissão de `.pii`, já
   que essa capacidade foi removida da UI. Ver `certificados-historico.md`,
   seção 2026-08-25, para o desenho completo e os achados
   `DADOS-120`/`DADOS-121`/`DADOS-122` (encerrados por remoção da
   funcionalidade, não por correção — ver `docs/security/correcoes-aplicadas.md`).
7. **Gap de sincronização para escritórios legados**: `accountants.updated_at`
   nulo para registros nunca atualizados desde a migration 018 — o
   cursor incremental nunca vai trazê-los. Validar antes de confiar 100%
   no `accountants/changes` para o universo legado.
8. **Volume/performance**: a API do SindG já tem rate limit (30 req/60s);
   manter esse teto para o novo consumidor. Na direção 2, como o sistema
   de certificados **não tem nenhuma infraestrutura de rate limit hoje**,
   o SindG deve tratar chamadas ao histórico de certificados como
   potencialmente lentas/instáveis e não fazer consulta síncrona por
   linha ao renderizar relatório/dashboard — buscar em lote/cache (job
   periódico populando uma tabela local de espelho no SindG, via o Modo 2
   incremental do endpoint em 3c), nunca uma chamada por contribuinte por
   carregamento de tela.
9. **Dependência não fechada, já registrada no próprio roadmap do SindG**:
   política de retenção/logs LGPD para consultas externas
   (`docs/roadmap/api-consultiva-certificados.md:317`) segue sem
   definição — vale resolver antes de expandir o volume de dado exposto
   (CNPJ completo incluso).
10. **Possível universo de contribuinte pessoa física** no sistema de
    certificados (`rg`, `data_nascimento`, `tipo_documento` em `clientes`)
    sem equivalente claro no modelo `companies` (só CNPJ) do SindG —
    verificar antes de assumir cobertura total.
11. **Gap de autorização em `salva_requerimento.php`, tangencial mas
    tocando o mesmo modelo de identidade** (seção 2.6, não confirmado por
    auditoria exaustiva): o endpoint que cria requerimento/certificado
    aceita `cliente_id` do POST sem reconfirmar contra `cliente_usuario`.
    Pré-existente ao escopo desta integração, mas vale verificar antes de
    aumentar a superfície de dados/gatilhos vindos do SindG por essa via.
12. **Não replicar a cascata inconsistente que já existe no sistema de
    certificados**: a edição individual de escritório via formulário
    admin (`salvar_contador.php`) não popula `cliente_usuario`, só a
    reimportação de CSV faz isso corretamente (seção 2.6). Quem
    implementar o consumo da API do SindG deve seguir o caminho completo
    (CSV/import_logic), não o incompleto.

---

## Próximos passos sugeridos

Este documento é o mapeamento e a proposta de desenho — nenhum código foi
alterado. Antes de implementar, recomenda-se, nesta ordem:

1. Resolver o item 5 de 3(e): levar `CompanyController`, `EscritorioController`
   e `CertificateIntegrationController` para a fila de auditoria de
   segurança (`docs/security/`), já que a integração amplia o uso e o
   escopo de dado exposto por eles.
2. Confirmar com quem opera o sistema de certificados os pontos ainda
   assumidos por evidência de código, não por confirmação direta: formato
   oficial do NIRE (3d), se os handlers de erro atuais não vazam detalhe
   interno (3c), e se há sindicato(s) hoje usando o sistema de
   certificados sem usar o SindG (relevante para a política de CSV em 3b).
3. ✅ **Feito e testado funcionalmente** — `CsvCompanyImportService::apply()`
   corrigido para preservar `external_code` do CSV ao criar/atualizar
   contribuinte (3b, item 2 de 3e), com checagem de duplicidade (dentro
   do arquivo e contra contribuinte já existente com CNPJ diferente)
   antes de gravar — mesmo tratamento que `CsvAccountantImportService`
   já dava para escritórios. `validate()` agora captura `external_code`
   no array `data`; `apply()` usa o valor no `create` (só cai no
   auto-gerado `nextExternalCode()` se vier vazio) e preserva no
   `update` via `COALESCE(NULLIF(:external_code, ''), external_code)`
   (nunca apaga um código já salvo com um valor vazio). Testado em
   produção (tenant 13) chamando `validate()`/`apply()` diretamente com
   dado sintético (empresa de teste criada e removida ao final): (1)
   criação preserva o código do CSV — confirmado; (2) código duplicado
   no mesmo arquivo é rejeitado — confirmado; (3) código colidindo com
   contribuinte existente (testado contra o código `30`, real) é
   rejeitado — confirmado; (4) atualização sem código no CSV preserva o
   código já salvo, atualiza os demais campos — confirmado.
4. ✅ Direção 1 implementada e testada (dado sintético + ao vivo contra
   tenant 9/homologação) nos dois lados — consumidor completo no sistema
   de certificados (`CredentialService`, migration, `access_cascade.php`,
   tela/config, `scripts/sindg_sync.php`) e payload estendido no SindG
   (`email`, `accountant_external_code`, `emails` de escritório). Único
   passo real ainda pendente: rodar a migration contra um banco de
   verdade fora do de testes (produção só quando for pra valer, com
   token gerado pela SHZ Master, nunca antes da auditoria de segurança
   se o escopo for `.pii`). **Detalhe completo, atualizado a cada
   mudança: [`certificados-historico.md`](certificados-historico.md)**
   — não duplicado aqui de propósito, para não voltar a divergir do
   código como aconteceu numa rodada anterior desta mesma sessão.
5. Direção 3 (3d) depois, por ser escrita — só depois de Direção 1
   validada em produção de verdade (homologação não conta para este
   critério).
6. ✅ Direção 2 (3c) completa de ponta a ponta — pôde avançar em paralelo,
   como previsto aqui (independente do cadastro estar sincronizado).
   Auth inbound do zero, Modo 1 e Modo 2 (incremental) no sistema de
   certificados, credencial + job consumidor + mirror table no SindG, e
   card de UI para configurar — tudo testado, incluindo round-trip
   ao vivo (tenant 9 → certificados de teste → 208 certificados
   sincronizados) e backfill de permissão global já executado — pronta
   para ativação em qualquer tenant real (só falta cadastrar o cron do
   job e o tenant colar URL/token na tela). Detalhe completo, mesmo
   motivo do item 4: [`certificados-historico.md`](certificados-historico.md).
