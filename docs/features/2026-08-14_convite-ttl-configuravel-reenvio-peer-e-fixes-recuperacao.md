# Feature: Convite com TTL Configurável, Reenvio entre Admins e Fixes de Recuperação de Senha

Data: 2026-08-14

## Contexto
- O convite de usuário (e o reenvio via "Redefinir credenciais") expirava em 30 minutos fixos
  para todos os tenants, prazo curto demais na prática.
- Um `admin_sindicato` não conseguia reenviar convite a outro `admin_sindicato` do mesmo tenant,
  mesmo quando o convite deste ainda estava pendente — bloqueado por uma regra de hierarquia
  entre pares (404 anti-enumeração).
- Testes manuais no fluxo público "Esqueci minha senha" revelaram dois bugs: o e-mail não saía
  quando já existia outro token pendente do mesmo usuário, e a página `/senha/recuperar/`
  mostrava dois cards sobrepostos.

## Entregas

### TTL de convite configurável por tenant
- Nova tabela `tenant_security_settings` (migration `125_tenant_security_settings.sql`) e
  `App\Repositories\TenantSecuritySettingsRepository`, seguindo o mesmo padrão de
  `tenant_smtp_settings`/`tenant_ui_preferences`.
- Padrão passou de 30 minutos para 7 dias; editável só pelo super_admin, na mesma tela onde já
  se edita `max_users`/`max_companies` do sindicato (`shz_sindicato_details.php` →
  `ShzAdminController::sindicatoSaveLimitsFeatures`).
- `UserCreationService`, `TenantProvisioningService` e `CredentialResetService` passaram a
  resolver o TTL pelo tenant do alvo em vez de uma constante fixa; `super_admin_invitation`
  (sem tenant) usa um default fixo de 7 dias.
- Como "reenviar convite" e "redefinir senha administrativa" são o mesmo código
  (`CredentialResetService::requestReset`), o TTL agora depende do estado real do alvo: convite
  ainda pendente usa o prazo longo do tenant; redefinição de conta já ativa continua fixa em 30
  minutos (não virou configurável — é uma conta já em uso, link longo ali é risco desnecessário).

### Reenvio de convite pendente entre admin_sindicato
- A migration `127_user_credential_activation.sql` acrescenta
  `users.credential_activated_at`. Esse estado durável, e não a presença de um token ainda não
  consumido, define se o titular já concluiu a primeira senha.
- Um `admin_sindicato` sem a permissão `users.create.admin_sindicato` agora pode reenviar
  convite a outro `admin_sindicato` do mesmo tenant **somente enquanto pendente**; uma vez
  aceito, volta a ser bloqueado como antes — não ganha poder de resetar senha de um peer ativo.
- Cada reenvio de convite pendente invalida o bearer anterior, cria um novo token e envia um
  novo e-mail. Alterar o TTL do tenant não prolonga tokens já emitidos; o prazo novo vale somente
  para convites novos ou reemitidos.
- As listagens expõem `credential_state`, `invitation_pending` e `invitation_expires_at`.
  `users.php`, `institucional/index.php` e `shz_sindicato_details.php` apresentam “Convite
  pendente” ou “Convite expirado” até a primeira senha ser definida.

### Aceite do convite e segundo fator
- Ao definir a primeira senha por um convite, a credencial recebe
  `credential_activated_at`, a versão é incrementada e os desafios anteriores são revogados.
- O usuário não precisa digitar e-mail e a senha recém-definida novamente. O aceite cria um
  desafio 2FA de 10 minutos, guarda somente `user_id` e `credential_version` na sessão pendente
  regenerada e redireciona diretamente para `/auth/2fa/`.
- A autenticação só é concluída depois do consumo válido do código. Recuperação e reset de uma
  conta já ativa preservam o fluxo conservador: retornam ao login e depois passam pelo 2FA.
- Se a entrega inicial do código falhar, a conta já ativada segue para a tela de 2FA, que permite
  solicitar um novo código dentro dos limites existentes.

### Fixes no fluxo público de recuperação de senha
- `PasswordRecoveryRequestService`: o `DELETE` antes de emitir um novo token filtrava só
  `purpose='password_recovery'`, mas `user_password_reset_tokens` tem
  `UNIQUE KEY uq_uprt_user(user_id)` cobrindo qualquer purpose. Se já existisse um token de
  outro purpose (ex. `administrative_reset` emitido por um admin), o `INSERT` seguinte colidia
  com a constraint, lançava `PDOException`, e a resposta pública continuava dizendo "sucesso"
  sem enviar nada. Corrigido tornando o `DELETE` agnóstico de purpose, igual ao padrão já usado
  em `CredentialResetService::requestReset`.
- `public/assets/css/auth_sensitive.css` não definia a classe `.d-none`, usada para ocultar o
  card de sucesso de `/senha/recuperar/` (e o texto de cooldown de `/auth/2fa`) até a ação do
  JS — os dois ficavam sempre visíveis desde o carregamento da página. Adicionada a regra
  `.d-none { display: none; }`.

## Resultado
- Convite e reenvio com prazo adequado à prática (7 dias por padrão), configurável por tenant
  quando necessário, sem abrir uma janela longa para redefinições de contas já ativas.
- Tenants com mais de um admin não ficam mais travados quando um deles não aceita o convite
  inicial a tempo.
- O status de onboarding não depende mais de um token transitório, e o aceite elimina a etapa
  redundante de login sem eliminar o segundo fator.
- Fluxo público de "esqueci minha senha" funciona mesmo quando um admin agiu recentemente sobre
  a mesma conta; tela de recuperação sem card duplicado.
