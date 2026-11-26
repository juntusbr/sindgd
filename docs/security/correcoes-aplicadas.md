# Correções de segurança aplicadas

## AUTH-006 — Credenciais previsíveis do seeder
- Endpoint: POST /auth/login
- Severidade original: Médio
- O que foi alterado: `app/Database/Seeds/DatabaseSeeder.php`, `.env.example` e `docs/features/2026-04-27_dashboard-login-seeders.md`; removidas senhas literais, exigidos `APP_ENV=development`, opt-in explícito e três segredos externos fortes/distintos. No banco de staging `sindG`, a senha da conta ativa `superadmin@shz.test` foi rotacionada diretamente sem registrar o novo segredo.
- Comportamento externo mudou? sim — executar o seeder fora de desenvolvimento controlado agora falha fechado; em desenvolvimento, os três segredos precisam ser fornecidos por variáveis de ambiente e os padrões históricos são recusados.
- Teste realizado: sintaxe PHP válida; staging, ausência de opt-in, segredos ausentes e senhas históricas foram bloqueados; configuração controlada com três segredos distintos foi aceita; consulta pós-rotação confirmou zero correspondências com as três senhas padrão.
- Status: Corrigido parcialmente (staging acessível contido e código endurecido; bancos/ambientes não acessíveis por esta instalação precisam de verificação própria).

## AUTH-047 — Strict mode da sessão habilitado
- Endpoint: POST /admin/shz/stop-impersonate
- Severidade original: Baixo
- O que foi alterado: `public/.user.ini:1` habilita `session.use_strict_mode = 1` no document root; `app/Core/Session.php:52-85` passou a retornar o resultado real da rotação, registrar falhas correlacionadas e oferecer destruição integral; `app/Controllers/ShzAdminController.php:1985-1997` só restaura autoridade global após rotação confirmada; o auto-stop compartilhado aplica a mesma falha fechada em `app/Core/Session.php:170-184`.
- Comportamento externo mudou? sim apenas em falha — em vez de promover a sessão usando o ID antigo, o endpoint encerra o suporte, destrói a sessão e retorna `200` com redirect para `/login/`; o fluxo normal conserva o redirect ao painel.
- Teste realizado: o PHP 8.3-FPM do vhost retornou `session.use_strict_mode=1`; `tasks/test_security_impersonation.php:374-380` confirmou retorno falso sem sessão ativa e, com sessão válida, retorno verdadeiro e ID diferente. O teste estático exige que o controller condicione a promoção ao retorno; as regressões de login e verificação 2FA e os lints PHP passaram.
- Status: Corrigido parcialmente (configuração e falha fechada de código concluídas; monitoramento do storage e teste de indisponibilidade/permissão negada no ambiente permanecem em I8).

## AUTH-020 — XSS armazenado na listagem de usuários
- Endpoint: POST /admin/shz/api/sindicato/{id}/usuarios
- Severidade original: Alto
- O que foi alterado: `app/Services/UserCreationService.php:68-69,222-260` valida tamanho/controles e rejeita marcação no nome; `views/pages/users.php:189-303` deixou de interpolar identidade/tenant em `innerHTML` e passou a construir nós com `textContent` e atributos DOM.
- Comportamento externo mudou? sim — nomes com `<`, `>`, controles ou mais de 150 bytes/caracteres são recusados com `422`; aspas e texto legítimo continuam aceitos e são exibidos literalmente.
- Teste realizado: `tasks/test_security_user_creation.php:112-161,300-306` comprovou rejeição de `<img onerror>`, persistência segura de texto contendo `onmouseover`, ausência de interpolação no render e uso de `textContent`; sintaxe JS do bloco inline validada com `node --check`.
- Status: Corrigido

## AUTH-021 — Revalidação transacional de ator e tenant
- Endpoint: POST /admin/shz/api/sindicato/{id}/usuarios
- Severidade original: Médio
- O que foi alterado: `app/Services/UserCreationService.php:59-85,263-390` relê e bloqueia ator/tenant, verifica status, papel, vínculo, permissões de papel e overrides atuais antes da escrita; `app/Controllers/ShzAdminController.php:747-794` delega o caso de uso ao serviço.
- Comportamento externo mudou? sim — sessão cujo usuário foi inativado, rebaixado, desvinculado ou teve permissão revogada passa a receber `403` imediatamente; tenant inativo não recebe novas identidades.
- Teste realizado: suíte de integração inativou o ator após montar o contexto de sessão e confirmou `403/actor_inactive` sem criar usuário; o fluxo válido de criação permaneceu funcional.
- Status: Corrigido

## AUTH-022 — Licença atômica e rate limit na criação
- Endpoint: POST /admin/shz/api/sindicato/{id}/usuarios
- Severidade original: Médio
- O que foi alterado: `app/Services/UserCreationService.php:101-118,401-508` serializa `tenant_limits`, conta identidades ativas, exige bypass explícito e auditado e limita 10 tentativas por ator/tenant e 30 por tenant em 10 minutos; `app/Database/Migrations/118_security_identity_creation.sql:1-13` criou os buckets duráveis; o controller devolve `429` com `Retry-After`.
- Comportamento externo mudou? sim — a rota não contorna mais a licença; excesso retorna `429`, e `users.limit.bypass` gera evento próprio.
- Teste realizado: migration aplicada idempotentemente no staging; teste fixou o limite na ocupação atual e confirmou recusa sem inserção, depois pré-carregou 10 tentativas e confirmou a 11ª como `429`, contador persistido em 11 e `Retry-After` positivo.
- Status: Corrigido

## AUTH-023 — Convite substitui senha provisória
- Endpoint: POST /admin/shz/api/sindicato/{id}/usuarios
- Severidade original: Médio
- O que foi alterado: `app/Services/UserCreationService.php` grava uma senha interna aleatória não conhecida, persiste somente o hash SHA-256 de token aleatório de 256 bits, com uso único e TTL configurável do tenant (7 dias por padrão), envia ao titular e remove a conta se a entrega falhar; `app/Services/AuthMailerService.php` adicionou o e-mail de convite; `app/Controllers/ShzAdminController.php` removeu `new_password`; `views/pages/shz_sindicato_details.php` deixou de abrir o modal de senha após criação.
- Comportamento externo mudou? sim — o `201` contém `user` e `invitation_expires_at`, nunca senha; o titular define a própria senha pelo convite. Falha de entrega retorna `503` e nenhuma conta permanece criada.
- Teste realizado: integração confirmou 64 caracteres hexadecimais no token, hash correto no banco, validade e `used_at IS NULL`, ausência de `new_password`/material de senha no resultado, destinatário correto e compensação completa em falha SMTP simulada.
- Status: Corrigido

## AUTH-024 — Validação de destinatário e cabeçalhos SMTP
- Endpoint: POST /admin/shz/api/sindicato/{id}/usuarios
- Severidade original: Médio
- O que foi alterado: `app/Services/UserCreationService.php:242-260` normaliza para minúsculas e valida formato, controles e limite de 180 bytes; `app/Services/SmtpMailerService.php:36-65,283-299` revalida destinatário/remetente/reply-to e rejeita CR/LF/NUL nos campos de cabeçalho antes de emitir comandos SMTP.
- Comportamento externo mudou? sim — e-mail malformado ou com controles recebe `422`; configurações SMTP inválidas falham antes do envio.
- Teste realizado: integração confirmou normalização de caixa e rejeição de destinatário com CRLF antes de qualquer conexão SMTP; falta executar I6 contra o SMTP real de homologação para validar o parser efetivo.
- Status: Corrigido parcialmente (a correção de código passou; a parcela não verificável apenas pelo código requer I6).

## AUTH-025 — Tenant consistente durante impersonação
- Endpoint: POST /admin/shz/api/sindicato/{id}/usuarios
- Severidade original: Médio
- O que foi alterado: `app/Controllers/ShzAdminController.php:755-780` passa tenant solicitado e tenant efetivo explicitamente; `app/Services/UserCreationService.php:59-65,128-167,317-344` rejeita divergência A/B, persiste diretamente o tenant validado e usa o mesmo valor na auditoria/resposta, sem a sobrescrita silenciosa do model.
- Comportamento externo mudou? sim — superadmin em modo suporte só pode usar este endpoint para o tenant atualmente selecionado; divergência retorna `403`.
- Teste realizado: integração usou dois tenants ativos, simulou impersonação de A com requisição para B, confirmou `403/impersonation_tenant_mismatch` e ausência de identidade; no fluxo válido, banco e resposta continham o mesmo tenant.
- Status: Corrigido

## AUTH-026 — Enumeração por duplicidade reduzida
- Endpoint: POST /admin/shz/api/sindicato/{id}/usuarios
- Severidade original: Baixo
- O que foi alterado: `app/Services/UserCreationService.php:127,752-770` consolida P2 em `assertGlobalEmailAvailable()`: o e-mail normalizado é reservado globalmente sob lock, a constraint única protege a corrida e o serviço não associa nem transfere conta entre tenants; conflito continua genérico, limitado e mascarado.
- Comportamento externo mudou? sim — consumidores não recebem mais “E-mail já cadastrado”; recebem `422` com “Não foi possível criar usuário com os dados informados.”.
- Teste realizado: `php tasks/test_security_user_creation.php` repetiu um e-mail existente e confirmou `422/identity_conflict`, mensagem indistinguível e contabilização; `test_security_global_user_creation.php` comprovou que a mesma identidade tenant também é recusada no escopo global.
- Status: Corrigido

## AUTH-027 — Auditoria semântica e atômica da criação
- Endpoint: POST /admin/shz/api/sindicato/{id}/usuarios
- Severidade original: Informativo
- O que foi alterado: `app/Services/UserCreationService.php:57-185,533-669` grava `TENANT_USER_CREATE_REQUESTED`, `DENIED`, `CREATED`, `FAILED` e `LICENSE_BYPASS_USED` com correlação, reason code, tenant efetivo, papel, resultado e contato mascarado; criação e evento `CREATED` compartilham transação e falha de entrega gera compensação auditada.
- Comportamento externo mudou? não — apenas recusas ficam mais uniformes e observáveis; payloads não recebem dados de auditoria nem segredos.
- Teste realizado: integração provocou sucesso, payload inválido, ator inativo, divergência de impersonação, limite, rate limit e falha de entrega; confirmou presença de REQUESTED/CREATED/DENIED/FAILED, ausência de senha na resposta e cleanup integral dos dados de teste.
- Status: Corrigido

## AUTH-049 — XSS armazenado pelo alias de criação
- Endpoint: POST /admin/shz/api/sindicato/usuarios
- Severidade original: Alto
- O que foi alterado: `public/index.php:339` liga o alias ao handler consolidado; `app/Services/UserCreationService.php:68-69,222-260` valida identidade; `views/pages/users.php:216-303` renderiza nome/e-mail/tenant por DOM e `textContent`, sem interpolação em HTML.
- Comportamento externo mudou? sim — marcação/controles em nome são recusados com `422`; texto legítimo contendo aspas é exibido literalmente.
- Teste realizado: `tasks/test_security_user_creation_query_alias.php:10-42` comprovou o vínculo da rota e do frontend ao serviço; a suíte incluída testou payload `<img onerror>`, texto com handler e o sink DOM seguro.
- Status: Corrigido

## AUTH-050 — Revalidação no alias por query
- Endpoint: POST /admin/shz/api/sindicato/usuarios
- Severidade original: Médio
- O que foi alterado: `app/Controllers/ShzAdminController.php:747-794` resolve o tenant da query e delega; `app/Services/UserCreationService.php:59-85,263-390` relê ator, papel, permissões/overrides, vínculo e tenant ativo dentro da transação.
- Comportamento externo mudou? sim — sessões revogadas ou tenant inativo recebem recusa atualizada em vez de criar a conta.
- Teste realizado: suíte específica confirmou que o alias chama `sindicatoCreateUser([])`; integração inativou o ator após formar o contexto de sessão e obteve `403/actor_inactive` sem inserção, mantendo sucesso no fluxo válido.
- Status: Corrigido

## AUTH-051 — Licença e volume protegidos no alias
- Endpoint: POST /admin/shz/api/sindicato/usuarios
- Severidade original: Médio
- O que foi alterado: `app/Services/UserCreationService.php:101-118,401-508` aplica ao alias o bloqueio serializado de `tenant_limits`, bypass explícito/auditado e buckets duráveis por ator/tenant; `app/Controllers/ShzAdminController.php:741-743,789-793` documenta/traduz `429`, `503` e `Retry-After`.
- Comportamento externo mudou? sim — o alias não contorna licenças e excesso de tentativas retorna `429`.
- Teste realizado: integração fixou ocupação no limite e confirmou recusa sem conta; a 11ª tentativa do ator retornou `429`, `Retry-After` positivo e contador persistido.
- Status: Corrigido

## AUTH-052 — Convite no fluxo por query
- Endpoint: POST /admin/shz/api/sindicato/usuarios
- Severidade original: Médio
- O que foi alterado: `app/Services/UserCreationService.php` substituiu senha provisória por convite de 256 bits com TTL configurável do tenant, enviado ao titular; `views/pages/shz_sindicato_details.php` orienta sobre convite, não abre modal no sucesso e limpa qualquer senha do modal compartilhado ao fechá-lo.
- Comportamento externo mudou? sim — a resposta não possui `new_password`; o operador vê a confirmação de convite, e o titular define a senha.
- Teste realizado: suíte específica verificou ausência de `new_password` e de abertura do modal no bloco do formulário, texto de convite e limpeza do campo; integração confirmou token/hash/TTL, ausência de senha na API e compensação em falha de entrega.
- Status: Corrigido parcialmente (P1 implementado e testado; a validação externa I7 permanece registrada no plano).

## AUTH-053 — E-mail validado no alias e no SMTP
- Endpoint: POST /admin/shz/api/sindicato/usuarios
- Severidade original: Médio
- O que foi alterado: `app/Services/UserCreationService.php:242-260` normaliza e valida o e-mail recebido pelo alias; `app/Services/SmtpMailerService.php:36-65,283-299` repete a validação defensiva e rejeita controles em envelope/cabeçalhos.
- Comportamento externo mudou? sim — e-mails inválidos, longos ou contendo CR/LF/NUL são recusados.
- Teste realizado: integração confirmou lowercase e rejeitou destinatário com CRLF antes da conexão; o transporte real ainda precisa do teste controlado I6 em homologação.
- Status: Corrigido parcialmente (código testado; efeito do parser SMTP real requer ação de infraestrutura I6).

## AUTH-054 — Enumeração reduzida no alias
- Endpoint: POST /admin/shz/api/sindicato/usuarios
- Severidade original: Baixo
- O que foi alterado: `app/Services/UserCreationService.php:127,752-770` faz o alias herdar a invariável compartilhada de P2: e-mail globalmente único, conta vinculada a um único tenant e nenhuma associação/transferência implícita; resposta, limite e contato mascarado permanecem comuns.
- Comportamento externo mudou? sim — duplicidade não retorna mais “E-mail já cadastrado”; o consumidor recebe a mensagem genérica de dados não processáveis.
- Teste realizado: `php tasks/test_security_user_creation_query_alias.php` passou sequencialmente e executou a integração compartilhada, confirmando `422`, mensagem genérica, reason code interno, limite e ausência de segunda implementação no alias.
- Status: Corrigido

## AUTH-055 — Auditoria semântica no alias
- Endpoint: POST /admin/shz/api/sindicato/usuarios
- Severidade original: Informativo
- O que foi alterado: `app/Services/UserCreationService.php:57-185,533-669` emite REQUESTED/DENIED/CREATED/FAILED e LICENSE_BYPASS_USED com correlação, tenant, reason code e contato mascarado; criação/CREATED são atômicos e falha SMTP é compensada.
- Comportamento externo mudou? não — a mudança é de trilha e observabilidade, sem novos dados sensíveis no payload.
- Teste realizado: a suíte do alias provocou sucesso e recusas por payload, ator, impersonação, licença, rate limit, duplicidade e SMTP; confirmou eventos semânticos e removeu todos os dados de teste.
- Status: Corrigido

## AUTH-028 — Permissão dedicada para reset de suporte
- Endpoint: POST /admin/shz/api/sindicato/{id}/usuarios/{user_id}/reset-password
- Severidade original: Médio
- O que foi alterado: `app/Security/Permissions.php:14,84`, `app/Database/Seeds/DatabaseSeeder.php:284`, `app/Database/Migrations/119_credential_reset_revocation.sql:52-70`, `app/Controllers/ShzAdminController.php:1223-1303` e `app/Services/CredentialResetService.php:43-55,292-408`; criada `shz.users.reset_password`, não atribuível, e exigidos cumulativamente contexto global de `super_admin`, papel atual e permissão/override relidos no banco.
- Comportamento externo mudou? sim — possuir apenas `shz.tenants.view`, usar papel de tenant, ter override de negação ou operar em impersonação resulta em `403`.
- Teste realizado: a integração confirmou sucesso com superadmin autorizado e recusas `actor_role_not_allowed`, `missing_support_reset_permission` e `support_context_impersonated`, sem alterar a credencial-alvo.
- Status: Corrigido

