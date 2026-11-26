# 2026-05-28 — Envio de Boletos por E-mail

## Resumo
Implementado envio de boletos por e-mail diretamente da listagem de boletos, usando a infraestrutura SMTP já existente. Suporta envio individual por boleto e disparo em lote pelo filtro ativo. Log dedicado por envio, separado da Mala Direta. Template de e-mail configurável por tenant com sistema de variáveis.

## Entregue — Milestone 1

- Migration `068_boleto_email_logs.sql`: tabela `boleto_email_logs`.
- Migration `069_boleto_public_tokens.sql`: tabela `boleto_public_tokens` (token hex-64, expiry 60 dias).
- Permissão `tenant.boletos.email` atribuída ao role `admin_sindicato`.
- Endpoint `POST /api/boletos/email/` — envio individual com modal pré-preenchido.
- Endpoint `POST /api/boletos/email/batch/` — envio em lote pelos filtros ativos da listagem.
- Rota pública `GET /boleto` com `?token=` — segunda via sem autenticação via magic link.
- Diretórios físicos `public/api/boletos/email/`, `public/api/boletos/email/batch/` e `public/boleto/` (workaround Apache sem `AllowOverride All`).
- Botão ✉ na coluna de ações dos boletos `open`/`partial` via `data-action="email-boleto"`.
- Botão **"✉ Enviar lote por e-mail"** na tools-toolbar, visível com `tenant.boletos.email`.
- `companies.email_1` adicionado ao SELECT da listagem para pré-preencher o modal.
- Corpo do e-mail: saudação, mensagem opcional, tabela com protocolo/vencimento/valor e botão de link para `/boleto/?token={token}` (magic link público, sem login).

## Entregue — Milestone 2 (UX — Contagem pré-envio no lote, 2026-05-29)

- Endpoint `GET /api/boletos/email/batch/` — `BoletoController::countEmailBatch()`: retorna `total_open_partial`, `with_email` e `capped_at` (300) para os filtros ativos, sem enviar nada.
- Modal de lote (`#emailBatchModal`): ao abrir, busca a contagem e exibe antes de habilitar o botão de envio. Exemplos: "35 boletos com e-mail cadastrado — 65 sem e-mail serão ignorados." / "Nenhum boleto com e-mail cadastrado nos filtros atuais." (botão desabilitado).
- Subtitle da card Ferramentas atualizado para mencionar envio por e-mail.
- Hint da tools-toolbar explica critério de seleção do lote (`open`/`partial` + `email_1` preenchido, máx. 300).

## Entregue — Milestone 2 (Template de E-mail de Boleto, 2026-05-28)

- Migration `070_tenant_boleto_email_settings.sql`: tabela `tenant_boleto_email_settings` com `default_subject`, `intro_text`, `button_label`, `signature_text`.
- `BoletoController::boletoEmailSettings()`: busca settings do tenant; retorna defaults se ausente.
- `BoletoController::renderEmailVars()`: substituição `{variavel}` via `str_replace()` em qualquer string de template.
- `BoletoController::buildEmailVars()`: monta array de variáveis por boleto — `{contribuinte}`, `{cnpj}`, `{tipo_contribuicao}`, `{exercicio}`, `{vencimento}`, `{valor}`, `{protocolo}`, `{sindicato}`, `{link_segunda_via}`.
- `BoletoController::buildEmailHtml()`: HTML centralizado, elimina duplicação entre `sendEmail` e `sendEmailBatch`.
- `TenantModuleController::boletoEmailSettingsData()` + `boletoEmailSettingsSave()`: endpoints GET/POST `/api/settings/boleto-email/`.
- Diretório físico `public/api/settings/boleto-email/` (workaround Apache).
- UI institucional — aba "E-mail e SMTP": card "Template de E-mail de Boleto" com campos `default_subject`, `intro_text`, `button_label`, `signature_text` e lista de variáveis disponíveis.
- UI institucional — melhorias de UX: hint de alinhamento de domínio (`smtp_from_email`), explicações `form-text` nas checkboxes `smtp_enabled` e `smtp_allow_mailing`, modal de ajuda SMTP expandido (SPF/DKIM, checkboxes, teste de conexão, variáveis de template).
- Modal de envio individual (`emailBoletoModal` em boletos.php) pré-preenchido com `default_subject` e `intro_text` do tenant (editável antes de enviar).

## Correções de UX inclusas

- **Teste SMTP com `enabled = 0`**: `smtpSettingsTest()` agora força `enabled = 1` internamente para o teste e avisa na resposta quando o SMTP não está liberado para envio.
- **Checkboxes SMTP invisíveis**: `form-selectgroup` (botões pill) substituído por `form-check` padrão na aba E-mail e SMTP da institucional para os campos `smtp_enabled` e `smtp_allow_mailing`.
- **Mensagens de erro orientadas**: distingue "SMTP não configurado" de "SMTP configurado mas não liberado — marque 'Liberar esta conta para enviar e-mail'".
- **Limite configurável por SMTP**: `tenant_smtp_settings.boleto_email_batch_limit` define o teto do envio em lote de boletos por tenant/provedor; default 300.
- **Consolidação opcional por escritório**: quando o destinatário dos boletos é "Escritório de contabilidade", o modal de lote permite consolidar boletos do mesmo escritório em um único e-mail por endereço resolvido. O corpo traz uma tabela com um link público individual para cada boleto. Cópias para contribuinte e fallbacks continuam individuais.

## Regras

- Requer `tenant.boletos.email` e SMTP com `enabled = 1`.
- `allow_mailing` não é exigido — boleto é e-mail transacional, não campanha.
- Envio em lote limita boletos `open`/`partial` pelo valor configurado em E-mail e SMTP; boletos sem e-mail são contados como `skipped`, não como falha.
- A consolidação por escritório reduz a quantidade de e-mails disparados, mas não reduz a rastreabilidade: cada boleto continua registrando linha própria em `boleto_email_logs`.
- No e-mail consolidado por escritório, cada boleto mantém token público próprio de segunda via. Não é gerado um link único com todos os boletos da carteira.
- E-mail do destinatário é mascarado antes de gravar em `boleto_email_logs`.
- Falha SMTP por boleto não interrompe o lote; cada resultado é registrado individualmente.
- Erros de quota/rate limit do provedor são traduzidos para mensagem operacional pedindo redução do limite SMTP ou nova tentativa na janela do provedor.
- Token expira em 60 dias; reenvio do mesmo boleto reutiliza o token existente (sem duplicata).
- Acesso público não requer sessão; encargos calculados na data do acesso.
- Token inválido ou expirado retorna página de erro amigável (HTTP 410).
- Rota pública `GET /boleto` não tem parâmetro de path — token lido via `$_GET['token']`; `publicSecondCopy(array $params = [])` tem default `[]` porque o router chama métodos sem argumentos quando a rota não tem `{param}`.

## Atualização 2026-07-08 — Cópia técnica SHZ

- E-mails operacionais de boletos enviados pelos tenants agora incluem `ellen@shz.com.br` como BCC técnico.
- O endereço não aparece para contribuinte/escritório, pois é adicionado apenas como destinatário de envelope SMTP, sem header `Bcc`.
- O objetivo é monitorar se os disparos reais dos tenants estão saindo corretamente durante a estabilização.
- E-mails de autenticação/2FA/recuperação de senha não entram nessa cópia.

## Fora do Escopo

- Anexo PDF nativo (depende de geração de PDF).
- Cron de lembrete automático de vencimento (Milestone 3).
- Tracking de abertura/clique.
- `allow_mailing` para boletos — envio de cobrança é transacional por definição.
