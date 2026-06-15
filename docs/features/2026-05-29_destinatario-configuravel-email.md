# 2026-05-29 — Destinatário Configurável de E-mail (Boleto + Mala Direta)

## Resumo

Adicionada preferência por tenant para definir o destinatário de e-mails de boleto e de campanhas de Mala Direta: e-mail do contribuinte (`companies.email_1`) ou e-mail do escritório de contabilidade vinculado (`accountant_contacts` / `accountants.email`). Boletos e Mala Direta têm preferências independentes. Fallback silencioso: quando "escritório" e o escritório não tem e-mail, usa `companies.email_1`.

Atualização posterior: na Mala Direta, quando o destinatário principal é escritório, o sistema consolida por e-mail resolvido do escritório. Isso evita disparar a mesma campanha 500 vezes para o mesmo escritório quando ele atende 500 contribuintes. O template pode usar variáveis de consolidação como `{escritorio}`, `{quantidade_contribuintes}` e `{contribuintes_lista}`.

Atualização posterior: em boletos por e-mail, a consolidação por escritório é opcional no modal de lote e só aparece quando a preferência de boletos está em **Escritório de contabilidade**. Diferente da Mala Direta, boleto é transacional: cada boleto mantém link público próprio e log individual, mesmo quando vários boletos são agrupados em um único e-mail para o escritório. Cópias para contribuinte continuam individuais.

## Entregue

### Banco de Dados — Migration 071
- `tenant_boleto_email_settings`: nova coluna `email_recipient ENUM('company','accountant') DEFAULT 'company'`.
- Nova tabela `tenant_mailing_settings`: `tenant_id PK`, `email_recipient`, `updated_by`, `updated_at`.

### Backend — `BoletoController`
- `boletoEmailSettings()`: inclui `email_recipient` no SELECT; default `'company'` no fallback PHP.
- `emailBatchCandidates(int $tenantId, array $filters, string $preference)`: novo param `$preference`; quando `'accountant'`, adiciona `LEFT JOIN accountants` e COALESCE de `accountant_contacts` + `accountants.email` + `companies.email_1` como `resolved_email`; filtra por `resolved_email`.
- `countEmailBatch()`: lê `email_recipient` de `boletoEmailSettings()`; retorna breakdown `using_accountant`, `using_fallback`, `without_any_email`, `capped_at`.
- `sendEmailBatch()`: passa `$preference` para `emailBatchCandidates()`; usa `resolved_email` de cada row.
- `list()`: adiciona `LEFT JOIN accountants` e `accountant_email` (COALESCE de `accountant_contacts` + `accountants.email`) ao SELECT — disponível no modal individual.

### Backend — `MailingController`
- Novo `mailingSettings(int $tenantId)`: busca `tenant_mailing_settings`; default `['email_recipient' => 'company']`.
- `recipientRows()`: adiciona `accountant_email` (COALESCE) ao SELECT; `LEFT JOIN accountants` já existia.
- `isEmailEligible()`: usa `$row['resolved_email'] ?? $row['email_1']`.
- `campaignCreate()`: lê `$mailingPreference`; resolve `resolved_email` por row antes de filtrar; usa `resolved_email` em `recipient_email` e no token de opt-out.

### Backend — `TenantModuleController`
- `boletoEmailSettingsData()` / `boletoEmailSettingsSave()`: incluem `email_recipient`.
- Novos `mailingSettingsData()` e `mailingSettingsSave()`: GET/POST `/api/settings/mailing/`, upsert em `tenant_mailing_settings`, audit log.
- `boletos()` (render page): inclui `email_recipient` em `boletoEmailDefaults` passado à view.

### Rotas e diretórios físicos
- `GET /api/settings/mailing/` + `POST /api/settings/mailing/` registrados em `public/index.php`.
- Diretório físico `public/api/settings/mailing/index.php` (workaround Apache).

### Frontend — `views/pages/institucional/index.php`
- Card "Template de E-mail de Boleto": novo select `#be_email_recipient` (Contribuinte / Escritório de contabilidade).
- Novo card "Mala Direta — Destinatário": select `#ml_email_recipient` + botão Salvar preferência.
- JS: `loadBoletoEmailSettings()` preenche o select; `saveBoletoEmailSettings()` inclui `email_recipient`; novos `loadMailingSettings()` / `saveMailingSettings()`.

### Frontend — `views/pages/boletos.php`
- `openEmailBoletoModal(item)`: usa `item.accountant_email` quando `boletoEmailDefaults.email_recipient === 'accountant'`; fallback para `item.email_1`.
- `openEmailBatchModal()`: breakdown rico — quando `'accountant'`: "X boletos: Y para escritório, Z para contribuinte (fallback) — W sem nenhum e-mail serão ignorados."

### Help — `public/assets/js/page_help.js`
- Institucional aba E-mail: seções "Destinatário dos boletos" e "Destinatário da Mala Direta".
- Mala Direta aba E-mail: seção "Destinatário" explicando a preferência e onde configurar.

## Regras

- Preferência nunca é hardcoded no PHP — sempre lida do banco antes de resolver o e-mail.
- Fallback de `'accountant'` → `companies.email_1` é silencioso: conta como `using_fallback`, não como `without_any_email`.
- Boleto e Mala Direta têm tabelas/preferências independentes.
- Tenant sem linha nas tabelas de settings recebe default `'company'` via PHP (sem INSERT prévio necessário).
- Resolução de e-mail do escritório segue o padrão de `EscritorioController`: `accountant_contacts` (is_primary DESC, id ASC, status = 1) → `accountants.email` → `companies.email_1`.
- Mala Direta para escritório envia uma mensagem por endereço de escritório. Cópias para contribuinte continuam individuais conforme política configurada.

## Fora do Escopo

- Preferência por contribuinte (field-level override).
- Histórico de mudanças de preferência além do audit log.
