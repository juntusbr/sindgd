# API Endpoints - SindG-SHZ

## Padrão adotado
- Rota de visualização: `GET /app/{modulo}/`
- Rota de dados: `GET /api/{modulo}/` (ou `POST` quando aplicável)
- Envelope JSON padrão:
  - `{"success": true|false, "data": [...|{}], "message": ""}`
- Rotas canonicas de API usam `/api/...`; nao criar espelhos `/app/api/...`.

## Endpoints principais

| Módulo | View | API de Dados | Permissão mínima |
| --- | --- | --- | --- |
| Autenticação 2FA | `/auth/2fa/` | `POST /auth/2fa/verificar/`, `POST /auth/2fa/reenviar/` | Estado `pending_2fa` server-side; reenvio limitado por usuário/IP/global e fluxo máximo de 30 minutos |
| Dashboard Tenant | `/app/dashboard/` | `/api/dashboard/stats/` | `tenant.dashboard.view` |
| Contribuintes | `/app/contribuintes/` | `GET/POST /api/contribuintes/`, `PUT/DELETE /api/contribuintes/?id={id}`, `PATCH /api/contribuintes/status/?id={id}`, `GET /api/contribuintes/form-data/` | `tenant.feature.empresas` + `tenant.contribuintes.view/manage` |
| Escritórios de Contabilidade | `/app/escritorios/` | `GET/POST /api/escritorios/`, `PUT/DELETE /api/escritorios/?id={id}`, `PATCH /api/escritorios/status/?id={id}` | `tenant.feature.escritorios` + `tenant.escritorios.view/manage` |
| Regiões | `/app/regions/` | `/api/regions/` | `tenant.feature.regions` |
| CNAEs | `/app/cnaes/` | `/api/cnaes/` | `tenant.feature.cnaes` |
| Tipos de Contribuição | `/app/master-data/` (aba Tipos de Contribuição) | `GET/POST /api/contribution-types/`, `PUT/DELETE /api/contribution-types/?id={id}`, `PATCH /api/contribution-types/status/?id={id}`, `GET /api/contribution-types/form-data/` | `tenant.feature.contribution_types` / `tenant.cct.create` |
| Arrecadação | `/app/arrecadacao/` | `GET /api/arrecadacao/stats/`, `/by-type/`, `/by-accountant/`, `/by-city/`, `/overdue/`, `/batches/`, `/payments/`, `/export/`, `/bank-statements/*` | `tenant.feature.arrecadacao` + `tenant.arrecadacao.view`; extrato online exige `tenant.arrecadacao.bank_statement` |
| Relatórios | `/app/relatorios/` | `GET /api/relatorios/form-data/`, `/financial/`, `/payments/`, `/overdue/`, `/by-dimension/`, `/company-summary/`, `/contribuintes/`, `/escritorios/`, `/master-data/`, `/export/?report={slug}` | `tenant.feature.relatorios` + `tenant.relatorios.view/export` |
| Mala Direta | `/app/mala-direta/` | `GET /api/mailing/form-data/`, `/recipients/`, `/export/`, `GET /app/mala-direta/etiquetas/` | `tenant.feature.mailing` + `tenant.mailing.view/export` |
| Boletos | `/app/boletos/` | `GET /api/boletos/`, `GET /api/boletos/form-data/`, `GET /api/boletos/second-copy/?id={id}`, `GET/POST /api/boletos/remittances/*`, `GET/POST /api/boletos/returns/*`, `POST /api/boletos/generate/`, `PATCH /api/boletos/payment/?id={id}`, `PATCH /api/boletos/void/?id={id}`, `PATCH /api/boletos/void/restore/?id={id}`, `PATCH /api/boletos/status/?id={id}` | `tenant.feature.boletos` + `tenant.boletos.view/manage/payment/remittance/return/reconcile` |
| Tabelas CCT | `/app/cct/` | `GET/POST /api/contribution-rates/`, `PUT/DELETE /api/contribution-rates/?id={id}`, `PATCH /api/contribution-rates/status/?id={id}`, `GET /api/contribution-rates/form-data/` | `tenant.cct.view` / `tenant.cct.create` |
| Equipe do Sindicato | `/app/users/` | `GET /api/users/`, `POST /api/users/`, `PUT /api/users/update/?id={user_id}`, `PATCH /api/users/status/?id={user_id}`, `POST /api/users/reset-password/?id={user_id}`, `POST /api/users/block/?id={user_id}`, `GET /api/users/usage/` | `users.view`, `users.create`, `users.update`, `users.status.toggle`, `users.reset_password`, `users.block` |
| Institucional | `/app/institucional/` | `GET /api/settings/`, `POST /api/settings/profile/`, `POST /api/settings/profile-logo/`, `GET/POST /api/settings/boleto-template/` | leitura: `tenant.settings.view`; escrita: `tenant.settings.manage` |
| Configurações de API | `/app/api-config/` | `/api/configuracoes/banking-*` | `tenant.configuracoes.api_banking` |
| Logs de Auditoria | `/app/auditoria/` (`/app/audit/` legado) | `GET /api/audit/`, `GET /api/audit/export/` | `tenant.feature.audit` + `tenant.audit.view/export` |
| Importação CSV | `/app/importacao-csv/` | `GET /api/csv-import/template/`, `POST /api/csv-import/preview/`, `POST /api/csv-import/apply/`, `GET /api/csv-import/export/`, `/api/csv-import/export-presets/` | `tenant.csv.import` |
| SHZ Master Dashboard | `/admin/shz/` | `/admin/shz/api/stats/` | `panel.shz.access` |
| Usuários SHZ | `/admin/shz/users/` | `GET/POST /admin/shz/api/users/`, `PUT /admin/shz/api/users/update/?id={user_id}`, `PATCH /admin/shz/api/users/status/?id={user_id}`, `POST /admin/shz/api/users/reset-password/?id={user_id}`, `POST /admin/shz/api/users/block/?id={user_id}` | `super_admin` + `users.*` |
| Sindicatos (Patronal) | `/admin/shz/sindicatos/` | `/admin/shz/api/sindicatos/` | `shz.tenants.view` |
| Criar Sindicato (Patronal) | (modal no Hub) | `POST /admin/shz/api/sindicatos/` | `super_admin` + `shz.tenants.view` |
| Sindicato Detalhes | `/admin/shz/sindicato/detalhes/{id}` | `GET/PUT /admin/shz/api/sindicato/geral/?id={id}` | `GET: shz.tenants.view`; `PUT: super_admin` + `shz.tenants.view` |
| Sindicato Usuários | (aba interna) | `/admin/shz/api/sindicato/usuarios/?id={id}` | `shz.tenants.view` |
| Sindicato Usuário - Reset Senha | (aba Usuários) | `POST /admin/shz/api/sindicato/usuario/reset-password/?id={tenant_id}&user_id={user_id}` | `shz.tenants.view` |
| Sindicato Usuário - Permissões | (aba Usuários) | `GET/POST /admin/shz/api/sindicato/usuario/permissoes/?id={tenant_id}&user_id={user_id}` | `shz.user.permissions.manage` |
| Sindicato Limites e Módulos | (aba interna) | `GET /admin/shz/api/sindicato/limites-modulos/?id={id}` | `shz.tenants.view` |
| Sindicato Limites e Módulos — salvar | (aba interna) | `POST /admin/shz/api/sindicato/limites-modulos/?id={id}` | `super_admin` global ativo + `shz.tenants.view`; `invitation_ttl_days` inteiro de 1 a 30 |
| Sindicato Auditoria | (aba interna) | `/admin/shz/api/sindicato/auditoria/?id={id}` | `shz.tenants.view` |
| Sindicato Ações Rápidas | (botões internos) | `POST /admin/shz/api/sindicato/quick-action/?id={id}` | `panel.shz.access` |
| Sindicato Portal Público | (aba Portal Público) | `GET/POST /admin/shz/api/sindicato/public-boleto-portal/?id={id}` | `GET: shz.tenants.view`; `POST: super_admin` + `shz.tenants.view`. Configura portal, anti-bot, link LGPD e tipos publicados. |
| Sindicato Preferências de Exibição | (aba Exibição) | `GET/POST /admin/shz/api/sindicato/ui-preferences/?id={id}` | `GET: shz.tenants.view`; `POST: super_admin` + `shz.tenants.view`. Controla ajustes visuais por tenant, como exibir/ocultar KPIs gerais na Central de Relatórios. |
| Segurança anti-bot SHZ | `/admin/shz/security/` | `GET/POST /admin/shz/api/security/antibot/` | `GET: panel.shz.access`; `POST: super_admin`. Lista providers externos configuráveis, define o padrão global e mantém credenciais criptografadas. reCAPTCHA usa Enterprise com Project ID, assessment, score e ação esperada. |
| Modo Suporte (Impersonate) | (ação SHZ) | `POST /admin/shz/impersonate/` e `POST /admin/shz/stop-impersonate/` | `panel.shz.access` |
| LGPD Global | `/admin/shz/privacy-notices/` | `GET/POST/DELETE /admin/shz/api/privacy-notices/` | `panel.shz.access` |

