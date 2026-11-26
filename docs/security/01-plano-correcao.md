# Plano de correção — Autenticação, identidades e acesso

- Fonte da verdade: `docs/security/01-autenticacao-identidade.md` (AUTH-001 a AUTH-120).
- Branch de trabalho: `fix/security-auth`.
- Revisão: 2026-08-20, após ações imediatas I3/I8 e conclusão testada dos quatro endpoints de criação de usuário, das seis variantes de reset administrativo, do primeiro fator/login, da verificação e do reenvio 2FA, dos dois endpoints públicos de recuperação/conclusão de senha, do início e do encerramento de impersonação, do logout, do provisionamento de tenant, das páginas de autenticação e da troca autenticada de senha.
- Escopo atual: o logout foi migrado de GET para POST autenticado com CSRF, expiração explícita do cookie e redirect pós-POST; a fila de correções de código está concluída e a execução está pausada antes de qualquer ação externa ou decisão de produto pendente.
- Critério de ordem: maior severidade presente no endpoint (`Alto`, depois `Médio`, depois `Baixo`/`Informativo`) e, dentro do nível, maior quantidade de achados. Empates preservam a ordem do relatório.
- Execução: um endpoint por vez; ao final de cada endpoint serão executados testes, atualizados este plano e `docs/security/correcoes-aplicadas.md`, e o trabalho aguardará confirmação antes do próximo endpoint.

## Legenda

- `[C]`: correção de código planejada.
- `[C+I]`: há correção de código, mas a comprovação completa também exige ação/validação de infraestrutura ou produção; a parte externa não será tratada como correção de código.
- `[I]`: exclusivamente infraestrutura/produção; não alterar código e registrar como `Requer ação de infraestrutura`.
- `[C+P]`: existe hardening técnico, mas a parte que altera comportamento/fluxo depende de decisão explícita de produto.
- `[C+P+I]`: reúne as duas dependências anteriores.
- `[ ]`: pendente; somente vira `[x]` após evidência de teste.

Não há, entre AUTH-001 e AUTH-120, achado cujo problema e recomendação sejam integralmente externos ao repositório (`[I]` puro). Há achados mistos `[C+I]`; neles, a alteração de código não encerrará a parcela de produção sem a validação descrita em “Ações de infraestrutura”. Achados próprios do volume `00-infraestrutura-tls.md` não foram importados nem serão corrigidos neste plano.

## Ações preparatórias executadas

- [x] I3 — Contido em staging/dev: a senha padrão encontrada no usuário ativo `id=1`, `super_admin`, foi substituída por segredo aleatório de 192 bits e a verificação posterior confirmou que nenhuma das três senhas históricas é aceita. O `DatabaseSeeder` agora falha fechado salvo com `APP_ENV=development` mais opt-in explícito, recebe três senhas fortes/distintas somente pelo ambiente e rejeita os padrões históricos. Nenhuma conta foi removida. Limite da evidência: não afirma nada sobre bancos/ambientes para os quais esta instalação não possui credencial de leitura.
- [x] I3 — Inventário de referências: a conta real `superadmin@shz.test` não aparece em migrations, tasks, configuração de agentes (`.claude`/`.codex`), CI ou exemplos de ambiente. Permanecem intencionalmente no `DatabaseSeeder` e no documento da feature somente os e-mails sintéticos diferentes `superadmin@sincomercio.test` e `admin@sincomercioararaquara.test`, agora sem senha literal. O `.env` local ignorado pelo Git foi alinhado ao exemplo com desenvolvimento declarado, opt-in/reset desabilitados e segredos de seed vazios.
- [x] I8 — `session.use_strict_mode`: o PHP 8.3-FPM usado pelos vhosts do SindG estava em `0`. A diretiva foi habilitada somente para este document root em `public/.user.ini`, evitando alterar o pool compartilhado por outros sistemas. Teste pelo vhost HTTPS local executado pelo próprio PHP 8.3-FPM retornou valor efetivo `1`; o arquivo diagnóstico temporário foi removido. AUTH-047 agora também trata o retorno falso da rotação; monitoramento e teste de falha real do storage permanecem externos.

## Estratégia de consolidação antes dos endpoints duplicados

### Criação de usuários

O núcleo compartilhado `UserCreationService` foi iniciado no primeiro endpoint, em vez de repetir validação, persistência, licença, convite e auditoria nos controllers. Ele recebe contexto explícito do ator/tenant e conexão injetável, revalida o RBAC no banco, normaliza os campos, serializa a reserva de licença, limita volume, cria senha interna não conhecida, emite token de convite com hash/uso único e TTL configurável por tenant (7 dias por padrão) e produz auditoria correlacionada sem senha. O envio atual é síncrono e, se o SMTP falhar, a identidade é removida por compensação; uma outbox transacional continua planejada para os demais fluxos compartilhados.

Mapeamento e limites de reuso:

- `POST /admin/shz/api/sindicato/{id}/usuarios` e `POST /admin/shz/api/sindicato/usuarios` já chamam o mesmo handler; terão reuso total do caso de uso, variando apenas a origem do parâmetro de tenant e mantendo compatibilidade de rota.
- `POST /api/users` usa o mesmo núcleo, preservando a política do painel tenant, papel permitido e licença; P2 mantém e-mail globalmente único/vínculo exclusivo e P6 interpreta limite ausente/`NULL` como ilimitado.
- `POST /admin/shz/api/users` usa validação, convite e persistência compartilhados com política global (`tenant_id=null`, alvo `super_admin`), confirmação e senha+2FA recentes; somente aprovador independente permanece no roadmap de P4.
- `POST /admin/shz/api/sindicatos` também reutilizará validação/convite, porém não pode delegar a um método que abra ou confirme sua própria transação: tenant, limite, dados iniciais, administrador pendente e outbox precisam permanecer na transação de provisionamento já existente. Esta é a única particularidade que impede reuso integral do caso de uso de criação.
- Os controllers ficarão responsáveis somente por parsing HTTP, autorização específica e tradução do resultado para o payload/status compatível; nenhuma regra de senha, token, licença ou gravação de usuário será duplicada neles.

### Reset administrativo de senha

As seis rotas convergem em três handlers: o par `/api/users[/\{id\}]/reset-password`, o par `/admin/shz/api/users[/\{id\}]/reset-password` e o par `/admin/shz/api/sindicato[/\{id\}]/usuario(s)/.../reset-password`. O `CredentialResetService` foi iniciado no primeiro par SHZ e concentra, na mesma transação, resolução escopada/bloqueada do alvo, convite idempotente aprovado em P1, revogação de tokens/desafios, incremento da versão de credencial/sessão, rate limit e auditoria semântica. A entrega ainda é síncrona e compensada por savepoint em falha SMTP; outbox permanece evolução compartilhada, sem duplicar a lógica nos próximos handlers. A resposta não transporta senha.

Particularidades mantidas fora do núcleo:

- painel tenant: alvo obrigatoriamente no tenant efetivo, nunca `super_admin`, com regras atuais de papel/licença;
- suporte SHZ: alvo vinculado ao tenant indicado, permissão dedicada e confirmação com senha+2FA recentes; matriz/aprovador independente permanecem no roadmap de P4;
- superadmin global: alvo obrigatoriamente global, auditoria sem herdar tenant impersonado, confirmação com senha+2FA recentes e autorreset recusado; dupla aprovação permanece no roadmap de P4;
- aliases por query/path: somente adaptação e compatibilidade HTTP; não haverá segunda implementação;
- o serviço não receberá alvo previamente buscado globalmente pelos controllers: ele fará a busca já escopada dentro da transação para evitar enumeração e TOCTOU.

### Política e revogação compartilhadas

- P1 aprovado: um `UserInvitationService` será usado tanto por criação quanto por reset administrativo, com token de pelo menos 128 bits, hash no banco, finalidade explícita, uso único, expiração curta, substituição/idempotência controlada e entrega direta ao titular por outbox.
- P3 aprovado: o `PasswordPolicyService` e o histórico de hashes foram iniciados no aceite do convite global. O serviço centraliza mínimo de 12 caracteres, força, máximo de 72 bytes, verificação local/privada por lista configurável de hashes comprometidos e bloqueio das cinco senhas recentes; recuperação pública e troca autenticada deverão chamar o mesmo núcleo quando seus endpoints forem tratados.
- A revogação compartilhada usa `credential_version` e a validação foi movida para `Session::start()`, cobrindo toda entrada protegida que inicia a sessão, inclusive a documentação OpenAPI direta; reset, recuperação e troca de senha incrementam a mesma versão e removem desafios 2FA no commit da credencial.

## Ajuste transversal aprovado — ciclo durável do convite

Este ajuste surgiu depois dos endpoints já tratados e não cria, reordena nem encerra novos IDs
AUTH. Ele corrige a premissa compartilhada usada pelas criações e resets:

- [x] `users.credential_activated_at` passa a ser a fonte do estado de onboarding; token pendente,
  usado ou expirado não define se a conta já teve a primeira senha.
- [x] convites novos/reemitidos usam TTL de 1 a 30 dias por tenant, 7 dias por padrão; resets de
  contas já ativadas permanecem com 30 minutos. Alterar a configuração não estende tokens já
  emitidos.
- [x] reenvio de convite pendente sempre rotaciona o bearer e envia novo e-mail; a idempotência
  permanece somente para `administrative_reset` válido de conta já ativada.
- [x] as APIs/listagens derivam `pending_invitation`, `expired_invitation`, `active` e `inactive`,
  e as três telas administrativas mostram “Convite pendente/expirado” até a primeira senha.
- [x] ao aceitar convite, o titular segue direto para um desafio 2FA vinculado à nova versão da
  credencial; não recebe sessão autenticada antes do código nem precisa redigitar a senha.
  Recuperação/reset de conta ativa continua voltando ao login.
