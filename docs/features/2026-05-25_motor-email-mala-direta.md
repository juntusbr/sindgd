# 2026-05-25 — Motor de E-mail da Mala Direta

## Resumo
Implementado o motor de envio digital da Mala Direta com templates, campanhas, fila, logs, opt-out/LGPD, teste de conexão SMTP e controle de falhas. A entrega mantém CSV e etiquetas como fluxos existentes e adiciona envio assíncrono por tenant.

## Entregue
- Migration `063_mailing_email_engine.sql`.
- Permissão `tenant.mailing.email` para campanhas digitais.
- Tabelas:
  - `mailing_email_templates`;
  - `mailing_email_campaigns`;
  - `mailing_opt_outs`;
  - `mailing_email_queue`;
  - `mailing_email_logs`.
- Serviço `SmtpMailerService` para SMTP com SSL/TLS/sem criptografia e AUTH LOGIN.
- Serviço `MailingEmailQueueService` para processar fila, retentar falhas e registrar logs.
- Worker CLI `tasks/process_mailing_queue.php`.
- Endpoints de templates, campanhas, fila, processamento e opt-out.
- Botão de teste SMTP em `/app/institucional/`.
- UI em `/app/mala-direta/` para templates de e-mail e criação de campanha.
- Migration `074_smtp_send_limits.sql`: limites de envio por SMTP/tenant.

## Regras
- SMTP é por tenant e deve estar habilitado com `allow_mailing = 1`.
- Campanha não envia imediatamente; ela renderiza mensagens e cria fila.
- Destinatário precisa ser contribuinte ativo, com `direct_mail_enabled = 1`, e-mail válido e sem opt-out.
- E-mails incluem token de descadastro por campanha/destinatário via `{opt_out_url}`.
- Logs mascaram e-mail; opt-out usa hash SHA-256 do e-mail normalizado.
- Falhas de envio são retentadas até três vezes.
- Cada processamento usa `tenant_smtp_settings.mailing_process_limit` (default 20; configurável na aba E-mail e SMTP).
- Se a preferência da Mala Direta for **Escritório**, destinatários são consolidados por e-mail resolvido do escritório. Ex.: 500 contribuintes do mesmo escritório geram uma mensagem por endereço de escritório, com contexto consolidado, não 500 mensagens idênticas.
- Templates podem usar `{escritorio}`, `{quantidade_contribuintes}` e `{contribuintes_lista}` quando a campanha for direcionada ao escritório.
- Status `sent` significa aceite pelo SMTP, não confirmação de entrega na caixa de entrada.

## Operação
Processamento manual/cron:

```bash
php tasks/process_mailing_queue.php --tenant 1 --limit 50
```

Sem `--tenant`, o worker processa filas pendentes de todos os tenants até o limite informado. Na execução via UI, o limite vem da configuração SMTP do tenant.

## Atualização 2026-07-08 — Cópia técnica SHZ

- E-mails de campanhas da Mala Direta processados pela fila dos tenants agora incluem `ellen@shz.com.br` como BCC técnico.
- A cópia é oculta para o destinatário e serve para acompanhamento operacional dos disparos reais.
- A regra é aplicada no envio SMTP da fila, não no cadastro da campanha; portanto campanhas já enfileiradas também passam a copiar a SHZ quando forem processadas após esta atualização.

## Fora do Escopo
- Leitura POP/IMAP/caixa de entrada, fora do escopo permanente.
- Tratamento automático de bounce via leitura de caixa postal. Apenas webhook/API de provedor transacional pode ser avaliado futuramente.
- Tracking de abertura/clique.
- Editor visual WYSIWYG.
- Anexos e campanhas transacionais complexas.