### Páginas Públicas

| Método | Rota | Payload / Notas |
| --- | --- | --- |
| GET | `/privacidade/{subdominio}/` | Aviso público de Privacidade/LGPD do tenant ativo. Não exige login. Usa modelo global SHZ ou exceção do tenant, preenchido com dados institucionais do sindicato. Depende do rewrite do Apache para rotas bonitas. |
| GET | `/privacidade/?tenant={subdominio}` | Fallback físico para ambientes sem rewrite/fallback do Apache. Retorna o mesmo aviso público. |
| GET | `/portal/{subdominio}/boletos/` | Portal público do contribuinte para consulta de boletos/guias publicados pela SHZ para o tenant. Não exige login. Depende de rewrite ou wrapper físico por tenant. |
| GET | `/portal/boletos/?tenant={subdominio}` | Fallback físico do portal público de boletos/guias. |
| POST | `/api/public/boletos/search/` | Consulta pública por CNPJ. Payload: `tenant`, `cnpj`, `captcha` ou `anti_bot_token`, `exercise_year?`. Retorna dados mínimos do contribuinte e cobranças `open`, `partial`, `paid` de tipos publicados. |

### Dashboard Tenant

`GET /api/dashboard/stats/` aceita filtros opcionais para cards e gráfico:

| Parâmetro | Exemplo | Descrição |
| --- | --- | --- |
| `period=year` + `year` | `/api/dashboard/stats/?period=year&year=2026` | Agrupa arrecadação por mês do ano. |
| `period=month` + `year` + `month` | `/api/dashboard/stats/?period=month&year=2026&month=6` | Agrupa arrecadação por dia do mês. |
| `period=week` + `date` | `/api/dashboard/stats/?period=week&date=2026-06-09` | Agrupa arrecadação por dia da semana da data informada. |

Sem parâmetros, usa o ano atual. A resposta inclui `cards`, série `arrecadacao`, metadados do `period` e `drilldowns` para Contribuintes ativos e Contribuintes pagantes.

### Institucional — templates de boleto

| Método | Rota | Payload / Notas |
| --- | --- | --- |
| GET | `/api/settings/boleto-template/` | Retorna configuração textual do tenant, textos por tipo de contribuição e `templates[]` ativos aprovados pela SHZ. |
| POST | `/api/settings/boleto-template/` | Salva textos e `settings.template_key`; caso o template esteja inválido/inativo, usa `legacy_a4`. |

### Admin SHZ — templates globais de boleto

View: `GET /admin/shz/provider-settings/`, seções **Providers**, **Logos globais por FEBRABAN** e **Templates globais de boleto**.

| Método | Rota | Payload / Notas |
| --- | --- | --- |
| GET | `/admin/shz/api/provider-settings/` | Lista providers bancários globais suportados por código (`bb_api`, `sicoob_api`, `caixa_sigcb`), status, links operacionais e modo de certificado. |
| POST | `/admin/shz/api/provider-settings/` | Atualiza status, links e modo de certificado de provider já suportado. Não cria provider bancário novo; provider novo exige implementação PHP e mapeamento FEBRABAN. |
| POST | `/admin/shz/api/provider-settings/certificate/` | Upload de certificado global de parceria por provider (`.pem` ou `.p12`). Ativa `partner_with_tenant_fallback`; certificado do tenant permanece fallback. |
| GET | `/admin/shz/api/bank-logos/` | Lista catálogo global de logos por FEBRABAN. |
| PUT | `/admin/shz/api/bank-logos/` | Cria/atualiza nome, caminho de logo e status por FEBRABAN. O arquivo deve existir em `public/assets/img/banks/`. |
| GET | `/admin/shz/api/boleto-templates/` | Lista templates estruturais de boleto (`template_key`, nome, descrição, caminho, padrão e status). |
| PUT | `/admin/shz/api/boleto-templates/` | Cria/atualiza nome, descrição, status e padrão. Exige arquivo físico `views/boletos/templates/{template_key}.php`. |

Regra: o tenant edita conteúdo e identidade; a estrutura do template é controlada pela SHZ.

## Cadastros Base — Fases 1 e 2

View unificada: `GET /app/master-data/` — requer `tenant.master_data.view`. A aba Tipos de Contribuição também exige `tenant.feature.contribution_types`.

| Método | Rota | Permissão | Payload / Notas |
| --- | --- | --- | --- |
| GET | `/api/master-data/cities/` | `tenant.master_data.view` | Lista cidades do tenant, incluindo `reference_zip_code`. |
| POST | `/api/master-data/cities/` | `tenant.master_data.manage` | `{name, uf, code_ibge?, reference_zip_code?}` |
| POST | `/api/master-data/cities/resolve/` | `tenant.master_data.view`, `tenant.escritorios.view` ou `tenant.contribuintes.view` | `{name, uf}` — retorna cidade ativa do tenant ou `404` para fora da base territorial. |
| PUT | `/api/master-data/cities/?id={id}` | `tenant.master_data.manage` | `{name, uf, code_ibge?, reference_zip_code?}` |
| PATCH | `/api/master-data/cities/status/?id={id}` | `tenant.master_data.manage` | `{status: 0\|1}` |
| DELETE | `/api/master-data/cities/?id={id}` | `tenant.master_data.manage` | Bloqueado por FK (409) se vinculado. |
| GET | `/api/master-data/activities/` | `tenant.master_data.view` | Lista CNAEs do tenant. |
| POST | `/api/master-data/activities/` | `tenant.master_data.manage` | `{cnae_code, description}` — formato `00.00-0-00` validado. |
| POST | `/api/master-data/activities/resolve/` | `tenant.master_data.view`, `tenant.escritorios.view` ou `tenant.contribuintes.view` | `{cnae_code}` — retorna CNAE ativo do tenant ou `404` para fora da base econômica. Usado pelo autocomplete de CNPJ. |
| PUT | `/api/master-data/activities/?id={id}` | `tenant.master_data.manage` | `{cnae_code, description}` |
| PATCH | `/api/master-data/activities/status/?id={id}` | `tenant.master_data.manage` | `{status: 0\|1}` |
| DELETE | `/api/master-data/activities/?id={id}` | `tenant.master_data.manage` | Bloqueado por FK (409) se vinculado. |
| GET | `/api/master-data/regimes/` | `tenant.master_data.view` | Lista regimes do tenant. |
| POST | `/api/master-data/regimes/` | `tenant.master_data.manage` | `{name}` |
| PUT | `/api/master-data/regimes/?id={id}` | `tenant.master_data.manage` | `{name}` |
| PATCH | `/api/master-data/regimes/status/?id={id}` | `tenant.master_data.manage` | `{status: 0\|1}` |
| DELETE | `/api/master-data/regimes/?id={id}` | `tenant.master_data.manage` | Bloqueado por FK (409) se vinculado. |
| GET | `/api/master-data/company-sizes/` | `tenant.master_data.view` | Lista portes do tenant. |
| POST | `/api/master-data/company-sizes/` | `tenant.master_data.manage` | `{acronym, name, display_order?}` — `display_order` controla a ordem de impressão dos portes na tabela do boleto. |
| POST | `/api/master-data/company-sizes/resolve/` | `tenant.master_data.view`, `tenant.escritorios.view` ou `tenant.contribuintes.view` | `{porte?, descricao_porte?, codigo_porte?}` — retorna porte ativo do tenant ou `404` com sugestão de cadastro. Usado pelo autocomplete de CNPJ. |
| PUT | `/api/master-data/company-sizes/?id={id}` | `tenant.master_data.manage` | `{acronym, name, display_order?}` |
| PATCH | `/api/master-data/company-sizes/status/?id={id}` | `tenant.master_data.manage` | `{status: 0\|1}` |
| DELETE | `/api/master-data/company-sizes/?id={id}` | `tenant.master_data.manage` | Bloqueado por FK (409) se vinculado. |
| GET | `/api/master-data/banks/` | `tenant.master_data.view` | Lista bancos do tenant. |
| POST | `/api/master-data/banks/` | `tenant.master_data.manage` | `{code_febraban, name}` — FEBRABAN com 3 dígitos. Logo bancária é global/SHZ e não é editável pelo tenant. |
| PUT | `/api/master-data/banks/?id={id}` | `tenant.master_data.manage` | `{code_febraban, name}` — não altera logo bancária. |
| PATCH | `/api/master-data/banks/status/?id={id}` | `tenant.master_data.manage` | `{status: 0\|1}` |
| DELETE | `/api/master-data/banks/?id={id}` | `tenant.master_data.manage` | Retorna 409 se houver agência vinculada. |
| GET | `/api/master-data/bank-branches/` | `tenant.master_data.view` | Lista agências do tenant com banco associado. |
| POST | `/api/master-data/bank-branches/` | `tenant.master_data.manage` | `{bank_id, code, digit?, name, contact_name?, phone?}` |
| PUT | `/api/master-data/bank-branches/?id={id}` | `tenant.master_data.manage` | `{bank_id, code, digit?, name, contact_name?, phone?}` |
| PATCH | `/api/master-data/bank-branches/status/?id={id}` | `tenant.master_data.manage` | `{status: 0\|1}` |
| DELETE | `/api/master-data/bank-branches/?id={id}` | `tenant.master_data.manage` | Retorna 409 se houver conta vinculada. |
| GET | `/api/master-data/bank-accounts/` | `tenant.master_data.view` | Lista contas do tenant com banco/agência associados. |
| POST | `/api/master-data/bank-accounts/` | `tenant.master_data.manage` | `{branch_id, number, digit?, account_type, agreement_code?, wallet_code?, wallet_variation?, purpose, boleto_fee?, boleto_registration_enabled?, next_batch_number?, next_boleto_number?}`. `account_type`: `checking`, `investment` ou `unused`. `next_batch_number` é nome físico legado para a próxima remessa/instrução bancária da conta. |
| PUT | `/api/master-data/bank-accounts/?id={id}` | `tenant.master_data.manage` | Mesmo payload do POST. |
| PATCH | `/api/master-data/bank-accounts/status/?id={id}` | `tenant.master_data.manage` | `{status: 0\|1}` |
| DELETE | `/api/master-data/bank-accounts/?id={id}` | `tenant.master_data.manage` | Remove conta sem dependência futura. |
| GET | `/api/master-data/holidays/` | `tenant.master_data.view` | Lista feriados nacionais globais e feriados municipais do tenant. Filtros opcionais: `year`, `city_id`, `scope=national|municipal`. Com `city_id`, retorna nacionais + municipais da cidade, salvo quando `scope` restringir. |
| POST | `/api/master-data/holidays/` | `tenant.master_data.manage` | `{city_id, holiday_date, name}`. Cria feriado municipal manual. |
| PUT | `/api/master-data/holidays/?id={id}` | `tenant.master_data.manage` | `{city_id, holiday_date, name}`. Edita feriados municipais do tenant; se vierem de API, a origem passa a `manual_override`. |
| DELETE | `/api/master-data/holidays/?id={id}` | `tenant.master_data.manage` | Remove apenas feriado municipal do tenant. Feriados nacionais seguem somente leitura. |