- [x] o POST de limites revalida `super_admin` global no banco e aceita somente
  `invitation_ttl_days` inteiro entre 1 e 30.

Teste: passaram `test_security_password_reset_completion.php`,
`test_security_tenant_panel_reset.php`, `test_security_tenant_panel_user_creation.php`,
`test_security_user_creation.php`, `test_security_global_user_creation.php`,
`test_security_tenant_provisioning.php`, `test_security_login_authentication.php`,
`test_security_password_recovery_request.php` e `test_security_two_factor_verification.php`.
A migration 127 foi aplicada no staging/dev. Após validar ausência de login, histórico de senha e
2FA, João Fante (`users.id=492`, tenant 13) foi corrigido individualmente para onboarding e recebeu
novo `user_invitation` pelo serviço normal, com versão 3 e TTL configurado de 4.320 minutos. SMTP e
eventos `USER_INVITATION_STATE_REPAIRED`, `TENANT_CREDENTIAL_RESET_REQUESTED` e
`TENANT_CREDENTIAL_RESET_INVITATION_ISSUED` foram confirmados, sem expor o bearer.

## Análise da causa raiz do XSS e hardening transversal

Há uma camada compartilhada parcial: `Controller::render()` atende 36 chamadas e carrega `views/layouts/main.php`, `public.php` ou `bare.php`. Isso permite centralizar headers de segurança para a maior parte das telas administrativas e públicas. Porém, as telas de autenticação fazem `require` direto e alguns renders de impressão também contornam essa camada; o emissor de headers deverá ficar no front controller/serviço de resposta, não apenas em um layout.

Não existe autoescaping/template engine contextual. As views são PHP cru e o HTML dinâmico é majoritariamente montado por JavaScript inline. A inspeção estrutural encontrou 304 usos de `innerHTML`/`insertAdjacentHTML` em 26 views e funções `escapeHtml` locais em somente 19 views; `views/pages/users.php` e `views/pages/shz_tenants.php`, que participam dos achados documentados, interpolam dados persistidos sem proteção. `views/pages/shz_sindicato_details.php` já escapa seus campos, demonstrando implementação inconsistente. No aviso público, a causa é diferente: `PrivacyNoticeService` sanitiza o template antes de substituir tokens, permitindo que o valor cru do tenant entre depois da sanitização.

Estratégia antes das correções pontuais:

- criar um emissor central de headers HTML com nonce por resposta e CSP aplicável aos layouts e às views diretas; migrar dependências remotas para assets locais e autorizar scripts legítimos por nonce/arquivo, sem `unsafe-inline`;
- CSP planejada: `default-src 'self'`, `script-src 'self'` mais nonce, `object-src 'none'`, `base-uri 'self'`, `frame-ancestors 'none'`, `form-action 'self'` e diretivas específicas mínimas para style/img/connect;
- criar helper JavaScript compartilhado para construção segura de nós/atribuição por `textContent` e escaping contextual quando HTML for realmente necessário; adicionar teste estático/regressão que impeça reintrodução nos consumidores corrigidos;
- corrigir os sinks documentados com DOM seguro, sem codificar valores na API — encoding no backend seria dependente de contexto, corromperia clientes JSON e não protegeria atributos/URLs;
- no conteúdo rico do aviso público, substituir tokens escapados antes da sanitização final e adotar sanitizador HTML robusto com allowlist; a saída continuará explicitamente marcada como HTML confiável somente depois desse pipeline;
- a CSP central será defesa em profundidade para telas ainda não auditadas, mas não será considerada substituta da correção de cada sink. A adoção será testada contra os scripts inline existentes antes de entrar em modo enforcement, pois hoje há 40 blocos inline e 25 inclusões externas nas views.

Resultado no escopo público de autenticação: `/login`, `/senha/recuperar`, `/senha/redefinir` e `/auth/2fa` usam um emissor comum em modo enforcement com `default-src 'none'`, assets locais, sem `unsafe-inline` ou terceiros e `frame-ancestors 'none'`. CSP não é aplicada às respostas JSON, nas quais não protege uma árvore HTML. A confirmação dos headers após PHP-FPM/proxy/CDN/cache permanece em I4. A migração do layout administrativo autenticado, que ainda depende de scripts inline e CDNs, foi separada deste volume para um projeto próprio de CSP transversal.

Inventário, modelo de defesa, critérios do I4 e plano do projeto administrativo: `docs/security/csp-autenticacao-identidades-acesso.md`.

## POST /admin/shz/api/sindicato/{id}/usuarios

- Prioridade: Alto; 8 achados.
- [x] AUTH-020 `[C]` — sink documentado substituído por DOM/`textContent`, com validação server-side e teste de payload de marcação/atributo.
- [x] AUTH-021 `[C]` — ator, papel, permissões, vínculo e tenant são relidos sob transação imediatamente antes da escrita.
- [x] AUTH-022 `[C]` — limite de licença serializado e rate limit durável por ator/tenant, com `429` e `Retry-After`.
- [x] AUTH-023 `[C]` — P1 implementado: a API não cria/devolve senha provisória; envia convite direto de 256 bits, uso único e TTL configurável do tenant (7 dias por padrão).
- [ ] AUTH-024 `[C+I]` — **Corrigido parcialmente**: e-mail é normalizado/validado no cadastro e novamente no transporte, inclusive controles/CRLF; falta I6 no SMTP real de homologação.
- [x] AUTH-025 `[C]` — tenant explícito é persistido/auditado e divergência durante impersonação é recusada.
- [x] AUTH-026 `[C+P]` — P2 consolidado no serviço compartilhado: e-mail normalizado é reservado globalmente sob lock, a constraint global permanece como defesa de corrida e colisões entre tenants/escopo global recebem a mesma resposta sem revelar vínculo.
- [x] AUTH-027 `[C]` — eventos REQUESTED/DENIED/CREATED/FAILED e bypass possuem reason code, contato mascarado e correlação; criação e trilha de sucesso são atômicas.
- Mudança externa: sucesso `201` agora retorna `user` e `invitation_expires_at`, sem `new_password`, e informa que o convite foi enviado; o frontend consumidor foi atualizado para não abrir modal de senha. Em falha de entrega, retorna `503` e nenhuma conta permanece criada.
- Teste: `php tasks/test_security_user_creation.php` passou no staging cobrindo convite/hash/TTL, ausência de senha na API, XSS, validação SMTP, ator inativo, impersonação A/B, duplicidade indistinguível, licença, rate limit persistente, compensação de SMTP e auditoria; lints PHP, sintaxe dos scripts inline e OpenAPI regenerado também passaram. A suíte confirmou cleanup de todas as identidades de teste.

## POST /admin/shz/api/sindicato/usuarios

- Prioridade: Alto; 7 achados.
- [x] AUTH-049 `[C]` — alias coberto pela validação compartilhada e pelos sinks DOM/`textContent`; regressão específica confirmou que o consumidor não insere identidade como HTML.
- [x] AUTH-050 `[C]` — alias delega ao serviço que relê ator, papel, overrides, vínculo e tenant ativo sob transação.
- [x] AUTH-051 `[C]` — mesma reserva serializada de licença e rate limit por ator/tenant, com bypass auditado e `429`/`Retry-After`.
- [ ] AUTH-052 `[C+I]` — **Corrigido parcialmente**: P1 concluído, sem senha na API/DOM, convite direto de 256 bits e campo compartilhado limpo ao fechar; a validação externa I7 permanece registrada.
- [ ] AUTH-053 `[C+I]` — **Corrigido parcialmente**: validação/normalização no serviço e defesa no transporte passaram nos testes; falta I6 no SMTP real de homologação.
- [x] AUTH-054 `[C+P]` — o alias herda a invariável compartilhada de P2: um e-mail identifica uma única conta em todo o sistema, sem associação/transferência entre tenants e com conflito indistinguível.
- [x] AUTH-055 `[C]` — REQUESTED/DENIED/CREATED/FAILED e bypass são correlacionados, mascarados e transacionais/compensados.
- Mudança externa: o formulário agora informa que o titular receberá convite e não abre modal de senha no sucesso; qualquer segredo exibido no modal compartilhado por resets é apagado no evento de fechamento.
- Teste: `php tasks/test_security_user_creation_query_alias.php` passou no staging. Além da suíte integral do serviço, verificou registro exato da rota por query, vínculo ao handler consolidado, URL usada pelo formulário, ausência de `new_password`/abertura do modal no bloco de criação, orientação por convite e limpeza do DOM; sintaxe PHP/JS passou e não restaram identidades de teste.

## POST /admin/shz/api/sindicato/{id}/usuarios/{user_id}/reset-password

