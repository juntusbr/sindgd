# Evidências de Teste

> **Ambiente:** os testes documentados aqui são frequentemente executados no **sindGD em produção** (`/var/www/shzdev/sindG`). Não rodar roteiros destrutivos, massa de dados fake nem scripts bancários de baixa/cancelamento sem autorização. Ver [Ambiente operacional](../AMBIENTE-OPERACIONAL.md).

Esta pasta registra execuções manuais ou semi-automatizadas que comprovam comportamento técnico do SindG em integrações, sandboxes e fluxos críticos.

## Roteiro Manual de Homologação

- [2026-05-25 - Roteiro de Testes e Homologação de Funcionalidades](2026-05-25_roteiro-homologacao-funcionalidades.md)
- Versão HTML navegável: `/roteiro/` no ambiente publicado, gerada a partir do Markdown com `php tasks/generate_roteiro_html.php`.

## Convenção

- `YYYY-MM-DD_<tema>-setup.md`: preparação de ambiente, massa de dados e pré-requisitos.
- `YYYY-MM-DD_<tema>-runN.md`: resultado de uma execução, incluindo data, executor, passos e conclusão.
- `run_*.txt`: saída bruta opcional de comandos, quando necessário para auditoria.

## Regras

- Tratar o host de trabalho como **produção**; evitar truncate, reseed global e “reset para testar”.
- Não registrar `APP_ENCRYPTION_KEY`, `client_secret`, tokens, certificados, senhas ou chaves reais.
- Preferir evidências resumidas em Markdown; anexar saída bruta apenas quando ela ajudar na reprodução.
- Separar bug de código, limitação de sandbox e regra operacional do banco.
- Usar `PENDING` para passos que dependem de janela de banco ou retry posterior.
- Quando uma execução corrigir bug, registrar a correção aplicada e repetir o passo.

## Testes Bancários

O script principal para sandbox e testing:

```bash
php tasks/test_banking_sandbox.php --account {bank_account_id}
```

Para testes em produção Sicoob API v3 (11 cenários — ciclo completo + dataEmissao + duplicado + token refresh + extrato):

```bash
php tasks/test_sicoob_api_producao.php --account {bank_account_id}
php tasks/test_sicoob_api_producao.php --account {bank_account_id} --boleto {boleto_id}
```

Ele carrega `.env` automaticamente quando existir. Também é possível definir `APP_ENCRYPTION_KEY` no ambiente, sem escrevê-la nos arquivos de teste.

Para retomar testes que dependem de um boleto já registrado:

```bash
php tasks/test_banking_sandbox.php --account {bank_account_id} --nosso-numero {numero}
```

## Testes de Geração pela UI/API

Para exercitar o mesmo fluxo usado por `/app/boletos/`:

```bash
php tasks/seed_banking_homologation.php {exercise_year}
php tasks/test_boleto_ui_api.php {exercise_year}
```

O usuário padrão é `boleto@email.test`. O script usa `Boleto@123456` por padrão ou `SINDG_BOLETO_TEST_PASSWORD`, quando definida. Ele não deve redefinir senha automaticamente.

Para exercitar geração end-to-end com tabela CCT progressiva:

```bash
php tasks/test_boleto_progressive_ui_api.php {exercise_year}
```

Esse teste usa o Banco do Brasil sandbox e valida cálculo progressivo, persistência em `boletos` e registro API.

Para validar os serviços extraídos do `BoletoController` na Fase 28C sem chamar bancos externos:

```bash
php tasks/test_boleto_generation_services.php --tenant 9 --year 2026
php tasks/test_boleto_email_send_service.php --tenant 9
```

Esses smoke tests confirmam consultas de geração, geração local sem itens, pós-registro bancário sem itens e envio de e-mail com SMTP falso transacional, sem deixar lote, boleto ou log de e-mail persistido.

Evidências relacionadas:

- [2026-07-20 - Elegibilidade Bancária e Geração Segura Tenant 9 Run 1](2026-07-20_banking-eligibility-safe-generation-tenant9-run1.md)
- [2026-06-22 - Boleto Generation Services Run 1](2026-06-22_boleto-generation-services-run1.md)
- [2026-06-22 - Boleto Email Send Service Run 1](2026-06-22_boleto-email-send-service-run1.md)
- [Sicoob — boleto com tabela de portes na segunda via](2026-05-19_sicoob-boleto-tabela-portes-run1.md)
- [Banco do Brasil — boleto com tabela de portes na segunda via](2026-05-19_bb-boleto-tabela-portes-run1.md)

## Testes do Motor de Cálculo

Para validar estratégias CCT sem chamar bancos:

```bash
php tasks/test_calculation_strategies.php --tenant 9 --year 2034
```

Esse teste é transacional e executa `ROLLBACK` no final. Ele cobre `progressive`, `fixed_by_size`, mínimo, máximo, gaps, taxa bancária e encargos de mora.

## Testes de Webhook

Para simular webhooks bancários com HMAC:

```bash
php tasks/test_webhook.php --provider bb --tenant 9
php tasks/test_webhook.php --provider sicoob --tenant 9
```

Pré-requisito: `webhook_secret_enc` configurado em `bank_api_credentials`. O script aceita credenciais salvas como `bb_api`/`sicoob_api` e chama os endpoints canônicos `/webhook/bb/?tenant_id=...` e `/webhook/sicoob/?tenant_id=...`.

## Testes de Resiliência e Logs

Para validar a fila de retry de API bancária com falha transitória controlada:

```bash
php tasks/test_api_retry_queue.php --tenant 9 --bank-account 5
```

O teste é transacional e faz `ROLLBACK` ao final. Ele força falha de rede no OAuth Sicoob sandbox e confirma que `api_retry_queue` reagenda a tentativa.

Para auditar mascaramento em `bank_api_logs`:

```bash
php tasks/audit_bank_api_logs.php
```

O script verifica os registros recentes em busca de CPF/CNPJ não mascarado e termos de segredo como `client_secret`, `access_token`, `Authorization`, `Bearer` e `Basic`.

## Testes de Contingência CNAB

Para validar a fundação CNAB Sicoob 240 sem banco externo:

```bash
php tasks/test_cnab_contingency.php
```

Evidências relacionadas:

- [2026-06-26 - Caixa SITCS Guias CNAB240 Run 1](2026-06-26_caixa-sitcs-guias-run1.md)
- [2026-07-20 - Caixa SITCS D+1 Retorno Líquido Run 1](2026-07-20_caixa-sitcs-d1-retorno-liquido-run1.md)

Para validar a fundação CNAB Caixa 240 sem banco externo:

```bash
php tasks/test_cnab_caixa_contingency.php
```

Evidência registrada:

- [2026-05-22 - CNAB Contingência Sicoob Run 1](2026-05-22_cnab-contingencia-sicoob-run1.md)
- [2026-05-22 - CNAB Contingência Caixa Run 1](2026-05-22_cnab-contingencia-caixa-run1.md)

## Testes de CSV e Integrações Legadas