## Cadastro de Contribuintes — Fase 4

View principal: `GET /app/contribuintes/`.

| Método | Rota | Permissão | Payload / Notas |
| --- | --- | --- | --- |
| GET | `/api/contribuintes/` | `tenant.contribuintes.view` | Lista contribuintes do tenant com fallback para dados legados em `address_data`. |
| GET | `/api/contribuintes/form-data/` | `tenant.contribuintes.view` | Retorna escritórios, cidades, CNAEs, regimes, portes e tipos de contribuição ativos. |
| POST | `/api/contribuintes/` | `tenant.contribuintes.manage` | Cria contribuinte validando identificação, contatos, endereço, cidade, CNAE principal, regime, porte, capital social, data de cadastro e limite `max_companies`. |
| PUT | `/api/contribuintes/?id={id}` | `tenant.contribuintes.manage` | Atualiza perfil operacional e sincroniza CNAEs secundários/tipos de contribuição. |
| PATCH | `/api/contribuintes/status/?id={id}` | `tenant.contribuintes.manage` | `{status: 0\|1, cancelled_at?, cancellation_reason?}`. Para inativar, motivo é obrigatório. |
| DELETE | `/api/contribuintes/?id={id}` | `tenant.contribuintes.manage` | Remove contribuinte sem dependência futura; FKs retornam 409. |

Regras:
- `tenant_id` sempre vem da sessão.
- Criação manual exige cidade, regime, porte e CNAE principal ativos no tenant.
- CNPJ é tratado como texto mascarado e aceita o formato numérico atual ou alfanumérico (`[A-Z0-9]{12}[0-9]{2}`).
- Consulta externa de CNPJ via BrasilAPI é apenas facilitadora de preenchimento; cidade, CNAE e porte sempre precisam resolver contra `cities`, `activities` e `company_sizes` do tenant.
- Regime não é preenchido automaticamente pela consulta CNPJ; flags externas como Simples/MEI não substituem a seleção manual em `regimes`.
- Capital social e data de cadastro são obrigatórios; capital social não pode ser negativo.
- CEP deve ter 8 dígitos quando informado; e-mails opcionais precisam ser válidos.
- `escritorio_id` é persistido internamente em `companies.id_contador`; quando informado, precisa pertencer ao tenant e estar ativo. Tipos de contribuição também precisam pertencer ao tenant.
- A tela `/app/contribuintes/` consulta histórico financeiro usando `GET /api/boletos/?company_id={id}` quando o usuário possui `tenant.feature.boletos` + `tenant.boletos.view`.
- IE e NIRE são campos manuais nesta fase; consulta fiscal avançada está documentada em roadmap.
- Histórico de certificados pertence ao sistema externo de certificados e permanece em roadmap.
- Integração futura com certificados deve ser no sentido sistema de certificados consumindo o SindG. No curto prazo, usar CSV legado compatível; no médio prazo, criar endpoints consultivos/versionados em `/api/integrations/certificates/*`.
- Tipos de contribuição aplicáveis são dinâmicos via `company_contribution_types`, não colunas fixas como Sindical/Assistencial.
- E-mails do contribuinte são comunicação, não criam usuário ou acesso ao Core.
- CNPJ é único por tenant.
- Operador com apenas `tenant.contribuintes.view` não escreve.
- Rotas `/api/companies/*` e permissões `tenant.companies.*` foram removidas; a superfície válida é `contribuintes`.

## Configurações de Integração Bancária

View principal: `GET /app/configuracoes/`.

| Método | Rota | Permissão | Payload / Notas |
| --- | --- | --- | --- |
| GET | `/api/configuracoes/banking-accounts/` | `tenant.configuracoes.api_banking` | Lista contas com registro bancário habilitado e metadados de credenciais. |
| POST | `/api/configuracoes/banking-credentials/` | `tenant.configuracoes.api_banking` | `{bank_account_id, provider, environment, client_id, client_secret?, oauth_scope?, app_key?, registration_token?, token_type, static_token?, expires_days?, webhook_secret?}`. |
| DELETE | `/api/configuracoes/banking-credentials/?id={bank_account_id}` | `tenant.configuracoes.api_banking` | Remove credenciais da conta. |
| POST | `/api/configuracoes/banking-test/` | `tenant.configuracoes.api_banking` | `{bank_account_id}`. Testa OAuth/conexão e retorna `502` em falha externa controlada. |
| GET | `/api/configuracoes/banking-logs/` | `tenant.configuracoes.api_banking` | Lista logs de comunicação bancária. |

## Escritórios de Contabilidade — Fase 5

View principal: `GET /app/escritorios/`.

| Método | Rota | Permissão | Payload / Notas |
| --- | --- | --- | --- |
| GET | `/api/escritorios/` | `tenant.escritorios.view` | Lista escritórios do tenant com contato principal e métricas de carteira. |
| GET | `/api/escritorios/?id={id}` | `tenant.escritorios.view` | Detalhe com dados do escritório, contatos e contribuintes vinculados. |
| POST | `/api/escritorios/` | `tenant.escritorios.manage` | Cria escritório e contatos. Campos principais: `name`, `document`, `trade_name`, `crc_number`, `crc_status`, endereço, `responsible_name`, `notes`, `contacts[]`. |
| PUT | `/api/escritorios/?id={id}` | `tenant.escritorios.manage` | Atualiza escritório e substitui a lista de contatos pelo payload enviado. |
| PATCH | `/api/escritorios/status/?id={id}` | `tenant.escritorios.manage` | `{status: 0\|1}` |
| DELETE | `/api/escritorios/?id={id}` | `tenant.escritorios.manage` | Remove apenas se não houver contribuintes vinculados; caso contrário retorna `409`. |