- Prioridade: Alto; 6 achados.
- [x] AUTH-028 `[C]` — exige cumulativamente contexto global de `super_admin` e a nova permissão não atribuível `shz.users.reset_password`, relida com overrides atuais no banco.
- [x] AUTH-029 `[C]` — incrementa `credential_version`, invalida sessões em todos os nós pela consulta a cada requisição e remove tokens de recuperação/desafios 2FA; sessões legadas equivalem à versão inicial e não sofrem logout geral na implantação.
- [ ] AUTH-030 `[C+P]` — **Corrigido parcialmente**: ator ativo, papel, permissão e override são revalidados sob lock e a operação exige confirmação explícita mais senha+2FA realizados há no máximo 15 minutos; status atuais de tenant/alvo são lidos e auditados, mas a regra final para contas/tenants inativos permanece no roadmap de P4.
- [ ] AUTH-031 `[C+I]` — **Corrigido parcialmente**: P1 concluído sem senha na API/DOM; contas ainda em onboarding recebem convite de 256 bits, finalidade explícita, hash, uso único e TTL configurável, enquanto contas ativadas recebem reset de 30 minutos. A confirmação externa de cache I7 permanece aberta.
- [x] AUTH-032 `[C+P]` — lock por alvo, convite idempotente, limite durável de 10/15 min por ator e 3/30 min por alvo, confirmação explícita, senha+2FA recentes, `429`/`Retry-After` e compensação em falha foram testados.
- [x] AUTH-033 `[C]` — eventos REQUESTED/DENIED/INVITATION_ISSUED/IDEMPOTENT possuem correlação, reason code, estado observado, resultado de revogação, autenticação recente aplicada e dados mascarados, com sucesso na mesma transação.
- Mudança externa: o corpo agora exige `confirmed=true`; sem autenticação completa nos últimos 15 minutos retorna `428` e a tela explica o motivo, solicita senha+2FA e repete a operação após a validação, sem reduzir ou encerrar a sessão normal de 6 horas. Sucesso `200` continua retornando `user`, `invitation_expires_at` e `already_pending`, nunca `new_password`; excesso retorna `429` e falha de entrega retorna `503` preservando a credencial anterior.
- Teste: `php tasks/test_security_tenant_credential_reset.php` e `php tasks/test_security_tenant_credential_reset_query_alias.php` passaram no staging/dev cobrindo confirmação, autenticação recente válida/expirada, matriz de papel/permissão/override, bloqueio em impersonação, convite/hash/TTL, revogação de sessão/token/2FA, idempotência, rate limit, compensação SMTP, auditoria, frontend e os contratos canônico/alias. Regressões de login, 2FA e impersonação passaram; lints PHP/JS e OpenAPI regenerado passaram.

## POST /api/users/{id}/reset-password

- Prioridade: Alto; 6 achados.
- [x] AUTH-034 `[C]` — o fluxo compartilhado incrementa `credential_version` e remove tokens de recuperação/desafios 2FA na mesma transação; sessões e 2FA pendente validam a versão a cada uso.
- [x] AUTH-035 `[C]` — em impersonação, o tenant selecionado é fronteira obrigatória e a consulta bloqueada exige simultaneamente alvo e tenant, independentemente de permissões globais.
- [ ] AUTH-036 `[C+I]` — **Corrigido parcialmente**: P1 concluído sem senha na API/DOM; onboarding usa convite direto de 256 bits, hash, uso único e TTL configurável, e conta ativada usa reset de 30 minutos. A confirmação externa de cache I7 permanece aberta.
- [x] AUTH-037 `[C+P]` — ator, status, papel, tenant ativo e permissões/overrides atuais são relidos sob lock; confirmação explícita e senha+2FA realizados há no máximo 15 minutos são obrigatórios, e autorreset administrativo orienta para “Meu perfil”.
- [x] AUTH-038 `[C]` — alvo é resolvido diretamente no escopo autorizado; ID inexistente, outro tenant, superadmin e administrador não gerenciável retornam o mesmo `404`/mensagem/reason code, sem busca global exposta.
- [x] AUTH-039 `[C+P]` — lock por alvo, convite idempotente, limites duráveis por ator/alvo, confirmação explícita, senha+2FA recentes, `429`/`Retry-After` e compensação SMTP foram testados.
- Mudança externa: o corpo exige `confirmed=true`; ausência/autorreset recebe `422`, autenticação completa com mais de 15 minutos recebe `428`, e o modal compartilhado explica o impacto, conduz senha+2FA e repete a operação sem reduzir a sessão normal de 6 horas. As telas tenant usam a rota canônica; sucesso, `429` e `503` mantêm o contrato seguro já implantado.
- Teste: `php tasks/test_security_tenant_panel_reset.php` e `php tasks/test_security_tenant_panel_reset_query_alias.php` passaram no staging/dev com dois tenants sintéticos, cobrindo confirmação, autenticação válida/expirada, autorreset, revogação, convite/TTL, autorização/override, tenant inativo, impersonação A/B, enumeração uniforme, idempotência, rate limit, compensação SMTP, componente frontend e auditoria. Regressões do reset de suporte, login, 2FA e impersonação passaram; lints PHP/JS e OpenAPI regenerado passaram.

## POST /api/users/reset-password

- Prioridade: Alto; 6 achados.
- [x] AUTH-088 `[C]` — alias delega ao serviço transacional que incrementa `credential_version` e remove tokens/desafios 2FA; sessões e estados pré-2FA validam a versão atual.
- [x] AUTH-089 `[C]` — o tenant da impersonação é passado como contexto efetivo e exigido junto ao ID na consulta bloqueada, sem bypass por permissão global.
- [ ] AUTH-090 `[C+I]` — **Corrigido parcialmente**: P1 concluído sem senha na API/DOM; onboarding usa convite direto de 256 bits, hash, uso único e TTL configurável, e conta ativada usa reset de 30 minutos. A confirmação externa I7 permanece aberta.
- [x] AUTH-091 `[C+P]` — o alias herda revalidação de ator/tenant/permissão, confirmação explícita, senha+2FA recentes e recusa de autorreset do handler compartilhado.
- [x] AUTH-092 `[C]` — ID da query é resolvido somente dentro do tenant autorizado, e inexistência, tenant divergente, superadmin e papel não gerenciável recebem o mesmo `404`.
- [x] AUTH-093 `[C+P]` — o alias herda lock, idempotência, limites, confirmação, step-up e compensação do handler; o componente compartilhado desabilita o envio enquanto a chamada está em andamento.
- Mudança externa: o alias permanece compatível, agora com `confirmed=true`, `422` e `428` documentados. Os consumidores tenant migraram para a rota canônica e usam a confirmação compartilhada, sem senha no DOM.
- Teste: `php tasks/test_security_tenant_panel_reset_query_alias.php` confirmou registro/contrato do alias e convergência no handler, enquanto as telas usam a rota canônica com o componente compartilhado. A suíte integral repetiu confirmação, step-up, autorreset, revogação, impersonação, enumeração, limites, SMTP e auditoria.

## POST /admin/shz/api/users

- Prioridade: Alto; 6 achados.
- [x] AUTH-094 `[C]` — nome/e-mail são validados no servidor e a listagem compartilhada usa somente nós DOM/`textContent`; payload XSS foi recusado e texto com aspas foi renderizado literalmente.
- [ ] AUTH-095 `[C+P]` — **Corrigido parcialmente**: ator, status, papel, permissões/overrides e contexto não impersonado são relidos sob lock, há limites de 5 por ator e 15 globais/30 minutos, confirmação explícita e senha+2FA recentes; segunda aprovação permanece no roadmap de P4 e notificação independente em I11.
- [x] AUTH-096 `[C]` — senha do operador foi removida; a conta nasce inativa com segredo interno desconhecido, convite de 256 bits/7 dias e só é ativada no aceite sob a política central P3 e histórico recente.
- [ ] AUTH-097 `[C+I]` — **Corrigido parcialmente**: e-mail é normalizado/validado e controles são rejeitados também no transporte SMTP; falta a validação controlada do SMTP real em I6.
- [x] AUTH-098 `[C+P]` — P2 implementado na reserva compartilhada: e-mail é globalmente único, superadmin permanece com `tenant_id=NULL`, colisão inclusive com conta tenant retorna a mensagem genérica e nenhuma associação/transferência é feita.
- [ ] AUTH-099 `[C+I]` — **Corrigido parcialmente**: eventos REQUESTED/DENIED/CREATED/FAILED, entrega e aceite possuem correlação, escopo global, motivo, contato mascarado, `step_up=password_and_two_factor` e instante real da autenticação recente; alerta independente permanece em I11 e aprovador no roadmap de P4.
- Mudança externa: `POST /admin/shz/api/users` exige `confirmed=true`; sem confirmação retorna `422` e autenticação completa com mais de 15 minutos retorna `428`. A tela mostra quem receberá o convite, explica a autoridade sobre todos os sindicatos e conduz senha+2FA sem reduzir as 6 horas do login. O `201` continua retornando conta inativa e expiração, nunca senha.
- Teste: `php tasks/test_security_global_user_creation.php` passou no staging/dev cobrindo confirmação ausente, autenticação 901 segundos antiga, colisão com conta do mesmo escopo e de tenant, XSS, convite/hash/finalidade/emissor, política P3, ativação, histórico, ator inativo, override, impersonação, limites, compensação SMTP, modal master, OpenAPI e auditoria com step-up real. Sequencialmente também passaram `test_security_user_creation.php`, `test_security_user_creation_query_alias.php`, `test_security_tenant_panel_user_creation.php`, `test_security_password_reset_completion.php`, `test_security_login_authentication.php` e `test_security_two_factor_verification.php`; o JavaScript renderizado passou em `node --check`.

## POST /admin/shz/api/sindicato/usuario/reset-password

- Prioridade: Alto; 6 achados.
- [x] AUTH-105 `[C+P]` — contexto global de `super_admin` e permissão dedicada `shz.users.reset_password` são cumulativos e relidos com overrides atuais; o botão só é renderizado quando essa autorização atual existe, e o handler compartilhado exige confirmação e autenticação recente.
- [ ] AUTH-106 `[C+I]` — **Corrigido parcialmente**: versão de credencial é incrementada e tokens/desafios 2FA são removidos atomicamente antes do convite ao titular; falta validar propagação em todos os nós/sessões em I12.
- [ ] AUTH-107 `[C+P]` — **Corrigido parcialmente**: ator/status/papel/permissão, tenant e alvo são relidos sob lock, confirmação e senha+2FA recentes são obrigatórias e os estados observados entram na auditoria; o procedimento final para conta/tenant inativo permanece no roadmap de P4.
- [ ] AUTH-108 `[C+I]` — **Corrigido parcialmente**: P1 concluído sem senha na API/DOM; onboarding usa convite direto de 256 bits, hash, uso único e TTL configurável, e conta ativada usa reset de 30 minutos. A confirmação externa de cache I7 permanece aberta.
- [x] AUTH-109 `[C+P]` — lock por alvo, convite idempotente, limites duráveis, confirmação explícita, senha+2FA recentes, `429`/`Retry-After`, compensação SMTP e botão indisponível durante a chamada foram testados.
- [ ] AUTH-110 `[C+I]` — **Corrigido parcialmente**: eventos semânticos compartilhados possuem correlação, resultado/motivo, contexto de suporte, estados observados, autenticação recente efetiva e dados mascarados; alerta de volume anormal permanece em I12 e aprovador independente no roadmap de P4.
- Mudança externa: o alias preservado no handler compartilhado também exige `confirmed=true` e retorna `428` quando o step-up venceu. A tela usa a rota canônica, abre confirmação de impacto e conduz senha+2FA quando necessário; sucesso `200` continua sem senha, excesso retorna `429` e falha SMTP retorna `503` sem perder a credencial anterior.
- Teste: `php tasks/test_security_tenant_credential_reset_query_alias.php` passou no staging/dev, verificando registro/contrato do alias, convergência no serviço, autorização visual atual e tela na rota canônica com confirmação e step-up. A suíte integral confirmou autenticação recente válida/expirada, revogação, idempotência, rate limit, compensação SMTP e auditoria estruturada; regressões de login, 2FA e impersonação também passaram.

