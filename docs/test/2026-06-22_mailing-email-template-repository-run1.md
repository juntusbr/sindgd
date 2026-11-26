# Mailing Email Template Repository Run 1

## Contexto

Continuação da Fase 28C — Arquitetura Modular Progressiva.

O objetivo foi validar o corte que moveu a persistência e leitura dos templates de e-mail da Mala Direta para `App\Repositories\MailingEmailTemplateRepository`, preservando as rotas existentes de `/api/mailing/email-templates/` e a criação de campanhas.

## Comando

```bash
php tasks/test_mailing_email_template_repository.php --tenant 9
```

## Resultado

```text
[PASS] Template padrão existe ou foi criado
[PASS] Listagem de templates retorna array
[PASS] Template de e-mail criado em transação
[PASS] Template criado pode ser consultado
[PASS] Template criado preserva nome
[PASS] Template criado pode virar padrão
[PASS] Template atualizado pode ser consultado
[PASS] Template atualizado preserva assunto
[PASS] Template atualizado pode deixar de ser padrão
[PASS] Template inativado fica com status 0
[PASS] Rollback remove template de smoke test

Smoke test de templates de e-mail da Mala Direta concluido para tenant 9.
```

## Observações

- O teste usa transação e `ROLLBACK`, sem deixar template persistido.
- A criação automática do template padrão continua disponível no repository.
- O controller segue responsável por autenticação, permissão, resposta HTTP e auditoria.
- O repository concentra `list`, `fetch`, `create`, `update`, `delete`, `defaultId` e `ensureDefault`.

## Conclusão

OK. O CRUD de templates de e-mail da Mala Direta foi validado no novo repository sem alterar o contrato público das rotas.
