# Mailing Campaign Service Run 1

## Contexto

Continuação da Fase 28C — Arquitetura Modular Progressiva.

O objetivo foi validar a extração da criação de campanhas digitais da Mala Direta para `App\Services\MailingCampaignService`, incluindo prévia de destinatários, criação de campanha, geração de fila, logs de enfileiramento e bloqueio de duplicidade pendente.

## Comando

```bash
php tasks/test_mailing_campaign_service.php --tenant 9
```

## Resultado

```text
[PASS] Tenant possui contribuinte ativo para smoke test
[PASS] Prévia encontra destinatário elegível
[PASS] Campanha criada em transação
[PASS] Campanha criada possui ID
[PASS] Campanha criada possui destinatários enfileirados
[PASS] Fila criada bate com queued_count
[PASS] Logs de enfileiramento criados
[PASS] Campanha pendente duplicada é bloqueada
[PASS] Duplicidade aponta para campanha pendente existente
[PASS] Rollback remove campanha de smoke test

Smoke test de criação de campanha de Mala Direta concluido para tenant 9.
```

## Observações

- O teste usa transação e `ROLLBACK`.
- Nenhum e-mail real é enviado; o teste valida apenas criação de campanha/fila/log.
- Um contribuinte ativo é ajustado temporariamente dentro da transação para garantir e-mail elegível.
- O controller continua responsável por autenticação, permissão, SMTP habilitado, resposta HTTP e auditoria.

## Conclusão

OK. A criação de campanha da Mala Direta foi validada no service sem alterar o contrato público das rotas.