## POST /admin/shz/api/users/{id}/reset-password

- Prioridade: Alto; 5 achados.
- [ ] AUTH-040 `[C+I]` — **Corrigido parcialmente**: versão de credencial, tokens e desafios 2FA são revogados atomicamente e o titular é notificado pelo convite; propagação multinó e aviso independente aos demais responsáveis permanecem em I13.
- [ ] AUTH-041 `[C+P]` — **Corrigido parcialmente**: ator ativo/global, papel e permissão/overrides atuais são relidos sob lock, a operação global é bloqueada durante impersonação, autorreset administrativo é recusado e confirmação mais senha+2FA recentes são obrigatórias; regra final para alvo inativo e segunda aprovação permanecem no roadmap de P4.
- [ ] AUTH-042 `[C+P+I]` — **Corrigido parcialmente**: P1 concluído sem senha na API/DOM; onboarding usa convite direto de 256 bits, hash, uso único e TTL configurável, e conta ativada usa reset de 30 minutos. Aprovação independente permanece no roadmap de P4 e cache efetivo em I7.
- [x] AUTH-043 `[C+P]` — lock por alvo, convite idempotente, limites atômicos, confirmação explícita, senha+2FA recentes, `429`/`Retry-After`, transação, compensação SMTP e bloqueio visual durante a chamada foram testados.
- [ ] AUTH-044 `[C+I]` — **Corrigido parcialmente**: contexto global explícito mantém `tenant_id/effective_tenant_id=NULL`, bloqueia impersonação e registra REQUESTED/DENIED/INVITATION_ISSUED/IDEMPOTENT com resultado, motivo, correlação e autenticação recente efetiva; alerta independente para falha/volume de auditoria permanece em I13.
- Mudança externa: a chamada exige `confirmed=true`; sem confirmação ou em autorreset administrativo retorna `422`, e autenticação completa com mais de 15 minutos retorna `428`. A tela explica a operação sensível, conduz senha+2FA e repete a chamada sem reduzir as 6 horas do login normal. Sucesso `200` retorna `user`, `invitation_expires_at` e `already_pending`, nunca senha; excesso retorna `429` e falha SMTP retorna `503` preservando a credencial anterior.
- Teste: `php tasks/test_security_global_credential_reset.php` passou no staging/dev cobrindo confirmação ausente, autenticação 901 segundos antiga, autorreset, escopo global nulo, alvo `super_admin`, revogação de sessão/token/2FA, convite/hash/TTL, autorização atual, impersonação, override, ator inativo, idempotência, rate limit, compensação SMTP, frontend, OpenAPI e quatro eventos semânticos. Também passaram `test_security_tenant_panel_reset.php`, `test_security_tenant_credential_reset.php`, `test_security_login_authentication.php`, `test_security_two_factor_verification.php` e `test_security_impersonation.php`, além dos lints PHP/JavaScript.

## POST /auth/2fa/verificar

- Prioridade: Alto; 5 achados.
- [ ] AUTH-069 `[C+I]` — **Corrigido parcialmente**: contador atômico no desafio invalida o quinto erro, atraso progressivo e buckets compartilhados limitam usuário/IP/global sem bloqueio permanente; backend multinó e alertas permanecem em I14.
- [x] AUTH-070 `[C]` — desafio e identidade são bloqueados na transação e o consumo repete hash/expiração/uso/limite em `UPDATE` condicional, exigindo exatamente uma linha; corrida real com dois processos autenticou somente um.
- [x] AUTH-071 `[C]` — status, papel permitido, versão de credencial, vínculo/estado do tenant e regra explícita de superadmin são relidos sob lock antes do consumo; inelegibilidade invalida o desafio e retorna resposta genérica.
- [ ] AUTH-072 `[C+I]` — **Corrigido parcialmente**: corpos de rotas `/auth/` não entram mais no log operacional e chaves OTP exatas são mascaradas em profundidade; remoção histórica, leitores e retenção permanecem em I9.
- [ ] AUTH-073 `[C+I]` — **Corrigido parcialmente**: DENIED/BLOCKED/VERIFIED/ELIGIBILITY_DENIED/RATE_LIMITED possuem desafio, contador, motivo, correlação e hash do IP direto, nunca OTP; alertas/retention/acesso permanecem em I14.
- Mudança externa: código inválido mantém `422`; atraso ou limites retornam `429` com `Retry-After`; desafio expirado, consumido, bloqueado ou inelegível retorna `401` genérico e a tela redireciona pelo status, sem depender da mensagem. O sucesso preserva o contrato e redirecionamento existentes.
- Teste: `php tasks/test_security_two_factor_verification.php` passou no staging/dev cobrindo cinco erros agregados entre instâncias, atraso, limite por usuário, corrida com dois processos e um único sucesso, tenant inativado, eventos completos, ausência de OTP em auditoria/logging e frontend por status. Migration 121 aplicada; lints PHP/JavaScript, OpenAPI regenerado e `git diff --check` passaram. As regressões dos resets global, suporte e tenant também passaram removendo desafios com as novas colunas.

## POST /auth/senha/recuperar

- Prioridade: Alto; 5 achados.
- [ ] AUTH-074 `[C+I]` — **Corrigido parcialmente**: link é montado apenas com `APP_BASE_URL` validada como origem HTTPS e o worker rejeita origem divergente; allowlist de Host/SNI e cadeia proxy/WAF permanecem em I10.
- [ ] AUTH-075 `[C+I]` — **Corrigido parcialmente**: limites deslizantes compartilhados por e-mail/IP/global, atraso progressivo, `429`/`Retry-After`, idempotência transacional e outbox criptografada impedem spam/invalidação repetida; após encerrar a resposta FPM, a própria ação dispara um worker dedicado apenas ao item aceito, sem cron e sem acoplamento à mala direta, restando validação operacional em I15.
- [x] AUTH-076 `[C]` — SMTP foi removido da requisição, caminhos elegível/inexistente possuem trabalho local e piso temporal com jitter controlado, e corpo/status continuam uniformes fora do rate limit independente de existência.
- [ ] AUTH-077 `[C+I]` — **Corrigido parcialmente**: landing transfere o bearer para sessão curta após regenerar o ID, redireciona inclusive erros para URL limpa, usa troca vinculada à sessão, `no-referrer`/`no-store`/CSP e nenhum terceiro; redação da primeira query no Apache/coletores e histórico permanecem em I5.
- [ ] AUTH-078 `[C+I]` — **Corrigido parcialmente**: todo resultado normal e falha auditável grava evento anônimo com correlação, HMAC estável de e-mail/IP direto, resultado/motivo e queue ID sem identificadores em claro; alertas, retenção e acesso operacional permanecem em I15.
- Mudança externa: sucesso conserva o `200` e a mensagem genérica; excesso por IP/global retorna `429` com `Retry-After` tratado pela tela. O e-mail passa a ser assíncrono e a abertura do link responde `303` para uma URL sem query antes de renderizar o formulário, sem expor o bearer no DOM; clientes diretos do POST de conclusão preservam compatibilidade temporária com `token`.
- Teste: `php tasks/test_security_password_recovery_request.php` passou no staging/dev cobrindo Host malicioso, origem fixa, criptografia/apagamento do bearer, outbox/retentativas, preservação transacional, idempotência, limite deslizante, `Retry-After`, equivalência temporal, landing limpa, frontend e eventos anônimos. Migration 122 aplicada; lints PHP/JavaScript, OpenAPI e SQL de limpeza passaram. As regressões de criação global/tenant, resets global/suporte/tenant e 2FA também passaram.

## POST /auth/senha/redefinir

- Prioridade: Alto; 5 achados.
- [ ] AUTH-079 `[C+I]` — **Corrigido parcialmente**: a troca incrementa `credential_version`, a inicialização central invalida qualquer sessão antiga, desafios 2FA são removidos e o titular recebe notificação independente pela outbox de autenticação; validação multinó/FPM e supervisão da entrega permanecem em I16.
- [x] AUTH-080 `[C]` — token e identidade são bloqueados, o consumo condicional ocorre antes da escrita e consumo, senha, versão, 2FA, histórico, auditoria e notificação compartilham a transação; corrida com duas senhas teve exatamente um vencedor.
- [x] AUTH-081 `[C]` — finalidade, papel, status, vínculo e tenant ativo são revalidados sob o mesmo lock; convite global pendente possui regra explícita e combinações inelegíveis recebem resposta pública uniforme.
- [x] AUTH-082 `[C]` — a conclusão chama `PasswordPolicyService` aprovado em P3, com 12 caracteres/força, máximo de 72 bytes, lista local de comprometidas e cinco hashes recentes; a tela também mede o limite em bytes.
- [ ] AUTH-083 `[C+I]` — **Corrigido parcialmente**: sucesso, recusa e falha auditável usam evento anônimo durável com correlação, HMAC contextual de identidade/desafio/IP direto, propósito, resultado, motivo e queue ID, sem token/senha; alertas, retenção e acesso operacional permanecem em I16.
- Mudança externa: sucesso mantém `200`, `data.redirect` e `data.invitation_activated`, sem expor o ID interno da fila; contas/tenants inelegíveis recebem o mesmo `422` de link inválido, senhas fora de P3 recebem a mensagem específica e o titular recebe e-mail independente confirmando a alteração.
- Teste: `php tasks/test_security_password_reset_completion.php` passou no staging/dev cobrindo corrida de token com duas senhas, rollback em política, conta/tenant/finalidade inelegíveis, recuperação e convites global/tenant, revogação central de sessão/2FA, histórico, outbox criptografada/entrega/apagamento, auditoria sem segredos e frontend por bytes. Também passaram as regressões de criação global/tenant, solicitação de recuperação, resets global/suporte/tenant e 2FA.

