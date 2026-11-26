# 2026-06-22 - Mailing Recipient Repository Run 1

## Objetivo

Validar o primeiro corte do `MailingController` na Fase 28C, com extração das consultas de destinatários e opções de filtro para `App\Repositories\MailingRecipientRepository`.

## Ambiente

- Projeto: SindG-SHZ
- Tenant usado: `9`
- Data da execução: `2026-06-22`

## Comando

```bash
php tasks/test_mailing_recipient_repository.php --tenant 9
```

## Resultado

Passou com sucesso:

- lista de exercícios inclui o ano atual;
- opções de cidades e tipos retornam arrays válidos;
- `options()` bloqueia uso genérico fora da allowlist;
- consulta de destinatários retorna array válido;
- destinatários possuem `id`, `razao_social`, `address_complete`, `address_line` e `city_line`;
- `address_complete` é booleano;
- filtro `paid_only` executa sem erro.

## Observação

A primeira execução dentro do sandbox do Codex falhou por bloqueio de conexão ao banco. A execução funcional foi repetida fora do sandbox. O teste é somente leitura e não altera registros.

## Conclusão

As consultas principais de Mala Direta foram movidas para repository sem alterar contrato das rotas de destinatários, exportação, impressão de etiquetas ou prévia de campanhas.
