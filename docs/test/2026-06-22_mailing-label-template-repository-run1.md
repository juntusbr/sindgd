# Mailing Label Template Repository Run 1

## Contexto

Continuação da Fase 28C — Arquitetura Modular Progressiva.

O objetivo foi validar a extração dos modelos de etiqueta da Mala Direta para `App\Repositories\MailingLabelTemplateRepository`, preservando listagem, criação, edição, inativação e seleção de modelo para impressão.

## Comando

```bash
php tasks/test_mailing_label_template_repository.php --tenant 9
```

## Resultado

```text
[PASS] Listagem/default de modelos de etiqueta disponível
[PASS] Modelo de etiqueta criado em transação
[PASS] Modelo criado pode ser consultado
[PASS] Modelo criado preserva nome
[PASS] Modelo criado pode ser selecionado para impressão
[PASS] Modelo para impressão normaliza inteiros
[PASS] Modelo para impressão normaliza decimais
[PASS] Modelo atualizado pode ser consultado
[PASS] Modelo atualizado preserva novo nome
[PASS] Modelo atualizado pode deixar de ser padrão
[PASS] Modelo inativado fica com status 0
[PASS] Rollback remove modelo de smoke test

Smoke test de modelos de etiqueta da Mala Direta concluido para tenant 9.
```

## Observações

- O teste usa transação e `ROLLBACK`.
- A seleção para impressão continua normalizando campos inteiros e decimais.
- O repository preserva os três modelos padrão criados quando o tenant ainda não possui modelos.
- O controller segue responsável por permissão, normalização de payload, auditoria e resposta HTTP.

## Conclusão

OK. O CRUD e a seleção de modelos de etiqueta foram validados no repository sem alterar o contrato público das rotas.