## POST /admin/shz/api/users/reset-password

- Prioridade: Alto; 5 achados.
- [ ] AUTH-100 `[C+I]` — **Corrigido parcialmente**: o alias incrementa `credential_version`, remove tokens/desafios 2FA e entrega convite ao titular no fluxo transacional compartilhado; propagação multinó e aviso independente aos demais responsáveis permanecem em I13.
- [ ] AUTH-101 `[C+P]` — **Corrigido parcialmente**: ator ativo/global, papel, permissão e overrides são relidos sob lock, impersonação e autorreset administrativo são bloqueados e confirmação mais senha+2FA recentes são obrigatórias; regra final para alvo inativo e segunda aprovação permanecem no roadmap de P4.
- [ ] AUTH-102 `[C+I]` — **Corrigido parcialmente**: P1 concluído, sem senha provisória na API/DOM; onboarding usa convite de 256 bits com TTL configurável, e conta ativada usa reset de 30 minutos. A resposta recebe `no-store, private`, restando confirmação efetiva na cadeia PHP-FPM/proxy/CDN em I7.
- [x] AUTH-103 `[C+P]` — lock por alvo, convite idempotente, limites por ator/alvo, confirmação explícita, senha+2FA recentes, `429`/`Retry-After`, transação/compensação e bloqueio visual compartilhado foram testados.
- [ ] AUTH-104 `[C+I]` — **Corrigido parcialmente**: o alias recusa impersonação, mantém `tenant_id/effective_tenant_id=NULL`, registra eventos globais transacionais com resultado/motivo/correlação e autenticação recente efetiva e emite erro operacional se a trilha primária e o fallback falharem; integração de alertas/volume permanece em I13.
- Mudança externa: o alias exige o mesmo corpo `confirmed=true`, devolve `422` sem confirmação/em autorreset e `428` quando senha+2FA precisam ser renovadas. A tela passou a consumir a rota canônica e o componente compartilhado; sucesso `200` continua sem senha e com `no-store`, repetição reaproveita o convite, excesso retorna `429`, falha de entrega retorna `503` e contexto impersonado recebe `403`.
- Teste: `php tasks/test_security_global_credential_reset_query_alias.php` passou no staging/dev, validando registro/query/OpenAPI do alias, `confirmed` obrigatório, respostas `422`/`428`, convergência no serviço, `no-store`, consumidor na rota canônica e componente compartilhado; a suíte integral incluída comprovou confirmação, step-up, autorreset, revogação, convite/hash/TTL, autorização atual, impersonação, idempotência, rate limit, compensação SMTP, escopo global e auditoria sem segredos.

## POST /admin/shz/impersonate

- Prioridade: Alto; 5 achados.
- [ ] AUTH-111 `[C+P+I]` — **Corrigido parcialmente**: além da releitura contínua do ator/permissão, iniciar suporte exige senha+2FA confirmados nos últimos 15 minutos. A tela explica por que a operação sensível pede nova confirmação sem reduzir a sessão normal de 6 horas; validação multinó/monitoramento permanece em I17.
- [ ] AUTH-112 `[C+P]` — **Corrigido parcialmente**: identidade real e tenant efetivo passaram a campos explícitos, com versão, nonce e correlação, e a quick-action chama o mesmo serviço; permissões mínimas e bloqueio abrangente de operações SHZ/cross-tenant permanecem em P5.
- [x] AUTH-113 `[C+P]` — início e `expires_at` formam um TTL absoluto de 60 minutos, não renovável por atividade; cada requisição revalida o prazo e, ao vencer, encerra somente o suporte e restaura o contexto SHZ global.
- [x] AUTH-114 `[C]` — início aninhado é recusado com `409`, o snapshot global é canônico, e nonce/versão impedem aceitar contexto intermediário como original; as duas rotas de início usam a mesma transição.
- [ ] AUTH-115 `[C+P+I]` — **Corrigido parcialmente**: `IMPERSONATE_START` continua obrigatório/transacional e agora registra chamado, finalidade, autenticação recente, início e expiração; aprovador ficou no roadmap por decisão de produto e alertas/retenção permanecem em I17.
- Mudança externa: antes de iniciar suporte, o modal exige chamado e finalidade e explica o acesso completo/temporário. Se senha+2FA tiverem mais de 15 minutos, conduz a confirmação dentro do modal e só então repete a operação. O suporte dura 60 minutos absolutos; o banner informa horário-limite e que a expiração volta ao painel SHZ sem encerrar o login. A API pode retornar `428` com `step_up_required`; sucesso inclui `expires_at`/`ttl_seconds`.
- Teste: `php tasks/test_security_impersonation.php` passou no staging/dev cobrindo autenticação recente válida/vencida, chamado/finalidade, TTL exato, expiração, auditoria, revalidação, nesting, falha fechada e restauração global. `php tasks/test_security_login_authentication.php` e `php tasks/test_security_two_factor_verification.php` passaram cobrindo a senha, limites, entrega/consumo único e elegibilidade reutilizados pelo step-up. Lints PHP/JS, OpenAPI regenerado e `git diff --check` passaram.

## POST /admin/shz/api/sindicatos

- Prioridade: Alto; 5 achados.
- [x] AUTH-116 `[C]` — nomes/subdomínios são validados no servidor, a tabela administrativa passou de interpolação HTML para construção DOM com `textContent`, e o aviso público escapa os tokens antes de uma sanitização DOM por allowlist; a rota pública recebeu CSP e bloqueio de framing próprios.
- [ ] AUTH-117 `[C+P+I]` — **Corrigido parcialmente**: uma permissão SHZ dedicada e não atribuível pela UI passou a ser exigida após releitura bloqueada do ator, papel, status, versão de credencial, grants e overrides; provisionamento durante impersonação é recusado. A criação exige confirmação explícita e senha+2FA confirmados nos últimos 15 minutos, sem reduzir a sessão normal de 6 horas. P6 foi aplicada com limites `NULL` ilimitados; chamado não é exigido pela política atual. Aprovador independente/hierarquia permanecem no roadmap, e a validação multinó requer I18.
- [x] AUTH-118 `[C]` — a senha escolhida pelo operador foi removida; o administrador nasce inativo, recebe convite de uso único de 256 bits/7 dias pela outbox de autenticação e só é ativado ao definir uma senha aprovada pela política P3.
- [ ] AUTH-119 `[C+I]` — **Corrigido parcialmente**: nome/e-mail do administrador usam a validação compartilhada, entradas com CR/LF são recusadas e destinatário/bearer ficam cifrados na outbox até a entrega dedicada; a confirmação no transporte SMTP real permanece em I6.
- [ ] AUTH-120 `[C+I]` — **Corrigido parcialmente**: solicitação, tenant, administrador pendente, convite, defaults e eventos obrigatórios são gravados na mesma transação; falha da auditoria reverte o provisionamento e recusas ganham evento sem segredo. Os eventos registram o step-up real, o instante da autenticação recente e as políticas vigentes de chamado, aprovador e limites. Monitoramento, retenção/imutabilidade, notificação independente e reconciliação operacional permanecem em I18.
- Mudança externa: o request deixa de aceitar `admin_password` e exige `confirmed=true`; sem confirmação retorna `422`, e autenticação completa com mais de 15 minutos retorna `428` para conduzir senha+2FA e repetir a operação. O modal resume tenant, administrador, limites e módulos, explica o impacto e esclarece que a sessão normal de 6 horas não é reduzida. O `201` continua informando `admin_status=pending_activation` e expiração; limites ausentes são mostrados e persistidos como ilimitados. Erros de autorização usam `403`, e indisponibilidade da transação/auditoria usa `500`.
- Teste: `php tasks/test_security_tenant_provisioning.php` passou cobrindo ausência de confirmação (`422`), autenticação recente vencida (`428`), confirmação válida, permissão/revalidação, P6 com limites finitos e `NULL` ilimitado, conta pendente, convite/hash/TTL/outbox cifrada, P3, XSS/CRLF, impersonação, auditoria com step-up/instante/políticas atuais e rollback induzido. Também passaram `test_security_global_user_creation.php`, `test_security_user_creation.php`, `test_security_password_reset_completion.php`, `test_security_impersonation.php`, `test_security_login_authentication.php` e `test_security_two_factor_verification.php`; lint PHP, JavaScript renderizado e OpenAPI regenerado foram verificados.

## GET /senha/redefinir

