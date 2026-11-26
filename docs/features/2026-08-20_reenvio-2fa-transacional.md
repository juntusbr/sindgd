# Feature: Reenvio 2FA Transacional

Data: 2026-08-20

## Objetivo

Tornar `POST /auth/2fa/reenviar` resistente a reinício do limite por novo login, concorrência,
revogação administrativa e falhas SMTP, sem registrar OTP ou e-mail em claro.

## Comportamento

- O estado `pending_2fa` fornece somente usuário e versão de credencial; o serviço relê no banco
  usuário, papel, ativação, tenant e desafio sob `FOR UPDATE`.
- `flow_started_at` não muda no reenvio. A pré-autenticação dura no máximo 30 minutos; o handoff
  de convite preserva sua janela mais restrita de 10 minutos.
- Há cooldown server-side de 60 segundos, máximo de três reenvios por usuário em 15 minutos,
  quinze por IP em 15 minutos e quinhentos globais em 10 minutos. Os buckets ficam em
  `security_rate_limits`; refazer o primeiro fator não os remove.
- A rotação ganha novo ID e só é confirmada quando o SMTP aceita a mensagem. Duas sessões
  concorrentes produzem um envio; a segunda recebe `429` sem gerar outro e-mail.
- Falha de entrega volta ao savepoint, preserva o código anterior e devolve a cota/cooldown do
  usuário. A tentativa continua contada nos buckets IP/global para proteger a infraestrutura.
- A tela respeita `cooldown_seconds`/`Retry-After`, reabilita o botão quando a janela termina e
  retorna ao login em `401`.

## Auditoria

Eventos: `TWO_FACTOR_RESEND_SUCCEEDED`, `TWO_FACTOR_RESEND_RATE_LIMITED`,
`TWO_FACTOR_RESEND_ELIGIBILITY_DENIED` e `TWO_FACTOR_RESEND_DELIVERY_FAILED`. Eles registram
IDs internos, resultado, motivo, contador, correlação, referência SHA-256 da mensagem e hash do
IP resolvido. OTP, digest do código, e-mail e Message-ID não são persistidos em claro.

## Evidência

- `php tasks/test_security_two_factor_resend.php`: janela persistente após novos logins,
  concorrência real com duas conexões, recuperação de janela, revogação, fluxo expirado,
  compensação SMTP/cota e auditoria sem segredos.
- Regressões: `test_security_two_factor_verification.php`,
  `test_security_login_authentication.php`, `test_security_password_reset_completion.php`,
  `test_security_two_factor_form.php` e `test_security_password_recovery_request.php`.
- Migration aplicada: `128_two_factor_resend_hardening.sql`.

Alertas centralizados, retenção, imutabilidade e confirmação multinó permanecem como ação I14 de
infraestrutura/produção; não são considerados encerrados pelo teste local.