## AUTH-029 — Revogação integral após reset
- Endpoint: POST /admin/shz/api/sindicato/{id}/usuarios/{user_id}/reset-password
- Severidade original: Alto
- O que foi alterado: `app/Database/Migrations/119_credential_reset_revocation.sql:1-49`, `app/Services/CredentialResetService.php:154-239`, `app/Services/CredentialSessionGuard.php:17-36`, `app/Controllers/Controller.php:25-80` e `app/Controllers/AuthController.php:151-155,327-424,493-503,601-633`; adicionada `users.credential_version`, incrementada atomicamente no reset e validada em toda requisição/sessão 2FA pendente, com remoção de tokens e desafios 2FA. Sessões legadas sem o campo são tratadas como versão inicial para evitar logout geral na implantação. A migration preserva o CHECK de escopo de identidade e recompõe `fk_users_tenant` como `ON UPDATE RESTRICT` devido à limitação do MariaDB com CHECK e cascata; IDs de tenant são imutáveis na aplicação.
- Comportamento externo mudou? sim — sessões do usuário-alvo e autenticações 2FA iniciadas antes do reset passam a ser recusadas; demais sessões existentes continuam válidas.
- Teste realizado: a suite criou sessão legada, token de recuperação e desafio 2FA válidos; após o reset confirmou versão `1→2`, sessão recusada, token substituído e zero códigos 2FA. A migration foi reaplicada idempotentemente e o CHECK permaneceu presente.
- Status: Corrigido

## AUTH-030 — Revalidação de elegibilidade no reset
- Endpoint: POST /admin/shz/api/sindicato/{id}/usuarios/{user_id}/reset-password
- Severidade original: Médio
- O que foi alterado: `app/Services/CredentialResetService.php:54-165,391-415`, `app/Controllers/ShzAdminController.php:1166-1262`, `views/pages/shz_sindicato_details.php:497-519,686-771` e `public/assets/js/recent_auth.js:1-149`; além de reler ator/papel/permissão sob lock, o serviço exige confirmação explícita e autenticação completa com senha+2FA realizada há no máximo 15 minutos.
- Comportamento externo mudou? sim — sem `confirmed=true` a chamada recebe `422`; autenticação antiga recebe `428`, e a tela explica a operação sensível, conduz senha+2FA e tenta novamente sem alterar a sessão normal de 6 horas. A regra para alvo/tenant inativo permanece inalterada.
- Teste realizado: `php tasks/test_security_tenant_credential_reset.php` confirmou recusa sem confirmação, recusa com autenticação 901 segundos antiga, sucesso dentro da janela e auditoria da data real; regressões de login, 2FA e impersonação passaram.
- Status: Corrigido parcialmente (step-up e revalidação concluídos; procedimento final para conta/tenant inativo permanece no roadmap de P4).

## AUTH-031 — Convite substitui senha provisória no reset
- Endpoint: POST /admin/shz/api/sindicato/{id}/usuarios/{user_id}/reset-password
- Severidade original: Médio
- O que foi alterado: `app/Services/CredentialResetService.php`, `app/Services/AuthMailerService.php`, `app/Controllers/ShzAdminController.php`, `views/pages/shz_sindicato_details.php` e as migrations 119/127; removida a senha curta da resposta/persistência. Onboarding recebe convite de 256 bits com finalidade de ativação e TTL configurável; conta já ativada recebe `administrative_reset` de 30 minutos. OpenAPI e consumidor foram atualizados.
- Comportamento externo mudou? sim — o `200` retorna metadados do convite sem `new_password`; o frontend não abre mais modal de senha, e o titular define o segredo pelo link recebido.
- Teste realizado: integração confirmou token hexadecimal de 64 caracteres, hash, finalidade, emissor, validade, uso único, destinatário e ausência de `new_password` no handler/DOM; OpenAPI regenerado sem o segredo nesta operação. I7 ainda precisa confirmar cache efetivo na infraestrutura.
- Status: Corrigido parcialmente (P1/código concluídos; `Cache-Control` efetivo em PHP-FPM/proxy/CDN requer I7).

## AUTH-032 — Reset serializado, idempotente e limitado
- Endpoint: POST /admin/shz/api/sindicato/{id}/usuarios/{user_id}/reset-password
- Severidade original: Baixo
- O que foi alterado: `app/Services/CredentialResetService.php:118-230,449-533`, `app/Services/CredentialResetException.php:9-34`, `app/Controllers/ShzAdminController.php:1166-1262` e `views/pages/shz_sindicato_details.php:497-519,686-771`; além de lock, idempotência, rate limit e savepoint, o servidor exige `confirmed=true` e autenticação recente, e o modal bloqueia repetição enquanto envia.
- Comportamento externo mudou? sim — falta de confirmação retorna `422`, step-up vencido retorna `428`, repetição retorna `already_pending=true`, excesso retorna `429` e falha SMTP retorna `503` preservando a credencial anterior.
- Teste realizado: a integração cobriu confirmação ausente, autenticação expirada, duas chamadas idempotentes, bucket pré-carregado com `Retry-After` e falha SMTP compensada; o teste do alias confirmou a mesma proteção no handler compartilhado e no consumidor.
- Status: Corrigido

## AUTH-033 — Eventos semânticos do reset administrativo
- Endpoint: POST /admin/shz/api/sindicato/{id}/usuarios/{user_id}/reset-password
- Severidade original: Informativo
- O que foi alterado: `app/Services/CredentialResetService.php:187-230,299-347,791-879`; `TENANT_CREDENTIAL_RESET_REQUESTED`, `DENIED`, `INVITATION_ISSUED` e `IDEMPOTENT` registram correlação, ator, tenant, alvo, reason/status, estado observado, revogações, `step_up=password_and_two_factor` e instante real de autenticação recente, sempre sem senha/hash e com mascaramento.
- Comportamento externo mudou? não — apenas a trilha de segurança e a capacidade de detectar recusa/abuso ficaram semânticas; payloads não incluem dados de auditoria.
- Teste realizado: a integração provocou sucesso, autenticação expirada, repetição idempotente, papel indevido, impersonação, override negado, rate limit e falha SMTP; confirmou quatro tipos de evento, correlação, step-up e data parseável, e removeu os dados sintéticos.
- Status: Corrigido

## AUTH-034 — Revogação global no reset do painel tenant
- Endpoint: POST /api/users/{id}/reset-password
- Severidade original: Alto
- O que foi alterado: `app/Services/CredentialResetService.php:81-239`, `app/Services/CredentialSessionGuard.php:17-36`, `app/Controllers/Controller.php:25-80`, `app/Controllers/AuthController.php:151-155,327-424,493-503,601-633` e `app/Database/Migrations/119_credential_reset_revocation.sql:1-49`; o painel tenant passou a usar o mesmo reset transacional que incrementa `credential_version`, substitui tokens e remove desafios 2FA, com validação da versão em sessões autenticadas e pré-2FA.
- Comportamento externo mudou? sim — sessões e autenticações 2FA iniciadas antes do reset deixam de valer; uma sessão emitida depois, com a nova versão, funciona normalmente, e a sessão do administrador não é afetada.
- Teste realizado: a integração criou sessão legada, token de recuperação e desafio 2FA; confirmou versão `1→2`, recusa da sessão antiga, aceitação da nova, preservação da sessão do ator, substituição do token e zero códigos 2FA.
- Status: Corrigido

## AUTH-035 — Impersonação contida no tenant selecionado
- Endpoint: POST /api/users/{id}/reset-password
- Severidade original: Médio
- O que foi alterado: `app/Controllers/UserController.php:649-676` e `app/Services/CredentialResetService.php:62-117,292-439`; o controller passa separadamente ator, estado de impersonação e tenant efetivo, e o serviço exige contexto impersonado para superadmin e resolve/bloqueia o alvo com `id + tenant_id`, sem honrar `users.view.all_tenants` como bypass contextual.
- Comportamento externo mudou? sim — suporte impersonado pode resetar somente usuário do tenant selecionado; ID pertencente a outro tenant recebe o mesmo `404` de alvo indisponível.
- Teste realizado: com tenants sintéticos A/B, o superadmin impersonado em A concluiu o fluxo em A; tentativa sobre usuário de B retornou `404/target_not_found`, e senha/versão do alvo B permaneceram idênticas.
- Status: Corrigido

## AUTH-036 — Convite substitui senha temporária no painel tenant
- Endpoint: POST /api/users/{id}/reset-password
- Severidade original: Médio
- O que foi alterado: `app/Controllers/UserController.php`, `app/Services/CredentialResetService.php`, `app/Services/AuthMailerService.php`, `views/pages/users.php` e `views/pages/institucional/index.php`; removidos `new_password` e gerador provisório do handler. Onboarding recebe convite de 256 bits com TTL configurável, e conta ativa recebe reset de 30 minutos; OpenAPI e consumidores tenant foram atualizados.
- Comportamento externo mudou? sim — o `200` não transporta segredo; informa envio ou convite já pendente, e as telas tenant não abrem modal de senha.
- Teste realizado: integração confirmou token hexadecimal de 64 caracteres, hash, finalidade, emissor, TTL, uso único, destinatário e ausência de `new_password` no handler/tela institucional; regressão estática confirmou compatibilidade isolada do escopo master. I7 ainda precisa validar cache efetivo.
- Status: Corrigido parcialmente (P1/código concluídos; `Cache-Control` efetivo em PHP-FPM/proxy/CDN requer I7).

## AUTH-037 — Autorização atual revalidada antes do reset
- Endpoint: POST /api/users/{id}/reset-password
- Severidade original: Médio
- O que foi alterado: `app/Services/CredentialResetService.php:77-180,402-457`, `app/Controllers/UserController.php:603-721`, `public/assets/js/credential_reset.js:1-146` e `views/layouts/main.php:122-123,254-282`; além da revalidação sob lock, o fluxo exige `confirmed=true`, senha+2FA realizados há no máximo 15 minutos e recusa autorreset administrativo com orientação para “Meu perfil”.
- Comportamento externo mudou? sim — confirmação ausente ou autorreset recebe `422`; autenticação antiga recebe `428`, e o modal explica e conduz o step-up sem reduzir as 6 horas da sessão normal. Ator/tenant/permissão inelegível continua recebendo `403`.
- Teste realizado: `php tasks/test_security_tenant_panel_reset.php` confirmou recusa sem confirmação, com autenticação 901 segundos antiga e no autorreset; validou sucesso recente, override, ator/tenant inativo, grant explícito e contexto impersonado.
- Status: Corrigido

## AUTH-038 — Enumeração eliminada na resolução do alvo
- Endpoint: POST /api/users/{id}/reset-password
- Severidade original: Baixo
- O que foi alterado: `app/Services/CredentialResetService.php:105-117,411-439`; removida a busca global anterior ao controle de acesso. A consulta agora exige tenant efetivo e exclui superadmin antes de retornar dados; administrador de sindicato não gerenciável é convertido na mesma recusa genérica.
- Comportamento externo mudou? sim — inexistência, tenant divergente, superadmin e papel sem autorização retornam `404`, reason interno `target_not_found` e a mesma mensagem, sem revelar classe/existência global.
- Teste realizado: a mesma sessão tentou ID de outro tenant, superadmin, admin sem permissão de gestão e ID inexistente; os quatro casos produziram status, reason e mensagem idênticos, sem e-mail ou alteração de credencial.
- Status: Corrigido

## AUTH-039 — Concorrência e volume controlados no painel tenant
- Endpoint: POST /api/users/{id}/reset-password
- Severidade original: Baixo
- O que foi alterado: `app/Services/CredentialResetService.php:120-241,460-544`, `app/Controllers/UserController.php:603-721`, `public/assets/js/credential_reset.js:1-146`, `views/pages/users.php:416-468` e `views/pages/institucional/index.php:2320-2352`; lock, convite idempotente, buckets e compensação SMTP agora se somam à confirmação e step-up; o componente compartilhado desabilita o envio durante a chamada.
- Comportamento externo mudou? sim — ausência de confirmação retorna `422`, step-up vencido retorna `428`, repetição retorna `already_pending=true`, excesso retorna `429` e falha de entrega retorna `503` sem invalidar o estado anterior.
- Teste realizado: a suíte cobriu confirmação/step-up, repetição com único e-mail/versão, bucket `429` com `Retry-After`, falha SMTP compensada e contrato do componente compartilhado nas duas telas.
- Status: Corrigido

## AUTH-088 — Revogação global no alias tenant
- Endpoint: POST /api/users/reset-password
- Severidade original: Alto
- O que foi alterado: `public/index.php:435`, `app/Controllers/UserController.php:623-689`, `app/Services/CredentialResetService.php:81-239`, `app/Services/CredentialSessionGuard.php:17-36` e `app/Controllers/AuthController.php:151-155,327-424,493-503,601-633`; o alias chama o mesmo handler/serviço que incrementa a versão de credencial e revoga tokens e desafios 2FA na transação.
- Comportamento externo mudou? sim — sessões e 2FA pendente anteriores do alvo deixam de valer; a resposta confirma revogação sem transportar segredo.
- Teste realizado: a suíte específica confirmou o registro exato `resetPassword([])` e executou a integração que validou versão `1→2`, recusa da sessão legada, aceitação de nova sessão, substituição do token e remoção do 2FA.
- Status: Corrigido

## AUTH-089 — Impersonação contida no alias por query
- Endpoint: POST /api/users/reset-password
- Severidade original: Médio
- O que foi alterado: `public/index.php:435`, `app/Controllers/UserController.php:649-676` e `app/Services/CredentialResetService.php:62-117,292-439`; o ID da query é submetido ao tenant efetivo selecionado, e permissões globais não contornam a condição `id + tenant_id`.
- Comportamento externo mudou? sim — superadmin impersonado recebe `404` ao apontar `?id=` para outro tenant.
- Teste realizado: a integração com tenants A/B confirmou sucesso no tenant selecionado e `404/target_not_found` no tenant divergente, sem alterar senha ou versão do alvo B.
- Status: Corrigido

## AUTH-090 — Convite substitui senha temporária no alias
- Endpoint: POST /api/users/reset-password
- Severidade original: Médio
- O que foi alterado: `app/Controllers/UserController.php`, `app/Services/CredentialResetService.php`, `views/pages/users.php` e `views/pages/institucional/index.php`; o alias possui contrato OpenAPI próprio e retorna fluxo sem `new_password`, com TTL configurável no onboarding e 30 minutos no reset de conta ativa; consumidores tenant não abrem modal nem mantêm senha no DOM.
- Comportamento externo mudou? sim — administrador vê somente confirmação de convite enviado/já pendente, e o titular define a senha pelo link de uso único.
- Teste realizado: teste específico verificou atributo OpenAPI, URL consumida nas duas telas e ausência de `new_password`/modal na tela institucional; a integração comprovou token, hash, finalidade, emissor, TTL e destinatário. I7 continua externo.
- Status: Corrigido parcialmente (P1/código concluídos; `Cache-Control` efetivo em PHP-FPM/proxy/CDN requer I7).

## AUTH-091 — Autorização atual no alias tenant
- Endpoint: POST /api/users/reset-password
- Severidade original: Médio
- O que foi alterado: `app/Controllers/UserController.php:640-721` e `app/Services/CredentialResetService.php:77-180,402-457`; o alias converge no handler que relê autorização atual, exige confirmação, senha+2FA recentes e recusa autorreset administrativo.
- Comportamento externo mudou? sim — além dos `403` por inelegibilidade, confirmação ausente/autorreset recebe `422` e autenticação antiga recebe `428`.
- Teste realizado: `php tasks/test_security_tenant_panel_reset_query_alias.php` confirmou registro, OpenAPI e convergência no handler; a suíte integral exercitou revalidação, autenticação recente/expirada e autorreset.
- Status: Corrigido

## AUTH-092 — Enumeração eliminada no alias tenant
- Endpoint: POST /api/users/reset-password
- Severidade original: Baixo
- O que foi alterado: `app/Controllers/UserController.php:649-676` e `app/Services/CredentialResetService.php:105-117,411-439`; o ID da query não é mais buscado globalmente: tenant divergente, superadmin, admin não gerenciável e inexistência convergem na mesma recusa.
- Comportamento externo mudou? sim — os quatro casos retornam `404` com a mesma mensagem pública, sem revelar existência ou classe da conta.
- Teste realizado: a suíte percorreu os quatro casos e confirmou status, reason interno e mensagem idênticos, sem e-mail ou modificação de credencial.
- Status: Corrigido

## AUTH-093 — Idempotência e volume no alias tenant
- Endpoint: POST /api/users/reset-password
- Severidade original: Baixo
- O que foi alterado: `app/Services/CredentialResetService.php:120-241,460-544`, `app/Controllers/UserController.php:640-721` e `public/assets/js/credential_reset.js:1-146`; o alias herda lock, convite idempotente, limites, compensação, confirmação e step-up. As telas tenant passaram à rota canônica e ao componente compartilhado, que bloqueia o submit até o término.
- Comportamento externo mudou? sim — o alias exige `confirmed=true` e pode retornar `422`/`428`; repetição, `429`/`Retry-After` e `503` preservam o contrato seguro existente.
- Teste realizado: o teste específico confirmou alias/contrato e consumidores na rota canônica; a integração validou confirmação, step-up, único envio/versão, rate limit e rollback SMTP.
- Status: Corrigido

