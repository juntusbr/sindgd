# Mailing Campaign Repository Run 1

## Contexto

Continuação da Fase 28C — Arquitetura Modular Progressiva.

O objetivo foi validar a extração da listagem de campanhas e consulta da fila da Mala Direta para `App\Repositories\MailingCampaignRepository`.

## Comando

```bash
php tasks/test_mailing_campaign_repository.php --tenant 9
```

## Resultado

```text
[PASS] Tenant possui contribuinte ativo para smoke test
[PASS] Campanha temporária criada
[PASS] Listagem de campanhas retorna array
[PASS] Listagem contém campanha temporária
[PASS] Fila da campanha retorna registros
[PASS] Fila retorna e-mail mascarado
[PASS] E-mail mascarado contém asteriscos
[PASS] Rollback remove campanha de smoke test

Smoke test de leitura de campanhas da Mala Direta concluido para tenant 9.
```

## Observações

- O teste usa transação e `ROLLBACK`.
- A campanha temporária é criada via `MailingCampaignService` apenas para gerar massa de leitura.
- A fila retorna e-mail mascarado, mantendo o comportamento esperado para a UI.
- Nenhum e-mail real é enviado.

## Conclusão

OK. A listagem de campanhas e a consulta de fila foram validadas no repository sem alterar o contrato público das rotas.
