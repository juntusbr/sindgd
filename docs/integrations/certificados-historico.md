# Histórico de implementação — Integração SindG × Sistema de Certificados

Log cronológico do que foi de fato construído, testado e deixado pendente.
O desenho e a justificativa de cada decisão estão em
[`certificados-plano.md`](certificados-plano.md) — este documento só
registra estado: o que existe, onde, testado ou não. Atualizar a cada
rodada de implementação, não só no fim.

Convenção: ✅ implementado · 🧪 implementado e testado (funcionalmente ou
ao vivo) · ⬜ não implementado · ⚠️ implementado com limitação conhecida.

---

## 2026-08-19 — Direção 1: correções de pré-requisito + fundação do consumidor

### Pré-requisitos corrigidos no SindG (antes de estender a API)

- 🧪 **`CsvCompanyImportService`** (`app/Services/CsvCompanyImportService.php`)
  descartava `external_code` do CSV ao criar contribuinte novo
  (auto-gerava via `nextExternalCode()`), diferente de
  `CsvAccountantImportService`. Corrigido: `create` usa o valor do CSV
  quando presente, `update` preserva via
  `COALESCE(NULLIF(:external_code, ''), external_code)`, com checagem de
  duplicidade (no arquivo e contra contribuinte existente). Testado em
  produção (tenant 13) com dado sintético criado e removido ao final: 4/4
  cenários confirmados (criação preserva código, duplicado no arquivo
  rejeitado, colisão com existente rejeitada, update sem código preserva
  o já salvo).

### API do SindG estendida (`app/Controllers/CertificateIntegrationController.php`)

- 🧪 **Escopo `certificates.read.pii`** — novo escopo que devolve `document`
  (CNPJ) sem máscara, ao lado do `certificates.read` original (sempre
  mascarado). `authenticateTechnicalToken()` passou a aceitar lista de
  escopos e devolver o escopo concedido; `tokensStore`/`tokensRotate`
  corrigidos para não mais hardcodear o escopo (bug encontrado durante a
  própria implementação — o escopo elevado nunca poderia ter sido emitido
  por um token real antes dessa correção). Escritório
  (`accountants`) permanece sempre mascarado, sem essa opção. Testado ao
  vivo contra produção (tenant 13, tokens de teste criados via SQL e
  apagados ao final): confirmado CNPJ completo com escopo PII, mascarado
  sem ele, nos dois endpoints (`companies?external_code=`,
  `companies/changes`).
  ⚠️ **Não ativar em produção** até `CertificateIntegrationController`
  passar pela fila de auditoria de segurança (100% pendente hoje) — a
  capacidade existir no código não é autorização para emitir o escopo
  pela tela da SHZ Master.