## AUTH-094 — XSS armazenado na criação global
- Endpoint: POST /admin/shz/api/users
- Severidade original: Alto
- O que foi alterado: `app/Services/UserCreationService.php:232-273,408-445` valida tamanho, controles, marcação e e-mail antes de persistir; `views/pages/users.php:224-303` constrói a listagem com nós DOM e `textContent`, sem interpolar identidade em HTML.
- Comportamento externo mudou? sim — nomes com `<`, `>`, controles ou tamanho inválido recebem `422`; aspas e texto legítimo são exibidos literalmente.
- Teste realizado: `tasks/test_security_global_user_creation.php:134-181,328-348` rejeitou `<img onerror>`, persistiu texto contendo `onmouseover`, confirmou `textContent` e renderizou a tela master sem sink de senha; o JavaScript efetivamente renderizado passou em `node --check`.
- Status: Corrigido

## AUTH-095 — Revalidação e limite da criação privilegiada
- Endpoint: POST /admin/shz/api/users
- Severidade original: Alto
- O que foi alterado: `app/Services/UserCreationService.php:232-317,347-385,928-958`, `app/Controllers/UserController.php:778-858` e `views/pages/users.php:140-169,503-569`; além de revalidar ator/permissões, bloquear impersonação e limitar volume, a criação exige confirmação explícita e senha+2FA realizadas há no máximo 15 minutos. A tela explica a autoridade global e preserva o login normal de 6 horas.
- Comportamento externo mudou? sim — ator inativo/rebaixado, override ou impersonação recebe `403`; sem confirmação recebe `422`, autenticação antiga recebe `428` e excesso recebe `429`/`Retry-After`. A tela conduz o step-up e tenta novamente.
- Teste realizado: `tasks/test_security_global_user_creation.php:143-188,313-406,408-479` recusou confirmação ausente e autenticação 901 segundos antiga, simulou impersonação, override, ator inativo e rate limit e confirmou modal/contrato/fluxo autorizado; regressões de login e 2FA passaram.
- Status: Corrigido parcialmente (revalidação, limites, confirmação e step-up concluídos; segunda aprovação permanece no roadmap de P4 e alerta independente requer I11).

## AUTH-096 — Convite e política central substituem senha do operador
- Endpoint: POST /admin/shz/api/users
- Severidade original: Médio
- O que foi alterado: `app/Controllers/UserController.php` removeu `password` do contrato e delega ao serviço; `app/Services/UserCreationService.php` cria conta global inativa com senha interna desconhecida e convite de 256 bits/7 dias; `app/Services/PasswordPolicyService.php` centraliza mínimo/força/máximo/lista comprometida/histórico; `app/Services/PasswordResetCompletionService.php` consome o convite em transação, calcula o hash no servidor e ativa a conta; a migration 120 criou o histórico; `.env.example` e `.env` configuram lista e retenção.
- Comportamento externo mudou? sim — a API e a tela master não recebem senha do operador; o `201` contém `data.user.status=0` e expiração, e o titular precisa definir senha de no mínimo 12 caracteres (máximo 72 bytes) antes da ativação.
- Teste realizado: `tasks/test_security_global_user_creation.php:145-222` confirmou conta inativa, token de 256 bits com hash/finalidade/emissor, ausência de senha na resposta, recusa de senha curta/comprometida/reutilizada, aceite único, hash server-side, ativação, incremento da versão e histórico; migration 120 foi aplicada no staging/dev.
- Status: Corrigido

## AUTH-097 — Validação defensiva do destinatário global
- Endpoint: POST /admin/shz/api/users
- Severidade original: Médio
- O que foi alterado: `app/Services/UserCreationService.php:428-445` normaliza para minúsculas e rejeita formato, excesso de 180 bytes, CR/LF/NUL e controles; `app/Services/SmtpMailerService.php:36-65,283-299` mantém a validação defensiva no envelope e cabeçalhos; a conta só ativa depois do convite entregue ao endereço validado.
- Comportamento externo mudou? sim — e-mails inválidos recebem `422`; falha de entrega retorna `503` e a conta pendente é removida por compensação.
- Teste realizado: `tasks/test_security_global_user_creation.php:145-173,300-318` confirmou normalização, destinatário do convite e compensação completa de falha SMTP; as suítes anteriores repetiram a recusa de CRLF antes da conexão. O SMTP real ainda requer I6.
- Status: Corrigido parcialmente (correção de código testada; validação controlada no SMTP real de homologação requer I6).

## AUTH-098 — Resposta uniforme para identidade existente
- Endpoint: POST /admin/shz/api/users
- Severidade original: Baixo
- O que foi alterado: `app/Services/UserCreationService.php:315-317,752-770` aplica P2 por uma reserva global compartilhada sob lock, reforçada pela constraint `users.email`: superadmin continua global com `tenant_id=NULL`, e nenhuma conta tenant pode ser associada ou recriada no escopo global; o conflito permanece uniforme, limitado e mascarado.
- Comportamento externo mudou? sim — a resposta não diz mais “E-mail já cadastrado”; retorna `422` com “Não foi possível criar usuário com os dados informados.”.
- Teste realizado: `tasks/test_security_global_user_creation.php:264-310` repetiu um endereço global e inseriu uma identidade em tenant, tentando ambas no endpoint; confirmou o mesmo `422/identity_conflict` e mensagem pública, inclusive com variação de caixa, sem criar associação ou revelar o tenant.
- Status: Corrigido

## AUTH-099 — Eventos semânticos da criação global
- Endpoint: POST /admin/shz/api/users
- Severidade original: Informativo
- O que foi alterado: `app/Services/UserCreationService.php:297-365,928-958` grava `SUPER_ADMIN_CREATE_REQUESTED`, `DENIED`, `CREATED`, `FAILED` e `INVITATION_DELIVERED` com escopo global, correlação, resultado, reason code, contato mascarado, `step_up=password_and_two_factor`, instante real da autenticação recente e aprovador futuro explícito; o aceite/ativação continua transacional com a senha.
- Comportamento externo mudou? não — os eventos não entram no payload; apenas a confirmação funcional do convite/ativação foi atualizada.
- Teste realizado: `tasks/test_security_global_user_creation.php:438-479` provocou sucesso, recusas e falha SMTP, confirmou os seis eventos, step-up/data reais, `approver=roadmap_pending`, entrega e aceite, sem senha nos resultados.
- Status: Corrigido parcialmente (trilha e autenticação recente concluídas; alerta em tempo real por canal independente requer I11 e aprovador independente permanece no roadmap de P4).

## AUTH-105 — Permissão dedicada para reset pelo suporte
- Endpoint: POST /admin/shz/api/sindicato/usuario/reset-password
- Severidade original: Médio
- O que foi alterado: `app/Security/Permissions.php:14,84`, `app/Database/Migrations/119_credential_reset_revocation.sql:53-69`, `app/Services/CredentialResetService.php:54-165,391-415`, `app/Controllers/ShzAdminController.php:1166-1262` e `views/pages/shz_sindicato_details.php:541,650-664`; a operação exige ator ativo, papel global `super_admin`, permissão dedicada atual, confirmação e autenticação recente, e a tela só emite o botão quando existe a mesma autorização efetiva.
- Comportamento externo mudou? sim — acesso somente de leitura, override de negação ou step-up vencido não autoriza a alteração; a rota responde `403`/`428` conforme o caso.
- Teste realizado: as suítes canônica e alias confirmaram recusa para papel tenant, impersonação, override negado e ator inativado, verificaram a autorização visual atual e exercitaram confirmação mais senha+2FA recentes.
- Status: Corrigido

## AUTH-106 — Revogação de autenticação no reset de suporte
- Endpoint: POST /admin/shz/api/sindicato/usuario/reset-password
- Severidade original: Alto
- O que foi alterado: `app/Database/Migrations/119_credential_reset_revocation.sql:16-17,49-51`, `app/Services/CredentialResetService.php:92-105,156-195,223-244` e `app/Services/CredentialSessionGuard.php:17-36`; a troca ocorre sob transação, substitui a senha por segredo desconhecido, incrementa `credential_version`, remove tokens de recuperação e desafios 2FA e só confirma após entregar o convite ao titular.
- Comportamento externo mudou? sim — sessões, links de recuperação e desafios 2FA anteriores do alvo deixam de valer; o titular recebe convite direto para definir a nova senha.
- Teste realizado: `php tasks/test_security_tenant_credential_reset_query_alias.php` executou a integração que confirmou versão `1→2`, recusa da sessão antiga, aceitação de sessão com a versão atual, substituição do token e remoção do 2FA; a regressão do painel tenant também passou.
- Status: Corrigido parcialmente (revogação de código testada; propagação em todos os nós/sessões do ambiente distribuído requer I12).

## AUTH-107 — Elegibilidade relida dentro da transação
- Endpoint: POST /admin/shz/api/sindicato/usuario/reset-password
- Severidade original: Médio
- O que foi alterado: `app/Services/CredentialResetService.php:118-169,391-446`; ator, status, papel, grants/overrides, tenant e alvo são relidos sob lock, e `confirmed=true` mais senha+2FA recentes são verificados antes de carregar/alterar a credencial-alvo.
- Comportamento externo mudou? sim — ator inativo, papel divergente, impersonação ou permissão revogada recebe `403`; ausência de confirmação recebe `422` e autenticação antiga recebe `428`. Não foi imposta regra nova para alvo/tenant inativo.
- Teste realizado: a integração inativou o ator, aplicou override de negação, tentou papel/contexto indevidos e autenticação 901 segundos antiga, confirmando recusa sem alteração; o fluxo autorizado recente continuou funcionando.
- Status: Corrigido parcialmente (revalidação e step-up concluídos; procedimento final para conta/tenant inativo permanece no roadmap de P4).

## AUTH-108 — Convite de uso único substitui senha provisória
- Endpoint: POST /admin/shz/api/sindicato/usuario/reset-password
- Severidade original: Médio
- O que foi alterado: `app/Controllers/ShzAdminController.php`, `app/Services/CredentialResetService.php` e `views/pages/shz_sindicato_details.php`; removida a senha em texto claro do contrato/DOM. Convite global ainda não aceito usa finalidade de ativação e 7 dias; reset de superadmin já ativado usa `administrative_reset` de 30 minutos, ambos com 256 bits, hash, emissor e uso único.
- Comportamento externo mudou? sim — a resposta retorna `user`, `invitation_expires_at` e `already_pending`, nunca `new_password`; a tela exibe somente a confirmação do convite.
- Teste realizado: a integração confirmou token hexadecimal de 64 caracteres, hash/finalidade/emissor/TTL/destinatário e ausência de senha no handler e consumidor; o alias exato e seu OpenAPI foram verificados pela suíte específica.
- Status: Corrigido parcialmente (P1/código concluídos; `Cache-Control` efetivo em PHP-FPM/proxy/CDN requer I7).

## AUTH-109 — Idempotência e limite do reset de suporte
- Endpoint: POST /admin/shz/api/sindicato/usuario/reset-password
- Severidade original: Baixo
- O que foi alterado: `app/Services/CredentialResetService.php:118-230,449-533`, `app/Controllers/ShzAdminController.php:1166-1262` e `views/pages/shz_sindicato_details.php:497-519,686-771`; o handler compartilhado exige confirmação e step-up, serializa por alvo, mantém convite idempotente, limita ator/alvo, publica `Retry-After`, compensa falha SMTP e desabilita o envio no modal até o `finally`.
- Comportamento externo mudou? sim — sem confirmação retorna `422`, step-up vencido retorna `428`, repetição retorna `already_pending=true`, excesso retorna `429` e falha SMTP retorna `503` sem invalidar a credencial anterior.
- Teste realizado: as suítes canônica e alias cobriram confirmação, autenticação recente/expirada, duas solicitações com único envio/incremento, bucket `429`, compensação SMTP e bloqueio/restauração do botão do modal.
- Status: Corrigido

## AUTH-110 — Eventos semânticos do reset por suporte
- Endpoint: POST /admin/shz/api/sindicato/usuario/reset-password
- Severidade original: Informativo
- O que foi alterado: `app/Services/CredentialResetService.php:187-230,299-347,791-879`; o alias usa os eventos compartilhados `TENANT_CREDENTIAL_RESET_REQUESTED`, `DENIED`, `INVITATION_ISSUED` e `IDEMPOTENT`, com correlação, contexto `support`, ator/tenant/alvo, resultado/motivo, estados observados, revogações, contato mascarado, `step_up=password_and_two_factor` e instante real da autenticação recente. A família compartilhada foi mantida para não fragmentar telemetria entre rotas equivalentes.
- Comportamento externo mudou? não — os eventos não entram no payload da API.
- Teste realizado: a integração provocou sucesso, autenticação expirada, repetição, negação por autorização atual, rate limit e falha SMTP; confirmou os quatro eventos, correlação, `request_context=support`, step-up/data reais, reason code e ausência de e-mail completo, token/hash ou senha.
- Status: Corrigido parcialmente (trilha e autenticação recente concluídas; alerta de volume anormal requer I12 e aprovador independente permanece no roadmap de P4).

## AUTH-040 — Revogação global no reset de superadmin
- Endpoint: POST /admin/shz/api/users/{id}/reset-password
- Severidade original: Alto
- O que foi alterado: `app/Controllers/UserController.php:1023-1084`, `app/Services/CredentialResetService.php:81-125,186-291`, `app/Services/CredentialSessionGuard.php:17-36` e `app/Database/Migrations/119_credential_reset_revocation.sql:16-17,49-51`; a rota global usa o reset transacional compartilhado, substitui a credencial por segredo desconhecido, incrementa `credential_version`, remove tokens/desafios 2FA e entrega convite ao titular antes do commit.
- Comportamento externo mudou? sim — sessões, links de recuperação e estados 2FA anteriores do superadmin deixam de valer; a API passa a confirmar um convite, sem devolver senha.
- Teste realizado: `tasks/test_security_global_credential_reset.php:90-143` confirmou versão `1→2`, recusa da sessão antiga, aceitação da versão atual, substituição do token de recuperação, remoção do 2FA, convite ao titular e preservação do papel/status.
- Status: Corrigido parcialmente (revogação e notificação do titular testadas; propagação multinó e aviso independente aos demais responsáveis requerem I13).

## AUTH-041 — Autorização global revalidada antes da escrita
- Endpoint: POST /admin/shz/api/users/{id}/reset-password
- Severidade original: Médio
- O que foi alterado: `app/Services/CredentialResetService.php:100-178,330-380,457-489,525-551` relê ator/status/papel global e grants/overrides sob lock, resolve somente alvo `super_admin` com `tenant_id IS NULL`, recusa impersonação e autorreset administrativo e exige confirmação explícita mais senha+2FA realizadas há no máximo 15 minutos.
- Comportamento externo mudou? sim — ator inativo, permissão revogada ou sessão em modo de suporte recebe `403`; ausência de confirmação ou autorreset recebe `422`, e autenticação antiga recebe `428`. A própria senha continua sendo alterada por “Meu perfil”; a sessão normal de 6 horas não é reduzida.
- Teste realizado: `tasks/test_security_global_credential_reset.php:114-137,180-208` confirmou recusas sem confirmação, com autenticação 901 segundos antiga, em autorreset, durante impersonação, por override atual e após inativação do ator, sem modificar o alvo; o fluxo autorizado recente continuou funcional.
- Status: Corrigido parcialmente (revalidação, isolamento global, autorreset e step-up concluídos; regra final para alvo inativo e segunda aprovação permanecem no roadmap de P4).

## AUTH-042 — Convite substitui senha provisória global
- Endpoint: POST /admin/shz/api/users/{id}/reset-password
- Severidade original: Médio
- O que foi alterado: `app/Controllers/UserController.php:1023-1084`, `app/Services/CredentialResetService.php:165-291,554-570,659-691` e `views/pages/users.php:147-175,428-451`; removidos gerador provisório, `new_password` e modal de senha. O titular recebe token de 256 bits, armazenado por hash, finalidade explícita, emissor, uso único e expiração de 30 minutos.
- Comportamento externo mudou? sim — o `200` contém `user`, `invitation_expires_at` e `already_pending`; nenhum operador vê ou transmite a senha do titular.
- Teste realizado: `tasks/test_security_global_credential_reset.php:107-143,262-274` confirmou token hexadecimal de 64 caracteres, hash/finalidade/emissor/TTL, destinatário, ausência de senha no handler/DOM e remoção completa do modal; o JavaScript renderizado passou em `node --check`.
- Status: Corrigido parcialmente (P1/código e step-up concluídos; aprovação independente permanece no roadmap de P4 e `Cache-Control` efetivo em PHP-FPM/proxy/CDN requer I7).