- Prioridade: Alto; 4 achados.
- [x] AUTH-011 `[C]` — a página não carrega terceiros nem JavaScript inline; o cliente foi movido para asset local e a CSP restringe scripts, estilos, conexões, formulários, base, imagens e framing às fontes mínimas.
- [ ] AUTH-012 `[C+I]` — **Corrigido parcialmente**: a landing transfere o bearer para sessão regenerada por cinco minutos e responde `303` para URL limpa; o DOM recebe somente uma troca aleatória, e `no-store`/`no-referrer` são enviados. Concluir/cancelar invalida o grant; redação da primeira query e logs históricos permanece em I5.
- [ ] AUTH-013 `[C+I]` — **Corrigido parcialmente**: a resposta envia CSP `frame-ancestors 'none'` e `X-Frame-Options: DENY`; a efetividade após PHP-FPM/proxy/CDN/cache permanece em I4.
- [x] AUTH-014 `[C]` — os dois campos estão em `form`, possuem nomes `password`/`password_confirm`, `autocomplete="new-password"`, limites e botão `submit`, preservando colagem/geração por gerenciadores.
- Mudança externa: ao abrir o link, o navegador recebe `303` e fica em `/senha/redefinir/` sem bearer; “Voltar ao login” agora invalida o grant antes de redirecionar. O POST continua recebendo o mesmo JSON pelo cliente local, mas com `exchange` de sessão em vez do token exposto.
- Teste: `php tasks/test_security_password_recovery_request.php` passou cobrindo landing, regeneração, grant/troca, página limpa, cancelamento e estrutura/headers; `php tasks/test_security_password_reset_completion.php` comprovou a conclusão. Regressões de provisionamento e criação global passaram; lint PHP/JavaScript, `diff --check` e resposta HTTP real confirmaram CSP sem `unsafe-inline`, `no-store`, `no-referrer` e bloqueio de framing.

## POST /api/perfil/senha

- Prioridade: Alto; 4 achados.
- [x] AUTH-084 `[C]` — a troca incrementa `credential_version`, expira outboxes/links de recuperação, remove tokens e desafios 2FA na mesma transação, atualiza e regenera a sessão corrente ou a encerra por escolha, e enfileira notificação independente.
- [x] AUTH-085 `[C]` — falhas da senha atual consomem buckets atômicos por usuário, sessão e IP direto em janela de 15 minutos, recebem atraso exponencial e eventos sem senha; na quinta falha, a sessão é destruída e o cliente precisa autenticar/realizar 2FA novamente.
- [x] AUTH-086 `[C]` — usuário, status, papel, tenant ativo/vínculo e versão da credencial são relidos sob lock e comparados à sessão; superadmin global é tratado explicitamente, contexto impersonado é recusado e contexto obsoleto invalida a sessão.
- [x] AUTH-087 `[C]` — request limitado a 4 KiB e senha atual a 1 KiB; a nova senha passa pela política P3 de 12 caracteres, força, máximo de 72 bytes, lista comprometida e cinco hashes recentes, incluindo diferença da atual. Backend e frontend usam os mesmos limites.
- Mudança externa: `429` inclui `Retry-After` e `data.reauthenticate=true`, levando a tela ao login após destruir a sessão suspeita; o sucesso acrescenta `logout_current`/`redirect`, consumidos pela própria tela. Uma opção permite encerrar também a sessão atual, enquanto as demais são sempre revogadas.
- Teste: `php tasks/test_security_own_password_change.php` passou cobrindo versão `1→2`, sessão antiga recusada/nova aceita, tokens/2FA/outbox revogados, notificação cifrada/entregue, histórico, P3, tenant/papel/impersonação, cinco falhas com atrasos e `429`, auditoria sem senha, controller e frontend. Seis suítes compartilhadas de reset, recuperação, 2FA, criação e impersonação passaram; lint PHP/JavaScript e `diff --check` passaram.

## GET /senha/recuperar

- Prioridade: Alto; 3 achados.
- [x] AUTH-008 `[C]` — CSS/JavaScript de terceiros e código inline foram removidos; a página usa somente assets locais versionados e o emissor comum aplica CSP fechada, sem `unsafe-inline` ou origem externa.
- [ ] AUTH-009 `[C+I]` — **Corrigido parcialmente**: a resposta envia CSP `frame-ancestors 'none'`, `form-action 'self'` e `X-Frame-Options: DENY`; a efetividade após PHP-FPM/proxy/CDN/cache permanece em I4.
- [x] AUTH-010 `[C]` — a coleta passou a `form` com `name="email"`, `autocomplete="username"`, `type=email` e submit semântico; após sucesso o valor é zerado e o formulário inteiro é removido do DOM, sem storage.
- Mudança externa: o fluxo e as mensagens genéricas permanecem; o botão agora envia pelo evento `submit`, preserva `429/Retry-After` e, no sucesso, substitui o formulário pela confirmação em vez de apenas ocultá-lo.
- Teste: `php tasks/test_security_password_recovery_form.php` confirmou ausência de CDN/inline, formulário/autofill, CSP/anti-framing, limpeza/remoção do nó e cooldown; as suítes completas de solicitação e conclusão de senha passaram. Requisição HTTP real confirmou `200`, CSP estrita, `no-store`, `no-referrer` e ambos os controles de framing; lints PHP/JavaScript e `diff --check` passaram.

## GET /login

- Prioridade: Alto; 3 achados.
- [x] AUTH-017 `[C]` — a dependência beta no CDN e o código inline foram removidos; a página usa somente CSS/JavaScript locais sob CSP fechada, sem `unsafe-inline` ou origem externa. Como a tela não precisava dos componentes gerais do Tabler, eliminar a dependência foi mais restritivo que copiar o pacote inteiro para o repositório.
- [ ] AUTH-018 `[C+I]` — **Corrigido parcialmente**: o emissor comum adiciona CSP `frame-ancestors 'none'`, `form-action 'self'` e `X-Frame-Options: DENY`; a efetividade após PHP-FPM/proxy/CDN/cache permanece em I4.
- [x] AUTH-019 `[C]` — o formulário deixou de desabilitar autofill e declara `autocomplete="username"`/`current-password`, preservando `type=password` e colagem.
- Mudança externa: o contrato do POST JSON, alternância de visibilidade, mensagens e redirecionamento permanecem; gerenciadores de senha passam a reconhecer corretamente os campos e origens externas deixam de fornecer código para a tela.
- Teste: `php tasks/test_security_login_form.php` confirmou ausência de CDN/inline, assets locais, formulário/autofill, colagem, sink textual, CSP e anti-framing. `php tasks/test_security_two_factor_verification.php` passou como regressão do fluxo autenticado. Requisição HTTP real confirmou `200`, CSP estrita, `no-store`, `no-referrer` e ambos os controles de framing; lints PHP/JavaScript e `diff --check` dos arquivos deste endpoint passaram.

## GET /auth/2fa

- Prioridade: Alto; 2 achados.
- [x] AUTH-015 `[C]` — CSS/JavaScript beta no CDN e código inline foram removidos; a página usa os assets locais `auth_sensitive.css`/`two_factor.js` sob CSP fechada, sem `unsafe-inline` ou origem externa. O Tabler foi eliminado em vez de copiado porque os poucos componentes necessários já são cobertos pelo CSS local.
- [ ] AUTH-016 `[C+I]` — **Corrigido parcialmente**: o emissor comum adiciona CSP `frame-ancestors 'none'`, `form-action 'self'` e `X-Frame-Options: DENY`, inclusive nas respostas de guarda; a efetividade após PHP-FPM/proxy/CDN/cache permanece em I4.
- Mudança externa: verificação, reenvio, cooldown, mensagens e redirecionamentos preservam os mesmos endpoints e contratos; origens externas deixam de fornecer código para a etapa de autenticação e a tela não deve mais ser enquadrável.
- Teste: `php tasks/test_security_two_factor_form.php` confirmou ausência de CDN/inline, assets locais, endpoints, payload, cooldown, saída textual, CSP e anti-framing. `php tasks/test_security_two_factor_verification.php` passou integralmente cobrindo consumo concorrente, elegibilidade, limites e fluxo autenticado. Requisição HTTP real sem sessão pendente confirmou que o `302` de guarda também envia CSP estrita, `no-store`, `no-referrer` e ambos os controles de framing; lints PHP/JavaScript e `diff --check` do endpoint passaram.

## POST /auth/login

- Prioridade: Médio; 7 achados.
- [x] AUTH-001 `[C]` — `LoginAuthenticationService` reserva atomicamente eventos em janela deslizante por e-mail normalizado+IP, IP e global; oito falhas combinadas em 15 minutos são permitidas, a nona recebe `429`/`Retry-After`, atrasos evoluem de 100 a 1200 ms e sucessos retiram apenas sua reserva.
- [x] AUTH-002 `[C]` — toda tentativa estruturalmente válida executa exatamente um `password_verify`; identidades ausentes/inelegíveis usam hash fictício bcrypt de custo 12, com resposta/reason/atraso equivalentes.
- [x] AUTH-003 `[C]` — emissão, reenvio e verificação usam HMAC-SHA-256 com domínio próprio e comparação constante; produção falha fechada sem chave exclusiva, desenvolvimento deriva subchave isolada, e chave anterior pode ser mantida somente durante os dez minutos de rotação.
- [ ] AUTH-004 `[C+I]` — **Corrigido parcialmente**: exige `application/json`, lê no máximo 4097 bytes, rejeita acima de 4 KiB, diferencia JSON inválido, exige strings, e-mail válido com até 180 bytes e senha até 72 bytes; o limite anterior ao PHP no servidor/proxy e sua confirmação real permanecem em I1.
- [ ] AUTH-005 `[C+I]` — **Corrigido parcialmente**: `Session` usa resolução explícita de esquema, torna `Secure` obrigatório em production/staging/homologation e só aceita `X-Forwarded-Proto` de proxy permitido; o `Set-Cookie` real publicado ainda requer I1.
- [ ] AUTH-006 `[C+I]` — **Corrigido parcialmente**: I3 eliminou senhas literais, rotacionou a conta acessível e faz o seeder falhar antes do banco sem desenvolvimento+opt-in+três segredos fortes/distintos; bases não acessíveis a esta instalação ainda precisam da verificação operacional registrada em I3.
- [ ] AUTH-007 `[C+I]` — **Corrigido parcialmente**: o novo `RequestOrigin` usa `REMOTE_ADDR` por padrão, interpreta XFF somente para CIDRs explicitamente confiáveis e registra cadeia recebida separada do IP resolvido; configuração/remoção de headers na borda e evidência de produção permanecem em I2.
- Mudança externa: clientes devem enviar JSON válido até 4 KiB; novos erros possíveis são `400`, `413`, `415` e `429`. A tela de login respeita `Retry-After` com cooldown. Ambientes publicados precisam configurar `AUTH_2FA_HMAC_KEY_CURRENT` no secret manager; o `.env` local permanece em desenvolvimento com derivação segura, `Secure=false` explícito e nenhuma confiança de proxy.
- Teste: `php tasks/test_security_login_authentication.php` passou cobrindo resposta uniforme, hash fictício, oito recusas+nono `429`, progressão, reserva liberada no sucesso, HMAC diferente de SHA simples, rotação, auditoria sem e-mail/OTP, proxy confiável/spoof, cookie publicado, parsing e seeder; confirmou cleanup de fixtures. `php tasks/test_security_two_factor_verification.php` passou com consumo concorrente único dos HMACs. Testes da tela/lints passaram; HTTP real confirmou `415`, `400` e `422`; OpenAPI foi regenerado e `diff --check` do endpoint passou.