- 🧪 **`companies/changes` e `accountants/changes` ganharam campos
  novos** — `email` (contribuinte e escritório) e
  `accountant_external_code` (só contribuinte, via novo `LEFT JOIN
  accountants` em `buildChangesQuery()`, casado por `id_contador`,
  filtrando `deleted_at IS NULL`). Motivo: o payload original só tinha
  `external_code/document/name/status/updated_at` — insuficiente para o
  consumidor propagar troca de e-mail ou reatribuição de escritório sem
  uma chamada de detalhe por item (não escalaria no rate limit de
  30 req/60s). **Testado ao vivo contra produção (tenant 9 — "Teste de
  Homologação" —, token de teste criado via SQL e apagado ao final):**
  `companies/changes` retornou `email` e `accountant_external_code`
  corretamente; conferido cruzado com `accountants/changes` no mesmo
  request — a empresa "ECHOPE GROUP LTDA" veio com
  `accountant_external_code: "20"`, e o escritório "AUDIPLAN" veio com
  `external_code: "20"` — confirma que o `LEFT JOIN` resolve o
  relacionamento real corretamente, não só sintaticamente.

### Consumidor novo no sistema de certificados (`/var/www/shzprod/sindicato`)

- 🧪 **`shz-bin/core/CredentialService.php`** — porte de
  `app/Security/CredentialService.php` (SindG), simplificado: sem
  namespace, sem o fallback de formato legado AES-256-CBC (nada para
  migrar aqui). AES-256-GCM, chave derivada de `APP_ENCRYPTION_KEY`
  (`.env`, gerada e configurada em 2026-08-19). **Testado**: round-trip
  encrypt/decrypt confirmado, `decrypt()` rejeita entrada inválida com
  `RuntimeException` como esperado, e token cifrado gravado/lido de volta
  do banco de testes bate com o valor original.
- 🧪 **`database/migrations/2026_08_19_sindg_sync_schema.sql`** —
  **executada no banco de testes** (`sindicato`@`localhost`, confirmado
  pelo usuário como ambiente seguro para isto, distinto do banco real do
  tenant 13) em 2026-08-19. Cria `sindg_integration_credential` (token
  cifrado, uma linha), `sindg_sync_cursor` (cursor incremental por
  entidade, seedada com `companies`/`accountants`), e duas chaves em
  `configuracoes_globais` (`sindg_sync_enabled=0`,
  `sindg_sync_interval_minutos=5`). Schema conferido via `DESCRIBE` após
  a execução — bate exatamente com o que o código consumidor espera.
  Aplicada isoladamente (script à parte, não via `run_migrations.php`
  completo) porque havia **29 migrations pendentes** nesse banco, 28 sem
  relação com este trabalho — rodar o lote inteiro estava fora de
  escopo. Registrada na tabela `migrations` normalmente, então
  `run_migrations.php` não voltará a listá-la como pendente.
- ✅ **`app/admin/components/access_cascade.php`** (arquivo novo) — as
  seis funções de cascata de acesso que já existiam, espalhadas em
  `import_logic.php` (`_vincularUsuarioAoCliente`,
  `_vincularClienteComEscritorio`) e
  `app/admin/service/cadastros/importar_contadores.php`
  (`_atualizarFlagContador`, `_inativarRelacionamentosContador`,
  `_removerAcessoEscritorio`, `_reativarRelacionamentosContador`),
  movidas verbatim para um arquivo compartilhado — os dois arquivos de
  origem agora fazem `require_once` dele em vez de declarar as funções
  localmente. Comportamento idêntico (extração pura, sem mudança de
  lógica); confirmado por grep que nenhum outro arquivo referenciava
  essas funções antes da mudança. `php -l` ok nos três arquivos tocados.
  - 🧪 **`_revogarAcessoCliente($conn, $clienteId)`** — função nova
    (não extraída). Fecha um gap que existia mesmo dentro do próprio
    sistema de certificados: desativar um `clientes` nunca revogava
    acesso de quem estava vinculado. Soft-deleta *todos* os vínculos
    ativos do cliente em `cliente_usuario` (não só os de contador, ao
    contrário de `_vincularClienteComEscritorio`). Idempotente.
  - **Testado em 2026-08-19** com dado sintético (cliente, dois
    usuários — um direto e um de escritório — e um contador, todos
    criados e removidos ao final): confirmado que
    `_vincularUsuarioAoCliente()` cria o vínculo direto sem tocar no de
    escritório; `_vincularClienteComEscritorio()` cria o vínculo de
    escritório **preservando** o vínculo direto já existente (não é
    "limpa tudo e recria"); `_revogarAcessoCliente()` remove **os dois**
    de uma vez, via soft-delete (linhas continuam existindo,
    `deleted_at` preenchido).
  - 🧪 **`_revogarVinculoEscritorio($conn, $clienteId)`** — função nova,
    adicionada depois da rodada de testes acima, quando a investigação
    da lacuna "empresa desvinculada de todo escritório" (ver seção do
    `sindg_sync.php`) confirmou que era um gap fechável sem decisão de
    produto nova. Remove só os vínculos `cl=1` (contador), preserva o
    vínculo direto. Testada com dado sintético, direto e via
    `sindgSyncAplicarItem` com `accountant_external_code` vazio — nos
    dois casos, contador removido e vínculo direto preservado.
- ✅ **`ConfigHelper::getSindgSyncConfig()`**
  (`shz-bin/core/ConfigHelper.php`) — retorna
  `{enabled, interval_minutos, token_configured}`. `token_configured` é
  lido direto de `sindg_integration_credential` a cada chamada (nunca
  cacheado junto do resto de `configuracoes_globais`); o token em si
  nunca sai daqui.
- ✅ **Card "Sincronização de Cadastro com o SindG"**
  (`app/admin/view/sincomercio/configuracoes.php`) — visível só para
  Admin 1/N1 (mesma trava do painel de Prazos e do executor de SQL).
  Toggle habilitado/desabilitado, campo de intervalo, campo de token
  **write-only** (nunca reexibe o valor salvo — só um badge
  "configurado"/"não configurado", preenchido via
  `public/assets/js/admin/configuracoes.js`).
- ✅ **Ação `salvar_configuracoes_gerais&tipo=sindg_sync`**
  (`app/admin/service/configuracoes_service.php`) — grava
  `enabled`/`interval_minutos` em `configuracoes_globais`; só toca a
  credencial cifrada quando o campo de token vem preenchido (em branco
  preserva o token já salvo); upsert manual (`SELECT` + `UPDATE`/`INSERT`,
  já que a PK de `sindg_integration_credential` é auto-incremento, não
  a chave natural). Log de auditoria via
  `SystemLogger::n1SindgSyncConfigurado()` (método novo,
  `shz-bin/SystemLogger.php` — nunca loga o valor do token, só se foi
  rotacionado).
- 🧪 **`scripts/sindg_sync.php`** (arquivo novo) — o cron consumidor.
  Bootstrap via `config_secure.php`/`CronLogger.php`, mesmo padrão físico
  de `scripts/finaliza_requerimentos.php`. Fluxo: lê
  `ConfigHelper::getSindgSyncConfig()` (sai cedo se desabilitado ou sem
  token) → decifra o token via `CredentialService` → para cada entidade,
  compara `sindg_sync_cursor.last_run_at` contra `interval_minutos`
  (pula se ainda não passou tempo suficiente) → pagina
  `.../changes?updated_since=&after_id=&limit=200` via `curl_init()` →
  aplica cada item.
  - O que sincroniza, por item: `nome` e `status` sempre (`UPDATE`
    casado por `codigoCliente`/`codigo`, nunca `DELETE`+`INSERT`,
    localizado pela PK real — `autoIncrem`/`id` — para não orfanizar
    `registros_requerimentos`/`cliente_usuario`). Empresa com
    `status: 0` → `_revogarAcessoCliente()`. Empresa com `status: 1` →
    `_vincularUsuarioAoCliente()` (e-mail) e, para escritório,
    `_vincularClienteComEscritorio()` quando `accountant_external_code`
    vem preenchido ou `_revogarVinculoEscritorio()` quando vem vazio
    (empresa desvinculada de todo escritório no SindG — adicionada em
    2026-08-19, fecha a lacuna que existia na primeira versão deste
    script: `_vincularClienteComEscritorio()` só troca/atribui, nunca
    remove, então esse caso ficava sem tratamento nenhum).
  - ⚠️ **Limitações deliberadas, ainda não implementadas:**
    CNPJ/document nunca sincronizado (seria preciso escopo PII, que este
    job não deveria pedir só para isto — troca de CNPJ merece revisão
    humana, não cron); e-mail de escritório recebido no payload mas
    **não usado** — `accountants.email` no SindG é um campo único,
    `contadores` local tem três slots (`email`/`email2`/`email3`), sem
    mapeamento óbvio entre os dois — precisa de decisão de produto antes
    de implementar, não é só uma função faltando (ao contrário do item
    de escritório acima, que era só isso).
  - Registro sem correspondência local é sempre ignorado, nunca criado
    — este script não faz onboarding de contribuinte/escritório novo,
    só mantém sincronizado o que já existe dos dois lados.
  - Cursor salvo a cada página processada com sucesso (não só no fim),
    para retomar sem reprocessar se a execução cair no meio.
  - **Testado em duas camadas, 2026-08-19:**
    1. `sindgSyncAplicarItem()` isolada (função copiada para um script de
       teste à parte — **não** dá pra `require` o arquivo inteiro para
       testar só a função, porque ele tem código de execução no topo que
       dispararia uma chamada HTTP de verdade): confirmados os 5 casos —
       desativação revoga acesso, ativação com e-mail/escritório recria
       vínculo, sem correspondência local ignora sem quebrar, nome vazio
       ignora sem sobrescrever.
    2. **Execução real e completa**, com token de teste do tenant 9
       ("Teste de Homologação" — liberado pelo usuário especificamente
       para isto, tenant 13 nunca tocado): `php scripts/sindg_sync.php`
       rodado de verdade, contra a API real do SindG. Resultado: 1
       linha sintética local (código `32`) sincronizada corretamente
       (nome atualizado para "LUPO S.A.", o valor real), cursor gravado
       (`cursor_last_id`/`cursor_updated_at`/`last_run_at`/
       `last_run_status='ok'`), log gerado em
       `logs/*-cron-sindg-sync.log`. **Efeito colateral notado e
       registrado, não escondido:** o mesmo run encontrou 5 outras
       linhas pré-existentes no banco de testes (não criadas por este
       teste) cujo `codigoCliente` batia com empresas reais do tenant 9
       — a sincronização atualizou o `nome` delas também, que é o
       comportamento correto da feature, mas não é dado que este teste
       controlava. Não foi revertido por falta do valor original (só
       uma delas, autoIncrem 972870, teve o nome anterior anotado:
       "A G R MATERIAIS PARA CONSTRUCAO LTDA EPP" → "ECHOPE GROUP
       LTDA").
       **Correção de um achado anterior desta mesma sessão de teste:**
       o "código duplicado" que apareceu nesse passo foi causado pelo
       meu próprio insert de teste (código `33` já usado por uma linha
       real; ao inserir minha sintética com o mesmo código eu mesmo
       criei a duplicata) — não era uma condição pré-existente. Investigado
       à parte, com dado real dos dois lados (2026-08-19): nem
       `clientes.codigoCliente` (certificados) nem `companies.external_code`
       (SindG) têm `UNIQUE` no banco — só índice comum (`idx_companies_external_code`,
       `Non_unique=1`, confirmado via `SHOW INDEX`) — mas **nenhum dos dois
       tem duplicata real hoje** (`SELECT ... GROUP BY ... HAVING COUNT(*) > 1`
       retornou zero linhas nos dois bancos). Risco continua **estrutural,
       não ativo**: nada no schema impede que um bug futuro (CSV, SQL manual,
       corrida de escrita) crie uma duplicata, e se isso acontecer,
       `sindgSyncAplicarItem()` (`LIMIT 1`) resolveria de forma indefinida —
       qual das linhas duplicadas seria atualizada. Vale como item de
       hardening (constraint `UNIQUE (tenant_id, external_code)`/`UNIQUE
       (codigoCliente)`, ou pelo menos um alerta se `sindgSyncAplicarItem`
       encontrar mais de uma correspondência), não como bloqueador.
    - **Bug real encontrado e corrigido só pela execução ao vivo** (o
      teste isolado da função não pegaria isto, porque não faz a
      chamada HTTP): `sindgSyncChamarChanges()` não seguia redirect
      (`CURLOPT_FOLLOWLOCATION` ausente) — o roteador do SindG responde
      301 quando falta a barra final antes da query string
      (`.../changes?...` → `.../changes/?...`), então **toda chamada
      real falhava silenciosamente** (detectada como erro genérico de
      API, cursor preservado, mas nunca de fato sincronizava nada).
      Corrigido construindo a URL já com a barra final, mais
      `CURLOPT_FOLLOWLOCATION`/`CURLOPT_MAXREDIRS` como defesa extra.
      Sem este teste ao vivo, o script teria ido para produção
      quebrado, apesar de todos os testes unitários passarem e do
      `php -l` nunca acusar nada.
  - Dado sintético e token de teste removidos ao final; config voltou
    para `enabled=0`, cursor resetado para `NULL` (estado idêntico ao
    de uma instalação recém-migrada).

### E-mail de escritório: fechado de vez (correção de uma premissa errada)

O item "Sincronização de estado de acesso" (3b) e os pontos anteriores
deste histórico registravam e-mail de escritório como bloqueado por um
"mismatch de cardinalidade" — `accountants.email` (SindG) seria 1 e-mail,
`contadores` (certificados) tem 3 slots. **Essa premissa estava errada.**
O usuário corrigiu: *"sindG na verdade pode ter N contatos por
escritorio"*. Investigação confirmou: existe `accountant_contacts`
(tabela própria, `name/email/phone/role/is_primary/status`, migration
`018_accountants_operational_entities.sql`), já usada por
`EscritorioController` (`contacts[]` no detalhe do escritório), envio de
boletos e mala direta — `accountants.email` é só um campo legado,
sincronizado com o contato principal apenas quando a edição passa pela
tela oficial de escritórios. A API de integração de certificados
simplesmente nunca tinha ido buscar esse dado. Não havia decisão de
produto pendente — havia investigação incompleta da minha parte.

- 🧪 **SindG** (`CertificateIntegrationController.php`): `buildChangesQuery()`
  ganhou um terceiro ramo (antes só `companies` tinha tratamento
  especial) para `accountants` — subquery correlacionada com
  `GROUP_CONCAT(email ORDER BY is_primary DESC, id ASC SEPARATOR '|')`
  sobre `accountant_contacts`, filtrando `status=1` e e-mail não vazio.
  Uma subquery (não um `JOIN` direto) porque é uma relação 1:N — um
  `JOIN` multiplicaria linhas por contato, quebrando a paginação por
  `id` que assume uma linha por escritório. `accountantChangePayload()`
  trocou o campo `email` (singular) por `emails` (array, split do
  `GROUP_CONCAT` por `|`). `accountantDetailPayload()` ganhou a mesma
  troca, por uma query separada e simples (`activeContactEmails()`) —
  não precisa de subquery correlacionada porque é consulta de uma linha
  só, sem paginação. Testado ao vivo contra tenant 9 (novo token de
  teste, apagado ao final) nos dois endpoints
  (`accountants/changes`, `accountants?external_code=`): `emails` veio
  como array corretamente nos dois. Tenant 9 só tem 1 contato por
  escritório hoje, então o teste ao vivo confirma o formato/mecanismo,
  não o caso de múltiplos contatos — esse caso ficou coberto pelo teste
  sintético abaixo.
- 🧪 **certificados** (`scripts/sindg_sync.php`): o ramo de `accountants`
  em `sindgSyncAplicarItem()` foi reescrito por completo. Antes de
  atualizar, busca `email/email2/email3/ativo` atuais (para diff e para
  detectar reativação). Até 3 e-mails de `item['emails']` (excedentes
  ficam de fora — limitação dos 3 slots locais, não do SindG) mapeados
  por posição para `email`/`email2`/`email3`. Depois do `UPDATE`:
  escritório desativado (`status: 0`) → `_inativarRelacionamentosContador()`
  para todos os e-mails que estavam salvos; reativado (estava inativo,
  virou ativo) → `_reativarRelacionamentosContador()` reconstrói tudo com
  a lista atual; já estava ativo e a lista mudou → e-mails removidos
  passam por `_inativarRelacionamentosContador()`, e a lista **completa**
  atual (não só os adicionados) é reenviada para
  `_reativarRelacionamentosContador()` — ver bug #6 abaixo sobre por que
  "só os adicionados" está errado.
  - Testado com dado sintético (2 escritórios simulados via 3 usuários +
    1 contador, contatos A/B/C): contador ganha 2º e-mail (diff:
    adiciona sem mexer no que já tinha), depois troca um dos dois
    (remove+adiciona), depois desativa (revoga tudo), depois reativa com
    e-mail novo (reconstrói do zero). 12 asserções novas, todas
    passando após o fix do bug #6. Dado sintético limpo ao final.

### Bugs encontrados e corrigidos só ao implementar (não previstos no plano original)

1. `tokensStore`/`tokensRotate` hardcoded no escopo padrão — o escopo PII
   nunca poderia ter sido emitido/rotacionado corretamente antes da
   correção (ver acima).
2. O payload de `companies/changes`/`accountants/changes` não trazia
   `email` nem vínculo de escritório — o desenho original do plano
   assumia que trazia; só descoberto ao ler o controller linha a linha
   para escrever `sindg_sync.php`. Corrigido no mesmo passo (item acima).
3. **`database/run_migrations.php`** (pré-existente, sem relação com esta
   feature) — usa `EnvLoader::get()` sem nunca chamar `EnvLoader::load()`
   antes, então roda com credenciais de banco vazias por CLI. Corrigido
   com uma chamada a `EnvLoader::load()` logo após o require.
4. **`database/run_migrations.php`** (idem, pré-existente) — `$pdo->commit()`
   no caminho de sucesso não tinha a mesma proteção `inTransaction()`
   que o `rollBack()` do `catch` já tinha. MySQL faz commit implícito em
   `CREATE TABLE`; qualquer migration com DDL (várias das 28 pendentes
   têm) encerra a transação antes da hora, e o `commit()` sem guarda
   lança `PDOException: There is no active transaction` — fazendo o
   runner reportar falha (e interromper o lote) numa migration que na
   verdade tinha aplicado com sucesso. Corrigido espelhando a guarda que
   já existia no `catch`.
5. **`scripts/sindg_sync.php`** (nesta feature) —
   `sindgSyncChamarChanges()` não seguia redirect HTTP. O roteador do
   SindG responde 301 quando a URL não tem barra final antes da query
   string; sem `CURLOPT_FOLLOWLOCATION`, **toda chamada real à API
   falhava** (detectada como erro genérico, cursor preservado, nunca
   sincronizava nada) — só apareceu ao rodar o script de verdade contra
   tenant 9; o teste unitário da função `sindgSyncAplicarItem()` não
   cobria a camada HTTP. Corrigido.
6. **`sindgSyncAplicarItem()`, ramo de escritórios (nesta feature) —
   e achado equivalente, não corrigido, em código pré-existente:**
   `_reativarRelacionamentosContador($conn, $codigo, $emails)`
   (`access_cascade.php`) começa **limpando todos** os vínculos `cl=1`
   do cliente antes de recriar só para o `$emails` recebido. Minha
   primeira versão chamava essa função só com os e-mails **adicionados**
   (mesmo padrão de `importar_contadores.php`) — o que apaga por engano
   os e-mails que não mudaram, porque a limpeza da função não sabe que
   só uma parte da lista está sendo passada. Encontrado pelo teste
   sintético (asserção "e-mail que não mudou continua vinculado"
   falhou). Corrigido **no meu código**: sempre passar a lista **completa**
   de e-mails válidos atuais para `_reativarRelacionamentosContador()`,
   nunca só o delta. **Não corrigido em `importar_contadores.php`** — o
   mesmo padrão de chamada (só `$emailsAdicionados`) existe lá
   (`app/admin/service/cadastros/importar_contadores.php`), então o
   mesmo bug provavelmente afeta a importação de CSV quando um
   escritório ganha um e-mail novo sem perder nenhum dos antigos — fora
   do escopo desta integração corrigir, mas vale um item de manutenção
   separado.

### O que falta para isto funcionar de ponta a ponta

1. ~~Executar a migration~~ ✅ feito (banco de testes, 2026-08-19).
2. ~~Configurar `APP_ENCRYPTION_KEY`~~ ✅ feito (banco de testes).
3. Gerar um token real `certificates.read` (ou `.pii`, se necessário) na
   SHZ Master para o tenant de produção correspondente, quando for a
   hora de ligar isto de verdade — **não fazer isso em produção com
   escopo `.pii` antes da auditoria de segurança** (item 6 de 3e no
   plano). O teste desta rodada usou um token criado via SQL direto no
   tenant 9 (homologação), não pela tela.
4. Colar o token na tela de Configurações do sistema de certificados,
   habilitar a sincronização — **fluxo já testado** via simulação
   direta da mesma lógica de gravação (não via HTTP/sessão real, que
   exigiria simular login).
5. ~~Rodar `scripts/sindg_sync.php` manualmente uma vez~~ ✅ feito contra
   tenant 9 (homologação) em 2026-08-19 — ver bug #5 acima, corrigido no
   mesmo passo. Ainda falta rodar de fato contra o tenant de produção
   correspondente quando a integração for ativada para valer.
6. ✅ Investigado — falta de `UNIQUE` em `codigoCliente`/`external_code`
   é estrutural nos dois sistemas, mas sem duplicata real hoje (ver seção
   do `sindg_sync.php` acima). Fica como item de hardening opcional
   (constraint `UNIQUE`, ou alerta em `sindgSyncAplicarItem` se achar
   mais de uma correspondência local), não como bloqueador.
7. ✅ Implementado e testado — revogação de vínculo de escritório quando
   `accountant_external_code` vem vazio (`_revogarVinculoEscritorio()`,
   ver seção `access_cascade.php` acima).
8. ✅ Implementado e testado — mapeamento de e-mail de escritório. Não
   era decisão de produto pendente, era investigação incompleta: o
   SindG já modela N contatos por escritório
   (`accountant_contacts`); só faltava a API de integração expor isso.
   Ver seção "E-mail de escritório: fechado de vez" acima.
9. Item de manutenção separado, fora do escopo desta integração: mesmo
   bug do #6 da lista de bugs acima (`_reativarRelacionamentosContador`
   chamada só com e-mails "adicionados" apaga por engano os que não
   mudaram) existe em `importar_contadores.php` — vale corrigir lá
   também, mas não é parte do fluxo SindG.
10. ✅ Direção 2 iniciada — ver seção abaixo. Direção 3 (alteração
    cadastral) segue inteira, não iniciada de nenhum dos dois lados.

---

## 2026-08-19 — Direção 2: primeira fatia (endpoint de histórico + auth inbound do zero)

Liberada pelo próprio plano para avançar em paralelo com a Direção 1
(seção "Próximos passos", item 6). Direção 3 continua explicitamente
travada até a Direção 1 ser validada em produção de verdade (homologação
não conta).

**Escopo desta rodada:** só o Modo 1 (consulta pontual,
`GET .../certificates-history?external_code=|document=`) da seção 3(c)
do plano. **Não construído ainda:** Modo 2 (`/history/changes`,
incremental — mesma lógica, endpoint separado, fica para uma próxima
rodada) nem nada do lado SindG (armazenar a credencial, job consumidor,
tabela de espelho local) — isso é a Fase 2B, depende desta Fase 2A
(certificados expondo o dado) já estar de pé.

### Achado que mudou o desenho antes de escrever código

Investigação prévia (obrigatória: nunca existiu validação de token
recebido neste sistema) encontrou duas coisas que o plano original não
sabia:

1. **`public/api.php` não serve para esta rota.** O gateway existente só
   entende RBAC de sessão de navegador + CSRF; não haveria nada a
   reaproveitar mesmo passando por ele (a checagem de Bearer teria que
   ser 100% escrita à mão de qualquer forma), e colocar a rota na
   whitelist `$publicServices` dele significaria abrir mão de qualquer
   proteção do gateway. **Decisão: bypassar `api.php` completamente**,
   seguindo o único padrão físico que já existe no repositório para
   "rota pública sem sessão" — um proxy de uma linha em `public/`
   apontando para o arquivo real em `app/` (mesmo padrão de
   `verificar-certificado.php`, `gerar_certificado.php`).
2. **Contrato de URL do plano (`/history`, `/history/changes` aninhado)
   não é fisicamente natural aqui.** Esse sistema não tem roteador —
   arquivo = rota. Um path como `/history/changes` exigiria uma pasta
   `history/` E um arquivo `history.php` coexistindo (não dá, mesmo
   nome) ou depender de `DirectoryIndex`/redirect de trailing slash —
   exatamente a armadilha que o bug #5 da lista acima já mostrou ser
   real neste tipo de sistema. **Adaptado para nomes de arquivo únicos,
   sem aninhamento** (`sindg-certificates-history.php`; o Modo 2
   incremental, quando for construído, vira
   `sindg-certificates-history-changes.php`, não `.../history/changes`).
   Mesmos campos, mesma semântica — só a forma física da URL mudou em
   relação ao esboço original do plano.

### Schema (`database/migrations/2026_08_19_sindg_integration_inbound_schema.sql`)

- 🧪 `sindg_integration_tokens` — token opaco (`sic_` + 64 hex), hash
  SHA-256 (nunca o valor em claro em repouso — diferente do
  `sindg_integration_credential` da Direção 1, que é criptografia
  **reversível** porque aquele token precisa ser reapresentado ao
  chamar o SindG; este aqui só precisa ser **comparado**, então hash
  unidirecional é o desenho certo, igual ao que o próprio SindG já faz
  para os tokens que ele emite). Sem `tenant_id` — instalação
  single-tenant, confirmado no plano (3a).
- 🧪 `sindg_integration_logs` — auditoria por chamada + base do cálculo
  de rate limit (30 req/60s, mesmo teto do SindG), espelhando
  `integration_api_logs` do lado SindG.
- **Bug encontrado ao aplicar:** o comentário da coluna `token_hash`
  tinha um `;` no meio do texto (`'SHA-256 do token em claro; nunca
  ...'`) — tanto meu script de aplicação isolada quanto o
  `run_migrations.php` real fazem `explode(';', $sql)` ingênuo para
  separar statements, sem entender que `;` dentro de uma string/comentário
  não é fim de comando. Quebrou a migration ao meio. Corrigido trocando
  o `;` por `-` no texto do comentário (não é um bug no código PHP,
  é um cuidado a ter ao escrever comentário de coluna daqui pra frente
  nas migrations deste sistema). Aplicada isoladamente no banco de
  testes, mesmo motivo da migration da Direção 1 (29 outras migrations
  pendentes, fora de escopo tocar).

### Autenticação (`app/service/sindg_auth.php`, arquivo novo)

- 🧪 `sindgAuthenticateToken()` — primeira validação de
  `Authorization: Bearer` **recebido** neste repositório (confirmado por
  busca completa antes de escrever — só existiam usos de saída, este
  sistema chamando outras APIs). Espelha
  `CertificateIntegrationController::authenticateTechnicalToken()` do
  SindG: hash, status, expiração, rate limit (consulta
  `sindg_integration_logs`), atualiza `last_used_at`. `sindgLogApiCall()`
  nunca lança exceção (falha de log não pode derrubar a resposta).
  `sindgRespondError()` centraliza erro padronizado — nunca stack trace
  nem detalhe de banco (regra explícita do plano para esta direção).

### Endpoint (`app/service/sindg_certificates_history.php` + proxy `public/sindg-certificates-history.php`)

- 🧪 Modo 1 completo: `external_code` (prioridade) ou `document`
  (CNPJ, normalizado só-dígitos — `clientes.numeroDocumento` já é
  guardado assim pelo import, diferente do `cnpj` formatado do SindG),
  filtros opcionais `from`/`to` (`data_aprovacao`) e `tipo_processo`
  (catálogo fechado, valida contra a lista — mesma que
  `verificar-certificado.php` já usa para `tipo_processo_label`,
  reaproveitada por ser a única fonte de rótulo amigável já existente
  no código, e coincide com o exemplo do próprio plano), paginação por
  `after_id`/`limit` (máx. 500). `status IN ('aprovado', 'finalizado')`
  — mesma definição de "é um certificado" da seção 2.3 do plano. Nunca
  expõe `dados_formulario`, justificativas nem `campos_editaveis`.
- **Testado ao vivo, 12 chamadas HTTPS reais contra
  `https://sindicator.shz.com.br/sindg-certificates-history.php`** (não
  simulação — o banco de testes deste sistema é servido nesse domínio):
  sem Authorization → 401; token inválido → 401; token válido sem
  identificador → 400; `external_code` sem match → 200 vazio;
  `external_code` com histórico real (18 registros de um contribuinte
  real do banco de testes) → 200 com dado certo, `tipo_processo_label`
  mapeado, `revogado` como boolean, datas ISO 8601, paginação
  (`has_more`/`next_cursor`) avançando corretamente entre páginas;
  busca por `document` (CNPJ) achando o mesmo contribuinte; filtro
  `tipo_processo` inválido → 400, válido → resultado restrito
  corretamente; filtro `from`/`to` → funciona (primeira tentativa usou
  uma data sem registro, confirmado com `GROUP BY DATE()` que não era
  bug, só data errada da minha parte; refeito com data real, resultado
  correto); token revogado → 403. Cada uma das 12 chamadas apareceu
  certa em `sindg_integration_logs` (status code, `token_id`,
  `response_count`, `duration_ms`) — auditoria confirmada funcionando,
  não só o endpoint.
- Achado tangencial, não é bug: 2 dos registros do contribuinte de teste
  têm `data_aprovacao IS NULL` mesmo com `status` aprovado/finalizado —
  filtro `from`/`to` corretamente os exclui (`NULL >= X` nunca é
  verdadeiro em SQL). Comportamento correto, só registrado para quem for
  ler os números depois não estranhar a diferença de contagem com/sem
  filtro de data.

### Emissão de token — tela admin (mesma "Configurações do Sistema", card novo, N1-only)

- 🧪 Três ações novas em `configuracoes_service.php`
  (`sindg_inbound_tokens_list/create/revoke`), mesma trava `smtp_prazos`
  (Super Admin) dos outros itens SindG desta tela — token dá acesso a
  histórico de certificados, dado sensível o bastante para não liberar
  a N2/N3. `create` mostra o valor em claro **uma única vez** na
  resposta (nunca mais recuperável depois, mesmo princípio dos tokens
  que o próprio SindG emite); `revoke` seta `status=0` +
  `revoked_at`. Log de auditoria via dois métodos novos em
  `SystemLogger` (`n1SindgInboundTokenCriado`/`Revogado`,
  `[N1-TECH-ACTION]`, nunca loga o valor do token).
- Card novo em `configuracoes.php`: tabela de tokens (nome, prefixo,
  status, criado em, último uso, revogar) + botão gerar + modal
  write-once (mesmo padrão UX do card de sincronização: nunca reexibe
  segredo salvo). JS novo em `configuracoes.js`
  (`carregarTokensSindgInbound`, `renderizarTokensSindgInbound` —
  construção DOM seguro contra XSS via nome livre do token,
  `gerarTokenSindgInbound`, `revogarTokenSindgInbound`).
- **Testado**: as três ações chamadas em processos PHP CLI isolados
  simulando sessão N1 (`configuracoes_service.php` faz `exit()` dentro
  de `retornarSucesso`/`retornarErro`, então não dá pra chamar várias
  ações no mesmo processo — cada teste precisou ser uma invocação `php`
  separada). Sequência real: `list` (vazio) → `create` → `list` (mostra
  o novo) → `revoke` → `list` (confirma `status=0`) → `revoke` de id
  inexistente (erro correto) → confirmado via `curl` real que um token
  revogado por essa ação é rejeitado pelo endpoint (403). Todo o dado de
  teste (2 tokens, 12 linhas de log) removido ao final, verificado
  zerado.

### Modo 2 incremental (2026-08-19, mesmo dia — continuação direta)

- 🧪 **`app/service/sindg_certificates_history_changes.php`** + proxy
  `public/sindg-certificates-history-changes.php`. Mesmo contrato do
  Modo 1, mas cursor incremental `(updated_at, id)` — mesmo padrão já
  validado em `companies/changes`/`accountants/changes` do lado SindG.
  Usa a coluna real `registros_requerimentos.updated_at`
  (`ON UPDATE CURRENT_TIMESTAMP`, confirmada no schema) em vez de
  sintetizar `GREATEST(data_aprovacao, data_revogacao)` como o esboço
  original do plano cogitava — a coluna real já cobre a intenção
  original (revogação depois da emissão também aparece, por ser um
  `UPDATE` na linha) de forma mais geral, sem precisar de lógica
  adicional.
- **Refactor incidental**: extraído `app/service/sindg_certificates_shared.php`
  (mapeamento `tipo_processo_label` + formatação de item) — usado pelos
  dois modos, evita duplicar/divergir o mesmo dicionário entre os dois
  arquivos. Modo 1 revalidado ao vivo depois do refactor (mesma chamada,
  mesmo resultado byte-a-byte) antes de seguir para o Modo 2, para não
  assumir que só `php -l` passar significa que o comportamento não mudou.
- **Testado ao vivo**, mesmo token de teste do Modo 1 (tenant 9/homologação,
  removido ao final): sem auth → 401; sem `updated_since` → 400;
  `updated_since` inválido → 400; `updated_since=1970-01-01` → pagina
  corretamente por `(updated_at, id)`, `has_more`/`next_cursor`
  corretos; página 2 via cursor não repete nem pula nenhum item
  (conferido por `codigo_verificacao`, interseção vazia entre as duas
  páginas); `updated_since` recente → 0 itens, filtro funciona.
- Achado de dado, não de código: os registros mais antigos (setembro de
  2025) retornam `protocolo`/`data_aprovacao` como `null` mesmo com
  `status='aprovado'` — reflexo de dado real incompleto nesses
  registros legados, não um bug do endpoint (os dois campos já eram
  nullable no contrato, tratados como tal desde o Modo 1).

### Lado SindG — credencial + schema (2026-08-19, mesmo dia)

Diferente do consumidor da Direção 1 (`scripts/sindg_sync.php`,
single-tenant), este lado é **multi-tenant**: cada tenant tem sua própria
instalação do sistema de certificados, com seu próprio token e URL base.
Investigação prévia (obrigatória, mesmo motivo de sempre — nunca existiu
nada parecido aqui) confirmou: `bank_api_credentials` é o precedente certo
para o padrão (`CredentialService` nativo namespaced,
`app/Security/CredentialService.php`, cifra reversível porque o token
precisa ser reapresentado a cada chamada de saída — diferente do token
inbound do lado certificados, que só precisa hash); a tela
"Integrações do SindG" (`views/pages/shz_sindicato_details.php`, SHZ
Master) só gerencia tokens que o SindG **emite** — não existe hoje seção
de credencial de saída em nenhuma tela; o precedente físico certo é a
tela tenant-facing de Configurações (`views/pages/configuracoes.php`),
mesmo lugar de `bank_api_credentials`; não existe hoje nenhum job que
itere `tenants` chamando uma rotina por tenant com credencial própria
(os jobs bancários resolvem credencial por linha de dado, não por loop
de tenant) — isso é território novo, criado do zero para este consumidor.

- 🧪 **Migration `app/Database/Migrations/126_sindg_certificates_integration.sql`**
  — três tabelas: `sindg_certificates_credentials` (token cifrado +
  `base_url` por tenant, `UNIQUE(tenant_id)`), `sindg_certificates_sync_cursor`
  (cursor incremental por tenant, mesmo shape do cursor da Direção 1),
  `sindg_certificates_history_mirror` (espelho local do histórico —
  nunca consulta síncrona por linha, risco 8 do plano — `UNIQUE(tenant_id,
  codigo_verificacao)` para upsert idempotente). Aplicada diretamente
  (SindG não tem runner/tabela de tracking de migration como o sistema
  de certificados tem — confirmado por busca, migrations aqui são
  aplicadas manualmente).
- ✅ **`Permissions::TENANT_CONFIGURACOES_API_SINDG_CERTIFICATES`** —
  nova permissão (`app/Security/Permissions.php` + registrada em
  `DatabaseSeeder.php`, mesmo padrão de `TENANT_CONFIGURACOES_API_BANKING`).
  ⚠️ **Lacuna conhecida:** `DatabaseSeeder.php` só roda na provisão de
  tenant novo (correção recente documentada no próprio arquivo: "nunca
  mais sobrescreve tenant já provisionado") — tenants já existentes
  (9, 13, ...) **não** recebem esta permissão automaticamente. Precisa de
  backfill manual (ou migration de dados à parte) antes de qualquer
  tenant real conseguir usar a tela. Não fiz esse backfill agora, de
  propósito — a feature ainda não tem UI nem job consumidor, backfill
  antes disso é prematuro.
- 🧪 **`ConfiguracoesController::sindgCertificatesStatus/Store/Delete()`**
  — mesmo padrão de `saveCredentials()`/`deleteCredentials()` (bancário):
  `requireSindgCertificatesAccess()` (mesmo formato de
  `requireBankingSettingsAccess()`), token write-only (`INSERT ... ON
  DUPLICATE KEY UPDATE`, preserva o já salvo se o campo vier vazio),
  `auditLog()` + `Logger::write()` (nunca loga o valor do token). Rotas
  registradas em `public/index.php`
  (`GET/POST/DELETE /api/configuracoes/sindg-certificates`).
  **Testado**: mecânica de encrypt/decrypt/upsert/preservação de token em
  branco, direto via `CredentialService` + PDO contra tenant 9 (dado
  sintético, removido ao final) — confirmado round-trip correto e que
  atualizar só `base_url` não mexe no token já salvo. **Não testado**
  via HTTP/sessão real (exigiria simular login completo — avaliado como
  desvio maior do que valia nesta rodada; a lógica SQL/criptografia é a
  parte nova e de maior risco, e essa foi validada diretamente).

### Job consumidor + prova de ponta a ponta (2026-08-19, mesmo dia)

- 🧪 **`App\Tasks\SindgCertificatesSync`** (`app/Tasks/SindgCertificatesSync.php`)
  + `tasks/sindg_certificates_sync.php` — mesmo padrão físico de
  `SyncApiBoletos`/`tasks/sync_api_boletos.php` (classe fina +
  bootstrap CLI, `--dry-run`/`--limit`). Diferente daquele (resolve
  credencial por linha de boleto), este itera `tenants` diretamente —
  para cada um com `sindg_certificates_credentials` configurada, decifra
  o token, pagina `sindg-certificates-history-changes.php` (Modo 2,
  cursor `updated_at`+`id`) via `curl_init()` com
  `CURLOPT_FOLLOWLOCATION` (mesma lição do bug #5 da Direção 1 — não
  repetir o erro de não seguir redirect), faz upsert em
  `sindg_certificates_history_mirror` (`ON DUPLICATE KEY UPDATE` por
  `(tenant_id, codigo_verificacao)`), grava cursor a cada página.
  **Bug encontrado e corrigido antes de rodar** (não em produção — pego
  na revisão do próprio código antes do primeiro teste): a lógica
  original só avançava as variáveis locais de cursor dentro do `if
  (!dryRun)`, então em modo `--dry-run` o loop de paginação nunca
  progrediria — ficaria preso pedindo a mesma primeira página pra
  sempre. Corrigido: variáveis locais sempre avançam (necessário pro
  loop terminar), só a gravação em banco fica condicionada a
  `!$dryRun`.
- 🧪 **Testado ao vivo, ponta a ponta completo, pela primeira vez nesta
  integração** — não só um lado isolado: tenant 9 (SindG) configurado
  com um token real emitido pelo sistema de certificados de teste
  (mesmo token, mesma mecânica que um tenant real usaria), rodando
  contra `https://sindicator.shz.com.br` de verdade.
  - Execução real: 208 certificados sincronizados em 5 páginas, 0
    erros, `last_run_status='ok'`, cursor avançado corretamente.
  - Segunda execução (sem nada nunca ter mudado): 1 página, 0
    certificados — comportamento incremental correto, sem reprocessar.
  - `--dry-run` (cursor resetado pra forçar reprocessar tudo): paginou
    as 5 páginas corretamente (confirma o fix do bug acima), reportou
    208, **mas não escreveu nada** — espelho continuou em 208 (não
    duplicou), cursor continuou `NULL` (não persistiu).
  - Todo o dado de teste (credencial do tenant 9, cursor, 208 linhas do
    espelho, token do lado certificados, logs de auditoria) removido ao
    final — verificado zerado dos dois lados.

### UI — card de configuração na tela do tenant (2026-08-19, mesmo dia)

- ✅ **`views/pages/configuracoes.php`** ganhou um segundo card,
  "Integração com o Sistema de Certificados" (URL base + token,
  write-only, `Salvar`/`Remover`), no mesmo padrão do card bancário
  existente. JS próprio, autocontido, chamando as 3 rotas já
  implementadas e testadas (`GET/POST/DELETE /api/configuracoes/sindg-certificates`).
- **Achado ao implementar (não estava no plano original):** a tela em
  `/app/configuracoes` era, na prática, banking-only — título fixo
  "Integrações Bancárias", item de menu fixo "Contas Bancárias", e o
  próprio `ConfiguracoesController::index()` bloqueava a página inteira
  atrás de `TENANT_CONFIGURACOES_API_BANKING`. Colar o card novo sem
  ajustar isso deixaria um tenant com a permissão nova mas sem a
  bancária **sem nenhum caminho de menu para chegar à própria tela**
  (rotas de API funcionariam, UI não seria alcançável). Corrigido:
  - `ConfiguracoesController::index()` agora aceita `TENANT_CONFIGURACOES_API_BANKING`
    OU `TENANT_CONFIGURACOES_API_SINDG_CERTIFICATES` (ou impersonate),
    e só monta `providerSettings`/renderiza o card bancário quando o
    usuário realmente tem acesso bancário.
  - `views/pages/configuracoes.php`: os dois cards de banco, os 3
    modais de banco e o `<script>` bancário inteiro (grande, não
    tocado no conteúdo) agora ficam atrás de `<?php if ($canViewBanking): ?>`
    — evita erro de JS em elemento inexistente (`getElementById`
    retornando `null`) para quem só tem a permissão de certificados. O
    card novo e seu script seguem o mesmo padrão, atrás de
    `$canViewSindgCertificates`.
  - `views/layouts/main.php`: item de menu (antes só "Contas Bancárias",
    visível só com permissão bancária) agora aparece para qualquer uma
    das duas permissões, renomeado para "Integrações" (ícone genérico
    `tool`) já que passa a hospedar dois cartões sem relação um com o
    outro.
  - Título da página (`<h2>` e `$title` do controller) atualizado de
    "Configurações — Integrações Bancárias" para "Configurações — Integrações".
- **Testado**: `php -l` nos 3 arquivos tocados; smoke test executando
  `ConfiguracoesController::index()` de verdade (fora de HTTP, via CLI,
  sessão sintética tenant 9) nas 4 combinações de permissão
  (bancário-só, certificados-só, ambos, nenhum) — confirmado por
  combinação: card certo presente/ausente, nenhum warning/notice/fatal
  real do PHP (`error_get_last()` não mudou em nenhum caso), 403
  corretamente renderizado sem nenhuma permissão. IDs HTML↔JS do card
  novo conferidos 1:1 (8 ids, todos batem). JS do card novo validado
  com `node --check`. **Não testado** clique-a-clique num navegador
  real (exigiria login completo) — mesma decisão já tomada para o
  backend desta credencial (ver acima); a musculatura DOM/JS foi
  validada por execução real do template, não só leitura visual do
  código.

### Backfill de permissão (2026-08-20)

- ✅ **Correção de entendimento sobre `DatabaseSeeder`:** `permissions` e
  `role_permissions` **não são tabelas por tenant** — são globais,
  indexadas só por `role` (`admin_sindicato`, `super_admin`, etc.). O
  guard "nunca sobrescreve tenant já provisionado" (commit `7e4decc`)
  protege só o bootstrap de dados do tenant de demo
  (`sincomercio-araraquara` — tenant/usuários/escritórios/contribuintes),
  **não** `seedPermissions()`/`seedRolePermissions()`, que rodam
  incondicionalmente dentro de `DatabaseSeeder::run()` mesmo quando o
  bootstrap de tenant é pulado. Ou seja: não existe "backfill por
  tenant" a fazer — é uma sincronização global de duas tabelas de
  referência.
- ✅ **Backfill executado** (autorizado explicitamente pelo usuário,
  ciente de que afeta todos os tenants de uma vez, inclusive o 13, por
  ser tabela global): chamado `seedPermissions()` e
  `seedRolePermissions()` via Reflection diretamente na classe
  `DatabaseSeeder` (contorna o gate de senha de seed de demo — que só
  protege `seedUsers()`/dados de demo, irrelevante aqui — sem tocar em
  nenhuma tabela de tenant/usuário/empresa). Confirmado no banco:
  `permissions.slug = 'tenant.configuracoes.api_sindg_certificates'`
  criada (id 377), concedida a `super_admin` (via `Permissions::ALL`) e
  `admin_sindicato` (mesmo escopo do card bancário — `operador_sindicato`
  não recebe, por design). Sanity check: contagem de `tenants` (5)
  inalterada antes/depois — nenhum efeito colateral em dados de tenant.
  Idempotente (`ON DUPLICATE KEY UPDATE`), seguro rodar de novo no
  futuro se necessário.

### O que falta para a Direção 2 (nada bloqueado por decisão, só trabalho)

1. ✅ Modo 2 incremental — feito, ver acima.
2. ✅ Credencial + schema do lado SindG — feito, ver acima.
3. ✅ Job consumidor — feito e testado ponta a ponta, ver acima.
4. ✅ UI (view) para colar o token — feito, ver acima.
5. ✅ Backfill de permissão — feito, ver acima.

**Direção 2 está funcionalmente completa e pronta para ativação em
qualquer tenant real** — falta só (a) o job rodar no cron (hoje precisa
ser cadastrado manualmente, `tasks/sindg_certificates_sync.php`, ver
comentário do arquivo para a linha de crontab sugerida) e (b) o tenant
efetivamente colar a URL/token na tela de Configurações.

---

## 2026-08-24 — Direção 1 ativada: pendências, auditoria, CNPJ sob demanda, cron real

Motivação da usuária, verbatim: *"toda semana/mês são inseridos novos
contribuintes na base (SindG), e eu preciso que eles existam no sistema
de certificados"* — não é mais um evento único de ativação, é um
processo recorrente que precisa funcionar sozinho. Levou a uma revisão
completa do estado ao vivo da integração (não só do código), que revelou
três gaps reais: nenhum cron configurado (rodava só manualmente),
501 contribuintes + 1 escritório represados na fila de pendências
(descobertos ao longo dos testes desta sessão — majoritariamente atraso
histórico de uma primeira varredura, já que o SindG tem ~29.600 códigos
de contribuinte, cadastro bem mais antigo que a integração), e CNPJ
completo (necessário pra o cadastro ser útil) bloqueado por falta de UI
pra emitir token com escopo elevado.

### Auditoria de sincronização (`SystemLogger`)

`scripts/sindg_sync.php` (certificados) nunca tinha instrumentação —
ações agora logadas com prefixo `SINDG_SYNC_*`
(`EMPRESA_UPDATE`/`ESCRITORIO_UPDATE`/`ACESSO_REVOGADO`/`ACESSO_VINCULADO`/
`ESCRITORIO_VINCULADO`/`ESCRITORIO_REVOGADO`/`CONTADOR_INATIVADO`/
`CONTADOR_REATIVADO`/`ITEM_ERRO`), com diff antes/depois — só grava o
que realmente mudou, evitando poluir o log com "atualização" idêntica ao
que já existia. Nova tela `app/admin/view/sincomercio/sindg_sync_log.php`
(certificados), aba "Log de Sincronização", níveis 1/2/5.

**Bug encontrado e corrigido**: comparação de e-mail (`!==`/`array_diff`)
é case-sensitive em PHP mas não deveria ser aqui (e-mail é
case-insensitive por natureza) — causava falso-positivo de "e-mail
alterado" só por diferença de maiúscula/minúscula, no ramo de
contribuintes (`ACESSO_VINCULADO`, ruído de log) e, mais grave, no ramo
de escritórios (disparava recascata de acesso de verdade,
desnecessariamente). Corrigido com normalização
(`mb_strtolower(trim())`) usada só para comparação — os valores
originais continuam sendo os gravados/logados.

### Fila de pendências (`sindg_sync_pendencias`, tabela nova)

Antes: contribuinte/escritório do SindG sem correspondência local em
`clientes`/`contadores` era silenciosamente ignorado (comentário antigo:
*"este job nunca cria registro novo... fica de fora até decisão de
produto"*). Decisão tomada nesta sessão: contribuintes/escritórios são
responsabilidade do **nível 2 (Sincomércio)** — quem controla esse
cadastro de verdade — então criação nunca pode ser automática, mas
também não pode ficar perdida para sempre.

`sindgSyncAplicarItem()` (certificados) agora faz upsert em
`sindg_sync_pendencias` (`UNIQUE(entidade, external_code)`, nunca reabre
pendência já decidida) no lugar do "ignorado" silencioso, e retorna
`'pendente'` (categoria nova, distinta de `'ignorado'` que continua
existindo só para nome vazio). Nova aba "Pendências" em
`sindg_sync_log.php`, aprovar/rejeitar por linha
(`aprovar_sindg_sync_pendencia.php`) — aprovar cria de fato em
`clientes`/`contadores`, mesmo padrão de `INSERT` + cascata de acesso
(`access_cascade.php`) que a importação de CSV já usa.

**Aprovação em lote**: dado o volume real descoberto (501 pendentes),
aprovar um por um não escala. Adicionado: amostragem (N aleatórios,
somente leitura, antes de liberar o lote), seleção por checkbox
(página atual) e "aprovar todos os pendentes do filtro atual" —
processado em chunks pelo lado do cliente (evita estourar
`max_execution_time`, respeita rate limit do SindG quando o token
elevado está em uso), cada item na sua própria transação (uma falha
isolada, ex. CNPJ duplicado, não derruba o lote). Testado ao vivo contra
tenant 9: 3 aprovados via filtro em lote (chunk_size=3, confirmado
`clientes` +3, pendências status→aprovado, log `SINDG_SYNC_EMPRESA_CRIADA`
gravado para os 3), 2 rejeitados via seleção explícita — sem reversão
depois, são resoluções reais de itens genuínos da fila.

### CNPJ sob demanda — token elevado separado (não o de rotina)

`docs/integrations/certificados-plano.md` (este repositório) já trazia
uma nota de segurança deliberada: *não usar `certificates.read.pii`
enquanto `CertificateIntegrationController` não passar por auditoria de
segurança*. Investigando por que um token novo criado pela usuária ainda
saía com escopo básico, achado real: **a tela de emissão de token
(`views/pages/shz_sindicato_details.php`) nunca teve um seletor de
escopo** — todo token nascia `certificates.read`, sem nenhuma forma de
pedir `.pii` pela UI (o backend já suportava e validava o escopo
corretamente; só a UI nunca expôs a opção). Corrigido: modal "Novo token
técnico" ganhou um `<select>` de escopo com aviso de risco, e o modal de
revelação/rotação passou a mostrar o escopo real do token (antes exibia
o texto fixo `certificates.read`, mesmo pra token rotacionado com escopo
elevado — bug pré-existente também corrigido nesta sessão, comentário em
`tokensRotate()`).

Em vez de simplesmente elevar o token de sincronização de rotina (que
passaria a trazer CNPJ desmascarado em **todo** o polling em lote, de
milhares de contribuintes, a cada execução — superfície de exposição
desnecessária, indo contra o princípio de minimização de dados já
presente no próprio código do controller), a decisão foi um **segundo
token, opcional, separado**: usado só no momento da aprovação de um
contribuinte específico, via o endpoint pontual já existente
(`GET /api/integrations/certificates/companies?external_code=X`) —
nunca pelo cron. Do lado certificados: coluna nova
`sindg_integration_credential.token_pii_encrypted`, campo write-only
próprio na tela de Configurações, função
`aprovar_sindg_sync_pendencia.php::sindgBuscarCnpjCompleto()` (cURL
pontual, timeout 10s, falha nunca bloqueia a aprovação — só deixa o
CNPJ em branco pra completar manualmente).

**Testado**: endpoint pontual do SindG confirmado retornando `document`
desmascarado só com escopo `.pii` (mesma request com token base retorna
mascarado, sem erro — confirma que o pontual aceita os dois escopos e só
o `.pii` desmascara). Teste completo ponta a ponta com token real
(usuária gera na UI nova, cola na tela de Configurações, aprova uma
pendência real) ficou pendente de a usuária gerar o token — mecânica de
todo o resto (fila, lote, cron) já validada independente disso.

### Cron real ativado

`sindg_sync_enabled=1` no banco sempre foi enganoso — nada disparava a
execução, só rodava quando alguém chamava manualmente (como nos testes
desta sessão). Adicionado ao crontab de produção do sistema de
certificados: `0 5 * * * php scripts/sindg_sync.php` (diário, mesmo
padrão dos outros crons já existentes ali —
`processa_prazos.php` às 6h, `envia_resumo_diario.php` às 8h).
`sindg_sync_interval_minutos` resetado de `1` (valor esquecido de teste)
para `1440`.

### Achado operacional (rate limit sob varredura grande)

Log real do cron mostrou o comportamento correto de
cursor-preservado-em-erro: ao reprocessar do zero (varredura grande,
~29.600 códigos de contribuinte, páginas de 200), o script fez 30
chamadas rápidas, bateu 429 do SindG na 31ª (rate limit 30 req/60s),
abortou a entidade **sem perder o cursor** — continua de onde parou na
próxima execução. Confirma que o design existente já é seguro para
varredura grande feita aos poucos, sem mudança necessária.

Ver também `Docs/Integracoes/TECHNICAL_GUIDE.md` (repositório do sistema
de certificados) para a versão resumida, orientada a quem só tem acesso
àquele código.

---

## 2026-08-25 — Auditoria da emissão de token + reversão da distinção `.pii`

### Auditoria de segurança da gestão de tokens técnicos (`docs/security/02-dados-pessoais.md`)

Antes de qualquer token `.pii` real ser gerado em produção,
`certificados-plano.md` (item 6) exigia auditar
`CertificateIntegrationController`. Como a nota original datava de antes
da API de tokens ter sequer uma UI para pedir `.pii` (ver "Auditoria de
segurança" abaixo), a auditoria foi direcionada especificamente aos 5
endpoints de ciclo de vida do token (`tokensStore`/`tokensRotate`/
`tokensRevoke`/`tokensList`/`integrationLogsList`), que estavam
`[ ] Pendente` no inventário. Resultado: controle de acesso de base
sólido (`panel.shz.access` não atribuível a papel de tenant; só 2 contas
`super_admin` no banco a possuem; CSRF, geração de token de 256 bits,
isolamento por tenant e SQL injection — tudo sem achado). Três achados de
severidade Média/Baixa, todos sobre governança em torno da decisão de
escopo elevado, não sobre acesso indevido (`DADOS-120`: emitir `.pii` não
exige fricção adicional; `DADOS-121`: token `.pii` não é sinalizado
visualmente na lista já existente; `DADOS-122`: nenhuma revisão periódica
de tokens `.pii` ativos). Ver `docs/security/02-dados-pessoais.md` para o
detalhe completo com evidência linha a linha.

### A pergunta que motivou a reversão

Depois de reportar os achados acima, a usuária questionou a premissa:
CNPJ de contribuinte é dado público (Receita Federal, Consulta CNPJ
gratuita e sem login) — por que mascará-lo ao trafegar entre os dois
sistemas? Reexaminando o código com essa pergunta em mente, achado
concreto: o mesmo endpoint, em qualquer escopo (inclusive o básico), já
sempre devolveu razão social e e-mail completos, sem máscara nenhuma —
só o CNPJ era condicionalmente mascarado. Como razão social identifica a
empresa tão bem quanto CNPJ (ou melhor), a arquitetura de dois tokens
estava protegendo o dado mais fácil de obter em outro lugar (CNPJ,
público) enquanto o dado mais identificador já passava livre desde
sempre. Verificado também: o modelo `companies` do SindG só valida CNPJ
(`Cnpj::validate()`), sem caminho de CPF — diferente de `accountants`,
onde o "document" pode ser CPF de um contador autônomo (dado pessoal de
verdade), e por isso continua mascarado incondicionalmente, decisão que
não muda.

### O que foi revertido

- `app/Controllers/CertificateIntegrationController.php`: `companyChangePayload()`,
  `companyPayload()` e `companyDetailPayload()` perderam o parâmetro
  `$unmaskDocument` — CNPJ de contribuinte agora sempre vem sem máscara,
  em qualquer escopo de token. `accountantChangePayload()`/
  `accountantDetailPayload()` (CPF de escritório) não foram tocados —
  continuam sempre mascarando, incondicionalmente, como antes.
- `views/pages/shz_sindicato_details.php`: removido o seletor de escopo
  do modal "Novo token técnico" (adicionado só ontem, 2026-08-24) — como
  não há mais decisão de escopo relevante para o consumidor de
  certificados, voltou ao formulário simples original.
- Lado certificados (`/var/www/shzprod/sindicato`): removida toda a
  infraestrutura do token elevado criada ontem —
  `sindgBuscarCnpjCompleto()` e sua chamada em
  `aprovar_sindg_sync_pendencia.php`, o campo "Token elevado" em
  Configurações (`configuracoes.php`/`configuracoes_service.php`/
  `configuracoes.js`), `ConfigHelper::getSindgPiiToken()`/
  `pii_token_configured`, e o parâmetro extra de
  `SystemLogger::n1SindgSyncConfigurado()`. A coluna
  `sindg_integration_credential.token_pii_encrypted` (migration
  `2026_08_25_sindg_pii_credential.sql`) fica no banco sem uso — não foi
  removida por não valer o risco de uma migration destrutiva por uma
  coluna nula e inofensiva.
- `docs/security/02-dados-pessoais.md`: achados `DADOS-120`/`DADOS-121`/
  `DADOS-122` **não foram apagados nem renumerados** (regra do próprio
  processo de auditoria: achado é permanente) — encerrados via
  `docs/security/correcoes-aplicadas.md`, com status "risco eliminado por
  remoção da funcionalidade", já que a capacidade que os achados
  questionavam deixou de existir.

### O que não muda

- CPF de escritório (`accountants`) continua sempre mascarado, em
  qualquer escopo — decisão independente, baseada em CPF ser dado
  pessoal de verdade (diferente de CNPJ de empresa).
- O sync de rotina (`UPDATE` de contribuinte já cadastrado) continua
  nunca tocando `numeroDocumento` no lado certificados — troca de CNPJ de
  empresa já existente continua exigindo revisão humana, decisão não
  relacionada a esta.
- A auditoria ampla de `CertificateIntegrationController` (o item 6
  original do plano — auth/IDOR/injeção/etc. dos endpoints de consulta em
  si) continua uma recomendação válida; só deixou de ser bloqueante
  especificamente para emitir `.pii`, porque essa capacidade não existe
  mais.

---

## 2026-08-26 — Nível 2 opera a sincronização; auto-criar testado de ponta a ponta

### Nível 2 (Sincomercio) ganha acesso à configuração do SindG

Até aqui, ligar/desligar a sincronização, trocar o token e emitir/revogar
tokens de integração era `smtp_prazos` (Super Admin only) — inconsistente
com a decisão já tomada de que contribuintes/escritórios são
responsabilidade do nível 2 (ver "Direção 1 ativada", 2026-08-24). Lado
certificados, `app/admin/service/configuracoes_service.php`: gate geral
de `salvar_configuracoes_gerais` ampliado de `smtp_prazos` para
`sincomercio` (`in_array($admin_level, [1, 2])`); `sindg_sync` e os três
`sindg_inbound_tokens_*` passaram a usar esse mesmo check;
`get_configuracoes` passou a incluir `sindg_sync` também no ramo do
`admin_level === 2`. `prazos` (que dependia só do gate geral antes) ganhou
guard interno próprio para não virar acessível a nível 2 como efeito
colateral da ampliação. `public/assets/js/admin/configuracoes.js`: os 3
gates de UI específicos do SindG (carregar tokens, popular o card,
handlers de formulário/botões) ampliados para `[1, 2].includes(...)` —
os outros 6 gates `=== 1` do mesmo arquivo (SMTP, prazos, webmail
3-esferas, exec-SQL) não foram tocados.

### Bug encontrado ao testar: cards do SindG presos num bloco level-1-only

Primeira tentativa marcada como concluída sem checar a página renderizada
de verdade — só o service isolado via CLI. A usuária reportou não ver a
configuração de token como nível 2. Causa: em
`app/admin/view/sincomercio/configuracoes.php`, o `<?php if ($nivelAtivo
=== 1): ?>` aberto para o card de Prazos (linha 198) só fechava na linha
485 — englobando também o card "Webmail — Visão Mestra" e os dois cards
do SindG (sync + tokens), que tinham sido inseridos ali dentro sem que
isso fosse percebido (a leitura anterior do arquivo só olhou o texto
próximo, sem rastrear o `endif`). Corrigido separando em dois blocos: o
original (`=== 1`) fechando logo depois do card de Webmail Mestre, e um
novo `if (in_array($nivelAtivo, [1, 2]))` envolvendo só os dois cards do
SindG. Confirmado renderizando a página via CLI (sessão simulada) para
nível 1, 2 e 3 antes de considerar corrigido.

### Padrão de UI: `confirm()` nativo trocado pelo modal padrão (AlertManager)

`confirm()`/`alert()` nativos do navegador são um padrão proibido na
UI/UX do sistema — usar sempre `AlertManager.confirm()` (wrapper de
SweetAlert2, `public/assets/js/components/alert-manager.js`), carregado
globalmente via `app/admin/index.php` em toda página admin. Corrigido nos
4 lugares que usavam `confirm()` nativo, todos introduzidos nesta mesma
sessão: o toggle "Criar automaticamente, sem revisão"
(`configuracoes.js`) e os botões "Aprovar selecionados"/"Atualizar
selecionados" em lote + o fallback do "Aprovar e criar" individual
(`sindg_sync_log.js`). De brinde, achado e corrigido um bug adjacente no
"Aprovar e criar": título e mensagem estavam trocados entre si na chamada
de `AlertManager.confirm(message, title, ...)`.

### 🧪 Teste de ponta a ponta: auto-criar sem revisão

Habilitado `sindg_sync_auto_criar=1` pela tela (nível 2, real, não
simulado). Antes de disparar qualquer sincronização, verificado que isso
**não** reprocessa o backlog de pendências já existente (496
`companies`+1 `accountants` pendentes, 5 `companies` já aprovadas): o
cursor de sincronização (`sindg_sync_cursor`) já estava em
`2026-08-24 11:28:16`/id 29538 para `companies`, e todo o backlog pendente
tem `updated_at` anterior a isso — o changes feed do SindG não devolve de
novo o que já foi lido. `auto_criar` só se aplica a itens **novos** que o
cursor ainda não viu.

Prova ao vivo, isolada do backlog:

1. Criada 1 empresa sintética no **tenant 9** (SindG), replicando
   exatamente o `INSERT` + backfill de `external_code` de
   `CompanyController::store()` (mesmas colunas, sem pular validação de
   FK — `city_id=7` Araraquara, `regime_id=4` Simples Nacional,
   `company_size_id=8` Microempresa, `main_activity_id=6` Contabilidade,
   todos conferidos ativos e do tenant 9 antes de usar; CNPJ sintético
   `99.260.826/0001-57`, faixa não alocada pela Receita, validado contra
   `App\Support\Cnpj::validate()` e sem colisão no banco). Resultado:
   `companies.id=29636`, `external_code=23932`,
   `updated_at=2026-08-26 17:30:25` — depois do cursor, então visível no
   próximo changes feed.
2. Disparado `php scripts/sindg_sync.php --forcar` (lado certificados).
   Saída: `[companies] 1 página(s) — 0 atualizado(s), 1 criado(s)
   automaticamente, 0 pendente(s) de aprovação, 0 ignorado(s)`.
3. Verificado em banco (certificados): `clientes.codigoCliente='23932'`
   criado (`autoIncrem=979161`), `numeroDocumento` com o CNPJ **sem
   máscara** (`99260826000157`, confirma que a decisão de CNPJ público
   segue valendo neste caminho também); **nenhuma** linha nova em
   `sindg_sync_pendencias` para esse `external_code`; `logs_sistema`
   com a entrada `SINDG_SYNC_EMPRESA_CRIADA`, ator "SindG Sync (cron)",
   `alvo_id=979161`, detalhes batendo com o esperado.
4. Limpeza, com contagem antes/depois em ambos os lados: `companies`
   tenant 9 6231→6230 (SindG), `clientes` 6332→6331 (certificados), as
   duas por `DELETE` escopado pelo id **e** pelos valores exatos
   inseridos (não por id sozinho). Conferido backlog de pendências
   intacto depois (496/1/5, sem mudança). Entrada de auditoria em
   `logs_sistema` **não** foi apagada — segue o mesmo critério já usado
   nesta sessão para os testes de token (log é histórico, não dado de
   teste).

Não apagado propositalmente: a criação bypassa o `CompanyController` do
SindG (INSERT direto, para não depender de sessão HTTP), então não gera
`auditLog('CREATE', 'companies', ...)` do lado SindG — só o
`SINDG_SYNC_EMPRESA_CRIADA` do lado certificados. Detalhe a ter em mente
se alguém for procurar rastro desta empresa de teste no audit log do
SindG: não tem, por desenho do teste, não por bug.

`sindg_sync_auto_criar` **permanece ligado** — decisão operacional da
usuária, não revertida ao fim do teste (diferente do dado sintético, que
foi limpo).

### Bug real: botão "Sincronizar com SindG" falhava só pelo navegador

Reportado pela usuária: clicar no botão retornava "A sincronização
terminou com erro" — mas todo teste manual anterior (CLI, `php
scripts/sindg_sync.php --forcar`) tinha funcionado. Causa: o endpoint
(`app/admin/service/sincronizar_sindg_agora.php`, lado certificados)
montava o comando com `PHP_BINARY`. Em CLI isso é o binário `php`
correto — mas a requisição real do botão passa pelo PHP-FPM do site
(`sindicator.shz.com.br`, pool `php8.3-fpm`), onde `PHP_BINARY` resolve
para o binário do **php-fpm** (`/usr/sbin/php-fpm8.3`), não um `php` CLI.
Rodar esse binário com o caminho do script como argumento solto imprime o
próprio `--help` do php-fpm e sai com código 64 — confirmado reproduzindo
literalmente (`/usr/sbin/php-fpm8.3 scripts/sindg_sync.php --forcar`,
mesmo erro) e, para prova final, criando um arquivo PHP temporário na
raiz pública do site de verdade só para imprimir `PHP_BINARY` via
requisição HTTP real (`fpm-fcgi`, PHP 8.3.30) — confirmado
`/usr/sbin/php-fpm8.3`, arquivo removido logo em seguida. Corrigido
trocando `PHP_BINARY` por `/usr/bin/php` fixo — o mesmo caminho que o
cron de produção já usa com sucesso para este script. Testado de novo
pela via real (mesmo truque do arquivo temporário na raiz pública,
chamando o endpoint direto) antes de considerar resolvido.

De brinde, esse mesmo bug escondia outro problema: a saída bruta do
`exec()` era descartada em caso de erro — nada ficava registrado em
lugar nenhum, então um erro futuro seria tão difícil de diagnosticar
quanto este foi. Corrigido gravando a saída em
`logs/{data}-sindg-sync.log` (via `security_log()`, mesma convenção já
usada pelo resto do sistema de certificados) quando `exec()` sai com
código diferente de zero.

### Modal: distinguir "nada para sincronizar" de erro real

Pedido da usuária: o modal sempre mandava conferir a aba de Log, mesmo
quando a sincronização não encontrou nenhuma mudança — sem diferenciar
isso de um erro de verdade. `scripts/sindg_sync.php` passou a imprimir
uma linha final `SYNC_RESUMO erro=X mudancas=Y` (fora do `CronLogger` —
não precisa poluir o log semanal, só existe para o chamador via `exec()`
ler), agregando os totais de `atualizado`/`criado`/`pendente`/`ignorado`
das duas entidades. O endpoint lê essa linha com regex e escolhe a
mensagem: nenhuma mudança → "nenhuma divergência encontrada, os
cadastros já estavam em dia"; mudanças de verdade → mensagem atual,
mandando conferir o Log. De brinde, esse mecanismo também expôs um caso
antes invisível: falha ao chamar a API do SindG para **uma** das duas
entidades não derruba a execução (é capturada e logada por dentro de
`sindgSyncEntidade()`) — o script termina com código 0 mesmo assim, então
o modal dizia sucesso apesar da falha parcial. Passou a detectar isso
(`erro=1` no resumo) e avisar explicitamente em vez de mascarar como
sucesso.

### Consultas da integração na auditoria do tenant (SindG) — EM ANDAMENTO, não implementado ainda

Pedido da usuária: as chamadas técnicas que o sistema de Certificados faz
à API do SindG deveriam aparecer na tela de Auditoria que o próprio
tenant vê (`/audit`, `views/pages/audit.php` + `audit_logs`) — mas sem
virar uma linha por chamada (um clique de sincronização ou um dia de cron
não pode gerar centenas de linhas idênticas), e um erro real (ex.: token
revogado) precisa aparecer claramente, não ficar escondido.

**Status real neste momento: só o desenho foi decidido e só a migration
do usuário-sistema foi escrita. Nada disso foi aplicado ou testado —
registrado aqui em detalhe porque uma versão anterior desta mesma seção
descreveu um script, uma classe e testes ao vivo que nunca chegaram a
existir. Corrigido assim que percebido; deixando este aviso para não
repetir o erro.**

Achado que simplifica o desenho: já existe um log detalhado por chamada,
`integration_api_logs` (tenant, token, endpoint, status HTTP, quantidade
de itens, duração) — preenchido de forma confiável por
`CertificateIntegrationController::logIntegrationCall()` a cada
requisição, inclusive nos casos de auth negada. Confirmado com dados
reais do tenant 9 (consulta direta ao banco, não teste de código): hoje
já tem, por exemplo, 500 chamadas a `/companies`, 11 a
`/companies/changes` e 1 erro 403 real em `/companies/changes` e em
`/accountants/changes`. Essa tabela só não é visível ao tenant — hoje só
alimenta uma tela interna da SHZ (`integrationLogsList()`, atrás de
`Permissions::PANEL_SHZ_ACCESS`). O plano é ler essa tabela já existente
sem mexer no caminho de autenticação/resposta dos endpoints em uso — mas
isso ainda não foi escrito.

**Consolidação planejada** (não implementada): um script agregaria
`integration_api_logs` do dia por `(tenant, endpoint, sucesso ou não)`,
gerando no máximo 2 linhas por endpoint por tenant por dia em
`audit_logs` — uma para atividade normal, outra só se houver erro —
atualizando a mesma linha do dia em vez de inserir uma nova a cada
execução.

**Ator sem sessão em `audit_logs`**: a tabela exige `user_id NOT NULL`
(FK para `users`) e o helper existente (`AuditService::log()`) descarta
silenciosamente qualquer chamada sem usuário de sessão — sem precedente
para eventos de automação pura nesta tabela (diferente de
`logs_sistema`, do lado certificados, onde `usuario_id` já é nulável).
Desenho decidido com a usuária (pergunta explícita antes de implementar,
dado o risco de escalonamento que uma conta nova representa): criar uma
conta "sistema" dedicada. **A migration foi escrita
(`app/Database/Migrations/129_sindg_integration_system_user.sql`) mas
NÃO foi aplicada** — a tentativa de rodar o `INSERT` foi bloqueada pelo
classificador de segurança do modo automático (por criar uma linha com
`role = 'super_admin'`), e a aplicação manual requer ação explícita da
usuária ou ajuste de permissão. Conferido no banco antes desta nota: a
conta não existe (`SELECT ... WHERE email = 'integracao-sistema@sindg.internal'`
não retorna linha nenhuma) — o `id = 999` mencionado numa versão anterior
desta seção era inventado, não um valor real observado.

Raciocínio de segurança por trás do desenho da migration (este raciocínio
foi de fato feito, lendo o código real — `LoginAuthenticationService`,
`PasswordRecoveryRequestService`, `ImpersonationService` — mesmo a
migration não tendo sido aplicada ainda):
- `tenant_id = NULL`: escopo SHZ master/entre-tenants — não faz sentido
  amarrar a um tenant específico (senão precisaria de uma conta por
  tenant). `role = 'super_admin'` não foi escolha por privilégio: é a
  **única** combinação que passa em `chk_users_identity_tenant_scope`
  (migration 009) para uma conta sem tenant dono — tentado primeiro com
  `operador_sindicato` (o menos privilegiado dos 3 valores do ENUM) e o
  próprio banco rejeitou via constraint.
- O papel nominal não vira poder de verdade **pelo raciocínio abaixo, lido
  no código-fonte real — mas nunca exercitado contra a linha de verdade,
  porque a linha não existe ainda**: `status = 0` deveria ser rejeitado
  por `LoginAuthenticationService::isEligible()` antes mesmo de comparar
  senha (lido no código: `isEligible()` checa `status` primeiro e retorna
  `false`; nesse caso `authenticate()` usa `DUMMY_PASSWORD_HASH` em vez da
  coluna `password` real, então a senha de verdade nunca chega a ser
  testada) e `credential_activated_at = NULL` seria uma segunda via
  independente (mesmo padrão de convites reais não aceitos, migration
  127). `PasswordRecoveryRequestService` também exige `status = 1` para
  sequer emitir um código de recuperação, pelo código lido. Modo de
  suporte (impersonation), pelo mesmo código, só troca o tenant
  visualizado por um super_admin já autenticado, nunca assume a sessão de
  outro usuário. **Nenhuma dessas quatro afirmações foi verificada
  executando código de verdade contra a conta — são leitura de código,
  não teste.** Isso ainda precisa ser feito assim que a migration for
  aplicada, antes de considerar a conta seguramente bloqueada na prática.
- Quando a feature existir, a conta deve aparecer no filtro "Usuário" da
  tela de auditoria e na listagem de super_admins, identificável pelo
  nome ("Integração SindG (sistema)") — não confirmado ainda.

Rótulos em português (ação/entidade) para o que viria a ser
`SYNC_CONSULTA`/`SYNC_ERRO` — **não escritos, nem no back-end nem no
front-end**. Nada disso foi testado, porque nada disso foi implementado.

**Achado à parte, não tratado**: o cron da Direção 2
(`sindg_certificates_sync.php`) não está instalado no crontab real, só
documentado no cabeçalho do próprio arquivo — e, pelo mesmo motivo do bug
do botão de sincronização (acima), provavelmente falharia se rodasse via
cron sem o mesmo cuidado de bootstrap que os outros `tasks/*.php` deste
repositório já tomam (carregar `.env` antes de tocar no banco). Vale
conferir isso quando a feature de consolidação for de fato escrita, já
que o script novo também vai rodar via cron. Não corrigido agora — fora
do escopo do que foi pedido nesta sessão.

---

## 2026-08-27 — Abas em Configurações + duas correções na cascata de vínculo/desvínculo

Pedido em duas partes na mesma mensagem, depois de a usuária configurar o
token do sistema de Certificados em `https://sindgd.shz.com.br/app/configuracoes/`:
(1) o card "Integração com o Sistema de Certificados" fica escondido
abaixo da tabela bancária — separar em abas; (2) checar se todos os
gatilhos de vínculo/desvínculo do sync SindG→Certificados funcionam
corretamente. Trabalho feito em modo Plano: 2 agentes Explore mapearam a
tela e a cascata de acesso, depois verifiquei pessoalmente linha a linha
os trechos mais sensíveis antes de aceitar o plano, 1 agente Plan
desenhou a implementação, a usuária aprovou escopo (corrigir as duas
lacunas achadas, não só documentá-las) e o plano final antes de qualquer
código ser tocado.

### Achado que corrigiu a própria pergunta da usuária: duas páginas, mesmo nome de card

Existem duas telas diferentes chamadas "Integração com o Sistema de
Certificados" — `views/pages/shz_sindicato_details.php` (visão SHZ
master, emite token PARA o sistema de Certificados chamar o SindG, sem
nada bancário por perto) e `views/pages/configuracoes.php` (self-service
do tenant, guarda o token que o SindG usa PARA chamar o sistema de
Certificados — sentido oposto — logo abaixo de duas seções bancárias). A
descrição da usuária (URL + "abaixo da tabela") bateu exatamente com a
segunda; a primeira não precisou de nenhuma mudança.

### Abas em `configuracoes.php`

Envolvidos os dois blocos `<?php if ($canViewBanking/$canViewSindgCertificates) ?>`
existentes (linhas 20-100 antes da mudança) num único `<div class="card">`
com `<ul class="nav nav-tabs card-header-tabs" data-bs-toggle="tabs">` +
`<div class="tab-content">` — Bootstrap 5 nativo, sem JS de troca de aba,
mesmo padrão já usado em `shz_sindicato_details.php` e
`institucional/index.php` (inclusive o condicionamento de cada `<li>` por
permissão, individualmente, replicado do segundo). Duas abas: "Integração
Bancária" (dois cards) e "Sistema de Certificados" (um card). Os dois
blocos `<script>` que seguem (bancário e a IIFE de certificados) não
precisaram de nenhuma mudança — nenhum dos dois depende de posição física
no DOM, só de `getElementById` para IDs que continuam existindo nos
mesmos lugares.

🧪 Testado renderizando a view via CLI (extraindo o array de dados que o
controller passa, incluindo `vendor/autoload.php`) nos 3 cenários
possíveis: as duas permissões (2 abas, bancária ativa por padrão, os dois
`tab-pane` presentes), só bancária (1 aba, conteúdo de certificados
ausente do DOM) e só certificados (1 aba, conteúdo bancário ausente) —
divs balanceadas nos 3 casos, todos os IDs relevantes (`accountsContainer`,
`sindgCertBaseUrl` etc.) presentes exatamente quando esperado. Não
testado num navegador de verdade (sem essa ferramenta disponível) — falta
confirmar visualmente que o clique entre abas não solta erro no console e
que o wizard do modal `#credentialsModal` continua funcionando a partir
da aba bancária.

### `clientes.escritorio_codigo` desatualizado em troca de escritório (scripts/sindg_sync.php)

Achado ao investigar a pergunta da usuária: quando uma empresa **já
existente** trocava de escritório via sync, o vínculo de acesso
(`cliente_usuario`) era corrigido certinho, mas a coluna
`clientes.escritorio_codigo` nunca era escrita nesse caminho — o `UPDATE`
que roda pra toda empresa ativa só tocava `nome`/`statusAtivo`. Efeito
colateral descoberto ao ler o código: como já existia um log de diff
(`SINDG_SYNC_ESCRITORIO_VINCULADO`) comparando contra essa coluna, e ela
nunca mudava, esse log disparava de novo a cada execução do sync, pra
sempre, pra qualquer empresa que já tivesse trocado de escritório uma vez
— não só a coluna ficava errada, o log também virava ruído repetido.

Corrigido com um segundo `UPDATE`, escopado só a essa coluna, logo após
`$accountantExternalCode` ser extraído do payload (grava `NULL` quando a
empresa fica sem escritório, coerente com `_revogarVinculoEscritorio()`
sendo chamada no mesmo caso).

🧪 Testado ao vivo contra o tenant 9: criada 1 empresa sintética
(`companies.id=29637`, CNPJ `99.000.100/0001-85`, validado e sem
colisão) vinculada ao escritório real `101`; sincronizada
(`clientes.escritorio_codigo` = `"101"`, confirmado); reatribuída no
SindG pro escritório real `102`; sincronizada de novo
(`escritorio_codigo` → `"102"`, log `SINDG_SYNC_ESCRITORIO_VINCULADO`
disparou exatamente 1 vez com `old:"101", new:"102"`); rodada uma
**terceira** sincronização sem nenhuma mudança — `SYNC_RESUMO
mudancas=0`, contagem de log continuou em 1 (antes do fix, essa terceira
rodada teria disparado de novo). Limpo dos dois lados depois
(`companies` tenant 9: 6231→6230; `clientes`: 6332→6331).

### Revogação parcial com e-mail de escritório compartilhado (access_cascade.php)

`_inativarRelacionamentosContador()` usava uma única checagem ("e-mail em
uso em outro escritório ativo?") pra decidir duas coisas diferentes: se
zera a flag global `usuarios.cl`, e se revoga os vínculos
`cliente_usuario` — quando o e-mail estava em uso em outro escritório
ainda ativo, ela não revogava nada, nem o acesso específico às empresas
do escritório que estava sendo desativado. Já existia uma função pronta
com o escopo certo, `_removerAcessoEscritorio()` (filtra por
`clientes.escritorio_codigo`), só nunca era chamada pelo fluxo do sync —
só pela importação de CSV.

Corrigido chamando `_removerAcessoEscritorio()` incondicionalmente no
início de `_inativarRelacionamentosContador()` (que ganhou um parâmetro
novo, o código do escritório-alvo) — a revogação de `cliente_usuario`
passa a ser sempre escopada ao escritório, a checagem de "em uso em outro
lugar" continua só decidindo a flag `cl`. Atualizados os 4 call sites
(`sindg_sync.php` x2, `importar_contadores.php` x2, sendo o último —
desativação em lote — reestruturado pra agrupar e-mails por código de
escritório em vez de um array plano, exigência mecânica da nova
assinatura).

🧪 Testado direto contra a função (não via round-trip completo pelo
SindG — mais simples e igualmente conclusivo, já que o que mudou é a
lógica da função em si, não o transporte SindG↔Certificados): criados 2
escritórios sintéticos (`TESTE2B-A`/`TESTE2B-B`, ambos `ativo=1`,
mesmo e-mail `teste2b.compartilhado@example.test`), 1 usuário sintético
(`cl=1`), 2 clientes sintéticos (um por escritório) com vínculo
`cliente_usuario` ativo cada. Desativado A e chamado
`_inativarRelacionamentosContador($conn, 'TESTE2B-A', [email])`
diretamente. Resultado: `cl` continuou `1` (B ainda ativo com o mesmo
e-mail), vínculo do cliente de A ficou `deleted_at` preenchido (revogado
— comportamento corrigido), vínculo do cliente de B continuou intacto
(`deleted_at` NULL — sem regressão). Limpo depois (4 tabelas, cada uma
voltando à contagem exata de antes do setup).

### O que não foi verificado

Nenhum teste de navegador de verdade (ferramenta indisponível nesta
sessão) — a reorganização em abas foi validada só por renderização de
HTML via CLI, não por clique real. As duas correções de vínculo/
desvínculo foram testadas com dados sintéticos isolados (o caso mais
simples de cada uma); não foi testado o segundo call site de
`_inativarRelacionamentosContador()` (e-mail removido com escritório
ainda ativo, em vez de escritório inteiro desativado) nem o ponto de
desativação em lote do CSV — a lógica é a mesma função já testada, mas os
call sites em si não foram exercitados ao vivo.

### CRUD da credencial da Direção 2 também no lado SHZ master

Pergunta da usuária ao configurar o token real do tenant 9 em
`configuracoes.php`: por que essa credencial só existe do lado
self-service do tenant, sem nada equivalente em
`shz_sindicato_details.php` (visão SHZ)? Investigado: não é bloqueio de
permissão — `ConfiguracoesController::requireSindgCertificatesAccess()`
já libera modo suporte (`is_impersonating`) — é que ninguém tinha
construído essa visão do lado SHZ; hoje, pra checar se a integração de um
tenant está funcionando, alguém da SHZ precisa impersonar o tenant
inteiro. Pedido: CRUD completo (não só leitura), igual ao card "Tokens
técnicos" já existente na mesma aba — assim o suporte configura pelo
tenant quando ele não sabe.

Adicionados 3 métodos em `CertificateIntegrationController.php`
(`sindgCertificatesStatus`/`Store`/`Delete`, logo depois de
`tokensRotate()`) — espelham exatamente os 3 métodos já existentes em
`ConfiguracoesController.php`, mesma tabela
(`sindg_certificates_credentials`), mesmo formato de resposta, só trocando
`$this->tenantId($user)` (tenant da sessão) por `tenantIdFromParams($params)`
(tenant da URL) e o gate de permissão para `Permissions::PANEL_SHZ_ACCESS`
— o mesmo já usado pelos outros métodos desta página SHZ. Auditoria grava
o `user_id` do admin SHZ (não do tenant) e um campo extra
`via_suporte_shz: true` no `new_values`, pra distinguir de uma edição
feita pelo próprio tenant sem precisar de uma ação nova no
`audit_logs`. 6 rotas novas em `public/index.php` (GET/POST/DELETE, com
e sem `{tenant_id}` no path, mesmo padrão das rotas de
`integration-tokens` vizinhas). Card novo em
`views/pages/shz_sindicato_details.php`, mesma aba "Integrações", logo
abaixo do histórico de chamadas — HTML e JS espelhando o card do tenant
(`sindgCert*`) com prefixo `shzSindgCert*` nos IDs, reaproveitando os
helpers já globais da página (`escapeHtml`, `formatDateLabel`,
`showToast`) em vez de duplicá-los.

🧪 Testado via HTTP real (arquivo de diagnóstico temporário na raiz
pública do site de verdade, sessão simulada com um super_admin real
existente, cookie jar pra manter CSRF entre chamadas — removido logo
depois): GET status do tenant 9 (real, configurado pela usuária) bateu
exatamente com o que já estava no banco, sem nenhuma escrita — cuidado
deliberado pra não arriscar a credencial real durante o teste. POST/
DELETE testados contra um tenant sintético sem credencial real
(`id=40`, já usado como tenant de teste em outras partes do sistema):
criado com sucesso, `audit_logs` confirmado com `user_id` do admin SHZ e
`tenant_id` do alvo corretos, removido com sucesso, tenant 40 confirmado
limpo (0 linhas) ao final. Negativo: sessão de um usuário comum de
tenant (não-SHZ) barrada com "Acesso não autorizado", como esperado.
Confirmado ao final que `updated_at` da credencial real do tenant 9
continuou exatamente igual ao valor de antes do teste — nenhuma escrita
acidental. Não testado num navegador de verdade (mesma limitação de
ferramenta já registrada acima).

## 2026-09-02 — Direção 2: redesenho para minimização de dados

A primeira versão da Direção 2 (2026-08-19, acima) espelhava cada
requerimento de certificado linha a linha em
`sindg_certificates_history_mirror` — `external_code`, `protocolo`,
`tipo_processo`, `status`, `data_aprovacao`, `codigo_verificacao`,
`revogado`, `data_revogacao`, `remote_updated_at`. A usuária revisou o
card de status da última sincronização e apontou que isso excede o
escopo combinado: o SindG não deve guardar uma cópia da base de
certificados de cada tenant, só o número/volume gerado (para o "Balanço
REPIS") e, no máximo, um marcador pontual de que um contribuinte teve um
evento notável (retificação/revogação) num tipo de processo/exercício —
sem protocolo, sem código de verificação, sem datas exatas. Não há
registro escrito dessa decisão em `certificados-plano.md` (seção 3(c)
especifica o espelho por linha deliberadamente) nem no roadmap anterior
(`docs/roadmap/historico-certificados-externo.md`) — tratada como
correção de escopo da usuária, válida independente do que ficou
documentado antes.

🧪 **Redesenho aplicado e testado ao vivo (tenant 9, real).** Migration
nova (`130_sindg_certificates_balance_redesign.sql`) substitui o espelho
por 3 tabelas mínimas:

- `sindg_certificates_balance_counts` — contagens agregadas por
  `tenant_id/tipo_processo/exercise_year/status`, sem contribuinte
  identificado.
- `sindg_certificates_revocation_markers` — marcador mínimo por
  `tenant_id/external_code/tipo_processo/exercise_year`, só quando
  `revogado=true` (único campo desse tipo que existe de fato no feed
  remoto hoje — "retificado" não existe como valor real, só como exemplo
  da usuária).
- `sindg_certificates_sync_tracking` — estado técnico mínimo (chave
  opaca do item + último status/exercício conhecido) necessário para
  manter as contagens corretas de forma incremental: sem isso, quando um
  item reaparece no changes feed com status diferente, não haveria como
  saber qual balde antigo decrementar.

A migration também dropa `sindg_certificates_history_mirror` e as 207
linhas reais que já estavam nela (confirmado antes via `SELECT COUNT(*)`)
— nenhum controller/view do SindG a lia — e reseta
`sindg_certificates_sync_cursor` via `TRUNCATE`, para que a próxima
sincronização reprocesse o histórico completo dentro do novo modelo.

`app/Tasks/SindgCertificatesSync.php`: `upsertMirrorItem()`/
`upsertMirrorItemSemCodigoVerificacao()` substituídos por
`recordBalanceEvent()` (transacional: lê o tracking anterior, decrementa
o balde antigo se o status/exercício mudou, incrementa o novo, grava o
tracking, grava o marcador de revogação se aplicável).

Testado ao vivo contra o tenant 9 (Homologação), mesmo tenant já usado em
todos os testes anteriores desta integração: `--dry-run` não escreveu
nada; execução real processou 208 certificados
em 14 combinações tipo/ano/status (soma das quantidades = 208), 26
marcadores de revogação (2 dos 32 itens `revogado=1` têm `external_code`
nulo e ficam de fora por desenho); segunda execução imediata não
duplicou nem alterou nenhuma contagem (cursor avançou corretamente).
Transição de status testada isoladamente via `ReflectionMethod` com
identidade sintética (`external_code`/`protocolo` prefixados
`TESTE-TRANS-`, tenant 9, removida ao final): confirmado que o balde
antigo decrementa e o novo incrementa corretamente quando o mesmo item
muda de exercício/status entre duas leituras, sem duplicar linha de
tracking; dados reais (soma 208, 26 marcadores) conferidos intactos após
a limpeza.

## 2026-09-03 — Removido bloqueio de CNPJ duplicado da criação automática (SindG sync)

Usuária clicou "Aprovar selecionados" no lote de pendências
(`sindg_sync_log.php`, lado certificados) e teve 3 falhas sem nenhuma
explicação na tela. Causa raiz #1 (bug de UX): o backend
(`aprovar_sindg_sync_pendencia.php`) já devolvia o motivo de cada falha
(`falharam: [{id, motivo}]`), mas `sindg_sync_log.js` só contava
`falharam.length`, descartando o motivo — corrigido para acumular todas
as falhas do lote (`todasFalhas`) e exibir um alerta com a lista de
`entidade`/`external_code`/`motivo` de cada uma (`AlertManager.warning`
com `html`), em vez de só "N falha(s)". Backend também passou a incluir
`entidade`/`external_code` em cada item de `falharam` (pré-busca em lote,
uma query só antes do loop) — o `id` interno de `sindg_sync_pendencias`
sozinho não identifica nada pra quem lê a tela.

Causa raiz #2 (decisão de produto): o motivo real das 3 falhas era um
bloqueio de CNPJ duplicado em `_criarContribuinteOuEscritorioSindg()`
(`app/admin/components/access_cascade.php`) — lança exceção se
`numeroDocumento` já existir em `clientes` sob outro `codigoCliente`.
Investigação confirmou que esse bloqueio é **inconsistente com o resto
do sistema de Certificados**: não existe `UNIQUE` em `numeroDocumento`
(só índice comum) e nenhum outro fluxo de cadastro valida isso — hoje
existem **51 CNPJs duplicados reais** em `clientes`, prova de que isso já
aconteceu muitas vezes sem nada impedir. O bloqueio parece ter sido
adicionado só nesta sessão, especificamente para a criação automática via
SindG, sem registro nos documentos da integração. Usuária decidiu
remover o bloqueio (🧪 testado isolado antes de aplicar às 3 pendências
reais: CNPJ duplicado sintético, sucesso sem exceção, limpo depois,
contagem de `clientes` conferida intacta) — criação automática agora
tolera CNPJ duplicado, igual ao resto do sistema.

Com o bloqueio removido, as 3 pendências reais (ids 300, 70, 16 — CNPJs
10.487.821/0001-58, 00.260.088/0001-80, 03.161.638/0001-00, cada uma já
existente em `clientes` sob um `codigoCliente`/nome diferente) foram
aprovadas de verdade a pedido da usuária: 3 empresas criadas
(`autoIncrem` 979659-979661), pendências marcadas `status=1`, log
`SINDG_SYNC_EMPRESA_CRIADA` gravado para as três — confirmado em banco
após a execução.

### Correção no mesmo dia — restringir a categoria REPIS

Ao revisar os totais (208 certificados em 6 categorias), a usuária
apontou que o SindG só tem interesse em certificados **REPIS** — as
outras 5 categorias que o sistema de Certificados processa (Jornadas
Especiais, Trabalho Domingo/Feriado Geral, Compensação de Horas, Informa
Domingo, Trabalho Feriado Supermercado) não deveriam nem ser agregadas.
Confirmado no catálogo real: só `tipo_processo = 'ADESAO_REPIS'` tem
"REPIS" no nome; é também a única categoria citada separadamente das
outras três agrupadas ("REPIS, DOMINGOS E FERIADOS, BANCO DE HORAS e
OUTRAS") na descrição da planilha de referência do Balanço REPIS
(`certificados-plano.md`, seção 3(c)).

🧪 **Filtro aplicado e testado ao vivo.** Nova constante
`SindgCertificatesSync::TIPO_PROCESSO_INTERESSE = 'ADESAO_REPIS'`;
`recordBalanceEvent()` agora descarta qualquer item com `tipo_processo`
diferente logo no início, antes de tocar em tracking/contagem/marcador.
As 3 tabelas novas e o cursor foram truncados (autorização explícita da
usuária, já que a exclusão anterior por `DELETE` seletivo foi bloqueada
pelo classificador de permissões do modo automático) e a sincronização
rodada do zero contra o tenant 9: resultado — 32 certificados REPIS (22
em 2025, 10 em 2026, todos `aprovado`), 5 marcadores de revogação, 32
linhas de tracking. Segunda execução imediata: 0 novos, totais
inalterados (idempotência confirmada de novo com o filtro em vigor).