Regras:
- Escritórios são entidades operacionais de suporte, não usuários do SindG.
- E-mails de contatos não criam acesso, permissão, sessão, `users`, `role_permissions` ou flag `cl=1`.
- Payloads com `user_id`, `permission`, `role`, `cl` ou equivalente são rejeitados.
- `tenant_id` sempre vem da sessão.
- Operador com apenas `tenant.escritorios.view` não escreve.
- Superfícies antigas `/app/accountants/` e `/api/accountants/` foram removidas.

## Regras financeiras — Fase 3

`contribution_types` e `contribution_rates` são a fonte correta do motor financeiro a partir da Fase 3. O endpoint antigo `/api/cct/` foi removido; novos fluxos usam `/api/contribution-rates/`. A navegação operacional é: Tipos de Contribuição em `/app/master-data/` para moldes e enquadramento; CCT em `/app/cct/` para faixas, valores, alíquotas, parcelas e vencimentos.

| Método | Rota | Permissão | Payload / Notas |
| --- | --- | --- | --- |
| GET | `/api/contribution-types/` | `tenant.feature.contribution_types` | Lista tipos do tenant com conta, regimes, portes, `fine_percent` e `monthly_interest_percent`. |
| POST | `/api/contribution-types/` | `tenant.cct.create` | `{description, bank_account_id, periodicity, calculation_strategy, include_bank_fee, fine_percent, monthly_interest_percent, instruction_1..4, is_required_for_certificate, regime_ids[], company_size_ids[]}` |
| PUT | `/api/contribution-types/?id={id}` | `tenant.cct.create` | Mesmo payload do POST. |
| PATCH | `/api/contribution-types/status/?id={id}` | `tenant.cct.create` | `{status: 0\|1}` |
| DELETE | `/api/contribution-types/?id={id}` | `tenant.cct.create` | Retorna 409 se houver tabela vinculada. |
| GET | `/api/contribution-types/form-data/` | `tenant.feature.contribution_types` | Contas ativas e operacionais (`account_type <> unused`), regimes ativos, portes ativos e periodicidades. |
| GET | `/api/contribution-rates/` | `tenant.cct.view` | Lista tabelas de valores do tenant, incluindo `in_use`, `boletos_count`, `gap_status` e `gaps[]`. |
| POST | `/api/contribution-rates/` | `tenant.cct.create` | `{contribution_type_id, exercise_year, range_start, range_end?, aliquot, add_amount, min_amount, max_amount?, version}` |
| PUT | `/api/contribution-rates/?id={id}` | `tenant.cct.create` | Mesmo payload do POST. Retorna 409 quando houver boleto vinculado; nesse caso crie nova versão. |
| PATCH | `/api/contribution-rates/description/?id={id}` | `tenant.cct.create` | `{row_description}` — corrige somente o texto impresso da linha CCT, sem alterar valor, vencimento, porte, exercício ou versão. Permitido mesmo quando a linha já foi usada por boletos para saneamento de descrições legadas. |
| PATCH | `/api/contribution-rates/status/?id={id}` | `tenant.cct.create` | `{status: 0\|1}` |
| DELETE | `/api/contribution-rates/?id={id}` | `tenant.cct.create` | Remove faixa sem boleto vinculado; retorna 409 quando houver histórico financeiro. |
| GET | `/api/contribution-rates/form-data/` | `tenant.cct.view` | Tipos de contribuição ativos. |

Validações:
- `tenant_id` sempre vem da sessão.
- conta, regime, porte e tipo de contribuição precisam pertencer ao tenant da sessão.
- tipos inativos não aceitam novas tabelas de valores.
- faixas do mesmo tipo, exercício e versão não podem se sobrepor.
- `range_end = NULL` representa faixa sem teto.
- valores monetários e alíquota não podem ser negativos.
- linhas CCT usadas por boletos não aceitam edição de regra/valor; apenas a descrição impressa pode ser corrigida sem versionamento, porque é tratada como saneamento textual.
- gaps entre faixas progressivas são alertas consultivos (`gap_status = has_gaps` ou `incomplete`), sem bloqueio de salvamento nesta fase.

## Boletos e Adimplência — Fase 6

View principal: `GET /app/boletos/`.