## POST /api/users

- Prioridade: Médio; 6 achados.
- [x] AUTH-056 `[C]` — o controller delega ao `UserCreationService`, que relê e bloqueia ator/tenant, recalcula permissões e overrides e valida o tenant efetivo antes da escrita.
- [x] AUTH-057 `[C+P]` — o limite é bloqueado e conferido na mesma transação do `INSERT`; `max_users=NULL` significa ilimitado conforme P6. Se a linha inteira estiver ausente, o serviço a materializa concorrentemente de forma segura com usuários/empresas ilimitados e sem expiração, relê o estado bloqueado e registra `TENANT_LIMITS_DEFAULTED_UNLIMITED` uma única vez.
- [ ] AUTH-058 `[C+I]` — **Corrigido parcialmente**: e-mail é normalizado, limitado e validado, controles são rejeitados também no transporte SMTP; a confirmação contra o SMTP real de homologação permanece em I6.
- [x] AUTH-059 `[C]` — nome/e-mail/papel possuem validação server-side e o operador não envia nem conhece a senha; convite de 256 bits usa o TTL configurável do tenant e leva o titular ao aceite protegido pela política central P3.
- [x] AUTH-060 `[C+P]` — P2 é aplicada pelo núcleo compartilhado: a reserva global sob lock e a constraint impedem que o mesmo e-mail pertença a outro tenant ou ao escopo global; conflito continua indistinguível, limitado e auditado.
- [x] AUTH-061 `[C]` — REQUESTED/CREATED/DENIED/FAILED e bypass de licença possuem ator, tenant, papel, motivo/resultado, correlação e contato mascarado, sem senha/hash.
- Mudança externa: `POST /api/users` não aceita mais `password`; o `201` retorna `data.user` e `data.invitation_expires_at`, e as telas `users` e `institucional` informam que o titular receberá o convite. Excesso retorna `429`/`Retry-After`; falha SMTP retorna `503` e a criação é compensada.
- Teste: `php tasks/test_security_tenant_panel_user_creation.php` passou cobrindo rota/adaptador, ausência de persistência duplicada, fronteira de impersonação, contrato OpenAPI, remoção da senha nos dois consumidores, normalização de limites, validação dupla, resposta uniforme, auditoria e P3. `php tasks/test_security_user_creation.php` passou no staging/dev comprovando `NULL` ilimitado, materialização concorrente de uma única linha ausente, evento sem segredo, duas criações concorrentes permitidas no plano ilimitado e duas recusas concorrentes sem inserção no limite finito, além das regressões de convite, autorização, rate limit, compensação SMTP e XSS. Lints e `git diff --check` foram verificados.

## POST /auth/2fa/reenviar

- Prioridade: Médio; 5 achados.
- [x] AUTH-062 `[C]` — cooldown de 60 segundos e janelas atômicas de 3/15 min por usuário, 15/15 min por IP confiável e 500/10 min global ficam em `security_rate_limits`, independentes do desafio que um novo login substitui; excesso recebe `429`, `Retry-After` e atraso progressivo.
- [x] AUTH-063 `[C]` — usuário/desafio são bloqueados em transação, cada rotação recebe ID novo e o SMTP ocorre sob o lock; duas sessões concorrentes produziram exatamente um desafio/e-mail confirmado, e a perdedora foi limitada sem enviar.
- [x] AUTH-064 `[C]` — existência, status, ativação, papel, versão de credencial, tenant/vínculo e desafio são relidos sob lock; `flow_started_at` limita a pré-autenticação a 30 minutos sem ser renovado pelo OTP, enquanto o handoff de convite conserva sua janela de sessão de 10 minutos. Inelegibilidade invalida o desafio e encerra `pending_2fa`.
- [x] AUTH-065 `[C]` — janelas expiram e reiniciam sem bloqueio permanente; em falha SMTP, savepoint restaura exatamente o desafio anterior, devolve cooldown/cota útil do usuário, conserva contagem IP/global e retorna `503` informando que o código anterior segue válido.
- [ ] AUTH-066 `[C+I]` — **Corrigido parcialmente**: sucesso, limite, inelegibilidade e falha de entrega gravam eventos com usuário/desafio, resultado, motivo, contador, correlação, referência da mensagem e hash do IP, sem e-mail/OTP/hash do código; integração de alertas, retenção e acesso permanece em I14.
- Mudança externa: sucesso `200` inclui `cooldown_seconds=60`; cooldown/limites retornam `429` com `Retry-After`, fluxo revogado/expirado retorna `401` e redireciona ao login, e falha SMTP retorna `503` preservando o código anterior. A tela usa os prazos do servidor e volta a habilitar o botão ao fim da janela.
- Teste: `php tasks/test_security_two_factor_resend.php` passou no staging/dev cobrindo persistência da janela após novo login, cooldown, recuperação após 15 minutos, limites por usuário/IP/global, rotação/ID/flow, duas sessões concorrentes, revalidação, expiração, compensação SMTP/cota, auditoria sem segredo, controller e frontend. Também passaram `test_security_two_factor_verification.php`, `test_security_login_authentication.php`, `test_security_password_reset_completion.php`, `test_security_two_factor_form.php` e `test_security_password_recovery_request.php`; migration 128, lints PHP/JS, OpenAPI e `diff --check` foram validados.

## POST /admin/shz/stop-impersonate

- Prioridade: Médio; 4 achados.
- [x] AUTH-045 `[C]` — a transição relê o ator sob lock e só restaura papel/permissões/versão canônicos; inativação, rebaixamento ou versão divergente encerram o suporte e destroem toda a sessão.
- [x] AUTH-046 `[C]` — o snapshot `impersonation_original` não participa mais da restauração; o estado exige ator/tenant/correlação/nonce e início correspondentes, e o contexto global força `tenant_id=null`, nome de tenant vazio e `features=[]`.
- [ ] AUTH-047 `[C+I]` — **Corrigido parcialmente**: `Session::regenerate()` retorna o resultado real, e a promoção só ocorre após `true`; qualquer falha destrói a sessão e redireciona ao login. `session.use_strict_mode=1` já foi confirmado em I8; monitoramento e simulação de indisponibilidade real do storage permanecem externos.
- [x] AUTH-048 `[C]` — somente `active → stopped` comprovado pelo START correlacionado grava STOP; ausência/replay é idempotente, e o evento inclui correlação, referência não reversível, início/fim/duração, motivo e resultado. Falha do INSERT força logout e aciona buffer append-only com lock, sem impedir a saída.
- Mudança externa: o sucesso normal continua em `200` com redirect ao painel; chamada já encerrada retorna `200` com `already_stopped=true`. Revogação detectada pelo guard central retorna `401`, enquanto falha segura detectada durante a transição retorna `200` com redirect para `/login/`; o consumidor agora encaminha ambos os casos ao login.
- Teste: `php tasks/test_security_impersonation.php` passou no staging/dev cobrindo identidade/permissões canônicas, vínculo global, correlação e duração, ausência do nonce na auditoria, estado ausente e replay sem evento falso, contexto corrompido, ator revogado com logout, falha simulada do INSERT com buffer de emergência, retorno falso sem sessão, rotação real para ID diferente, auto-stop e contrato controller/frontend. As regressões `test_security_login_authentication.php` e `test_security_two_factor_verification.php` também passaram; lints PHP/JS, geração/parse do OpenAPI e `diff --check` foram validados.

## GET /logout → POST /logout

- Prioridade: Baixo; 2 achados.
- [x] AUTH-067 `[C]` — GET foi removido, POST exige usuário atual e token CSRF aceito pelo formulário ou header; o menu usa formulário com campo oculto, CSRF inválido preserva a sessão e o corpo contendo o token não entra no log operacional.
- [x] AUTH-068 `[C]` — a limpeza expira o cookie com nome e `path/domain/Secure/HttpOnly/SameSite` correntes, destrói o estado server-side e registra falhas; `session.use_strict_mode=1` permanece ativo conforme I8.
- Mudança externa: links/navegação GET para `/logout` deixam de funcionar (`404`). O controle compartilhado envia POST e, no sucesso, recebe `303 Location: /login/`; ausência de sessão recebe `302` e CSRF inválido recebe `403` sem logout.
- Teste: `php tasks/test_security_logout.php` passou cobrindo rota/contrato, formulário, CSRF válido/inválido e destruição. `php tasks/test_security_logout_http.php` iniciou servidor efêmero com o front controller real e confirmou `303`, `Set-Cookie` expirado com `Max-Age=0`, `Path=/`, `Secure`, `HttpOnly` e `SameSite=Lax`, remoção do arquivo de sessão, `403` preservando a sessão e GET `404` também sem encerrá-la; processos, logs e sessões temporários foram removidos.

