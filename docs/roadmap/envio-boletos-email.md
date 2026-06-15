# Roadmap: Envio de Boletos por E-mail

## Objetivo

Permitir que o sindicato envie boletos diretamente aos contribuintes por e-mail, usando a fundação SMTP já entregue para Mala Direta, sem depender de envio pelo banco.

## Estado Atual

Já existe:
- SMTP institucional por tenant em `tenant_smtp_settings`.
- Teste de conexão SMTP.
- Serviço `SmtpMailerService`.
- Worker `tasks/process_mailing_queue.php`.
- Fila e logs para Mala Direta.
- Segunda via HTML imprimível de boleto.

## Milestone 1 — Envio Manual + Lote ✓ Entregue

### O que foi implementado

**Permissão**
- Nova permissão `tenant.boletos.email` (`TENANT_BOLETOS_EMAIL`) em `Permissions.php`.
- Atribuída ao role `admin_sindicato` no seeder e no banco.
- Seeder: `"Enviar boletos por e-mail"`, scope `tenant`, `is_assignable = 1`.

**Migração**
- `068_boleto_email_logs.sql`: tabela `boleto_email_logs` com campos `tenant_id`, `boleto_id`, `user_id`, `recipient_email_masked`, `recipient_name`, `subject`, `status` (`sent`/`failed`), `error_message`, `message_id`, `created_at`.
- `069_boleto_public_tokens.sql`: tabela `boleto_public_tokens` com token hex-64, `expires_at` (60 dias), `access_count` e `last_accessed_at`.

**Backend — BoletoController**
- `sendEmail()`: envio individual. Valida SMTP habilitado, busca boleto, gera token público via `generatePublicToken()`, monta HTML com tabela de dados (protocolo, vencimento, valor) e botão de link para a segunda via pública (`/boleto/{token}`), envia via `SmtpMailerService`, grava em `boleto_email_logs`.
- `sendEmailBatch()`: envio em lote. Lê os filtros ativos da querystring (exercício, tipo, contribuinte), busca boletos `open`/`partial` com `email_1` preenchido, gera token por boleto, envia um por um, retorna resumo `Enviados: N | Falhas: N | Sem e-mail: N`.
- `countEmailBatch()`: contagem pré-envio via `GET /api/boletos/email/batch/`. Aplica os mesmos filtros sem enviar; retorna `total_open_partial`, `with_email` e `capped_at` (300). Usado pelo modal para informar o operador antes do disparo.
- `publicSecondCopy(array $params)`: rota pública. Valida token em `boleto_public_tokens`, incrementa `access_count`, renderiza HTML da segunda via com encargos do dia sem exigir sessão.
- `generatePublicToken(int $tenantId, int $boletoId)`: helper privado. Reutiliza token não expirado se existir; caso contrário cria novo com `expires_at = NOW() + 60 dias`.
- `requireEmail()`: guard de permissão.
- `smtpSettings()`: helper para buscar config SMTP do tenant (mesmo padrão de `MailingController`).
- `emailBatchCandidates()`: query auxiliar para o lote, limitada a 300 registros.
- `companies.email_1` adicionado ao SELECT da `list()` para pré-preencher o modal.

**Rotas** (`public/index.php`)
- `POST /api/boletos/email`
- `POST /api/boletos/email/batch`
- `GET /boleto/{token}` — pública, sem auth

**Diretórios físicos** (workaround Apache sem `AllowOverride All`)
- `public/api/boletos/email/index.php`
- `public/api/boletos/email/batch/index.php`
- `public/boleto/index.php`

**Frontend — boletos.php**
- `$canEmail` PHP var + `canEmailBoletos` JS const.
- `<th>Ações</th>` inclui `$canEmail` na condição de visibilidade.
- Botão ✉ na coluna de ações via `data-action="email-boleto"` + event delegation (não inline onclick — evita quebra por aspas no JSON).
- Modal individual: destinatário, nome, assunto e mensagem pré-preenchidos do contribuinte.
- Botão **"✉ Enviar lote por e-mail"** na tools-toolbar.
- Modal de lote: assunto + mensagem, envia para todos os boletos da filtragem ativa.
- Funções JS: `openEmailBoletoModal(item)`, `submitEmailBoleto()`, `openEmailBatchModal()`, `submitEmailBatch()`.

**Correções de UX descobertas durante a implementação**
- `smtpSettingsTest()` em `TenantModuleController`: forçado `enabled = 1` para o teste — a flag é operacional, não deve bloquear o diagnóstico de conexão. Teste agora avisa na resposta quando `enabled = 0`.
- `form-selectgroup` na aba E-mail e SMTP da institucional substituído por `form-check` — os botões pill não eram reconhecidos como checkboxes pelo usuário. Os campos `smtp_enabled` e `smtp_allow_mailing` agora usam o mesmo estilo do restante do formulário.
- Mensagens de erro distintas: "SMTP não configurado" vs "SMTP configurado mas não liberado — marque 'Liberar esta conta para enviar e-mail'".