| Método | Rota | Permissão | Payload / Notas |
| --- | --- | --- | --- |
| GET | `/api/boletos/` | `tenant.boletos.view` | Lista boletos do tenant, incluindo encargos, campos Bolepix (`pix_txid`, `pix_copy_paste`, `pix_status`) e `is_api_registered` quando a origem bancária exigir ações via API. Filtros: `status`, `exercise_year`, `contribution_type_id`, `company_id`, `accountant_id`. Quando `company_id` e `accountant_id` forem combinados, o contribuinte precisa pertencer ao escritório informado. |
| GET | `/api/boletos/form-data/` | `tenant.boletos.view` | Retorna contribuintes ativos, escritórios ativos, tipos de contribuição ativos, exercícios, status e `contribution_type_years`, com anos que possuem CCT ativa por tipo. |
| GET | `/api/boletos/generation-diagnostics/?contribution_type_id={id}&exercise_year={ano}&accountant_id={id?}` | `tenant.boletos.view` | Diagnóstico consultivo de cobertura: contribuintes ativos associados ao tipo, com boleto gerado, sem boleto e sem valor CCT aplicável. Não cria lote nem altera dados. |
| GET | `/api/boletos/second-copy/?id={id}&reference_date=YYYY-MM-DD` | `tenant.boletos.view` | Retorna preview JSON de segunda via para boletos `open` ou `partial`, com valor base, multa, juros, total atualizado, saldo, dias de atraso e data de referência. Não persiste encargos. |
| GET | `/api/boletos/tools/print-list/` | `tenant.boletos.view` | Lista URLs de segunda via para impressão em lote usando os filtros atuais (`status`, `exercise_year`, `contribution_type_id`, `company_id`, `accountant_id`) e `print_order`. Retorna no máximo 100 boletos `open`/`partial`. |
| POST | `/api/boletos/tools/cancel-batch/` | `tenant.boletos.manage` | Cancela em lote boletos locais elegíveis por filtro, incluindo `accountant_id` quando informado. Exige `exercise_year`, `contribution_type_id` e `reason`. Ignora boletos pagos, parciais, registrados via API ou já remetidos ao banco. |
| GET | `/api/boletos/remittances/` | `tenant.boletos.remittance` | Lista histórico de remessas CNAB do tenant. Filtro opcional: `bank_account_id`. |
| GET | `/api/boletos/remittances/eligible/?bank_account_id={id}` | `tenant.boletos.remittance` | Lista boletos `open`, sem `nosso_numero` e ainda não remetidos para a conta CNAB suportada informada. Nesta fase, CNAB operacional inclui Sicoob `756` e Caixa `104`. |
| POST | `/api/boletos/remittances/generate/` | `tenant.boletos.remittance` | `{bank_account_id, boleto_ids?}`. Gera remessa CNAB via `ProviderFactory::forCnab()`, grava arquivo, itens, `nosso_numero` e incrementa sequenciais da conta. |
| GET | `/api/boletos/remittances/download/?id={id}` | `tenant.boletos.remittance` | Baixa o arquivo `.rem` gerado como `text/plain`. |
| GET | `/api/boletos/remittances/items/?remittance_id={id}` | `tenant.boletos.remittance` | Lista a relação de boletos enviados em uma remessa, com contribuinte, CNPJ, nosso número, exercício, emissão, vencimento, valor e status. |
| GET | `/api/boletos/remittances/export/?id={id}` | `tenant.boletos.remittance` | Exporta CSV `;` da relação de boletos enviados em uma remessa. |
| GET | `/api/boletos/instructions/` | `tenant.boletos.instructions` | Lista histórico de instruções bancárias CNAB. Filtro opcional: `bank_account_id`. |
| GET | `/api/boletos/instructions/eligible/?bank_account_id={id}` | `tenant.boletos.instructions` | Lista boletos remetidos, com `nosso_numero`, `open`/`partial` e sem instrução pendente. |
| POST | `/api/boletos/instructions/generate/` | `tenant.boletos.instructions` | `{bank_account_id, boleto_ids[], instruction: "cancel", reason}`. Gera arquivo de baixa/cancelamento, sem alterar status local do boleto. |
| GET | `/api/boletos/instructions/download/?id={id}` | `tenant.boletos.instructions` | Baixa o arquivo de instrução gerado como `text/plain`. |
| GET | `/api/boletos/returns/` | `tenant.boletos.return` | Lista retornos CNAB importados. Filtro opcional: `bank_account_id`. |
| GET | `/api/boletos/returns/items/?return_file_id={id}` | `tenant.boletos.return` | Lista itens do retorno, pagamentos aplicados e divergências. |
| POST | `/api/boletos/returns/upload/` | `tenant.boletos.return` | Multipart `{bank_account_id, return_file}`. Importa retorno CNAB via `ProviderFactory::forCnab()`, aplica baixas seguras e registra divergências. Nesta fase, parser operacional inclui Sicoob `756` e Caixa `104`. |
| POST | `/api/boletos/returns/sitcs-log/` | `tenant.boletos.return` | Multipart `{bank_account_id, sitcs_log_file}`. Importa LOG de pré-crítica Caixa SITCS, registrando guias aceitas como itens ignorados e rejeições como divergências. Não aplica baixa financeira. |
| GET | `/api/boletos/returns/divergences/` | `tenant.boletos.reconcile` | Lista itens `divergent` com `resolution_status = pending` para conciliação. |
| GET | `/api/boletos/returns/candidates/?return_item_id={id}` | `tenant.boletos.reconcile` | Sugere boletos `open`/`partial` da mesma conta bancária do retorno para vínculo manual. |
| POST | `/api/boletos/returns/reconcile/?item_id={id}` | `tenant.boletos.reconcile` | `{action, boleto_id?, reason}`. `apply_payment` vincula e aplica baixa auditada; `ignore` encerra divergência sem alterar boleto. |
| POST | `/api/boletos/generate/` | `tenant.boletos.manage` | `{contribution_type_id, exercise_year, due_date, registration_mode, company_ids?, accountant_id?}`. `registration_mode=api` exige credenciais ativas em **Configurações > Integrações Bancárias** antes de criar lote. `registration_mode=cnab` é permitido somente quando a conta tem provider CNAB/remessa válido e o operador assumirá a transmissão manual/contingência. Gera lote usando capital social e `contribution_rates`; `due_date` é ajustado para o próximo dia útil; em conta API com Bolepix ativo, solicita QR/copia-e-cola Pix ao banco. Exige CCT ativa para o tipo e exercício antes de criar lote. |
| GET | `/api/boletos/payment-preview/?id={id}&paid_at=YYYY-MM-DD` | `tenant.boletos.payment` | Prévia da baixa manual. Calcula base, multa, juros, dias de atraso e total devido para a data informada, sem alterar o boleto e sem registrar auditoria de segunda via. |
| PATCH | `/api/boletos/payment/?id={id}` | `tenant.boletos.payment` | `{paid_at, amount_paid, payment_notes, settle_as_paid?, cancel_bank_boleto_after_manual_payment?}`. Baixa manual auditada; calcula multa/juros pelos percentuais do tipo de contribuição e compara pagamento contra o total calculado. `settle_as_paid=true` quita pelo valor informado, com auditoria, para casos legado/acordo em que os encargos históricos não devem deixar o boleto parcial. Com boleto API aberto, `cancel_bank_boleto_after_manual_payment=true` consulta/cancela o boleto no banco antes de gravar a baixa manual, para evitar cobrança duplicada. |
| PATCH | `/api/boletos/void/?id={id}` | `tenant.boletos.payment` | `{reason}`. Desconsidera boleto `paid`/`partial` baixado em duplicidade. Não apaga o registro; altera status para `voided`, registra justificativa/auditoria e remove o boleto dos totais de arrecadação, dashboard e relatórios financeiros. |
| PATCH | `/api/boletos/void/restore/?id={id}` | `tenant.boletos.payment` | Restaura boleto `voided` para o status anterior (`paid`/`partial`) quando a desconsideração foi feita por engano. |
| PATCH | `/api/boletos/status/?id={id}` | `tenant.boletos.manage` | `{status: "open"\|"cancelled", notes}`. Não altera boletos pagos/parciais. Para boleto registrado via API, cancelamento chama o banco primeiro e só atualiza o status local após sucesso; reabertura local é bloqueada para não divergir do banco. |
| PATCH | `/api/boletos/due-date/?id={id}` | `tenant.boletos.manage` | `{new_due_date: "YYYY-MM-DD"}`. Somente boletos `open` registrados via API. Chama `$provider->alterarVencimento()` e atualiza `boletos.due_date` apenas em caso de sucesso bancário. |

Erros bancários de Cobrança/API são retornados sem payload bruto do banco. Quando aplicável, a resposta contém `data.bank_error` com `provider`, `operation`, `category`, `bank_code`, `http_status`, `retryable` e `action_hint`.

Regra de segurança das credenciais: o provider informado em `/api/configuracoes/banking-credentials/` deve ser compatível com o FEBRABAN da conta bancária selecionada. O SindG bloqueia, também no backend, `001` fora de `bb_api`, `756` fora de `sicoob_api` e `104` fora de `caixa_sigcb` quando o fluxo for boleto Caixa comum. Guias SITCS Caixa não usam provider OAuth/API; usam a seção SITCS da conta bancária. Providers desabilitados pela SHZ também não podem ser salvos pelo tenant.

Nota Caixa: `CaixaSigcbProvider` permanece como trilha SOAP/XML SIBAR/SIGCB para boleto Caixa comum. Para Contribuição Sindical Urbana, a operação Caixa 104 do SindG usa Guias SITCS via CNAB240 (`caixa_sitcs_cnab240`), com transmissão manual no Conexão SITCS/Portal da Entidade, importação de LOG de pré-crítica e retorno D+1/banco de guias. Não há webhook Caixa nem endpoint REST Caixa exposto diretamente. A aceitação de CNPJ alfanumérico em XML/CNAB deve ser confirmada oficialmente com a Caixa.

Nota operacional SITCS 2026-07-07: nos arquivos copiados do ambiente SM-EDI/Caixa, ainda não foi localizado retorno real de pré-crítica/processamento. Arquivos `.RET` idênticos à remessa não devem ser importados como retorno bancário. O erro de pagamento Caixa `0009 - TITULO NAO CADASTRADO` indica que o título ainda não está registrado/disponível na base da Caixa.

Regra CNAB: remessa e retorno usam resolução separada de API. `ProviderFactory::forCnab()` permite contingência por arquivo para Sicoob `756` e para Caixa `104` somente quando a conta estiver habilitada para Guias SITCS; BB segue bloqueado até que um provider CNAB próprio seja implementado e homologado.

Views imprimíveis:
- `GET /app/boletos/segunda-via/?id={id}&reference_date=YYYY-MM-DD`.
- `GET /app/boletos/impressao-lote/?status=&exercise_year=&contribution_type_id=&company_id=&accountant_id=&print_order=` imprime em lote os boletos filtrados, um boleto por página.

Regras da segunda via:
- Disponível apenas para boletos `open` e `partial`; `paid` e `cancelled` retornam `409 Conflict`.
- O preview recalcula encargos em tempo real usando `amount_original`, `due_date`, percentuais do tipo de contribuição e a data de referência.
- Quando o boleto possui Bolepix, o preview/HTML imprimível inclui o Pix copia-e-cola/QR payload retornado pelo banco. O preview não altera estado financeiro.
- O HTML imprimível usa template A4 com cabeçalho institucional, tabela de valores, comprovante de entrega e ficha de compensação. Os textos institucionais e a chamada operacional da tabela nas instruções vêm de Institucional > Boletos e Textos.
- Ferramentas de lote em `/app/boletos/` preservam a segurança do v2: impressão usa segunda via e cancelamento em massa é auditado, exige filtros mínimos e não substitui instrução bancária para títulos registrados/remetidos.
- Impressão em lote e envio de boletos por e-mail usam os filtros atuais como universo inicial, mas só contemplam boletos `open` ou `partial`; boletos `paid` e `cancelled` são ignorados para evitar reenvio de cobrança já encerrada.
- `GET /api/boletos/email/batch/?consolidate_by_accountant=1` e `POST /api/boletos/email/batch/` com `consolidate_by_accountant: 1` consolidam por escritório somente quando o destinatário configurado é escritório. O sistema dispara um e-mail por endereço de escritório com links públicos individuais dos boletos, mantendo log por boleto.
- As linhas `instruction_1..4` de Tipos de Contribuição são instruções curtas do cedente/banco, não a carta institucional do boleto.
- O preview e o HTML imprimível não alteram `fine_amount`, `interest_amount`, `total_due_amount` nem `charges_calculated_at`; esses campos só são persistidos em baixa manual ou retorno bancário futuro.
- A impressão é HTML limpo; PDF nativo fica fora desta fase. Linha digitável e código de barras são exibidos quando já retornados/persistidos pela integração bancária.
- O filtro `accountant_id` limita a carteira de escritório. `print_order` altera apenas a ordenação da impressão, não a elegibilidade dos boletos.
- Na geração, o exercício é elegível somente quando existe ao menos uma linha `contribution_rates.status = 1` para o tipo, tenant e exercício.

