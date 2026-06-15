# Engine de Comunicação — Mala Direta

## Contexto

O cadastro de contribuintes registra `direct_mail_enabled`, persistida e exibida na listagem. Essa flag representa a elegibilidade operacional do contribuinte para receber comunicações do sindicato, físicas ou digitais.

A Fase 17 começou com CSV segmentado e etiquetas HTML imprimíveis. Em 2026-05-25, a fase foi expandida com SMTP por tenant, templates de e-mail, campanhas, fila de envio, logs e opt-out/LGPD.

## Estado Atual

O sindicato possui canal interno para:
- listar contribuintes ativos e marcados para mala direta;
- exportar CSV segmentado;
- gerar etiquetas de postagem configuráveis por tenant;
- criar templates de e-mail;
- criar campanhas digitais com os filtros atuais;
- enfileirar destinatários elegíveis;
- processar fila por endpoint ou worker CLI;
- registrar logs de envio/falha/opt-out;
- respeitar descadastro por e-mail via link público.

Fora do escopo permanente:
- leitura POP/IMAP/caixa de entrada;
- cliente de e-mail embutido.

Ainda não existe:
- tratamento automático de bounce por webhook/API de provedor transacional;
- tracking de abertura/clique;
- editor visual WYSIWYG;
- anexos;
- PDF nativo de mala direta.

## Milestones

### Milestone 1 — Fundação e Exportação ✅ Entregue em 2026-05-07

- `MailingController` com `/app/mala-direta/`.
- APIs `/api/mailing/form-data/`, `/api/mailing/recipients/` e `/api/mailing/export/`.
- CSV segmentado com apenas contribuintes `direct_mail_enabled = 1` e `status = 1`, respeitando `tenant_id`.
- Filtros por cidade, CNAE, regime, porte, escritório, REPIS e data de cadastro.
- Auditoria `MAILING_EXPORT`.

### Milestone 2 — Mala Direta Física e Modelos de Etiqueta ✅ Entregue

- Impressão em `/app/mala-direta/etiquetas/`.
- Endereços incompletos aparecem com pendência visual, sem bloquear a impressão.
- Auditoria `MAILING_LABELS_PRINT`.
- Modelos configuráveis por tenant em `mailing_label_templates`.
- Suporte a folha adesiva, envelope e malote.

### Milestone 3 — SMTP Institucional ✅ Entregue em 2026-05-25

- Tabela `tenant_smtp_settings`.
- Configuração em `/app/institucional/`, aba **E-mail e SMTP**.
- Senha criptografada com `CredentialService`.
- API nunca retorna a senha; retorna apenas `password_configured`.
- Teste de conexão em `POST /api/settings/smtp/test/`.

### Milestone 4 — Engine de Disparo Digital ✅ Entregue em 2026-05-25

- Permissão `tenant.mailing.email`.
- Tabelas `mailing_email_templates`, `mailing_email_campaigns`, `mailing_email_queue`, `mailing_email_logs` e `mailing_opt_outs`.
- Templates de e-mail por tenant com variáveis:
  - `{contribuinte}`;
  - `{fantasia}`;
  - `{cnpj}`;
  - `{cidade}`;
  - `{uf}`;
  - `{sindicato}`;
  - `{opt_out_url}`.
- Criação de campanha a partir dos filtros atuais da tela.
- Fila assíncrona para evitar timeout em grandes volumes.
- Worker CLI:

```bash
php tasks/process_mailing_queue.php --tenant 1 --limit 50
```

- Retentativa de falhas até três tentativas.
- Logs de envio com e-mail mascarado.
- Opt-out por hash de e-mail e link público.

### Milestone 5 — Evoluções Futuras ⏳ Futuro

- PDF nativo.
- Editor visual WYSIWYG.
- Anexos.
- Bounces por webhook/API de provedor transacional, se houver decisão de produto.
- Métricas de abertura/clique.
- Agendamento de campanhas.
- Notificações automáticas por evento, como boleto próximo do vencimento.

## Impacto Esperado

- Comunicação oficial do sindicato centralizada na plataforma.
- Rastreabilidade dos disparos para conformidade LGPD.
- Redução de retrabalho com exportações manuais externas.
- Base para notificações automáticas futuras.

## Critério de Aceite Atual

- Exportação CSV retorna apenas contribuintes ativos, com `direct_mail_enabled = 1`, do tenant autenticado.
- Etiquetas HTML usam modelo tenant-scoped.
- Exportação e etiquetas exigem `tenant.mailing.export`.
- Campanhas digitais exigem `tenant.mailing.email`.
- SMTP deve estar configurado com `enabled = 1` e `allow_mailing = 1`.
- Criação de campanha não envia imediatamente; apenas renderiza e enfileira.
- Opt-out impede novos disparos para o mesmo e-mail no tenant.
- Logs mascaram e-mail e registram status de fila/envio.
