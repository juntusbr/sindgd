# Feature: Ciclo Durável de Convite e Handoff para 2FA

Data: 2026-08-20

## Motivo

O incidente observado com João Fante no tenant 13 mostrou duas limitações do desenho anterior:
o link de 30 minutos não correspondia ao tempo real de leitura do e-mail, e a aplicação inferia
“convite pendente” pela existência de um token não consumido. Essa inferência confundia convite
com reset administrativo e perdia o estado quando o token expirava ou era substituído.

## Decisões

- O estado de onboarding pertence ao usuário: `credential_activated_at = NULL` significa que a
  primeira senha ainda não foi definida.
- Um token é somente uma credencial transitória. Convites pendentes usam o TTL configurável do
  tenant, de 1 a 30 dias e 7 dias por padrão; reset de conta já ativada continua em 30 minutos.
- Reenviar sempre rotaciona o token e envia novo e-mail. Tokens existentes não são estendidos
  quando a configuração muda.
- O estado visual “Convite” termina no commit que define a primeira senha.
- O aceite do convite segue diretamente para 2FA. Não cria sessão autenticada antes do código e
  não exige redigitar a senha. Recuperação/reset de conta ativa continua voltando ao login.

## Implementação

- `127_user_credential_activation.sql` adiciona e faz o backfill conservador de
  `users.credential_activated_at`, preservando como pendentes os convites de ativação ainda não
  consumidos.
- `PasswordResetPurpose` centraliza as finalidades e impede divergência entre criação, reenvio e
  conclusão.
- `UserCredentialState` deriva `pending_invitation`, `expired_invitation`, `active` e `inactive`
  para APIs e telas sem expor a coluna interna.
- `CredentialResetService` usa o estado durável para autorização, finalidade e TTL; um
  `administrative_reset` nunca transforma conta ativa em convite, mesmo expirado e não consumido.
- `PasswordResetCompletionService` marca a ativação na mesma transação da senha, histórico,
  consumo do token, versão, auditoria e revogação dos desafios anteriores.
- `InvitationSecondFactorService` cria o novo desafio após o commit da primeira senha. A sessão
  pendente é regenerada, vinculada à versão da credencial e limitada a 10 minutos.
- O endpoint de limites aceita `invitation_ttl_days` somente como inteiro entre 1 e 30 e revalida
  no banco que o ator continua sendo `super_admin` global autorizado.

## Evidência

- `php tasks/test_security_password_reset_completion.php`: aceite, ativação, emissão e consumo do
  2FA, política de senha, uso único e corrida.
- `php tasks/test_security_tenant_panel_reset.php`: TTL configurado, rotação, separação entre
  convite e reset ativo, autorização peer e compensação SMTP.
- `php tasks/test_security_user_creation.php`,
  `php tasks/test_security_global_user_creation.php` e
  `php tasks/test_security_tenant_provisioning.php`: novas contas nascem sem primeira senha e
  apenas o aceite encerra o onboarding.
- Suítes de login, recuperação e verificação 2FA passaram como regressão.

## Operação

Contas históricas comprovadamente nunca acessadas podem ser corrigidas para
`credential_activated_at = NULL` somente após verificação individual e auditoria. Depois disso,
o reenvio normal rotaciona o token e usa a configuração atual do tenant. Não há atualização em
massa baseada apenas em `status` ou na existência de qualquer token.

### Remediação individual executada

Em 2026-08-20, o usuário João Fante (`users.id=492`, tenant 13) foi revalidado com zero histórico
de senha, zero desafio 2FA e nenhum evento de login. A marca de ativação criada pelo backfill foi
removida individualmente e auditada como `USER_INVITATION_STATE_REPAIRED`. O serviço normal de
reset rotacionou o token vencido para `user_invitation`, incrementou `credential_version` para 3
e enviou um novo e-mail aceito pelo SMTP, com o TTL atual do tenant 13: 4.320 minutos, expirando
em `2026-08-23 11:52:02` no horário do banco. Os eventos
`TENANT_CREDENTIAL_RESET_REQUESTED` e `TENANT_CREDENTIAL_RESET_INVITATION_ISSUED` foram gravados;
nenhum bearer foi impresso ou salvo no repositório.