Regras:
- `tenant_id` sempre vem da sessão.
- Boleto depende de contribuinte ativo, tipo de contribuição ativo, conta bancária ativa e tabela de valores ativa.
- Duplicidade é bloqueada por contribuinte, tipo, exercício e tabela de valores.
- Percentuais oficiais de mora vêm de `contribution_types.fine_percent` e `contribution_types.monthly_interest_percent`; instruções de boleto são texto operacional.
- Baixa manual é recurso operacional/homologação até existir CNAB, sempre com justificativa e auditoria.
- Remessa CNAB 240 Sicoob e Caixa SITCS é fundação validável; instruções CNAB geram baixa/cancelamento bancário e só alteram boleto/guia local após confirmação no retorno.
- Retorno CNAB aplica baixas seguras, confirma/rejeita instruções pendentes e a conciliação resolve divergências item a item.
- `contribution_types.is_required_for_certificate` marca obrigações que serão usadas pelo REPIS Gatekeeper na Fase 7.
- SindG não emite certificado; boletos são a verdade financeira para autorizar outro sistema.
- `/app/boletos/?company_id={id}` aplica filtro inicial pelo contribuinte para navegação a partir do histórico em `/app/contribuintes/`.

## Arrecadação Operacional — Fase 9

View principal: `GET /app/arrecadacao/`. Impressão operacional: `GET /app/arrecadacao/imprimir/`.

Todas as rotas exigem `tenant.feature.arrecadacao` e `tenant.arrecadacao.view`. O módulo consolida e exporta dados financeiros; geração, baixa e cancelamento continuam em `/app/boletos/`.

Filtros aceitos: `exercise_year`, `contribution_type_id`, `status`, `company_id`, `accountant_id`, `city_id`, `due_from`, `due_to`, `paid_from`, `paid_to`.

| Método | Rota | Payload / Notas |
| --- | --- | --- |
| GET | `/api/arrecadacao/stats/` | Cards consolidados e opções de filtro. |
| GET | `/api/arrecadacao/by-type/` | Totais agrupados por tipo de contribuição. |
| GET | `/api/arrecadacao/by-accountant/` | Totais agrupados por escritório/contador responsável. |
| GET | `/api/arrecadacao/by-city/` | Totais agrupados por cidade/base territorial. |
| GET | `/api/arrecadacao/overdue/` | Inadimplência agrupada por contribuinte. |
| GET | `/api/arrecadacao/batches/` | Lotes de geração com tipo, exercício, vencimento e total. |
| GET | `/api/arrecadacao/payments/` | Pagamentos recentes, incluindo origem manual ou retorno bancário futuro. |
| GET | `/api/arrecadacao/export/` | CSV filtrado; registra log técnico. |
| GET | `/api/arrecadacao/bank-statements/accounts/` | Contas ativas com credenciais API para extrato. |
| POST | `/api/arrecadacao/bank-statements/query/` | Consulta extrato no banco e persiste snapshot. Payload: `{bank_account_id,date_from,date_to}`. Exige `tenant.arrecadacao.bank_statement`. |
| GET | `/api/arrecadacao/bank-statements/` | Histórico de consultas persistidas. Aceita `bank_account_id`. |
| GET | `/api/arrecadacao/bank-statements/entries/?query_id={id}` | Lançamentos de uma consulta. |
| GET | `/api/arrecadacao/bank-statements/export/?query_id={id}` | CSV do extrato consultado. Exige `tenant.arrecadacao.bank_statement`. |
| GET | `/api/arrecadacao/reconciliation/runs/` | Histórico de conciliações por extrato. Aceita `bank_account_id`. |
| POST | `/api/arrecadacao/reconciliation/run/` | Executa conciliação sobre lançamentos persistidos. Payload: `{bank_account_id,date_from,date_to}`. Exige `tenant.arrecadacao.reconcile`. |
| GET | `/api/arrecadacao/reconciliation/items/?run_id={id}` | Itens classificados da execução. |
| GET | `/api/arrecadacao/reconciliation/candidates/?item_id={id}` | Sugere boletos candidatos para resolução manual. |
| POST | `/api/arrecadacao/reconciliation/resolve/?item_id={id}` | Resolve item com `{action,boleto_id?,reason}`. Exige `tenant.arrecadacao.reconcile`. |

Regras de cálculo:
- `emitidos`: boletos não cancelados.
- `previsto`: soma de `amount_original` de boletos não cancelados.
- `recebido`: soma de `amount_paid` em boletos `paid` ou `partial`.
- `em aberto`: saldo de `open` e `partial`.
- `vencido`: saldo de `open` e `partial` com vencimento anterior à data atual.
- `cancelled` é contado, mas não entra em previsto, recebido ou vencido.
- Extrato Bancário salva snapshots; a aba Conciliação pode aplicar baixa apenas em match forte ou resolução manual auditada.

## Importação e Exportação CSV — Fase 18+

View principal: `GET /app/importacao-csv/`.

Todas as rotas exigem `tenant.csv.import`. A importação é sempre assistida por preview e token temporário. Exportações canônicas usam `;` e UTF-8; layouts legado/certificados usam vírgula e sem BOM para compatibilidade.

| Método | Rota | Payload / Notas |
| --- | --- | --- |
| GET | `/api/csv-import/template/?type={tipo}` | Baixa modelo vazio. Tipos canônicos: `contribuintes_completo`, `contribuintes_legado`, `escritorios_completo`, `escritorios_legado`, `cidades`, `cnaes`, `tipos_contribuicao`, `cct_tabelas`. Aliases aceitos: `contribuintes`, `escritorios`, `contribuintes_certificados`, `escritorios_certificados`. |
| POST | `/api/csv-import/preview/` | Multipart `{type,file,encoding?}`. Gera preview de criação/atualização/rejeição e avisos de saneamento. |
| POST | `/api/csv-import/apply/` | JSON `{token,inactivate_absent?,bulk_repis?,bulk_contribution_type_ids?}`. Aplica apenas o preview válido do tenant. |
| GET | `/api/csv-import/export/?type={tipo}&columns[]={coluna}&preset_id={id}` | Exporta dados filtrados. `columns[]` permite escolher colunas pontuais; `preset_id` reutiliza preset salvo. |
| GET | `/api/csv-import/export-presets/?type={tipo}` | Lista presets de colunas salvos pelo tenant. |
| POST | `/api/csv-import/export-presets/` | Salva/atualiza preset por nome, tipo e colunas. |
| PUT | `/api/csv-import/export-presets/{id}/` | Atualiza preset. |
| DELETE | `/api/csv-import/export-presets/{id}/` | Inativa preset. |

Regras:
- `contribuintes_completo` e `escritorios_completo` são os modelos operacionais principais; campos sem dado podem ficar em branco.
- `contribuintes_legado` e alias `contribuintes_certificados` aceitam/exportam os cabeçalhos do sistema antigo: `ATIVO`, `CODIGO`, `NOME`, `CGC`, `TELEFONE`, `CIDADE_NOME`, `ENDERECO`, `NUMERO`, `COMPLEMENTO`, `BAIRRO`, `CEP`, `UF`, `EMAIL1/2/3`, `ESCRITORIO`, `ESCRIT_NOME`, `TPEMPRESA` e `TPEMPRESA_DESCRICAO`.
- `escritorios_legado` e alias `escritorios_certificados` aceitam/exportam o layout usado pelo legado/certificados: `codigo`, `nome`, `fantasia`, `email`, `email2`, `email3`, `endereco`, `bairro`, `cep`, `cidade`, `cidade_nome`, `uf`, `fone`, `fax`, `responsavel`.
- `CODIGO` de contribuinte é preservado em `companies.external_code`; `codigo` de escritório é preservado em `accountants.external_code` e serve para vincular a coluna `ESCRITORIO` do CSV de contribuintes.
- Contribuintes novos precisam de `Tipos de Contribuição` no CSV ou seleção em lote no preview.
- Atualizações de contribuintes sem `Tipos de Contribuição` mantêm os vínculos cadastrados; seleção em lote substitui/sincroniza os vínculos das linhas importadas.
- CCT/Tabelas faz upsert incremental por tipo, exercício, versão, porte e faixa; linhas ausentes no CSV permanecem cadastradas.
- `contribuintes_rf`, `vinculos_contribuicao`, `regimes` e `portes` retornam erro amigável e não aparecem na UI/exportação.
- Importação aceita até 10.000 linhas e 15 MB por arquivo. Arquivos XLS/XLSX multiaba não são processados nesta tela.
- Os tipos `contribuintes_legado`, `escritorios_legado` e aliases de certificados exportam CSV com vírgula e sem BOM UTF-8 para compatibilidade direta com o importador atual do sistema externo de certificados.
- Modo saneamento permite CNPJ inválido/zerado único com `quality_flags`; CNPJ ausente ou duplicado no arquivo permanece bloqueado.
- Bancos, agências, contas e credenciais bancárias não entram em importação em massa por segurança operacional.