## AUTH-043 — Reset global serializado e limitado
- Endpoint: POST /admin/shz/api/users/{id}/reset-password
- Severidade original: Baixo
- O que foi alterado: `app/Services/CredentialResetService.php:100-178,180-291,525-657`, `app/Controllers/UserController.php:1062-1176`, `views/pages/users.php:416-438`, `public/assets/js/credential_reset.js:46-145` e `views/layouts/main.php:254-277`; além de lock, idempotência, limites, `Retry-After` e compensação SMTP, o handler exige `confirmed=true`, o núcleo valida senha+2FA recentes e o componente compartilhado bloqueia repetição, explica o impacto e refaz a chamada depois do step-up.
- Comportamento externo mudou? sim — sem confirmação recebe `422`, autenticação antiga recebe `428`, e a tela conduz a confirmação sem afetar as 6 horas do login. Repetição retorna `already_pending=true`, excesso retorna `429` e falha de entrega retorna `503` preservando senha, versão, token e 2FA anteriores.
- Teste realizado: `tasks/test_security_global_credential_reset.php:114-178,210-251,292-337` confirmou confirmação, janela de 15 minutos, idempotência, limite, compensação, frontend e contrato OpenAPI; regressões dos resets tenant, login, 2FA e impersonação passaram com o mesmo núcleo.
- Status: Corrigido.

## AUTH-044 — Auditoria global sem herança de tenant
- Endpoint: POST /admin/shz/api/users/{id}/reset-password
- Severidade original: Informativo
- O que foi alterado: `app/Services/CredentialResetService.php:122-180,267-324,694-752`; os eventos `GLOBAL_CREDENTIAL_RESET_REQUESTED`, `DENIED`, `INVITATION_ISSUED` e `IDEMPOTENT` mantêm `tenant_id=NULL`, `effective_tenant_id=NULL`, escopo global, resultado, motivo, correlação, estado observado e revogações, registrando agora `step_up=password_and_two_factor` e a data real da autenticação recente. A operação é recusada durante impersonação e falha de auditoria antes do commit fecha a operação.
- Comportamento externo mudou? sim — a API global retorna `403` enquanto houver impersonação ativa; os eventos permanecem internos.
- Teste realizado: `tasks/test_security_global_credential_reset.php:253-290` provocou sucesso, repetição, recusas, rate limit e falha SMTP; confirmou os quatro eventos, escopo nulo, correlação, resultado/motivo, step-up/data reais, mascaramento e ausência de senha/token/hash.
- Status: Corrigido parcialmente (escopo e trilha transacional concluídos; integração de falhas/volume com monitoramento e resposta a incidentes requer I13).

## AUTH-069 — Tentativas OTP agregadas e limitadas
- Endpoint: POST /auth/2fa/verificar
- Severidade original: Alto
- O que foi alterado: `app/Database/Migrations/121_two_factor_verification_hardening.sql:1-3`, `app/Services/TwoFactorVerificationService.php:14-70,112-147,293-435` e `app/Controllers/AuthController.php:139-158,353-389`; o contador saiu da sessão e passou ao desafio bloqueado no banco, o quinto erro o invalida, atrasos de 1/2/4/8 segundos são persistidos e buckets atômicos temporários limitam usuário, IP direto e volume global.
- Comportamento externo mudou? sim — tentativas durante atraso ou acima dos limites retornam `429` com `Retry-After`; no quinto erro o desafio/sessão pendente é invalidado e retorna `401`, sem bloqueio permanente da conta.
- Teste realizado: `tasks/test_security_two_factor_verification.php:146-184,251-266` usou instâncias independentes para produzir cinco erros agregados, confirmou `attempt_count=5`/`used_at`, atraso e bucket persistente `10→11` com `429`/espera positiva; migration 121 foi aplicada no staging/dev.
- Status: Corrigido parcialmente (contadores, atraso e limites compartilhados concluídos; topologia multinó e alertas requerem I14).

## AUTH-070 — Consumo atômico e único do OTP
- Endpoint: POST /auth/2fa/verificar
- Severidade original: Médio
- O que foi alterado: `app/Services/TwoFactorVerificationService.php:40-43,93-109,134-193,232-253`; identidade e desafio são lidos com `FOR UPDATE`, e o consumo exige em um `UPDATE` condicional o ID/usuário/hash, expiração, `used_at IS NULL` e contador abaixo do limite, avançando somente quando `rowCount()=1`.
- Comportamento externo mudou? sim — replay ou corrida perdedora recebe `401` genérico e precisa reiniciar o login; o primeiro consumo válido mantém o redirecionamento normal.
- Teste realizado: `tasks/test_security_two_factor_verification.php:186-236` iniciou dois processos com conexões distintas contra o mesmo desafio/código no mesmo instante; exatamente um retornou sucesso e o outro registrou falha sem criar um segundo consumo.
- Status: Corrigido

## AUTH-071 — Elegibilidade revalidada antes do segundo fator
- Endpoint: POST /auth/2fa/verificar
- Severidade original: Médio
- O que foi alterado: `app/Services/TwoFactorVerificationService.php:40-91,232-280,342-353`; dentro da mesma transação do consumo são relidos usuário/status/papel allowlisted, versão de credencial, tenant/vínculo/status, com regra explícita para `super_admin`; qualquer divergência consome/invalida o desafio e retorna mensagem uniforme.
- Comportamento externo mudou? sim — conta/tenant desativado, papel inválido, vínculo ausente ou credencial rotacionada durante a janela 2FA não consegue concluir login e recebe `401` genérico.
- Teste realizado: `tasks/test_security_two_factor_verification.php:238-249` desativou o tenant depois da emissão de um OTP válido, confirmou recusa `tenant_inactive_or_missing`, invalidação persistida do desafio e ausência de autenticação; o caminho elegível foi exercitado pelo vencedor do teste concorrente.
- Status: Corrigido

## AUTH-072 — OTP removido dos logs operacionais
- Endpoint: POST /auth/2fa/verificar
- Severidade original: Médio
- O que foi alterado: `public/index.php:192-200` não lê nem registra corpo para nenhuma rota `/auth/`; `app/Security/DataMasker.php:9-16,53-66` adiciona defesa em profundidade por chaves exatas `code`, `otp`, `one_time_code`, `one_time_password`, `verification_code` e `2fa_code`, preservando metadados legítimos como `reason_code`.
- Comportamento externo mudou? não — payload e resposta da API permanecem compatíveis.
- Teste realizado: `tasks/test_security_two_factor_verification.php:284-317` confirmou ausência de três OTPs sintéticos na auditoria, mascaramento exato dos campos secretos, preservação de `reason_code` e exclusão estática do corpo `/auth/` antes do logger operacional.
- Status: Corrigido parcialmente (vazamento futuro bloqueado por código; remoção histórica, inventário de leitores, retenção e acesso requerem I9).

## AUTH-073 — Eventos semânticos da verificação 2FA
- Endpoint: POST /auth/2fa/verificar
- Severidade original: Informativo
- O que foi alterado: `app/Services/TwoFactorVerificationService.php:36-200,319-339,437-480`; criados `TWO_FACTOR_ATTEMPT_DENIED`, `CHALLENGE_BLOCKED`, `VERIFIED`, `ELIGIBILITY_DENIED` e `RATE_LIMITED`, contendo usuário/desafio interno, resultado, motivo, contador, correlação e hash SHA-256 do `REMOTE_ADDR`; nenhum evento recebe o OTP. `app/Controllers/AuthController.php:618-623` não confia em `X-Forwarded-For` sem configuração de proxy confiável.
- Comportamento externo mudou? sim — `views/auth/2fa.php:75-97` passa a redirecionar pelo status `401`, não por texto de mensagem, cobrindo bloqueio, expiração, replay e inelegibilidade sem distingui-los publicamente.
- Teste realizado: `tasks/test_security_two_factor_verification.php:268-320` provocou erro, bloqueio, sucesso, inelegibilidade e rate limit; confirmou os cinco eventos, correlação de 128 bits, hash de IP, ausência de OTP/hash do desafio e comportamento do frontend. As regressões de revogação global/suporte/tenant passaram com as novas colunas.
- Status: Corrigido parcialmente (telemetria de código concluída; alertas, retenção, acesso restrito e validação multinó requerem I14).

## AUTH-074 — Origem confiável no link de recuperação
- Endpoint: POST /auth/senha/recuperar
- Severidade original: Alto
- O que foi alterado: `app/Services/PasswordRecoveryRequestService.php:54-57,338-364`, `app/Services/AuthEmailOutboxService.php:110-127,210-218` e `app/Controllers/AuthController.php:203-257`; a origem sai exclusivamente de `APP_BASE_URL`, validada como origem HTTPS sem credenciais/query/fragmento, persistida criptografada e comparada novamente pelo worker; `Host` e headers encaminhados não participam da URL.
- Comportamento externo mudou? não — o contrato de sucesso permanece genérico; apenas o domínio do link passa a ser obrigatoriamente o configurado.
- Teste realizado: `php tasks/test_security_password_recovery_request.php` definiu `HTTP_HOST=host-controlado.example`, processou a outbox com remetente capturado e confirmou link iniciado pela `APP_BASE_URL` HTTPS, sem o host hostil; origem HTTP inválida falhou de modo uniforme e preservou o token anterior.
- Status: Corrigido parcialmente (geração no código concluída; allowlist de Host/SNI, vhost de descarte e cadeia proxy/WAF requerem I10).

## AUTH-075 — Limites compartilhados e outbox idempotente
- Endpoint: POST /auth/senha/recuperar
- Severidade original: Médio
- O que foi alterado: `app/Database/Migrations/122_password_recovery_request_hardening.sql:1-56`, `app/Services/PasswordRecoveryRequestService.php:59-195,229-305,408-432`, `app/Services/AuthEmailOutboxService.php:15-237`, `app/Services/AuthEmailOutboxDispatcher.php:1-65`, `tasks/process_auth_email_outbox.php:1-48`, `app/Controllers/AuthController.php:228-268` e `views/auth/recuperar_senha.php:73-103`; eventos sob lock implementam janelas deslizantes por e-mail/IP/global, repetição preserva o token e a mensagem existentes, token/outbox entram na mesma transação, o payload fica AES-256-GCM e é apagado após envio/expiração/falha final. A resposta FPM é fechada e a própria ação lança um processo CLI desacoplado, restrito ao queue ID interno; a fila de campanha tenant permanece inalterada.
- Comportamento externo mudou? sim — envio é assíncrono; excesso por IP/global retorna `429` e `Retry-After`, respeitado por cooldown na tela. Excesso por e-mail é suprimido com resposta genérica sem invalidar o link já entregue, evitando bloqueio provocado por terceiro.
- Teste realizado: a suíte criou um pedido e repetiu até a supressão, confirmou uma única outbox/token inalterado, forçou falha anterior ao aceite preservando token antigo, exercitou três falhas de entrega com descarte do bearer e nova solicitação recuperável, e provocou o 21º pedido do mesmo IP para obter `429`/espera positiva. A migration 122 e a sintaxe de limpeza foram validadas no MariaDB 10.11 staging/dev.
- Status: Corrigido parcialmente (despacho imediato pós-resposta e worker dedicado testados; `fastcgi_finish_request`/`exec`/PHP CLI e supervisão no PHP-FPM real requerem confirmação em I15).

## AUTH-076 — Canal temporal e SMTP síncrono removidos
- Endpoint: POST /auth/senha/recuperar
- Severidade original: Médio
- O que foi alterado: `app/Services/PasswordRecoveryRequestService.php:36-226,376-384` e `app/Controllers/AuthController.php:228-257`; a requisição não abre SMTP, executa consulta/limites/evento local em todos os caminhos e aplica piso de 90 ms, jitter pequeno e atraso progressivo controlado antes da mesma resposta genérica.
- Comportamento externo mudou? não — conta ativa, inativa, inexistente e e-mail inválido continuam recebendo o mesmo `200`, envelope e mensagem; somente limites independentes da existência retornam `429`.
- Teste realizado: a suíte mediu caminhos elegível e inexistente, confirmou piso mínimo em ambos e diferença abaixo do limite controlado, verificou estaticamente que o handler não chama `sendPasswordReset` e processou o envio apenas pelo worker injetado; o fluxo não realizou SMTP real.
- Status: Corrigido

## AUTH-077 — Bearer transferido para sessão e URL limpa
- Endpoint: POST /auth/senha/recuperar
- Severidade original: Médio
- O que foi alterado: `app/Controllers/AuthController.php:259-385`, `views/auth/redefinir_senha.php:1-121` e `public/assets/css/auth_sensitive.css:1-44`; a landing valida o token, regenera a sessão, guarda-o por cinco minutos e responde `303` para `/senha/redefinir/` inclusive quando inválido; o DOM recebe apenas uma troca aleatória vinculada à sessão. A página define `no-store`, `no-referrer`, CSP/frame protection e removeu CSS/JS de terceiros.
- Comportamento externo mudou? sim — após abrir o link, o navegador fica imediatamente em URL sem query e o formulário envia `exchange`, não o bearer. Consumidores diretos legados do POST de conclusão ainda podem enviar `token` enquanto o endpoint seguinte não é migrado.
- Teste realizado: a suíte confirmou redirecionamento limpo, regeneração/estado de sessão no handler, ausência de `resetToken` e CDN na página, presença de `resetExchange` e headers defensivos; PHP e JavaScript renderizado passaram em lint/sintaxe.
- Status: Corrigido parcialmente (exposição após a landing foi removida; a primeira requisição ainda precisa de redação no Apache/proxy/coletores e tratamento de logs históricos em I5).

## AUTH-078 — Auditoria própria para solicitação anônima
- Endpoint: POST /auth/senha/recuperar
- Severidade original: Informativo
- O que foi alterado: `app/Database/Migrations/122_password_recovery_request_hardening.sql:58-79` e `app/Services/PasswordRecoveryRequestService.php:184-215,307-336,386-405`; `anonymous_security_events` registra correlação de 128 bits, HMAC estável e contextual de e-mail/IP direto, resultado/motivo internos, usuário/queue ID quando aplicável e metadados mínimos, sem depender da sessão ou expor identificadores ao cliente.
- Comportamento externo mudou? não — resultado interno, existência, hashes e IDs nunca entram na resposta pública.
- Teste realizado: a suíte provocou `queued`, `not_eligible`, `idempotent`, `suppressed`, `rate_limited` e falha interna auditável; confirmou correlação/HMAC/queue ID e ausência de e-mail, IP e bearer em claro nos eventos. O logger operacional também recebe somente hashes, correlação, resultado e classe de erro.
- Status: Corrigido parcialmente (evento durável concluído; alertas, retenção e controle de acesso operacional requerem I15).

## AUTH-079 — Revogação de sessões e notificação independente
- Endpoint: POST /auth/senha/redefinir
- Severidade original: Alto
- O que foi alterado: `app/Services/PasswordResetCompletionService.php:142-218,318-350` incrementa `credential_version`, remove desafios 2FA e aceita a notificação na outbox no mesmo commit; `app/Core/Session.php:13-92` valida a versão uma vez na inicialização de toda sessão; `public/admin/shz/api-docs/index.php:5-25` passou a usar essa inicialização; `app/Services/AuthEmailOutboxService.php:15-220`, `app/Services/AuthMailerService.php:43-48,165-179` e `app/Controllers/AuthController.php:362-380` entregam a confirmação por canal independente após fechar a resposta, sem misturar com mala direta.
- Comportamento externo mudou? sim — sessões e estados 2FA anteriores deixam de valer imediatamente na próxima requisição; a resposta de sucesso mantém seu contrato e o titular recebe um novo e-mail confirmando a alteração.
- Teste realizado: `tasks/test_security_password_reset_completion.php` confirmou incremento único, recusa da sessão antiga em `Session::start()`, aceitação da versão nova, exclusão do desafio, payload de notificação criptografado sem senha/token, entrega pelo worker injetado e apagamento do payload. A regressão 2FA também passou.
- Status: Corrigido parcialmente (código e teste local concluídos; propagação multinó, runtime PHP-FPM e supervisão da notificação requerem I16).

## AUTH-080 — Consumo atômico e concorrente do token
- Endpoint: POST /auth/senha/redefinir
- Severidade original: Médio
- O que foi alterado: `app/Services/PasswordResetCompletionService.php:66-218` bloqueia token/identidade com `FOR UPDATE`, consome condicionalmente `used_at IS NULL` antes da escrita e confirma consumo, senha, versão, 2FA, histórico, auditoria e outbox em uma única transação; falhas revertem tudo.
- Comportamento externo mudou? não — sucesso e erro de token mantêm status/envelope; a garantia interna passa a ser de uso único mesmo sob corrida.
- Teste realizado: dois processos usaram simultaneamente o mesmo token com senhas distintas; exatamente um concluiu, a senha final correspondeu a um único vencedor, `credential_version` e histórico avançaram uma vez e o outro processo recebeu recusa sem sobrescrever o resultado.
- Status: Corrigido