## Ações de infraestrutura/produção

Estas ações não serão implementadas como código da aplicação nem usadas, isoladamente, para marcar o achado como corrigido. Achados mistos permanecerão `Corrigido parcialmente` até haver evidência externa.

- [ ] I1 — AUTH-004 e AUTH-005: configurar limite de corpo no servidor/proxy, confirmar terminação TLS e conferir `Secure`, `HttpOnly` e `SameSite` no `Set-Cookie` real.
- [ ] I2 — AUTH-007: definir proxies confiáveis, garantir remoção de headers encaminhados do cliente e validar o IP resolvido em produção.
- [x] I3 — AUTH-006: conta de staging rotacionada e padrões históricos invalidados; seeder bloqueado fora de desenvolvimento explicitamente autorizado, sem senhas literais no código. Ambientes não acessíveis por esta instalação ainda requerem verificação própria.
- [ ] I4 — AUTH-009, AUTH-013, AUTH-016 e AUTH-018: confirmar CSP `frame-ancestors` e `X-Frame-Options` efetivos após PHP-FPM, proxy/CDN e cache.
- [ ] I5 — AUTH-012 e AUTH-077: redigir query/Referer nos access logs e coletores, restringir/auditar leitores, revisar retenção e remover tokens históricos por procedimento controlado.
- [ ] I6 — AUTH-024, AUTH-053, AUTH-058, AUTH-097 e AUTH-119: validar rejeição de CR/LF e destinatários malformados no SMTP real de homologação, sem testar injeção em produção.
- [ ] I7 — AUTH-031, AUTH-036, AUTH-042, AUTH-052, AUTH-090, AUTH-102 e AUTH-108: conferir `Cache-Control: no-store, private` efetivo em PHP-FPM, proxy/CDN e clientes aprovados.
- [x] I8 — AUTH-047: `session.use_strict_mode=1` habilitado em `public/.user.ini` e confirmado pelo PHP 8.3-FPM do vhost; o código agora trata retorno falso e falha fechado. Permanece externo integrar erros do storage ao monitoramento e testar indisponibilidade/permissão negada no ambiente homologado.
- [ ] I9 — AUTH-072: identificar leitores/exportações dos logs, remover OTPs históricos de modo controlado e validar acesso, retenção e alertas.
- [ ] I10 — AUTH-074: validar `APP_BASE_URL`, allowlist de Host/SNI, vhost default de descarte e comportamento de proxy/WAF com hosts divergentes.
- [ ] I11 — AUTH-095 e AUTH-099: integrar os eventos de criação global ao monitoramento e confirmar alerta em tempo real por canal independente aos responsáveis de segurança.
- [ ] I12 — AUTH-106 e AUTH-110: validar a propagação de `credential_version` em todos os nós/sessões do ambiente distribuído e integrar os eventos de reset de suporte ao monitoramento, confirmando alerta de volume anormal.
- [ ] I13 — AUTH-040, AUTH-044, AUTH-100 e AUTH-104: validar a revogação global em todos os nós/sessões, notificar os demais responsáveis por canal independente e integrar falhas/volume dos eventos de reset global ao monitoramento e resposta a incidentes.
- [ ] I14 — AUTH-066, AUTH-069 e AUTH-073: confirmar que todos os nós usam o mesmo banco compartilhado para desafios/buckets e integrar eventos 2FA ao monitoramento, com alertas de volume/distribuição/múltiplos IPs/falhas de entrega, retenção e acesso restritos.
- [ ] I15 — AUTH-075 e AUTH-078: validar no PHP-FPM do ambiente que `fastcgi_finish_request`, `exec` e `PHP_CLI_BINARY` permitem à própria solicitação disparar `tasks/process_auth_email_outbox.php --id <queue_id>` depois de fechar a resposta, sem cron; alertar item parado/falha/volume anormal e definir retenção/acesso restrito para `anonymous_security_events`.
- [ ] I16 — AUTH-079 e AUTH-083: validar em todos os nós que sessões com `credential_version` anterior são recusadas, confirmar no PHP-FPM o despacho pós-resposta da notificação de senha alterada e integrar falhas/itens parados/eventos anônimos ao monitoramento, com alertas, retenção e acesso restrito.
- [ ] I17 — AUTH-048, AUTH-111 e AUTH-115: confirmar em todos os nós/PHP-FPM que cada requisição impersonada usa a revalidação central contra o mesmo banco de identidades/permissões; coletar o buffer `security_audit_emergency.jsonl` e integrar `IMPERSONATE_START`, `IMPERSONATE_STOP`, `IMPERSONATE_STOP_EMERGENCY`, `IMPERSONATE_DENIED`, `IMPERSONATE_AUTO_STOP` e falhas operacionais ao monitoramento, com alerta de início sem término, volume/tenant sensível, retenção, imutabilidade, acesso restrito e revisão periódica.
- [ ] I18 — AUTH-117 e AUTH-120: confirmar que todos os nós/PHP-FPM consultam a permissão/versão atuais e conseguem disparar a entrega `tenant_admin_invitation`; integrar `TENANT_PROVISION_REQUESTED`, `TENANT_PROVISION_CREATED`, `TENANT_PROVISION_DENIED`, `TENANT_ADMIN_INVITED` e falhas da outbox ao monitoramento, com notificação independente, retenção/imutabilidade, acesso restrito e reconciliação periódica de tenants sem evento correspondente.

## Decisões de produto

As decisões abaixo registram o direcionamento aprovado. Itens explicitamente enviados ao roadmap não serão impostos agora; achados que também dependem deles ou de infraestrutura permanecem `Corrigido parcialmente`.

- [x] P1 — Aprovado: substituir senha escolhida/recebida pelo operador por convite direto ao titular, de uso único e curta duração, nos AUTH-023, AUTH-031, AUTH-032, AUTH-036, AUTH-039, AUTH-042, AUTH-043, AUTH-052, AUTH-059, AUTH-090, AUTH-093, AUTH-096, AUTH-102, AUTH-103, AUTH-108, AUTH-109 e AUTH-118.
- [x] P2 — Aprovado: e-mail é globalmente único; conta comum pertence exclusivamente a um tenant e não pode ser associada/transferida para outro. Superadmin permanece global com `tenant_id=NULL`, e colisões usam resposta genérica sem revelar o tenant, para AUTH-026, AUTH-054, AUTH-060 e AUTH-098.
- [x] P3 — Aprovado: aplicar política central com mínimo de força, máximo compatível com o algoritmo, checagem privada contra lista de senhas comprometidas e bloqueio de reutilização recente nos AUTH-059, AUTH-082, AUTH-087, AUTH-096 e AUTH-118.
- [ ] P4 — **Parcialmente aprovado**: autenticação completa vale 15 minutos para operações sensíveis; depois disso senha+2FA são confirmados sem encerrar/reduzir a sessão normal de 6 horas. Impersonação, todas as famílias de reset administrativo, criação de superadmin e provisionamento de tenant já usam o controle. Autorreset administrativo é negado nos painéis tenant e global em favor de “Meu perfil”. Dupla aprovação/break-glass e a regra final para alvos inativos permanecem no roadmap.
- [x] P5 — Aprovado nesta etapa: impersonação presta suporte funcional completo, exige chamado e finalidade e possui TTL absoluto/não renovável de 60 minutos. Aprovação por terceiro, níveis de superadmin, atribuição a contas específicas e matriz granular de permissões ficam no roadmap; AUTH-112 permanece parcial por esse motivo.
- [x] P6 — Aprovado nesta etapa: `max_users IS NULL` significa ilimitado, sem flag persistida paralela; trial, vencimento contratual e suspensão automática ficam no roadmap. O tenant 13 é ilimitado em usuários/acesso e possui todos os módulos; criação de tenant continua protegida por `shz.tenants.create` até existir hierarquia/aprovação formal.

## Controle de execução

- Estado atual: a correção-base dos quatro endpoints de criação de usuário e das seis variantes de reset administrativo, além dos demais fluxos de autenticação listados, foi concluída e testada. P2 está consolidada no núcleo compartilhado; o rollout operacional aprovado de P4 está concluído na impersonação, em todas as famílias de reset, na criação de superadmin e no provisionamento de tenant. Execução pausada conforme a regra de confirmação entre endpoints.
- Próximo passo: não há outro endpoint de código pendente no escopo aprovado. As ações restantes dependem de validação de infraestrutura/produção ou de decisões de produto ainda mantidas no roadmap e só serão iniciadas mediante direcionamento explícito.
- Pendências externas/de roadmap já registradas: AUTH-004/AUTH-005 em I1; AUTH-007 em I2; AUTH-006 (somente bases inacessíveis) em I3; AUTH-009/AUTH-013/AUTH-016/AUTH-018 em I4; AUTH-012/AUTH-077 em I5; AUTH-024/AUTH-053/AUTH-097/AUTH-119 em I6; AUTH-031/AUTH-036/AUTH-042/AUTH-052/AUTH-090/AUTH-102/AUTH-108 em I7; AUTH-047 em I8; AUTH-072 em I9; AUTH-074 em I10; AUTH-095/AUTH-099 em I11; AUTH-106/AUTH-110 em I12; AUTH-040/AUTH-044/AUTH-100/AUTH-104 em I13; AUTH-066/AUTH-069/AUTH-073 em I14; AUTH-075/AUTH-078 em I15; AUTH-079/AUTH-083 em I16; AUTH-048/AUTH-111/AUTH-115 em I17; AUTH-117/AUTH-120 em I18. Permissões granulares, aprovadores independentes, dupla aprovação/break-glass, regra final para alvos inativos e ciclo contratual/trial permanecem no roadmap.
