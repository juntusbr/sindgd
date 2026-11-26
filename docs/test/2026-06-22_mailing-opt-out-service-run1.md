# 2026-06-22 - Mailing Opt-Out Service Run 1

## Objetivo

Validar o corte da Fase 28C que moveu a regra pública de descadastro da Mala Direta do `MailingController` para `App\Services\MailingOptOutService`, com a página de retorno em `App\Services\MailingOptOutPageRenderer`.

## Comandos

```bash
php -l app/Controllers/MailingController.php
php -l app/Services/MailingOptOutService.php
php -l app/Services/MailingOptOutPageRenderer.php
php -l tasks/test_mailing_opt_out_service.php
php tasks/test_mailing_opt_out_service.php --tenant 9
```

## Resultado

- Sintaxe PHP validada sem erros.
- Smoke test transacional confirmou:
  - token inválido retorna `422`;
  - token inexistente retorna `404`;
  - token válido retorna `200`;
  - opt-out grava e-mail por hash e máscara;
  - item pendente da fila muda para `opted_out`;
  - renderer público exibe a página de conclusão.

## Observações

- O teste usa transação e `ROLLBACK`.
- Nenhum e-mail real é enviado.
- A rota pública de descadastro permanece a mesma.
- O controller deixa de executar SQL direto para opt-out e passa a orquestrar service + renderer.