## AUTH-081 — Elegibilidade atual da identidade no aceite
- Endpoint: POST /auth/senha/redefinir
- Severidade original: Médio
- O que foi alterado: `app/Services/PasswordResetCompletionService.php:68-98,279-316` inclui tenant no lock e aceita somente finalidades/papéis conhecidos; recuperação/reset/convite tenant exigem conta ativa e tenant ativo para papéis tenant, enquanto convite global exige `super_admin`, `tenant_id=NULL` e status pendente.
- Comportamento externo mudou? sim — token ligado a conta/tenant inativo, papel/escopo incompatível ou finalidade desconhecida recebe o mesmo `422` de link inválido, sem alterar senha nem consumir o token.
- Teste realizado: integração recusou separadamente conta inativa, tenant inativo e finalidade desconhecida, verificou rollback, e preservou os fluxos válidos de recuperação, convite tenant e ativação global.
- Status: Corrigido

## AUTH-082 — Política central de senha na conclusão
- Endpoint: POST /auth/senha/redefinir
- Severidade original: Baixo
- O que foi alterado: `app/Services/PasswordResetCompletionService.php:116-174` chama o `PasswordPolicyService` compartilhado antes do hash e grava histórico limitado; `views/auth/redefinir_senha.php:85-100` mede também o máximo de 72 bytes no consumidor, alinhado ao backend.
- Comportamento externo mudou? sim — além de mínimo 12/força, senhas acima de 72 bytes, comprometidas ou presentes no histórico recente são recusadas com mensagem específica; o formato de resposta não mudou.
- Teste realizado: integração recusou senha com 76 bytes e reutilização da senha recém-definida, comprovou que a falha não consome o token, e as regressões de criação global confirmaram senha curta/comprometida e fluxo forte válido.
- Status: Corrigido

## AUTH-083 — Eventos anônimos da conclusão de senha
- Endpoint: POST /auth/senha/redefinir
- Severidade original: Informativo
- O que foi alterado: `app/Services/PasswordResetCompletionService.php:46-55,183-210,398-468` grava `PASSWORD_RESET_COMPLETION` para sucesso, recusa e falha auditável com correlação de 128 bits, HMAC contextual de identidade/desafio/IP direto, usuário/queue ID quando conhecidos, propósito, resultado e motivo; o evento de sucesso entra no commit da credencial e falhas são persistidas após rollback, sem senha/token.
- Comportamento externo mudou? não — correlação, hashes, motivos internos e IDs não são serializados; `app/Controllers/AuthController.php:362-367` remove explicitamente o queue ID interno antes da resposta.
- Teste realizado: integração confirmou evento de sucesso e recusas, hashes de 64 caracteres, vínculo ao usuário/fila quando aplicável e ausência da senha/bearer no evento; o teste estático confirmou que o queue ID não chega ao frontend.
- Status: Corrigido parcialmente (eventos duráveis concluídos; alertas, retenção e acesso operacional requerem I16).

## AUTH-100 — Revogação no alias global de reset
- Endpoint: POST /admin/shz/api/users/reset-password
- Severidade original: Alto
- O que foi alterado: `public/index.php:328` liga o alias por query ao mesmo handler; `app/Controllers/UserController.php:1058-1110` documenta o contrato e delega; `app/Services/CredentialResetService.php:100-292` bloqueia o alvo e, na mesma transação, substitui a credencial por segredo desconhecido, incrementa `credential_version`, remove tokens/desafios 2FA, emite convite e registra o sucesso.
- Comportamento externo mudou? sim — sessões, links e estados 2FA anteriores deixam de valer; a resposta informa convite e nunca devolve senha.
- Teste realizado: `tasks/test_security_global_credential_reset_query_alias.php` confirmou a convergência exata do alias e executou a suíte integral, que verificou versão `1→2`, recusa da sessão antiga, token administrativo novo, exclusão do 2FA e destinatário correto.
- Status: Corrigido parcialmente (revogação local e titular testados; propagação multinó e aviso independente aos demais responsáveis requerem I13).

## AUTH-101 — Autorização atual no alias global
- Endpoint: POST /admin/shz/api/users/reset-password
- Severidade original: Médio
- O que foi alterado: `app/Services/CredentialResetService.php:100-178,329-380,457-489,525-551` relê sob lock ator/status/papel global, grants e overrides, resolve apenas alvo `super_admin` global, recusa impersonação e autorreset administrativo e exige confirmação mais senha+2FA recentes; o alias usa exatamente o mesmo handler e não possui autorização paralela.
- Comportamento externo mudou? sim — sessão inativa/rebaixada, permissão revogada ou modo suporte recebe `403`; confirmação ausente ou autorreset recebe `422`, e autenticação antiga recebe `428`, mesmo que a sessão serializada anteriormente autorizasse a ação.
- Teste realizado: `tasks/test_security_global_credential_reset_query_alias.php:24-39,84-99` confirmou a convergência do alias, `recent_auth`, `confirmed`, OpenAPI `422/428` e executou a integração que negou autorreset, autenticação vencida, impersonação, override atual e ator inativado sem modificar o alvo.
- Status: Corrigido parcialmente (revalidação, autorreset e step-up concluídos; regra final para alvo inativo e segunda aprovação permanecem no roadmap de P4).

## AUTH-102 — Convite substitui senha provisória no alias
- Endpoint: POST /admin/shz/api/users/reset-password
- Severidade original: Médio
- O que foi alterado: `app/Controllers/UserController.php:1082-1110`, `app/Services/CredentialResetService.php:187-292,659-691` e `views/pages/users.php:428-451` removem senha provisória/`new_password` do contrato e DOM; o titular recebe token de 256 bits, por hash, finalidade/emissor, uso único e 30 minutos. O handler define `Cache-Control: no-store, private` e `Pragma: no-cache`.
- Comportamento externo mudou? sim — o operador vê somente a confirmação do convite; o `200` contém `user`, expiração e idempotência, nunca senha.
- Teste realizado: a suíte confirmou token de 64 hexadecimais, hash/finalidade/emissor/TTL, ausência de senha na resposta/handler/DOM, consumo do alias pela tela e headers explícitos; OpenAPI foi regenerado e validado.
- Status: Corrigido parcialmente (P1 e headers de código concluídos; efetividade do cache em PHP-FPM/proxy/CDN requer I7).

## AUTH-103 — Serialização, idempotência e limite no alias
- Endpoint: POST /admin/shz/api/users/reset-password
- Severidade original: Baixo
- O que foi alterado: `app/Services/CredentialResetService.php:100-178,180-292,525-657`, `app/Controllers/UserController.php:1108-1176`, `views/pages/users.php:416-438` e `public/assets/js/credential_reset.js:46-145`; o alias compartilha lock, convite idempotente, limites, confirmação explícita, autenticação recente, `Retry-After`, compensação e bloqueio visual da rota canônica.
- Comportamento externo mudou? sim — sem confirmação retorna `422`, autenticação antiga retorna `428`, repetição retorna `already_pending=true`, excesso retorna `429` e falha SMTP retorna `503` preservando a credencial anterior; a tela conduz o step-up pela rota canônica.
- Teste realizado: `tasks/test_security_global_credential_reset_query_alias.php:52-99` validou o consumidor canônico, o cliente compartilhado e o contrato do alias; a integração incluída confirmou confirmação, janela de 15 minutos, um único envio/incremento, limite persistente e compensação completa.
- Status: Corrigido.

## AUTH-104 — Auditoria global correta no alias
- Endpoint: POST /admin/shz/api/users/reset-password
- Severidade original: Informativo
- O que foi alterado: `app/Services/CredentialResetService.php:122-180,267-324,694-754` registra REQUESTED/DENIED/INVITATION_ISSUED/IDEMPOTENT com `tenant_id/effective_tenant_id=NULL`, escopo global, resultado, motivo, correlação, `step_up=password_and_two_factor` e instante real da autenticação recente; impersonação é recusada, sucesso depende do evento transacional e falha simultânea da auditoria/fallback gera `ERROR` operacional sem dados sensíveis.
- Comportamento externo mudou? sim — o alias retorna `403` durante impersonação; eventos e diagnóstico não entram no payload.
- Teste realizado: a suíte provocou sucesso, autenticação expirada, repetição, negações, rate limit e falha de entrega; confirmou os quatro eventos, escopo nulo, reason code, correlação, step-up/data reais, mascaramento e ausência de senha/token/hash. A regressão verificou também a presença do diagnóstico de indisponibilidade da trilha.
- Status: Corrigido parcialmente (trilha e diagnóstico de código concluídos; alertas/volume no monitoramento requerem I13).

## AUTH-111 — Revalidação atual do ator de suporte
- Endpoint: POST /admin/shz/impersonate
- Severidade original: Alto
- O que foi alterado: `app/Services/RecentAuthenticationService.php:7-35`, `app/Controllers/AuthController.php:254-453,925`, `app/Services/ImpersonationService.php:47-145`, `app/Controllers/ShzAdminController.php:1914-1995`, `public/assets/js/support_mode.js:1-173` e `views/layouts/main.php:167-214`; além da releitura contínua já existente, login completo/step-up registra autenticação recente por 15 minutos e o serviço recusa início com `428` quando senha+2FA precisam ser confirmados novamente.
- Comportamento externo mudou? sim — o modal explica que a confirmação protege uma operação sensível sem reduzir as 6 horas do login, confirma senha e código por e-mail dentro do fluxo e então inicia o suporte.
- Teste realizado: `tasks/test_security_impersonation.php` recusou autenticação com 901 segundos e aceitou estado recente; as suítes `test_security_login_authentication.php` e `test_security_two_factor_verification.php` passaram para senha/rate limit, desafio, elegibilidade e consumo único; OpenAPI e lints PHP/JS passaram.
- Status: Corrigido parcialmente (step-up e revalidação concluídos; validação multinó/monitoramento requer I17).

## AUTH-112 — Identidade real separada do contexto efetivo
- Endpoint: POST /admin/shz/impersonate
- Severidade original: Médio
- O que foi alterado: `app/Controllers/ShzAdminController.php:1802-1808,1906-1964` e `app/Services/ImpersonationService.php:68-101`; a quick-action e o endpoint dedicado convergem no mesmo serviço, enquanto a sessão separa `real_actor_id` de `tenant_id` efetivo e associa versão, início, correlação e nonce à transição.
- Comportamento externo mudou? não — o envelope de sucesso e o redirecionamento usados pela tela permanecem; a separação é interna. O ator ainda conserva as permissões atuais de superadmin porque a matriz mínima e as fronteiras adicionais aguardam P5.
- Teste realizado: `tasks/test_security_impersonation.php:130-160,311-318` validou ator/tenant separados, correlação/nonce e a convergência das duas entradas no mesmo método; a restauração central removeu features e tenant efetivos sem perder a identidade real.
- Status: Corrigido parcialmente (contexto real/efetivo consolidado; permissões mínimas e proibição abrangente de ações SHZ/cross-tenant aguardam P5).

## AUTH-113 — Revalidação e encerramento automático do suporte
- Endpoint: POST /admin/shz/impersonate
- Severidade original: Médio
- O que foi alterado: `app/Services/ImpersonationService.php:17,47-145,187-254`, `app/Controllers/ShzAdminController.php:1943-1995`, `app/Core/Session.php:160-228` e `views/layouts/main.php:147-162`; o contexto recebe `expires_at=started_at+3600`, verificado em toda requisição sem renovação por atividade, e o banner mostra o horário-limite e o retorno automático ao painel SHZ.
- Comportamento externo mudou? sim — após 60 minutos o modo suporte termina automaticamente, mas a sessão global elegível continua autenticada; atividade dentro do tenant não amplia o prazo.
- Teste realizado: `tasks/test_security_impersonation.php` confirmou TTL exato, recusou contexto vencido com `impersonation_ttl_expired` e comprovou que a saída preserva a identidade global; o fluxo de auto-stop real por mudança de estado também passou.
- Status: Corrigido

## AUTH-114 — Impersonação aninhada rejeitada
- Endpoint: POST /admin/shz/impersonate
- Severidade original: Baixo
- O que foi alterado: `app/Services/ImpersonationService.php:34-65`, `app/Controllers/ShzAdminController.php:1906-1945` e `docs/api/openapi.yaml:10752-10792`; uma transição com `is_impersonating` ativo recebe `409`, o snapshot original é criado canonicamente como superadmin global, e nonce/versão/correlação identificam o único contexto. A quick-action usa exatamente a mesma implementação.
- Comportamento externo mudou? sim — tentar iniciar suporte novamente exige primeiro encerrar o contexto atual e retorna `409` com mensagem explícita; o frontend existente apresenta a mensagem no toast e reabilita o botão.
- Teste realizado: `tasks/test_security_impersonation.php:162-166,311-318` confirmou o `409/impersonation_already_active`, ausência de segunda ativação e convergência das rotas; o teste de sessão confirmou restauração canônica sem tenant intermediário.
- Status: Corrigido

## AUTH-115 — Início condicionado a auditoria durável
- Endpoint: POST /admin/shz/impersonate
- Severidade original: Informativo
- O que foi alterado: `app/Services/ImpersonationService.php:47-145,646-769`, `app/Controllers/ShzAdminController.php:1840-1995`, `public/assets/js/support_mode.js:1-173` e `views/layouts/main.php:167-214`; além da trilha transacional obrigatória, chamado e finalidade passam a ser obrigatórios e são gravados com autenticação recente, início e expiração antes de liberar o contexto.
- Comportamento externo mudou? sim — o operador precisa informar referência do chamado e finalidade; a tela explica o motivo, o prazo e a auditoria antes da confirmação. Aprovador permanece no roadmap pela ausência atual de níveis de superadmin.
- Teste realizado: `tasks/test_security_impersonation.php` confirmou validação, persistência e correlação de chamado/finalidade/autenticação recente/expiração, ausência do nonce e rollback em falha de auditoria; o teste estático cobre o modal compartilhado nas duas telas.
- Status: Corrigido parcialmente (trilha, justificativa e ticket concluídos; alertas/retenção/imutabilidade requerem I17).

## AUTH-116 — XSS armazenado no tenant e aviso público
- Endpoint: POST /admin/shz/api/sindicatos
- Severidade original: Alto
- O que foi alterado: `app/Services/TenantProvisioningService.php:80-85,239-293` valida nome, subdomínio e dados do administrador; `views/pages/shz_tenants.php:186-293` reconstrói as linhas por DOM e `textContent`; `app/Services/PrivacyNoticeService.php:99-205` escapa tokens antes da substituição e sanitiza o HTML final por allowlist; `app/Controllers/PublicController.php:23-28` aplica CSP, anti-framing, `nosniff` e política de Referer na página pública.
- Comportamento externo mudou? sim — nomes com controles ou marcação e subdomínios fora do formato DNS recebem `422`; valores históricos maliciosos passam a aparecer como texto, não como HTML executável. A CSP foi limitada à página pública corrigida porque as demais telas ainda possuem scripts inline e seriam quebradas por uma aplicação global imediata.
- Teste realizado: `tasks/test_security_tenant_provisioning.php:255-288,416-445` recusou nome/subdomínio malicioso, renderizou um token histórico com `<img>` como texto e removeu `javascript:`, handler, `<script>` e o sink `innerHTML`; `node --check /tmp/shz_tenants_inline.js` validou o JavaScript extraído.
- Status: Corrigido

## AUTH-117 — Autorização atual e dedicada no provisionamento
- Endpoint: POST /admin/shz/api/sindicatos
- Severidade original: Médio
- O que foi alterado: `app/Security/Permissions.php:12,84`, `app/Database/Migrations/124_tenant_provisioning_hardening.sql:1-17`, `app/Services/TenantProvisioningService.php:45-102,115-154,173-213,490-513`, `app/Controllers/ShzAdminController.php:198-279` e `views/pages/shz_tenants.php:159-191` criam/exigem `shz.tenants.create`, releem sob lock o ator e suas permissões atuais, recusam impersonação e condicionam a criação a confirmação explícita e senha+2FA confirmados nos últimos 15 minutos. Limites `NULL` são preservados como ilimitados conforme P6; chamado não é obrigatório na política atual, e aprovador independente permanece no roadmap.
- Comportamento externo mudou? sim — além dos `403` de autorização atual, ausência de `confirmed=true` retorna `422` e autenticação completa vencida retorna `428`; o modal apresenta o resumo e o impacto, explica a nova confirmação e esclarece que ela não reduz nem encerra a sessão normal de 6 horas. Após o step-up, o consumidor repete a criação e mantém o `201` existente.
- Teste realizado: `tasks/test_security_tenant_provisioning.php:115-175,284-307,532-574` confirmou recusa sem confirmação, recusa com autenticação de 901 segundos, sucesso com estado recente, P6 finito e `NULL` ilimitado, permissão atual, impersonação e integração controller/view/OpenAPI. As regressões de criação de usuário, reset, impersonação, login e 2FA também passaram.
- Status: Corrigido parcialmente (autorização atual, confirmação, step-up e P6 concluídos; aprovador independente/hierarquia permanecem no roadmap, e validação multinó/monitoramento requer I18).