### Integração com sistema externo de certificados

O SindG não emite certificados. O sistema externo de certificados pode continuar consumindo CSV compatível pelos aliases `contribuintes_certificados` e `escritorios_certificados`. A partir da Fase 21B/21C, existe também uma API consultiva read-only para elegibilidade REPIS/adimplência, sincronização incremental e detalhe pontual de contribuintes/escritórios — com token técnico por tenant, escopo `certificates.read`, rate limit por token e auditoria em `integration_api_logs`.

Contrato técnico: `docs/roadmap/api-consultiva-certificados.md`.

Endpoints implementados:
- `GET /api/integrations/certificates/repis/eligibility?external_code={codigo}&year={ano}`
- `GET /api/integrations/certificates/repis/eligibility?document={cnpj}&year={ano}`
- `GET /api/integrations/certificates/companies?external_code={codigo}`
- `GET /api/integrations/certificates/companies?document={cnpj}`
- `GET /api/integrations/certificates/accountants?external_code={codigo}`
- `GET /api/integrations/certificates/accountants?document={documento}`
- `GET /api/integrations/certificates/companies/changes?updated_since={datetime}&limit={n}&after_id={id}`
- `GET /api/integrations/certificates/accountants/changes?updated_since={datetime}&limit={n}&after_id={id}`

Administração SHZ Master de tokens técnicos:
- `GET /admin/shz/api/sindicato/integration-tokens/?id={tenant_id}`
- `POST /admin/shz/api/sindicato/integration-tokens/?id={tenant_id}`
- `POST /admin/shz/api/sindicato/integration-tokens/rotate/?id={tenant_id}&token_id={token_id}`
- `POST /admin/shz/api/sindicato/integration-tokens/revoke/?id={tenant_id}&token_id={token_id}`
- `GET /admin/shz/api/sindicato/integration-logs/?id={tenant_id}&limit={n}`

Regras:
- Auth da API externa: `Authorization: Bearer {token}`.
- Token é gerado/rotacionado pela SHZ Master no detalhe do sindicato, aba **Integrações**.
- `external_code` tem prioridade sobre `document` quando ambos forem enviados.
- Documentos duplicados retornam `409`; pendência cadastral crítica retorna `422`.
- Rate limit padrão de 30 requisições por minuto por token (global, não por endpoint); a SHZ Master pode configurar limite específico por token. Excedente retorna `429` com header `Retry-After`.
- `companies/changes` e `accountants/changes` paginam por `(updated_at, id)` com `next_cursor`; registro inativado (`status=0`) é o sinal de "removido" — não há exclusão física nem `deleted_at`.
- A elegibilidade REPIS gera/reaproveita URL pública de segunda via apenas para boleto pendente, nunca para boleto pago ou cancelado.
- A resposta não expõe credenciais bancárias, payload de boleto ou dados internos desnecessários.
- Logs mascaram documentos e nunca gravam token em claro.

Endpoint futuro previsto:
- `GET /api/integrations/certificates/changes?since={datetime}` — índice multi-entidade opcional, se `companies/changes` e `accountants/changes` não forem suficientes.

## Central de Relatórios — Fase 16

View principal: `GET /app/relatorios/`.
View imprimível: `GET /app/relatorios/imprimir/?report={slug}`.

Todas as rotas exigem `tenant.feature.relatorios` e `tenant.relatorios.view`. Exportações CSV exigem também `tenant.relatorios.export` e gravam `audit_logs` com ação `REPORT_EXPORT`.

Filtros aceitos: `exercise_year`, `contribution_type_id`, `status`, `due_from`, `due_to`, `paid_from`, `paid_to`, `city_id`, `accountant_city`, `activity_id`, `regime_id`, `company_size_id`, `accountant_id`, `company_id`, `registration_status`, `status_repis`, `direct_mail_enabled`, `registered_from`, `registered_to`.

| Método | Rota | Payload / Notas |
| --- | --- | --- |
| GET | `/api/relatorios/form-data/` | Opções de filtros: exercícios, tipos, cidades/base dos contribuintes, cidades dos escritórios, CNAEs, regimes, portes e escritórios. |
| GET | `/api/relatorios/financial/` | Extrato financeiro de boletos com cards consolidados. |
| GET | `/api/relatorios/payments/` | Contribuições pagas e baixas registradas. `payment_mode`: `analytic`, `general`, `day`, `city`, `activity` ou `accountant`. |
| GET | `/api/relatorios/open/` | Contribuições em aberto. `open_mode`: `analytic`, `general` ou `day`. |
| GET | `/api/relatorios/overdue/` | Inadimplência agrupada por contribuinte. |
| GET | `/api/relatorios/by-dimension/?dimension={type\|city\|activity\|accountant\|size\|regime\|city_activity\|city_accountant}` | Consolidação financeira por dimensão, incluindo Município/Atividade e Município/Escritório. |
| GET | `/api/relatorios/company-summary/?dimension={general\|city\|activity\|accountant\|size\|regime\|city_activity\|city_accountant\|registered_month\|status}` | Resumo cadastral de quantidades de contribuintes, sem depender de boletos emitidos. Respeita filtros cadastrais e ignora soft-deleted. |
| GET | `/api/relatorios/contribuintes/` | Listagem cadastral de contribuintes com filtros operacionais. `company_order`: `alphabetic`, `code`, `activity`, `accountant`, `city`, `city_activity`, `city_accountant`, `cancelled` ou `registered_at`. |
| GET | `/api/relatorios/escritorios/` | Listagem cadastral de escritórios e carteira vinculada. Aceita `city_id` para cidade/base dos contribuintes vinculados e `accountant_city` no formato `CIDADE-UF` para cidade/endereço do próprio escritório. Filtros de CNAE, regime, porte, REPIS e mala direta afetam a carteira/contagem vinculada. |
| GET | `/api/relatorios/master-data/` | Resumo dos cadastros base ativos/inativos. |
| GET | `/api/relatorios/repis-protocols/` | Listagem de protocolos/hash REPIS por contribuinte, exercício e filtros cadastrais. |
| GET | `/api/relatorios/export/?report={financial\|payments\|open\|overdue\|by_dimension\|company_summary\|contribuintes\|escritorios\|master_data\|repis_protocols}` | CSV com `;`, limite de 10.000 linhas e auditoria. |

### Impressão de Relatórios

- `/app/relatorios/imprimir/` usa os mesmos filtros e datasets do CSV, mas renderiza HTML A4 landscape com cabeçalho institucional, filtros aplicados, contagem e tabela formatada.
- Nos relatórios de escritórios, os chips de impressão separam **Cidade do contribuinte** (`city_id`) de **Cidade do escritório** (`accountant_city`).
- Exige `tenant.relatorios.export`, pois impressão formal equivale a extração de dados.
- Registra `REPORT_PRINT` em `audit_logs`; não altera estado de negócio.

Regras:
- Relatórios são somente leitura e nunca alteram boletos ou cadastros.
- `cancelled` fica fora de previsto, recebido e vencido.
- `em aberto` e `vencido` usam o saldo entre `total_due_amount` quando preenchido, senão `amount_original`, menos `amount_paid`.
- Dados cadastrais sensíveis em CSV são restritos a usuários com permissão de exportação.

## Mala Direta e Etiquetas — Fase 17

View principal: `GET /app/mala-direta/`.

Todas as rotas exigem `tenant.feature.mailing` e `tenant.mailing.view`. Exportações e etiquetas exigem também `tenant.mailing.export`. Campanhas digitais exigem `tenant.mailing.email`.

Filtros aceitos: `city_id`, `activity_id`, `regime_id`, `company_size_id`, `accountant_id`, `status_repis`, `registered_from`, `registered_to`, `include_incomplete_address`.