- [2026-06-17 - CSV SindG para Sistema de Certificados Run 1](2026-06-17_csv-certificados-compatibilidade-run1.md)
- [2026-06-17 - API Certificados REPIS Run 1](2026-06-17_api-certificados-repis-run1.md)
- [2026-06-17 - API Certificados Rate Limit e Sincronização Incremental Run 1](2026-06-17_api-certificados-rate-limit-sync-run1.md)
- [2026-06-19 - Migração de Dados Legados SCVA (Araraquara) Run 1](2026-06-19_migracao-legado-scva-run1.md)
- [2026-06-29 - Auditoria Tenant 13 e Filtros de Relatórios Run 1](2026-06-29_tenant13-migracao-relatorios-audit-run1.md)
- [2026-06-30 - Boleto Desconsiderado por Duplicidade Run 1](2026-06-30_boleto-desconsiderado-duplicidade-run1.md)
- [2026-06-30 - Sicoob Tenant 13: Homologação em Produção Run 1](2026-06-30_sicoob-tenant13-homologacao-producao-run1.md)
- [2026-07-03 - Sicoob API v3: Ciclo Completo em Produção Run 1](2026-07-03_sicoob-api-ciclo-completo-producao-run1.md)
- [2026-07-03 - Sicoob API v3: Suite Expandida (11 cenários) Run 2](2026-07-03_sicoob-api-11-cenarios-producao-run2.md)
- [2026-06-17 - API Certificados Fechamento 21C Run 1](2026-06-17_api-certificados-fechamento-21c-run1.md)
- [2026-06-22 - CSV Export Preset Repository Run 1](2026-06-22_csv-export-preset-repository-run1.md)
- [2026-06-22 - CSV Export Repository Run 1](2026-06-22_csv-export-repository-run1.md)
- [2026-06-22 - CSV Import Parser e Catalog Run 1](2026-06-22_csv-import-parser-run1.md)
- [2026-06-22 - CSV Master Data Import Service Run 1](2026-06-22_csv-master-data-import-service-run1.md)
- [2026-06-22 - CSV Contribution Import Service Run 1](2026-06-22_csv-contribution-import-service-run1.md)
- [2026-06-22 - CSV Accountant Import Service Run 1](2026-06-22_csv-accountant-import-service-run1.md)
- [2026-06-22 - CSV Company Import Service Run 1](2026-06-22_csv-company-import-service-run1.md)
- [2026-06-22 - CSV Import Batch Service Run 1](2026-06-22_csv-import-batch-service-run1.md)
- [2026-06-22 - CSV Export Column Selection Service Run 1](2026-06-22_csv-export-column-selection-service-run1.md)

Esses testes validam compatibilidade CSV com o sistema externo de certificados, a API consultiva read-only de elegibilidade REPIS/adimplência e, na Fase 21C, rate limit por token, sincronização incremental e detalhe pontual de contribuintes/escritórios. Eles não alteram o sistema externo de certificados nem substituem homologação de consumo real por ele.

Para validar os presets de exportação CSV extraídos na Fase 28C:

```bash
php tasks/test_csv_export_preset_repository.php --tenant 9
php tasks/test_csv_export_repository.php --tenant 9
php tasks/test_csv_import_catalog.php
php tasks/test_csv_import_parser.php
php tasks/test_csv_master_data_import_service.php --tenant 9
php tasks/test_csv_contribution_import_service.php --tenant 9
php tasks/test_csv_accountant_import_service.php --tenant 9
php tasks/test_csv_company_import_service.php --tenant 9
php tasks/test_csv_import_batch_service.php
php tasks/test_csv_export_column_selection_service.php
```

## Testes de Auditoria

Para validar a consulta e exportação de auditoria tenant-scoped extraída na Fase 28C:

```bash
php tasks/test_tenant_audit_repository.php --tenant 9
```

Evidência registrada:

- [2026-06-22 - Tenant Audit Repository Run 1](2026-06-22_tenant-audit-repository-run1.md)

## Testes de TenantModuleController

Para validar o CRUD legado de CNAEs extraído do `TenantModuleController` na Fase 28C:

```bash
php tasks/test_tenant_cnae_repository.php --tenant 9
php tasks/test_tenant_settings_repository.php --tenant 9
php tasks/test_tenant_boleto_template_repository.php --tenant 9
php tasks/test_tenant_smtp_repository.php --tenant 9
php tasks/test_tenant_email_preferences_repository.php --tenant 9
```

Evidência registrada:

- [2026-06-22 - Tenant CNAE Repository Run 1](2026-06-22_tenant-cnae-repository-run1.md)
- [2026-06-22 - Tenant Settings Repository Run 1](2026-06-22_tenant-settings-repository-run1.md)
- [2026-06-23 - Tenant Boleto Template Repository Run 1](2026-06-23_tenant-boleto-template-repository-run1.md)
- [2026-06-23 - Tenant SMTP Repository Run 1](2026-06-23_tenant-smtp-repository-run1.md)
- [2026-06-23 - Tenant Email Preferences Repository Run 1](2026-06-23_tenant-email-preferences-repository-run1.md)