## AUTH-118 — Administrador criado por convite do titular
- Endpoint: POST /admin/shz/api/sindicatos
- Severidade original: Médio
- O que foi alterado: `views/pages/shz_tenants.php`, `app/Controllers/ShzAdminController.php` e `app/Services/TenantProvisioningService.php` removem `admin_password`, criam o administrador com status `0` e segredo interno inutilizável, e enfileiram convite cifrado de 256 bits, uso único e 7 dias; `app/Services/AuthEmailOutboxService.php` entrega somente para alvo/tenant elegível e apaga o bearer; `app/Services/PasswordResetCompletionService.php` aplica P3 e ativa o titular no aceite.
- Comportamento externo mudou? sim — o operador não define nem recebe senha; o `201` retorna IDs, `admin_status=pending_activation` e expiração, e a tela informa que o titular definirá a própria senha pelo convite.
- Teste realizado: `tasks/test_security_tenant_provisioning.php:120-231,429-450` confirmou admin pendente, token/hash/finalidade/emissor/TTL, payload cifrado, envio ao destinatário correto, apagamento do bearer, rejeição de senha fraca sem consumo/ativação, aceite forte com status `1` e versão `2`, além da ausência de `admin_password` na view e no OpenAPI.
- Status: Corrigido

## AUTH-119 — Validação do destinatário do administrador
- Endpoint: POST /admin/shz/api/sindicatos
- Severidade original: Médio
- O que foi alterado: `app/Services/UserCreationService.php:408-446` expõe a normalização compartilhada de nome/e-mail, recusando controles, CR/LF, tamanho e formato inválido; `app/Services/TenantProvisioningService.php:269-293,336-402` reutiliza essa validação e mantém destinatário/token cifrados na outbox; `app/Services/AuthEmailOutboxService.php:171-202` entrega pelo mailer de autenticação dedicado e apaga o payload após sucesso.
- Comportamento externo mudou? sim — e-mail inválido ou com CR/LF recebe `422` antes de qualquer envio ou criação; e-mail válido preserva o fluxo de convite.
- Teste realizado: `tasks/test_security_tenant_provisioning.php:184-202,272-290` confirmou destinatário correto, payload sem e-mail em claro e rejeição de CR/LF. As regressões dos demais fluxos que reutilizam a validação/outbox passaram.
- Status: Corrigido parcialmente (validação e isolamento de código concluídos; rejeição pelo transporte SMTP real de homologação requer I6).

## AUTH-120 — Provisionamento condicionado a auditoria durável
- Endpoint: POST /admin/shz/api/sindicatos
- Severidade original: Informativo
- O que foi alterado: `app/Services/TenantProvisioningService.php:45-213,302-446,490-513` reúne solicitação, tenant, admin pendente, convite cifrado, limites/defaults e `TENANT_PROVISION_REQUESTED/CREATED` mais `TENANT_ADMIN_INVITED` na mesma transação; falha de qualquer evento reverte o domínio e recusas geram `TENANT_PROVISION_DENIED` sem segredo. A trilha registra `step_up=password_and_two_factor`, o instante real da autenticação recente e as políticas vigentes (`ticket=not_required_current_policy`, `approver=roadmap_pending`, limites `NULL` ilimitados). Foi usada auditoria transacional direta porque garante “sem evento, sem criação”; publicação/alerta externo permanece em I18.
- Comportamento externo mudou? sim — a confirmação explícita e o step-up podem produzir `422`/`428`, mas dados de auditoria e correlação continuam internos. Indisponibilidade da auditoria retorna `500` sem deixar tenant parcial.
- Teste realizado: `tasks/test_security_tenant_provisioning.php:310-414` confirmou os eventos obrigatórios, os campos reais de step-up/autenticação/políticas atuais, ausência de bearer/senha e rollback total sob falha induzida em `TENANT_PROVISION_CREATED`; recusas também foram verificadas sem alteração parcial.
- Status: Corrigido parcialmente (atomicidade e eventos locais concluídos; monitoramento, notificação independente, retenção/imutabilidade e reconciliação requerem I18).

## AUTH-011 — Dependências removidas do caminho da nova senha
- Endpoint: GET /senha/redefinir
- Severidade original: Alto
- O que foi alterado: `views/auth/redefinir_senha.php:1-9,35-66` carrega somente CSS e JavaScript locais; o código inline foi extraído para `public/assets/js/password_reset.js:1-94`; `app/Controllers/AuthController.php:413-420` envia CSP com `default-src 'none'`, `script-src/style-src/connect-src/form-action` mínimos, sem `unsafe-inline` e sem autorização de CDN.
- Comportamento externo mudou? não — alternância de visibilidade, validação, envio JSON, toast e redirecionamento continuam disponíveis; a implementação agora é um asset versionado da própria aplicação.
- Teste realizado: `node --check public/assets/js/password_reset.js` passou; `tasks/test_security_password_recovery_request.php:301-329` confirmou ausência de CDN/script inline, CSP estrita, asset local, envio da troca e ausência de `innerHTML`. A resposta HTTP real carregou apenas `/assets/js/password_reset.js` sob `script-src 'self'`.
- Status: Corrigido

## AUTH-012 — Bearer transferido para estado curto e URL limpa
- Endpoint: GET /senha/redefinir
- Severidade original: Médio
- O que foi alterado: `app/Controllers/AuthController.php:264-326,328-370,413-420` valida a landing, regenera a sessão, guarda o bearer por cinco minutos com troca aleatória de 256 bits, responde `303` para a URL limpa e invalida o grant ao concluir, expirar ou cancelar; `views/auth/redefinir_senha.php:35-61` expõe somente a troca vinculada à sessão. A resposta envia `no-store, private, max-age=0` e `no-referrer`.
- Comportamento externo mudou? sim — o link inicial é imediatamente substituído por `/senha/redefinir/`; o POST da tela usa `exchange`, não o bearer, e “Voltar ao login” passa por cancelamento server-side antes do `303` ao login.
- Teste realizado: `tasks/test_security_password_recovery_request.php:166-193,304-329` confirmou corpo vazio na landing, rotação do ID, grant/troca, ausência do bearer no HTML limpo e remoção do grant no cancelamento. Teste HTTP confirmou `Cache-Control: no-store, private, max-age=0` e `Referrer-Policy: no-referrer`.
- Status: Corrigido parcialmente (exposição após a landing e no DOM foi removida; a primeira query, coletores e logs históricos ainda requerem I5).

## AUTH-013 — Formulário protegido contra framing
- Endpoint: GET /senha/redefinir
- Severidade original: Baixo
- O que foi alterado: `app/Controllers/AuthController.php:413-420` envia simultaneamente CSP `frame-ancestors 'none'` e `X-Frame-Options: DENY`, além de restringir `form-action` à própria origem.
- Comportamento externo mudou? sim — navegadores não devem permitir que a página seja enquadrada por outra origem; o uso direto permanece igual.
- Teste realizado: a asserção automatizada em `tasks/test_security_password_recovery_request.php:311-316` exige ambos os headers e a política de formulário; requisição HTTP local confirmou os valores efetivos na resposta `200`.
- Status: Corrigido parcialmente (headers de aplicação concluídos; efetividade depois de PHP-FPM, proxy/CDN e cache requer I4).

## AUTH-014 — Campos compatíveis com gerenciadores de senha
- Endpoint: GET /senha/redefinir
- Severidade original: Informativo
- O que foi alterado: `views/auth/redefinir_senha.php:35-56` agrupa os controles em formulário semântico, define `name="password"` e `name="password_confirm"`, aplica `autocomplete="new-password"` nos dois campos e usa botão `submit`; `public/assets/js/password_reset.js:43-74` preserva a validação e o contrato JSON no evento de envio.
- Comportamento externo mudou? não — o usuário continua definindo e confirmando a senha na mesma tela, agora com reconhecimento adequado para geração, colagem e armazenamento pelo gerenciador do navegador.
- Teste realizado: `tasks/test_security_password_recovery_request.php:321-329` confirmou formulário, nomes, dois atributos `new-password` e handler de `submit`; a suíte de conclusão passou, comprovando que o fluxo principal continua funcionando.
- Status: Corrigido

## AUTH-084 — Revogação global na troca autenticada
- Endpoint: POST /api/perfil/senha
- Severidade original: Alto
- O que foi alterado: `app/Services/OwnPasswordChangeService.php:150-219,472-508` altera senha e `credential_version`, expira mensagens de recuperação e apaga seu bearer, remove todos os tokens e desafios 2FA, preserva histórico, aceita notificação cifrada na outbox e auditoria no mesmo commit; `app/Controllers/UserController.php:1326-1352` remove o estado 2FA local, atualiza a versão e regenera a sessão corrente ou a destrói por escolha, depois dispara a notificação dedicada.
- Comportamento externo mudou? sim — todas as outras sessões perdem validade; a resposta informa `logout_current` e `redirect`, e a tela oferece encerrar também a sessão atual. O titular recebe confirmação por e-mail sem bloquear a resposta HTTP.
- Teste realizado: `tasks/test_security_own_password_change.php:109-213` confirmou versão `1→2`, recusa da versão antiga, aceitação da atual, exclusão de token/código 2FA, expiração/limpeza da recuperação pendente, histórico e entrega única da notificação com payload apagado. As regressões de reset, recuperação, 2FA e impersonação passaram.
- Status: Corrigido

## AUTH-085 — Limite da confirmação da senha atual
- Endpoint: POST /api/perfil/senha
- Severidade original: Médio
- O que foi alterado: `app/Services/OwnPasswordChangeService.php:75-124,307-432` usa buckets persistentes e bloqueados por usuário, sessão e IP direto, janela de 15 minutos, atrasos de 100/200/400/800/1200 ms e eventos `OWN_PASSWORD_CHANGE_DENIED/RATE_LIMITED` com hashes/correlação, nunca senha; na quinta falha retorna `429`. `app/Controllers/UserController.php:1302-1320` envia `Retry-After`, destrói a sessão suspeita e exige novo login/2FA; `views/pages/perfil.php:163-176` limpa os campos e redireciona.
- Comportamento externo mudou? sim — as quatro primeiras confirmações incorretas recebem `401` com atraso; a quinta e tentativas durante a janela recebem `429`, invalidam a sessão e redirecionam ao login, sem bloqueio permanente da conta.
- Teste realizado: `tasks/test_security_own_password_change.php:257-307` confirmou quatro recusas, quinto `429`, espera positiva, progressão exata, bloqueio inclusive com senha correta enquanto a janela está ativa, três eventos sem senha e sinalização de invalidação da sessão.
- Status: Corrigido

## AUTH-086 — Elegibilidade relida na mesma transação
- Endpoint: POST /api/perfil/senha
- Severidade original: Médio
- O que foi alterado: `app/Services/OwnPasswordChangeService.php:72-76,238-303` relê o usuário sob `FOR UPDATE` e exige status ativo, papel idêntico, `credential_version` atual e escopo coerente; superadmin só é aceito globalmente, papéis tenant exigem vínculo e tenant ativo, e impersonação é recusada. `app/Controllers/UserController.php:1302-1320` destrói sessões inativas ou obsoletas.
- Comportamento externo mudou? sim — usuário inativado, papel/tenant/versão divergente recebe `403` e precisa autenticar novamente; superadmin em modo suporte deve encerrá-lo antes de trocar a própria senha.
- Teste realizado: `tasks/test_security_own_password_change.php:234-256` negou impersonação sem destruir o contexto e negou papel obsoleto/tenant suspenso exigindo invalidação da sessão; o fluxo elegível foi concluído sob lock.
- Status: Corrigido

## AUTH-087 — Política central e limite efetivo do hash
- Endpoint: POST /api/perfil/senha
- Severidade original: Baixo
- O que foi alterado: `app/Controllers/UserController.php:1273-1301` limita o JSON a 4 KiB antes do serviço; `app/Services/OwnPasswordChangeService.php:52-64,127-192` limita a senha atual, aplica `PasswordPolicyService` à nova senha com hash atual e histórico e registra hash anterior/nova credencial; `views/pages/perfil.php:59-88,138-160` comunica mínimo 12, máximo 72 bytes, mede UTF-8 e envia a opção de sessão.
- Comportamento externo mudou? sim — senha igual/recente, comprometida, fraca ou acima de 72 bytes recebe `422`; payload acima de 4 KiB recebe `413`. A interface foi alinhada ao mínimo de 12 e ao máximo efetivo do bcrypt.
- Teste realizado: `tasks/test_security_own_password_change.php:183-232,309-319` comprovou histórico da senha anterior/atual, recusa de reutilização, senha comprometida e 76 bytes sem alterar a versão, além dos limites equivalentes no controller/frontend.
- Status: Corrigido

## AUTH-008 — Dependências externas removidas da recuperação
- Endpoint: GET /senha/recuperar
- Severidade original: Alto
- O que foi alterado: `views/auth/recuperar_senha.php:1-9,22-55` remove CDN, estilo e JavaScript inline e carrega somente `style.css`, `auth_sensitive.css` e `password_recovery.js` locais; `public/assets/js/password_recovery.js:1-82` contém o comportamento revisável; `app/Controllers/AuthController.php:197-203,414-421` aplica a CSP comum com fontes mínimas e sem `unsafe-inline`.
- Comportamento externo mudou? não — solicitação, mensagens genéricas, toast e cooldown continuam; apenas a cadeia de assets passa a ser integralmente versionada na aplicação.
- Teste realizado: `tasks/test_security_password_recovery_form.php:16-76` confirmou ausência de URL externa, scripts/estilos inline, asset local e CSP restrita; `node --check public/assets/js/password_recovery.js` passou. A resposta HTTP real carregou apenas o script local sob `script-src 'self'`.
- Status: Corrigido

## AUTH-009 — Solicitação protegida contra framing
- Endpoint: GET /senha/recuperar
- Severidade original: Baixo
- O que foi alterado: `app/Controllers/AuthController.php:197-203,414-421` faz o GET usar o emissor comum de páginas sensíveis, enviando CSP `frame-ancestors 'none'`, `form-action 'self'` e `X-Frame-Options: DENY`.
- Comportamento externo mudou? sim — a tela deixa de poder ser enquadrada por outras origens; navegação direta e envio same-origin permanecem iguais.
- Teste realizado: `tasks/test_security_password_recovery_form.php:63-76` exige a chamada ao emissor e os dois controles anti-framing; requisição HTTP local confirmou os headers efetivos em resposta `200`.
- Status: Corrigido parcialmente (headers de aplicação concluídos; efetividade após PHP-FPM, proxy/CDN e cache requer I4).

## AUTH-010 — E-mail removido do DOM após solicitação
- Endpoint: GET /senha/recuperar
- Severidade original: Informativo
- O que foi alterado: `views/auth/recuperar_senha.php:22-39` usa formulário semântico com `name="email"`, `autocomplete="username"`, `inputmode=email`, tamanho máximo e botão submit; `public/assets/js/password_recovery.js:28-57` lê pelo formulário e, no sucesso genérico, zera o input e remove todo o formulário antes de mostrar a confirmação. Nenhum storage é usado.
- Comportamento externo mudou? não — o visitante continua recebendo a mesma confirmação genérica; o formulário é substituído visualmente, em vez de apenas receber `d-none` com o dado ainda presente.
- Teste realizado: `tasks/test_security_password_recovery_form.php:38-62` confirmou semântica/autofill, limpeza, `form.remove()`, ausência de storage/`innerHTML` e preservação de `429/Retry-After`; a suíte completa do POST passou.
- Status: Corrigido

## AUTH-017 — Dependência externa removida da página de credenciais
- Endpoint: GET /login
- Severidade original: Alto
- O que foi alterado: `views/auth/login.php:24-31,69` remove o CSS/JavaScript beta do jsDelivr e qualquer script inline, carregando `auth_sensitive.css` e `login.js` locais; `public/assets/js/login.js:1-83` preserva o envio JSON, alternância de senha, toast por `textContent` e redirecionamento sem Bootstrap; `app/Controllers/AuthController.php:25-38,415-423` aplica CSP estrita sem `unsafe-inline` ou origem externa. A recomendação de hospedar o Tabler localmente foi substituída pela remoção integral porque esta tela usa CSS local suficiente e não precisa desse pacote.
- Comportamento externo mudou? não — o formulário, mensagens e redirecionamentos mantêm o contrato existente; a implementação visual/comportamental deixa apenas de depender de código fornecido por terceiro.
- Teste realizado: `tasks/test_security_login_form.php:34-45,63-82` confirmou ausência de CDN, asset/estilo/script externos ou inline, dependência Bootstrap e sinks HTML, além da CSP mínima. `node --check public/assets/js/login.js` e a resposta HTTP real com somente o script local passaram.
- Status: Corrigido

## AUTH-018 — Login protegido contra framing
- Endpoint: GET /login
- Severidade original: Baixo
- O que foi alterado: `app/Controllers/AuthController.php:25-38,415-423` faz a tela usar o emissor comum que envia CSP `frame-ancestors 'none'`, restringe `form-action` à origem e adiciona `X-Frame-Options: DENY`.
- Comportamento externo mudou? sim — navegadores não devem permitir que a tela de login seja enquadrada; a navegação direta e o POST same-origin permanecem iguais.
- Teste realizado: `tasks/test_security_login_form.php:70-82` exige a chamada ao emissor e os controles de framing. Requisição HTTP local retornou `200` e confirmou CSP, `X-Frame-Options: DENY`, `Cache-Control: no-store` e `Referrer-Policy: no-referrer` efetivos na aplicação.
- Status: Corrigido parcialmente (headers da aplicação concluídos; efetividade após PHP-FPM, proxy/CDN e cache requer I4)

