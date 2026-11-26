# 2026-06-22 - Boleto Email Send Service Run 1

## Objetivo

Validar a extração do envio real de boletos por e-mail do `BoletoController` para `App\Services\BoletoEmailSendService`.

O teste não envia e-mail real: usa SMTP falso em `127.0.0.1:9` dentro de transação e executa rollback ao final.

## Ambiente

- Projeto: SindG-SHZ
- Tenant usado: `9`
- Boleto usado automaticamente pelo teste: `33`
- Data da execução: `2026-06-22`

## Comando

```bash
php tasks/test_boleto_email_send_service.php --tenant 9
```

## Resultado

Passou com sucesso:

- SMTP falso não enviou e-mail;
- o service registrou uma falha;
- a falha retornou mensagem amigável;
- `boleto_email_logs` recebeu log dentro da transação;
- o log gravou status `failed`;
- o e-mail do destinatário foi mascarado no log;
- o campo `recipient_name` não recebeu e-mail cru;
- rollback removeu o log de smoke test.

## Observação

A primeira execução dentro do sandbox do Codex falhou por bloqueio de conexão ao banco. A execução funcional foi repetida fora do sandbox, sem expor credenciais e sem envio SMTP real.

## Conclusão

O corte da Fase 28C preservou o comportamento operacional esperado para falhas SMTP e deslocou montagem/envio/log de e-mail para service dedicado, reduzindo responsabilidade do controller.