### Não inclui (Milestone 1)

- Anexo PDF nativo — link HTML da segunda via é o canal atual.
- Template tenant-scoped com variáveis (Milestone 2).
- Rotina automática de lembrete de vencimento (Milestone 3).

## Milestone 2 — Template de Boleto por E-mail (Entregue 2026-05-28)

**Estrutura base definida pela SHZ** (HTML + variáveis); tenants personalizam apenas campos de texto livre (saudação, mensagem padrão, assinatura) via aba E-mail e SMTP. Mantém consistência com o modelo do template de boleto impresso (catálogo global, tenant customiza dentro do molde).

Variáveis disponíveis no template:
- `{contribuinte}`, `{cnpj}`, `{tipo_contribuicao}`, `{exercicio}`, `{vencimento}`, `{valor}`, `{link_segunda_via}`, `{sindicato}`, `{protocolo}`.

Entregáveis (todos entregues):
- Nova tabela `tenant_boleto_email_settings` (migration 070): `default_subject`, `intro_text`, `button_label`, `signature_text`.
- `BoletoController::boletoEmailSettings()`, `renderEmailVars()`, `buildEmailVars()`, `buildEmailHtml()` — HTML extraído de `sendEmail`/`sendEmailBatch`, variáveis substituídas por boleto.
- UI de edição na aba "E-mail e SMTP" da institucional: card "Template de E-mail de Boleto", hint de alinhamento de domínio, explicações das checkboxes, modal de ajuda SMTP enriquecido.
- Modal de envio individual pré-preenchido com `default_subject` e `intro_text` do tenant (editável antes de enviar).
- Separado dos templates genéricos de Mala Direta.

## Milestone 3 — Destinatário Configurável ✓ Entregue (2026-05-29)

- `tenant_boleto_email_settings`: coluna `email_recipient ENUM('company','accountant')` (migration 071).
- `tenant_mailing_settings`: nova tabela com `email_recipient` para Mala Direta (migration 071).
- `BoletoController`: `boletoEmailSettings()` inclui `email_recipient`; `emailBatchCandidates()` recebe `$preference` e resolve `resolved_email` via COALESCE (accountant_contacts → accountants.email → companies.email_1); `countEmailBatch()` retorna breakdown `using_accountant / using_fallback / without_any_email`; `sendEmailBatch()` usa `resolved_email`; `list()` inclui `accountant_email` por row.
- `MailingController`: novo `mailingSettings()`; `recipientRows()` inclui `accountant_email`; `campaignCreate()` resolve `resolved_email` por row antes de filtrar e enfileirar.
- `TenantModuleController`: `boletoEmailSettingsSave/Data()` inclui `email_recipient`; novos `mailingSettingsData()` e `mailingSettingsSave()` com rotas `GET/POST /api/settings/mailing/`.
- UI institucional: select "Destinatário dos boletos" no card Template; novo card "Mala Direta — Destinatário".
- Modal de lote (`boletos.php`): breakdown por preferência; modal individual pré-preenche `accountant_email` quando preferência = escritório.
- `page_help.js`: seções "Destinatário dos boletos" e "Destinatário da Mala Direta" nas abas de ajuda.

## Milestone 4 — Notificações Automáticas (Futuro)

- Cron diário para boletos próximos do vencimento.
- Configuração por tenant: dias de antecedência, tipos de contribuição, limite diário.
- Respeitar base legal LGPD para comunicações operacionais de cobrança.

## Não Inclui (escopo permanente)

- Envio de boleto por e-mail via banco.
- POP/IMAP/caixa de entrada.
- Tracking de abertura/clique.
- Protesto/negativação.
- Alteração de valor nominal do boleto.

## Dependências

- SMTP institucional configurado, testado e com **"Liberar esta conta para enviar e-mail"** marcado.
- Contribuinte precisa ter `email_1` preenchido para aparecer no lote.

## Critério de Aceite (Milestone 1) — Atendido

- ✓ Usuário com `tenant.boletos.email` vê o botão ✉ em boletos `open`/`partial`.
- ✓ Modal pré-preenche e-mail e nome do contribuinte.
- ✓ E-mail enviado contém protocolo, vencimento, valor e link de segunda via pública (token, sem login).
- ✓ Contribuinte acessa `/boleto/?token={token}` sem ter conta no SindG e visualiza a segunda via com encargos atualizados.
- ✓ Reenvio do mesmo boleto reutiliza o token existente (não cria duplicata).
- ✓ Token expirado ou inválido exibe mensagem amigável.
- ✓ Log gravado em `boleto_email_logs` com e-mail mascarado.
- ✓ Envio em lote respeita os filtros ativos da listagem.
- ✓ Mensagens de erro orientam o usuário a configurar/liberar o SMTP.