## AUTH-019 — Autofill semântico no login
- Endpoint: GET /login
- Severidade original: Informativo
- O que foi alterado: `views/auth/login.php:35-57` remove `autocomplete="off"`, define formulário com action/método, e-mail com `name="email"`, `autocomplete="username"`/`inputmode=email`, senha com `name="password"`, `autocomplete="current-password"` e mantém `type=password`; `public/assets/js/login.js:36-66` não intercepta colagem e envia os controles pelo evento `submit`.
- Comportamento externo mudou? sim — gerenciadores de senha passam a identificar e preencher usuário e senha pela semântica padrão; digitação, colagem e envio continuam disponíveis.
- Teste realizado: `tasks/test_security_login_form.php:47-68` confirmou ausência de `autocomplete=off`, os dois tokens corretos, manutenção de `type=password`, ausência de bloqueio de paste, renderização e preservação do contrato JSON; a suíte `tasks/test_security_two_factor_verification.php` passou como regressão do fluxo autenticado após o login.
- Status: Corrigido

## AUTH-015 — Dependência externa removida do segundo fator
- Endpoint: GET /auth/2fa
- Severidade original: Alto
- O que foi alterado: `views/auth/2fa.php:1-15,45` remove o CSS/JavaScript beta do jsDelivr e todo script inline, carregando `auth_sensitive.css` e `two_factor.js` locais; `public/assets/js/two_factor.js:1-145` preserva verificação, reenvio, cooldown, mensagens por `textContent` e redirecionamentos sem Bootstrap; `app/Controllers/AuthController.php:415-442` aplica CSP estrita sem `unsafe-inline` ou origem externa. A recomendação de hospedar o Tabler foi substituída por sua remoção integral porque o CSS local já cobre os componentes usados.
- Comportamento externo mudou? não — OTP, botões, mensagens, cooldown e contratos das duas ações permanecem; apenas a origem do código e a implementação local do toast mudaram.
- Teste realizado: `tasks/test_security_two_factor_form.php:24-45` confirmou ausência de CDN, assets/estilos/scripts externos ou inline, dependência Bootstrap e sinks HTML, preservando os dois endpoints/payload/cooldown. `node --check public/assets/js/two_factor.js` e a suíte transacional completa de 2FA passaram.
- Status: Corrigido

## AUTH-016 — Segundo fator protegido contra framing
- Endpoint: GET /auth/2fa
- Severidade original: Baixo
- O que foi alterado: `app/Controllers/AuthController.php:415-442` aplica o emissor comum antes dos guards do GET, enviando CSP `frame-ancestors 'none'`, `form-action 'self'` e `X-Frame-Options: DENY` tanto na página quanto nos redirecionamentos sem desafio válido.
- Comportamento externo mudou? sim — navegadores não devem permitir que a etapa de segundo fator seja enquadrada; uso direto, verificação e reenvio same-origin permanecem iguais.
- Teste realizado: `tasks/test_security_two_factor_form.php:47-58` exige a chamada ao emissor e os controles anti-framing; requisição HTTP local ao guard retornou `302` para `/login/` com CSP, `X-Frame-Options: DENY`, `Cache-Control: no-store` e `Referrer-Policy: no-referrer`. A suíte `tasks/test_security_two_factor_verification.php` confirmou o fluxo autorizado e o consumo único do desafio.
- Status: Corrigido parcialmente (headers da aplicação concluídos; efetividade após PHP-FPM, proxy/CDN e cache requer I4)

## AUTH-001 — Limite compartilhado do primeiro fator
- Endpoint: POST /auth/login
- Severidade original: Médio
- O que foi alterado: `app/Services/LoginAuthenticationService.php:14-21,64-118,185-303` reserva tentativas em eventos de janela deslizante serializados por `FOR UPDATE`, nas dimensões e-mail normalizado+IP, IP e global; aplica atraso progressivo de 100/200/400/800/1200 ms e libera somente a reserva do sucesso. `app/Controllers/AuthController.php:196-245` traduz o excesso em `429` com `Retry-After`; `public/assets/js/login.js:45-114` bloqueia o botão pelo prazo recebido.
- Comportamento externo mudou? sim — após oito falhas da mesma combinação em 15 minutos, novas tentativas recebem `429`, `data.retry_after` e header `Retry-After`; IP/global possuem limites complementares e a tela exibe cooldown.
- Teste realizado: `tasks/test_security_login_authentication.php:165-203` confirmou oito `401`, o nono `429`, retry positivo, dimensão combinada, atraso máximo e remoção da reserva de um sucesso. A trilha anônima registrou recusa/limite/desafio sem e-mail ou OTP e todas as fixtures/buckets foram removidos.
- Status: Corrigido

## AUTH-002 — Custo equivalente para identidade inelegível
- Endpoint: POST /auth/login
- Severidade original: Baixo
- O que foi alterado: `app/Services/LoginAuthenticationService.php:22,90-116,337-359` seleciona o hash real somente para identidade elegível e, nos demais casos, executa `password_verify` contra bcrypt fictício de custo 12; inexistente, inativa, papel/tenant inválido usam o mesmo resultado/reason e progressão.
- Comportamento externo mudou? não — respostas inválidas permanecem `401` com “Credenciais inválidas ou usuário inativo.”, sem distinção de existência ou elegibilidade.
- Teste realizado: `tasks/test_security_login_authentication.php:109-123,244-248` comparou identidade inexistente e inativa, exigindo mesmo status/resultado/reason, usuário interno nulo, faixa idêntica de atraso e presença do hash fictício antes da única verificação.
- Status: Corrigido

## AUTH-003 — OTP protegido por HMAC rotacionável
- Endpoint: POST /auth/login
- Severidade original: Médio
- O que foi alterado: `app/Services/TwoFactorCodeService.php:9-91` gera o OTP, calcula HMAC-SHA-256 com domínio próprio, compara em tempo constante e suporta chaves anteriores durante rotação; produção falha fechada sem chave exclusiva. `app/Services/LoginAuthenticationService.php:120-139`, `app/Controllers/AuthController.php:633-644` e `app/Services/TwoFactorVerificationService.php:21-30,129-161` usam o componente na emissão, reenvio e consumo. `.env.example:5-12` documenta chave atual/anterior; o `.env` local usa apenas a derivação isolada permitida em desenvolvimento.
- Comportamento externo mudou? não — continuam sendo enviados e aceitos códigos numéricos de seis dígitos por dez minutos; apenas o valor persistido e o procedimento operacional de chave mudaram.
- Teste realizado: `tasks/test_security_login_authentication.php:125-164` provou que o banco contém o HMAC esperado, diferente de SHA-256 simples, rejeita código incorreto, aceita desafio da chave anterior durante rotação e falha fechado em produção sem chave exclusiva. `tasks/test_security_two_factor_verification.php` passou com consumo concorrente único e sem OTP/HMAC em auditoria.
- Status: Corrigido

## AUTH-004 — Contrato e tamanho do payload limitados
- Endpoint: POST /auth/login
- Severidade original: Médio
- O que foi alterado: `app/Controllers/AuthController.php:92-197` documenta e exige `application/json`, rejeita `Content-Length`/leitura acima de 4 KiB, lê `php://input` uma vez com teto de 4097 bytes, trata JSON inválido, exige objeto e strings, valida e-mail até 180 bytes e senha até 72 bytes. `public/index.php:192-199` já não relê corpos `/auth`; OpenAPI YAML/JSON foi regenerado.
- Comportamento externo mudou? sim — JSON malformado recebe `400`, corpo acima do teto `413`, media type incorreto `415` e campos/formato/limites inválidos `422`. Consumidores devem enviar `Content-Type: application/json`.
- Teste realizado: `tasks/test_security_login_authentication.php:230-242` exige todos os limites e leitura única; chamadas HTTP reais retornaram os envelopes `415`, `400` e `422`. O limite de aplicação de 4 KiB foi validado estruturalmente; o limite anterior ao PHP ainda requer I1.
- Status: Corrigido parcialmente (aplicação concluída; servidor/proxy e evidência publicada requerem I1)

## AUTH-005 — Cookie seguro com esquema confiável
- Endpoint: POST /auth/login
- Severidade original: Baixo
- O que foi alterado: `app/Core/Session.php:20-40` substitui `isset(HTTPS)` por `RequestOrigin::isSecureRequest()`; `app/Security/RequestOrigin.php:42-69` reconhece HTTPS direto, força `Secure` em production/staging/homologation e só considera `X-Forwarded-Proto` de proxy permitido. `.env.example:3-6` torna o padrão publicado explícito; o `.env` de desenvolvimento usa `false` para HTTP local.
- Comportamento externo mudou? sim — cookies de sessão em ambientes publicados são emitidos com `Secure`, mesmo quando o TLS termina antes do PHP; desenvolvimento HTTP precisa de configuração explícita.
- Teste realizado: `tasks/test_security_login_authentication.php:205-228,250-265` simulou produção com configuração contraditória e confirmou que `Secure` continua obrigatório, preservando HTTP somente no desenvolvimento explicitamente configurado. O `Set-Cookie` real de produção permanece em I1.
- Status: Corrigido parcialmente (resolução e padrão de código concluídos; header efetivo publicado requer I1)

## AUTH-006 — Seeder de demonstração bloqueado
- Endpoint: POST /auth/login
- Severidade original: Médio
- O que foi alterado: `app/Database/Seeds/DatabaseSeeder.php:13-21,79-127,136-203` obtém três senhas somente do ambiente, nunca as inclui literalmente, falha antes de conectar sem `APP_ENV=development` e opt-in, exige segredos distintos/fortes e rejeita padrões históricos. `.env.example:20-27` mantém opt-in/reset desligados e segredos vazios. A conta acessível de staging foi rotacionada anteriormente sem excluir a identidade.
- Comportamento externo mudou? sim — executar o seeder sem desenvolvimento controlado, opt-in e três segredos válidos agora falha fechado; ele não redefine senhas salvo opt-in separado.
- Teste realizado: `tasks/test_security_login_authentication.php:255-265` impede regressão do gate e das senhas literais; a ação I3 confirmou no schema staging/dev que as três senhas históricas não autenticam, e a suíte de login confirmou que nenhuma fixture permaneceu.
- Status: Corrigido parcialmente (código e staging/dev acessível concluídos; bases inacessíveis a esta instalação ainda requerem verificação própria em I3)

## AUTH-007 — IP resolvido somente por proxy confiável
- Endpoint: POST /auth/login
- Severidade original: Médio
- O que foi alterado: `app/Security/RequestOrigin.php:9-117` valida `REMOTE_ADDR`, aceita XFF somente quando o peer pertence a `TRUSTED_PROXY_CIDRS`, percorre a cadeia da borda para o cliente e mantém o header recebido separado; `app/Core/Logger.php:138-141` usa o IP resolvido, e `app/Controllers/AuthController.php:168-224` registra `resolved_ip` e `forwarded_for` separadamente nos eventos de login. `.env.example:6` não confia em proxy por padrão.
- Comportamento externo mudou? não — respostas da API permanecem iguais; apenas rate limit e logs passam a usar a origem resolvida com modelo explícito de confiança.
- Teste realizado: `tasks/test_security_login_authentication.php:205-216,250-265` confirmou resolução por CIDR confiável, preservação separada da cadeia e rejeição de XFF falsificado quando `REMOTE_ADDR` não é proxy. Remoção de headers, CIDRs e IP efetivo na borda permanecem em I2.
- Status: Corrigido parcialmente (resolução de aplicação concluída; configuração/comportamento da borda requer I2)

## AUTH-056 — Autorização atual revalidada antes da criação
- Endpoint: POST /api/users
- Severidade original: Médio
- O que foi alterado: `app/Controllers/UserController.php:274-321` remove a decisão final baseada nas permissões serializadas na sessão e delega ao caso de uso compartilhado; `app/Services/UserCreationService.php:62-88,448-580` bloqueia e relê ator, papel, status, tenant e permissões/overrides, validando também a fronteira da impersonação antes da escrita.
- Comportamento externo mudou? sim — uma sessão cuja autorização foi revogada recebe `403` imediatamente, ainda que conserve dados antigos na sessão; o sucesso passa a usar o envelope de convite descrito em AUTH-059.
- Teste realizado: `tasks/test_security_tenant_panel_user_creation.php:21-57,94-117` confirmou que o adaptador não usa preguard desatualizado nem persistência própria e exige revalidação/escopo no serviço. A execução transacional anterior de `tasks/test_security_user_creation.php` comprovou ator inativo e divergência de tenant; a repetição nesta sessão foi bloqueada antes da conexão pelo isolamento do banco.
- Status: Corrigido

## AUTH-057 — Reserva de licença serializada
- Endpoint: POST /api/users
- Severidade original: Médio
- O que foi alterado: `app/Controllers/UserController.php:294-321` remove a contagem separada do controller; `app/Services/UserCreationService.php:108-126,637-695` bloqueia a linha de limites com `FOR UPDATE`, conta e insere na mesma transação. `max_users=NULL` é ilimitado conforme P6; linha ausente é criada com `max_users/max_companies=NULL` e sem expiração por `INSERT ... ON DUPLICATE KEY`, seguida de releitura bloqueada. A transação que realmente materializa o estado registra `TENANT_LIMITS_DEFAULTED_UNLIMITED` com ator, tenant, motivo e correlação.
- Comportamento externo mudou? não — payload e status normais permanecem iguais; limite finito atingido continua retornando `403`. Uma configuração ausente passa a ser persistida explicitamente como ilimitada, sem impedir a criação solicitada.
- Teste realizado: `tasks/test_security_tenant_panel_user_creation.php:137-161` fixa a delegação, transação, lock, upsert, semântica P6 e evento. `tasks/test_security_user_creation.php:47-149,332-423` confirmou criação com `NULL`, duas criações concorrentes após remover a linha produzindo exatamente uma configuração e um evento, e duas recusas concorrentes sem usuário persistido depois de configurar o limite na contagem atual; as fixtures restauraram todos os limites originais.
- Status: Corrigido

## AUTH-058 — E-mail validado no cadastro e no SMTP
- Endpoint: POST /api/users
- Severidade original: Médio
- O que foi alterado: `app/Controllers/UserController.php:281-308` encaminha somente strings ao validador compartilhado; `app/Services/UserCreationService.php:408-445` normaliza, exige sintaxe válida, limita a 180 bytes e rejeita controles; `app/Services/SmtpMailerService.php:283-299` repete a validação de endereço e cabeçalhos no limite SMTP.
- Comportamento externo mudou? sim — e-mails vazios, malformados, longos ou com CR/LF/NUL/controles recebem `422` e não criam identidade.
- Teste realizado: `tasks/test_security_tenant_panel_user_creation.php:123-139` fixa as validações nas duas camadas; a execução anterior de `tasks/test_security_user_creation.php` comprovou normalização e rejeição de CRLF antes da conexão SMTP. A validação contra o SMTP real segue em I6.
- Status: Corrigido parcialmente (validação de código concluída; comportamento do SMTP real de homologação requer I6)

## AUTH-059 — Senha do operador substituída por convite
- Endpoint: POST /api/users
- Severidade original: Baixo
- O que foi alterado: `app/Controllers/UserController.php` remove `password` do contrato e chama a criação por convite; `app/Services/UserCreationService.php` valida campos, persiste segredo interno aleatório desconhecido e emite token de 256 bits, hash, finalidade e TTL configurável do tenant; `app/Services/PasswordResetCompletionService.php` aplica P3 no aceite. `views/pages/users.php` e `views/pages/institucional/index.php` removem o campo de senha e ajustam o payload/orientação.
- Comportamento externo mudou? sim — o operador não define mais senha; o `201` retorna `data.user` e `invitation_expires_at`, e o titular define a própria senha pelo convite sob política central.
- Teste realizado: `tasks/test_security_tenant_panel_user_creation.php:59-92,142-146` confirmou OpenAPI, ausência do campo nos dois formulários/payloads e vínculo a P3. A execução transacional anterior de `tasks/test_security_user_creation.php` comprovou token/hash/uso único/TTL, ausência de senha na resposta e entrega ao titular.
- Status: Corrigido

## AUTH-060 — Conflito de identidade sem enumeração explícita
- Endpoint: POST /api/users
- Severidade original: Baixo
- O que foi alterado: `app/Services/UserCreationService.php:127,752-770` torna P2 uma invariável do núcleo usado por `/api/users`: e-mail é globalmente único e a conta pertence exclusivamente ao tenant do `INSERT`, sem transferência/associação a outra organização; conflito permanece uniforme, limitado e mascarado.
- Comportamento externo mudou? sim — duplicidade recebe `422` com “Não foi possível criar usuário com os dados informados.”, sem confirmar que o e-mail existe nem revelar organização; excesso recebe `429`/`Retry-After`.
- Teste realizado: `tasks/test_security_tenant_panel_user_creation.php:159-168` exige a reserva compartilhada e resposta/auditoria uniforme; `php tasks/test_security_user_creation.php` comprovou conflito e bucket durável, e a integração global comprovou colisão entre escopos.
- Status: Corrigido