| Método | Rota | Payload / Notas |
| --- | --- | --- |
| GET | `/api/mailing/form-data/` | Opções de filtros: cidades, CNAEs, regimes, portes, escritórios, exercícios, tipos de contribuição e modelos de etiqueta. |
| GET | `/api/mailing/recipients/` | Lista destinatários ativos com `direct_mail_enabled = 1`; por padrão retorna apenas endereços completos. Pode filtrar `paid_only=1` com `exercise_year`, `contribution_type_id`, `paid_from` e `paid_to` para etiquetas de pagantes em período. |
| GET | `/api/mailing/export/` | CSV com `;`, dados de endereço, telefone, e-mail principal e flag de endereço completo. Grava `MAILING_EXPORT`. |
| GET | `/app/mala-direta/etiquetas/` | HTML imprimível usando o `template_id` informado ou o modelo padrão do tenant. Suporta folha adesiva, envelope e malote. Grava `MAILING_LABELS_PRINT`. |
| GET | `/api/mailing/templates/` | Lista modelos de etiqueta do tenant. |
| POST | `/api/mailing/templates/` | Cria modelo de impressão com tipo, papel, margens, colunas, linhas, dimensões e campos opcionais. Exige `tenant.mailing.export`. |
| PUT | `/api/mailing/templates/?id={id}` | Atualiza modelo existente tenant-scoped. Exige `tenant.mailing.export`. |
| DELETE | `/api/mailing/templates/?id={id}` | Inativa modelo existente; não apaga fisicamente. Exige `tenant.mailing.export`. |
| GET | `/api/mailing/email-templates/` | Lista templates de e-mail do tenant; cria template padrão quando ainda não houver. Exige `tenant.mailing.email`. |
| POST | `/api/mailing/email-templates/` | Cria template com assunto, HTML, texto puro opcional e flag padrão. Exige `tenant.mailing.email`. |
| PUT | `/api/mailing/email-templates/?id={id}` | Atualiza template tenant-scoped. Exige `tenant.mailing.email`. |
| DELETE | `/api/mailing/email-templates/?id={id}` | Inativa template tenant-scoped. Exige `tenant.mailing.email`. |
| GET | `/api/mailing/campaigns/` | Lista as últimas campanhas digitais do tenant. Exige `tenant.mailing.email`. |
| POST | `/api/mailing/campaigns/` | Cria campanha com template e filtros atuais, renderiza variáveis e enfileira destinatários elegíveis. Exige SMTP com `allow_mailing = 1`. |
| GET | `/api/mailing/queue/?campaign_id={id}` | Lista fila da campanha com e-mail mascarado, status, tentativas e erro. Exige `tenant.mailing.email`. |
| POST | `/api/mailing/process/` | Processa itens pendentes da fila do tenant conforme `tenant_smtp_settings.mailing_process_limit`. Uso operacional/manual; cron deve chamar `tasks/process_mailing_queue.php`. |
| GET | `/mala-direta/descadastro/?token={token}` | Link público de opt-out/LGPD. Registra `mailing_opt_outs` e impede novos disparos para o e-mail. |

Regras:
- Destinatário da Mala Direta é configurável por tenant: contribuinte ou escritório. Quando for escritório, o sistema consolida por e-mail de escritório para evitar mensagens duplicadas para a mesma carteira.
- E-mail digital usa fila; a criação de campanha não envia imediatamente.
- Destinatário só entra na fila se tiver e-mail válido, `direct_mail_enabled = 1`, `status = 1` e não houver opt-out.
- Todo e-mail gerado deve conter `{opt_out_url}` no template HTML ou texto.
- Endereços incompletos podem ser incluídos para saneamento, mas aparecem marcados como pendência.
- Modelos de etiqueta são configuráveis por tenant para acomodar folhas adesivas com quantidades diferentes de colunas/linhas, envelopes e malotes.

### Configuração SMTP institucional

View principal: `GET /app/institucional/`, aba **E-mail e SMTP**.

| Método | Rota | Payload / Notas |
| --- | --- | --- |
| GET | `/api/settings/smtp/` | Retorna configuração SMTP do tenant, com `password_configured`; nunca retorna senha. Exige `tenant.settings.view` ou `tenant.settings.manage`. |
| POST | `/api/settings/smtp/` | Salva SMTP por tenant: `enabled`, `allow_mailing`, remetente, reply-to, host, porta, criptografia, usuário e senha. Exige `tenant.settings.manage`. |
| POST | `/api/settings/smtp/test/` | Testa conexão SMTP salva, atualiza `last_test_*` e registra auditoria `SMTP_TEST`. Exige `tenant.settings.manage`. |

Regras:
- SMTP é por tenant e representa a identidade de envio do sindicato.
- Senha é gravada em `tenant_smtp_settings.smtp_password_enc`, criptografada com `APP_ENCRYPTION_KEY`.
- POP/IMAP/caixa de entrada do legado não fazem parte do escopo do SindG; respostas são tratadas diretamente no provedor de e-mail do sindicato.
- O envio real de Mala Direta usa `tenant_smtp_settings.allow_mailing = 1`, templates, fila, logs e opt-out.

## REPIS Gatekeeper — Fase 7

View principal: `GET /app/repis/`.

| Método | Rota | Permissão | Payload / Notas |
| --- | --- | --- | --- |
| GET | `/api/repis/` | `tenant.repis.view` | Lista contribuintes e último snapshot do exercício. Filtro: `exercise_year`. |
| GET | `/api/repis/form-data/` | `tenant.repis.view` | Retorna exercício padrão, portes ativos e portes elegíveis configurados. |
| POST | `/api/repis/settings/` | `tenant.repis.override` | `{default_exercise_year, allowed_company_size_ids[]}`. Configura portes elegíveis. |
| POST | `/api/repis/validate/` | `tenant.repis.validate` | `{company_id, exercise_year}`. Gera/atualiza snapshot de elegibilidade. |
| POST | `/api/repis/validate-batch/` | `tenant.repis.validate` | `{exercise_year}`. Valida todos os contribuintes do tenant. |
| POST | `/api/repis/override/?id={authorization_id}` | `tenant.repis.override` | `{status, override_reason}`. Status: `eligible` ou `ineligible`. |

Regras:
- O SindG não emite certificado REPIS.
- Sem API externa nesta fase.
- `authorization_hash` é interno nesta fase.
- Elegibilidade exige contribuinte ativo, sem `certificate_blocked`, cadastro estruturado, porte elegível e boletos pagos para todos os tipos obrigatórios para certificado.
- Override manual sempre exige justificativa e grava `audit_logs`.

Observações:
- `Regiões` é um stub legado. A entidade jurídica correta para a Fase 1 é `Cidades/Municípios`.
- Rotas de escrita devem exigir permissão RBAC de gestão cadastral tenant.
- Exclusões devem ser tratadas como inativação quando houver valor histórico, financeiro ou jurídico.

## Escopo por Tenant
- Todo endpoint operacional do tenant injeta `tenant_id` da sessão nas queries.
- O backend não aceita escopo de tenant vindo do front-end.
- Em `/app/users/`, o backend exclui `super_admin` da listagem e bloqueia gestão de usuário de plataforma.
- Usuários SHZ (`super_admin`) são geridos apenas em `/admin/shz/users/` e possuem `tenant_id = NULL`.
- Usuários tenant são geridos em `/app/users/` ou na aba de usuários do sindicato e sempre excluem `super_admin`.
- A aba de auditoria do sindicato lê eventos reais de `audit_logs` filtrados por tenant e exporta CSV auditado quando o usuário tem `tenant.audit.export`.
- A gestão fina de permissões usa `permissions.scope` e `permissions.is_assignable`; slugs fora do catálogo atribuível são rejeitados.

## Escopo de perfis no Core
- Login do Core é restrito a `super_admin`, `admin_sindicato` e `operador_sindicato`.
- `super_admin` autentica como identidade global SHZ sem vínculo com tenant.
- `admin_sindicato` e `operador_sindicato` exigem tenant ativo.
- Contribuintes e escritórios não autenticam no Core. Qualquer integração externa futura deve ser desenhada sem reaproveitar esses cadastros como usuários locais.

## Compatibilidade em desenvolvimento
- O projeto ainda esta em desenvolvimento; nao manter aliases por compatibilidade historica.
- Quando uma rota for renomeada, a rota antiga deve ser removida na mesma entrega sempre que possivel.
- Novo desenvolvimento deve usar apenas a rota canonica documentada em cada modulo.
- Nao criar espelhos `/app/api/...`; a superficie de API canonica e `/api/...`.