## Testes de Cadastros Base

Para validar a primeira fatia de `MasterDataController` extraída na Fase 28C:

```bash
php tasks/test_master_data_repository.php --tenant 9
```

Evidência registrada:

- [2026-06-23 - MasterData Repository Run 1](2026-06-23_master-data-repository-run1.md)

## Testes de SHZ Master

Para validar a primeira fatia de `ShzAdminController` extraída na Fase 28C:

```bash
php tasks/test_shz_provider_settings_repository.php
php tasks/test_shz_visual_catalog_repository.php
php tasks/test_shz_privacy_notice_repository.php
php tasks/test_shz_dashboard_repository.php
```

Evidência registrada:

- [2026-06-23 - SHZ Provider Settings Repository Run 1](2026-06-23_shz-provider-settings-repository-run1.md)
- [2026-06-23 - SHZ Visual Catalog Repository Run 1](2026-06-23_shz-visual-catalog-repository-run1.md)
- [2026-06-23 - SHZ Privacy Notice Repository Run 1](2026-06-23_shz-privacy-notice-repository-run1.md)
- [2026-06-23 - SHZ Dashboard Repository Run 1](2026-06-23_shz-dashboard-repository-run1.md)

## Testes de Mala Direta

Para validar as consultas de destinatários e filtros extraídas do `MailingController`:

```bash
php tasks/test_mailing_recipient_repository.php --tenant 9
php tasks/test_mailing_email_template_repository.php --tenant 9
php tasks/test_mailing_campaign_service.php --tenant 9
php tasks/test_mailing_campaign_repository.php --tenant 9
php tasks/test_mailing_label_template_repository.php --tenant 9
php tasks/test_mailing_label_html_renderer.php
php tasks/test_mailing_opt_out_service.php --tenant 9
```

Evidência registrada:

- [2026-06-22 - Mailing Recipient Repository Run 1](2026-06-22_mailing-recipient-repository-run1.md)
- [2026-06-22 - Mailing Email Template Repository Run 1](2026-06-22_mailing-email-template-repository-run1.md)
- [2026-06-22 - Mailing Campaign Service Run 1](2026-06-22_mailing-campaign-service-run1.md)
- [2026-06-22 - Mailing Campaign Repository Run 1](2026-06-22_mailing-campaign-repository-run1.md)
- [2026-06-22 - Mailing Label Template Repository Run 1](2026-06-22_mailing-label-template-repository-run1.md)
- [2026-06-22 - Mailing Label HTML Renderer Run 1](2026-06-22_mailing-label-html-renderer-run1.md)
- [2026-06-22 - Mailing Opt-Out Service Run 1](2026-06-22_mailing-opt-out-service-run1.md)

## Testes de Extrato Bancário

Registro inicial da entrega: [2026-05-13 - Extrato Bancário Sandbox Run 1](2026-05-13_extrato-bancario-sandbox-run1.md).

Critério mínimo:
- migration 052 aplicada;
- usuário admin com `tenant.arrecadacao.bank_statement`;
- conta BB ou Sicoob com credenciais de extrato liberadas no banco;
- para BB sandbox recorrente, usar a conta separada de Extratos (`bank_account_id=7`, agência `452`, conta `123873`), sem registro de boleto habilitado;
- consulta de período até 31 dias pela aba Arrecadação → Extrato Bancário;
- `bank_statement_queries`, `bank_statement_entries` e `bank_api_logs` preenchidos sem dados sensíveis expostos.

## Interpretação

- `OK`: comportamento confirmado.
- `PENDING`: execução válida, mas dependente de janela/retry externo.
- `SKIP`: passo ignorado por decisão do teste.
- `SANDBOX-LIMIT`: limitação conhecida do sandbox, sem evidência de bug no código.
- `FAIL`: falha técnica que precisa investigação.