## AUTH-061 — Auditoria semântica de criação e recusas
- Endpoint: POST /api/users
- Severidade original: Informativo
- O que foi alterado: `app/Services/UserCreationService.php:90-120,157-210,620-710,739-875,912-937` grava REQUESTED/CREATED/DENIED/FAILED e bypass com ator, tenant, alvo quando existente, papel, resultado/motivo e correlação; `DataMasker` mascara o e-mail e nenhum payload de senha é recebido ou auditado.
- Comportamento externo mudou? não — a mudança é de telemetria; respostas seguem os status do caso de uso, incluindo `429` e `503` já documentados.
- Teste realizado: `tasks/test_security_tenant_panel_user_creation.php:94-131` exige todos os pontos de auditoria/rate limit do núcleo. A execução transacional anterior de `tasks/test_security_user_creation.php` confirmou no banco os eventos REQUESTED, CREATED, DENIED e FAILED e realizou cleanup das fixtures.
- Status: Corrigido

## Ajuste transversal — Estado durável de convite e handoff 2FA
- Endpoint: criação e reset de identidades; POST /auth/senha/redefinir
- Severidade original: não se aplica — correção de feature posterior aos achados, sem novo ID AUTH
- O que foi alterado: `app/Database/Migrations/127_user_credential_activation.sql` e `app/Security/UserCredentialState.php` separam onboarding de token transitório; `app/Security/PasswordResetPurpose.php`, `app/Services/UserCreationService.php`, `app/Services/TenantProvisioningService.php` e `app/Services/CredentialResetService.php` centralizam finalidade, TTL e rotação; `app/Services/PasswordResetCompletionService.php`, `app/Services/InvitationSecondFactorService.php` e `app/Controllers/AuthController.php` marcam a primeira senha e encaminham diretamente ao 2FA; APIs e três telas administrativas expõem/apresentam Convite pendente ou expirado.
- Comportamento externo mudou? sim — convite novo/reemitido usa 1–30 dias por tenant (7 por padrão), cada reenvio invalida o link anterior, a conta permanece em “Convite” até definir a primeira senha e então segue diretamente ao 2FA. Reset/recuperação de conta ativa continua voltando ao login e usa 30 minutos quando administrativo.
- Teste realizado: passaram `test_security_password_reset_completion.php`, `test_security_tenant_panel_reset.php`, `test_security_tenant_panel_user_creation.php`, `test_security_user_creation.php`, `test_security_global_user_creation.php`, `test_security_tenant_provisioning.php`, `test_security_login_authentication.php`, `test_security_password_recovery_request.php` e `test_security_two_factor_verification.php`; o teste de reset comprovou configuração de 2 dias, rotação e que token administrativo expirado não abre a exceção peer.
- Status: Corrigido — código validado; João Fante foi remediado individualmente e recebeu novo convite de 3 dias, com SMTP e três eventos de auditoria confirmados sem exposição do bearer

## AUTH-062 — Janela de reenvio independente do desafio
- Endpoint: POST /auth/2fa/reenviar
- Severidade original: Médio
- O que foi alterado: `app/Services/TwoFactorResendService.php:120-171,319-374` reserva atomicamente cooldown de 60 segundos e janelas por usuário/IP/global em `security_rate_limits`, fora de `user_2fa_codes`; novo primeiro fator pode substituir o desafio, mas não apaga esses buckets. Excesso retorna `429`/`Retry-After` e recebe atraso progressivo limitado.
- Comportamento externo mudou? sim — no máximo três reenvios por usuário em 15 minutos, com cooldown server-side; a tela usa o `Retry-After` real em vez de depender de 60 segundos locais.
- Teste realizado: `tasks/test_security_two_factor_resend.php:191-245` refez o primeiro fator duas vezes e confirmou que o quarto envio foi negado, depois envelheceu a janela e comprovou recuperação automática com contador reiniciado.
- Status: Corrigido

## AUTH-063 — Reenvio serializado e desafio confirmado
- Endpoint: POST /auth/2fa/reenviar
- Severidade original: Médio
- O que foi alterado: `app/Services/TwoFactorResendService.php:55-238,269-286` bloqueia identidade/desafio com `FOR UPDATE`, cria novo ID de desafio dentro da mesma transação e mantém o SMTP sob o lock antes do commit; uma chamada concorrente só prossegue depois e encontra o cooldown já confirmado.
- Comportamento externo mudou? não no sucesso comum — continua chegando um código novo; chamadas concorrentes deixam de enviar códigos mutuamente invalidados e a perdedora recebe `429`.
- Teste realizado: `tasks/test_security_two_factor_resend.php:292-349` disparou duas conexões/sessões simultâneas e obteve exatamente um `success:sent` e uma recusa por cooldown sem envio; o código entregue correspondeu ao único desafio persistido.
- Status: Corrigido

## AUTH-064 — Elegibilidade e TTL da pré-autenticação revalidados
- Endpoint: POST /auth/2fa/reenviar
- Severidade original: Médio
- O que foi alterado: `app/Database/Migrations/128_two_factor_resend_hardening.sql:1-10` adiciona `flow_started_at`; `app/Services/TwoFactorResendService.php:55-117,269-316` relê sob lock usuário, ativação, papel, versão, vínculo/tenant e desafio, e limita o fluxo total a 30 minutos sem renovar seu início. `app/Controllers/AuthController.php:639-681` conserva o limite especial de 10 minutos do handoff de convite e remove `pending_2fa` quando o serviço invalida o fluxo.
- Comportamento externo mudou? sim — conta/tenant/papel/versão revogados ou fluxo antigo recebem `401`, o desafio é consumido e o cliente retorna ao login; reenviar não prolonga indefinidamente a pré-autenticação.
- Teste realizado: `tasks/test_security_two_factor_resend.php:260-292` confirmou tenant inativo, fluxo de 31 minutos e identidade removida; nenhum caso inelegível enviou e-mail e os desafios existentes foram invalidados.
- Status: Corrigido

## AUTH-065 — Recuperação de janela e compensação da entrega
- Endpoint: POST /auth/2fa/reenviar
- Severidade original: Baixo
- O que foi alterado: `app/Services/TwoFactorResendService.php:178-217,319-405` usa janelas que reiniciam atomicamente após o prazo e savepoint de entrega; falha SMTP restaura o desafio anterior, devolve a cota/cooldown do usuário e mantém somente IP/global como tentativa operacional. `public/assets/js/two_factor.js:100-155` reabilita o botão ao fim do prazo e trata `401`, `429` e `503` semanticamente.
- Comportamento externo mudou? sim — o bloqueio termina efetivamente; falha de entrega retorna `503` informando que o código anterior permanece válido, sem consumir uma tentativa útil.
- Teste realizado: `tasks/test_security_two_factor_resend.php:237-258` confirmou recuperação após 15 minutos e comparou integralmente ID/hash/expiração/início do desafio antes/depois de SMTP simulado em falha, além da devolução dos dois buckets do usuário.
- Status: Corrigido

## AUTH-066 — Auditoria semântica do reenvio
- Endpoint: POST /auth/2fa/reenviar
- Severidade original: Informativo
- O que foi alterado: `app/Services/TwoFactorResendService.php:80-232,388-438` grava `TWO_FACTOR_RESEND_SUCCEEDED`, `TWO_FACTOR_RESEND_RATE_LIMITED`, `TWO_FACTOR_RESEND_ELIGIBILITY_DENIED` e `TWO_FACTOR_RESEND_DELIVERY_FAILED` com desafio, resultado/motivo, contador, correlação, referência SHA-256 da mensagem e hash do IP resolvido; logs não incluem OTP, e-mail ou digest do código.
- Comportamento externo mudou? não — telemetria não altera o envelope além dos status/prazos já descritos nos demais achados.
- Teste realizado: `tasks/test_security_two_factor_resend.php:351-383` exigiu os quatro eventos, correlação/hash de IP válidos e ausência de todos os OTPs, `code_hash`, e-mail e Message-ID em claro. A integração de alertas/retention/acesso continua registrada em I14.
- Status: Corrigido parcialmente (eventos concluídos e testados; monitoramento e governança operacional requerem I14)

## AUTH-045 — Restauração canônica do ator global
- Endpoint: POST /admin/shz/stop-impersonate
- Severidade original: Médio
- O que foi alterado: `app/Services/ImpersonationService.php:221-345,430-511` valida a transição contra o START correlacionado, relê/bloqueia o ator e recalcula permissões; `app/Controllers/ShzAdminController.php:1958-2017` reconstrói nome, e-mail, papel, status, permissões e versão apenas com o resultado canônico. Ator inativo, rebaixado ou com versão divergente sai do suporte, mas tem a sessão integralmente destruída.
- Comportamento externo mudou? sim nos estados revogados — o guard central pode retornar `401`, e uma revogação concorrente durante a transição retorna `200` com redirect para `/login/`; `views/layouts/main.php:684-707` encaminha ambos ao login em vez de deixar a tela antiga aberta. No caso válido, conserva `200` e redirect para o painel SHZ.
- Teste realizado: `tasks/test_security_impersonation.php:230-240,278-287` confirmou restauração global/permissões atuais e, após inativar o ator entre início e término, confirmou transição registrada com logout obrigatório. O fluxo principal de início/auto-stop e as regressões de login/2FA também passaram.
- Status: Corrigido

## AUTH-046 — Snapshot de tenant eliminado da restauração
- Endpoint: POST /admin/shz/stop-impersonate
- Severidade original: Baixo
- O que foi alterado: `app/Services/ImpersonationService.php:221-280,430-483` exige invariantes de ator/tenant/correlação/nonce/horário e prova o nonce pela referência não reversível do START; `app/Controllers/ShzAdminController.php:1978-2013` ignora `impersonation_original`, força `tenant_id=null`, `tenant_name=''` e `features=[]` e remove todos os marcadores.
- Comportamento externo mudou? sim para estado inválido — snapshot ausente ou adulterado não consegue deixar tenant residual nem restaurar privilégios e resulta em novo login; saída íntegra mantém o comportamento visual anterior.
- Teste realizado: `tasks/test_security_impersonation.php:258-275,343-369,411-418` confirmou ausência/replay idempotentes, nonce corrompido com logout, limpeza integral de tenant/features e que o handler não lê o snapshot para restaurar identidade.
- Status: Corrigido

## AUTH-048 — Término correlacionado e durável
- Endpoint: POST /admin/shz/stop-impersonate
- Severidade original: Informativo
- O que foi alterado: `app/Services/ImpersonationService.php:246-345,449-545` grava `IMPERSONATE_STOP` somente depois de comprovar o START e sob o mesmo lock do ator, com correlação, referência do nonce, início/fim/duração, motivo, resultado e política de restauração. Estado ausente/replay não cria evento falso; falha de persistência força logout e aciona `storage/logs/security_audit_emergency.jsonl` append-only com `LOCK_EX` e permissão `0600`.
- Comportamento externo mudou? sim — chamada global repetida é idempotente (`200`, `already_stopped=true`); falha de auditoria não aprisiona o operador, mas exige novo login. O frontend já segue o redirect retornado e não precisou ser alterado.
- Teste realizado: `tasks/test_security_impersonation.php:243-311` confirmou correlação/duração, ausência do nonce, nenhum evento extra em estado ausente ou replay e falha simulada do INSERT encaminhada uma única vez ao buffer com correlação; a suíte completa passou no staging/dev e limpou as fixtures.
- Status: Corrigido

## AUTH-067 — Logout por POST com CSRF
- Endpoint: GET /logout → POST /logout
- Severidade original: Baixo
- O que foi alterado: `public/index.php:192-200,279-284` remove a rota GET, registra POST e omite do log operacional o corpo que contém o CSRF; `app/Controllers/AuthController.php:252-284` exige sessão pelo guard compartilhado; `app/Controllers/Controller.php:189-203` aceita token CSRF de formulário sem permitir que ele sobreponha um header inválido; `views/layouts/main.php:620-627` substitui o link navegável por formulário POST com token oculto.
- Comportamento externo mudou? sim — navegação/prefetch GET recebe `404`; o botão “Sair” envia POST e recebe `303` para `/login/`; token ausente ou inválido recebe `403` e mantém a sessão.
- Teste realizado: `tasks/test_security_logout.php:19-81,117-121` confirmou rota/atributo OpenAPI, ausência do link GET, formulário/token e precedência segura do header. `tasks/test_security_logout_http.php:142-177` confirmou pelo front controller real POST `303`, CSRF inválido `403` e GET `404`, verificando que os dois últimos preservam o arquivo da sessão.
- Status: Corrigido

## AUTH-068 — Cookie e sessão removidos integralmente
- Endpoint: GET /logout → POST /logout
- Severidade original: Baixo
- O que foi alterado: `app/Core/Session.php:79-113` centraliza a limpeza, reutiliza `session_name()` e `session_get_cookie_params()`, expira o cookie com os mesmos `path`, `domain`, `Secure`, `HttpOnly` e `SameSite`, destrói o storage e registra qualquer falha; `app/Controllers/AuthController.php:272-284` registra o ator antes da limpeza e usa redirect pós-POST.
- Comportamento externo mudou? não no resultado esperado — o usuário continua chegando ao login, agora por `303`; o navegador também deixa de enviar o identificador antigo. Falhas de cookie/storage são registradas sem conservar dados autenticados na memória.
- Teste realizado: `tasks/test_security_logout.php:60-121` confirmou equivalência dos parâmetros, retorno da limpeza, sessão inativa e `$_SESSION` vazio. `tasks/test_security_logout_http.php:142-161` confirmou `Set-Cookie` com valor removido, `Max-Age=0`, `Path=/`, `Secure`, `HttpOnly`, `SameSite=Lax` e ausência do arquivo server-side; I8 já havia confirmado strict mode no PHP-FPM.
- Status: Corrigido

## DADOS-120 — Emissão de token `.pii` sem fricção adicional
- Endpoint: POST /admin/shz/api/sindicato/{tenant_id}/integration-tokens
- Severidade original: Médio
- O que foi alterado: a distinção de escopo `certificates.read` / `certificates.read.pii` foi removida da integração com o sistema de certificados. `app/Controllers/CertificateIntegrationController.php` (`companyChangePayload()`, `companyPayload()`, `companyDetailPayload()`) passou a devolver CNPJ de contribuinte sem máscara incondicionalmente — CNPJ de empresa é dado público (Consulta CNPJ, Receita Federal) e o mesmo endpoint já devolvia razão social/e-mail completos em qualquer escopo, então a distinção de escopo não protegia dado nenhum de fato (ver `docs/integrations/certificados-plano.md`, item 6, nota de 2026-08-25). O seletor de escopo adicionado ao modal de criação de token (`views/pages/shz_sindicato_details.php`) foi removido — voltou ao formulário original, sem opção de `.pii`.
- Comportamento externo mudou? sim — todo token técnico de certificados agora recebe CNPJ de contribuinte sem máscara, sem precisar de nenhuma decisão de escopo na criação. CPF de escritório (`accountantChangePayload`) não mudou — continua sempre mascarado, incondicionalmente.
- Teste realizado: `php -l` nos arquivos alterados; confirmado por leitura de código que `companyPayload()`/`companyDetailPayload()`/`companyChangePayload()` não recebem mais `$unmaskDocument` e que `accountantChangePayload()`/`accountantDetailPayload()` não foram tocados.
- Status: Corrigido (risco eliminado por remoção da funcionalidade, não por endurecimento do controle — a capacidade de emitir escopo elevado não existe mais na UI).

## DADOS-121 — Escopo elevado não sinalizado na listagem de tokens
- Endpoint: GET /admin/shz/api/sindicato/{tenant_id}/integration-tokens
- Severidade original: Baixo
- O que foi alterado: mesmo de `DADOS-120` — sem distinção de escopo relevante, não há mais o que sinalizar visualmente.
- Comportamento externo mudou? não além do já descrito em `DADOS-120`.
- Teste realizado: mesmo de `DADOS-120`.
- Status: Corrigido (risco eliminado por remoção da funcionalidade — ver `DADOS-120`).

## DADOS-122 — Nenhuma revisão periódica de tokens `.pii` ativos
- Endpoint: GET /admin/shz/api/sindicato/{tenant_id}/integration-tokens, GET .../integration-logs
- Severidade original: Baixo
- O que foi alterado: mesmo de `DADOS-120` — sem tokens `.pii` sendo emitidos, não há mais o que revisar periodicamente por esse motivo específico. A coluna `sindg_integration_credential.token_pii_encrypted` (lado certificados) ficou no banco sem uso — não removida por não valer o risco de uma migration destrutiva por uma coluna nula e inofensiva; documentado em `docs/integrations/certificados-historico.md`, seção 2026-08-25.
- Comportamento externo mudou? não além do já descrito em `DADOS-120`.
- Teste realizado: mesmo de `DADOS-120`.
- Status: Corrigido (risco eliminado por remoção da funcionalidade — ver `DADOS-120`).
