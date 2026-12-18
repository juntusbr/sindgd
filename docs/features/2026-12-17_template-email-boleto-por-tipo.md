# Template de e-mail de boleto por tipo de contribuição

Texto completo da regra: `md/2026-12-17_template-email-boleto-por-tipo.md`.

- Padrão segue em `tenant_boleto_email_settings`. Texto por tipo em `tenant_boleto_email_type_templates` (migration `143`), chave `contribution_type_id`.
- Sem linha do tipo, o envio usa o padrão. A migration não copia o padrão.
- Destinatário, políticas, cópia e agrupamento continuam globais.
- Lote: `use_type_templates=1`. Assunto e mensagem do modal só substituem o lote se o operador alterar o texto exibido (`override_subject` / `override_message`).
- Pacote ao escritório: mesmo tipo no e-mail usa o template desse tipo; tipos misturados usam o padrão. Override explícito prevalece.
- Retry usa assunto e intro do tipo.
