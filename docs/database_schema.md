# Schema do Banco de Dados - SindG

## Visão Geral
O banco MySQL usa `utf8mb4` e tabelas InnoDB. Todas as operações na aplicação devem usar PDO com Prepared Statements por meio de `App\Core\Database`.

## Tabelas

### `tenants`
Armazena cada sindicato/unidade do SaaS.

| Campo | Tipo | Descrição |
| --- | --- | --- |
| `id` | INT UNSIGNED | Identificador primário. |
| `uuid` | CHAR(36) | Identificador público único do tenant. |
| `name` | VARCHAR(150) | Nome do sindicato/unidade. |
| `cnpj` | VARCHAR(18) | CNPJ único do sindicato/unidade, armazenado como texto mascarado para suportar o modelo alfanumérico. |
| `codigo_sindical` | VARCHAR(40) NULL | Código sindical oficial/operacional do sindicato. |
| `logo` | VARCHAR(255) | Caminho da marca visual usada no sistema. |
| `logo_report` | VARCHAR(255) NULL | Caminho da marca usada em relatórios/documentos formais. |
| `logo_boleto` | VARCHAR(255) NULL | Caminho da marca usada em boletos; se vazio, usa `logo_report` ou `logo`. |
| `subdominio` | VARCHAR(80) | Subdomínio único usado para acesso. |
| `status` | TINYINT(1) | Indica tenant ativo ou inativo. |
| `features` | JSON | Lista de módulos ativos, como `empresas`, `escritorios`, `mailing`, `arrecadacao`, `cct`, `repis` e `relatorios`. |
| `email` | VARCHAR(180) NULL | E-mail institucional do sindicato. |
| `contribution_email` | VARCHAR(180) NULL | E-mail específico para contribuições, cobrança e documentos financeiros. |
| `created_at` | TIMESTAMP | Data de criação do registro. |

### `tenant_boleto_settings`
Configuração visual/textual geral dos boletos do tenant. Entregue na migration 056.

| Campo | Tipo | Descrição |
| --- | --- | --- |
| `tenant_id` | INT UNSIGNED | FK para `tenants.id`; chave primária. |
| `template_key` | VARCHAR(60) | Template global aprovado pela SHZ usado na impressão do boleto. Default `legacy_a4`. Adicionado na migration 064. |
| `primary_color` | VARCHAR(20) | Cor principal usada na segunda via HTML. |
| `header_note` | TEXT NULL | Texto institucional complementar do cabeçalho do boleto. |
| `footer_text` | TEXT NULL | Rodapé institucional do boleto. |
| `show_logo` | TINYINT(1) | Exibe `logo_boleto`/`logo_report`/`logo` no boleto. |
| `show_union_code` | TINYINT(1) | Exibe `tenants.codigo_sindical` no boleto. |
| `show_contribution_email` | TINYINT(1) | Exibe `tenants.contribution_email` no boleto. |
| `created_at` / `updated_at` | TIMESTAMP | Rastreabilidade técnica. |

### `contribution_type_boleto_settings`
Textos longos do boleto por tipo de contribuição. Entregue na migration 056.

| Campo | Tipo | Descrição |
| --- | --- | --- |
| `id` | INT UNSIGNED | Identificador primário. |
| `tenant_id` | INT UNSIGNED | FK para `tenants.id`. |
| `contribution_type_id` | INT UNSIGNED | FK para `contribution_types.id`. |
| `intro_text` | TEXT NULL | Texto institucional antes da área de cobrança/tabela. |
| `late_payment_text` | TEXT NULL | Texto explicativo de multa/juros após vencimento. |
| `after_table_text` | TEXT NULL | Texto institucional após a área de valores. |
| `bank_instruction_table_text` | VARCHAR(160) NULL | Chamada exibida no bloco bancário de instruções, por padrão `SEGUIR TABELA DE CONTRIBUIÇÃO PARA PAGAMENTO`. Não deve incluir escritório; essa linha é preenchida automaticamente pelo vínculo do contribuinte. Entregue na migration 059. |
| `show_rates_table` | TINYINT(1) | Reserva de configuração para exibir tabela CCT no boleto. |
| `created_at` / `updated_at` | TIMESTAMP | Rastreabilidade técnica. |

Essas tabelas guardam a carta/informativo do sindicato e a chamada operacional da tabela dentro da ficha de compensação. As linhas `contribution_types.instruction_1..4` continuam sendo instruções curtas de cedente/banco.

### `boleto_print_templates`
Catálogo global SHZ de templates estruturais de impressão de boleto. Entregue na migration 064.

| Campo | Tipo | Descrição |
| --- | --- | --- |
| `template_key` | VARCHAR(60) | Chave canônica; corresponde a `views/boletos/templates/{template_key}.php`. |
| `name` | VARCHAR(120) | Nome exibido no Admin SHZ e na escolha do tenant. |
| `description` | VARCHAR(255) NULL | Descrição operacional do modelo. |
| `view_path` | VARCHAR(180) | Caminho do arquivo PHP aprovado pela SHZ. |
| `is_default` | TINYINT(1) | Template padrão global. |
| `status` | TINYINT(1) | 1 = disponível para tenants. |
| `created_at` / `updated_at` | DATETIME | Rastreabilidade técnica. |

Regra: tenants podem escolher templates ativos e editar identidade/textos em `/app/institucional/`; a estrutura da ficha bancária é mantida pela SHZ em código versionado.

### `bank_logo_catalog`
Catálogo global SHZ de logos bancárias por código FEBRABAN. Entregue na migration 067.

| Campo | Tipo | Descrição |
| --- | --- | --- |
| `febraban_code` | CHAR(3) PK | Código FEBRABAN do banco, como `001`, `104` ou `756`. |
| `bank_name` | VARCHAR(150) | Nome exibido para governança SHZ e fallback textual. |
| `logo_path` | VARCHAR(255) NULL | Caminho público da logo em `public/assets/img/banks/`, por exemplo `/assets/img/banks/bb.svg`. |
| `status` | TINYINT(1) | 1 = ativo para impressão. |
| `created_at` / `updated_at` | DATETIME | Rastreabilidade técnica. |

Regra: o tenant não edita logo bancária. A impressão resolve a marca pelo FEBRABAN da conta; se não houver logo ativa, imprime o nome do banco em texto.

### `tenant_smtp_settings`
Configuração SMTP de saída por tenant. Entregue na migration 062.

| Campo | Tipo | Descrição |
| --- | --- | --- |
| `tenant_id` | INT UNSIGNED | FK para `tenants.id`; chave primária. |
| `enabled` | TINYINT(1) | 1 = conta SMTP liberada para envio pelo sindicato. |
| `allow_mailing` | TINYINT(1) | 1 = Mala Direta digital pode usar esta conta. |
| `from_name` | VARCHAR(150) NULL | Nome exibido como remetente. |
| `from_email` | VARCHAR(180) NULL | Endereço remetente. |
| `reply_to_email` | VARCHAR(180) NULL | Endereço de resposta. |
| `smtp_host` | VARCHAR(255) NULL | Servidor SMTP de saída. |
| `smtp_port` | SMALLINT UNSIGNED NULL | Porta SMTP. |
| `smtp_username` | VARCHAR(180) NULL | Usuário SMTP. |
| `smtp_password_enc` | TEXT NULL | Senha SMTP criptografada com `CredentialService`; nunca retornada pela API. |
| `encryption` | ENUM | `none`, `ssl` ou `tls`. |
| `auth_required` | TINYINT(1) | 1 = exige autenticação SMTP. |
| `mailing_process_limit` | INT UNSIGNED | Quantidade de e-mails da Mala Direta processados por execução manual/worker. Default: 20. |
| `boleto_email_batch_limit` | INT UNSIGNED | Quantidade máxima de boletos considerados por envio em lote. Default: 300. |
| `last_test_status` | ENUM | `not_tested`, `success` ou `error`; reservado para teste de conexão. |
| `last_test_message` | VARCHAR(255) NULL | Última mensagem de teste SMTP. |
| `last_tested_at` | DATETIME NULL | Data/hora do último teste. |
| `updated_by` | INT UNSIGNED NULL | Usuário que salvou a configuração. |
| `created_at` / `updated_at` | DATETIME | Rastreabilidade técnica. |

SMTP é configuração institucional do sindicato, não credencial global da SHZ e não credencial de usuário. POP/IMAP/caixa de entrada do legado ficam fora do escopo permanente do SindG; respostas são consultadas no provedor de e-mail do sindicato. Bounces automáticos só podem ser reavaliados por webhook/API de provedor transacional, não por leitura de caixa postal.

Limites de envio são operacionais e por tenant/provedor SMTP. Quando o provedor retornar erro de quota, rate limit ou volume excedido, a orientação ao operador é reduzir `mailing_process_limit` ou `boleto_email_batch_limit` na aba E-mail e SMTP e tentar novamente dentro da janela permitida pelo provedor.

### `users`
Armazena usuários que acessam o sistema.

| Campo | Tipo | Descrição |
| --- | --- | --- |
| `id` | INT UNSIGNED | Identificador primário. |
| `tenant_id` | INT UNSIGNED NULL | Chave estrangeira para `tenants.id`. Fica `NULL` para identidades globais SHZ (`super_admin`). |
| `name` | VARCHAR(150) | Nome do usuário. |
| `email` | VARCHAR(180) | E-mail único para autenticação. |
| `password` | VARCHAR(255) | Senha criptografada com `password_hash`. |
| `role` | ENUM | Perfil interno: `super_admin`, `admin_sindicato` ou `operador_sindicato`. |
| `status` | TINYINT(1) | Indica usuário ativo ou inativo. |
| `created_at` | TIMESTAMP | Data de criação do registro. |

Regra de integridade: `super_admin` deve ter `tenant_id = NULL`; `admin_sindicato` e `operador_sindicato` devem ter `tenant_id` preenchido.

### `permissions`
Catálogo técnico e operacional de capacidades do sistema.

| Campo | Tipo | Descrição |
| --- | --- | --- |
| `id` | INT UNSIGNED | Identificador primário. |
| `slug` | VARCHAR(120) | Identificador técnico usado pelo código. |
| `name` | VARCHAR(160) | Nome exibível. |
| `scope` | ENUM | Escopo da permissão: `shz`, `tenant` ou `shared`. |
| `is_assignable` | TINYINT(1) | Indica se pode aparecer na UI de edição e ser atribuída por endpoint. |
| `created_at` | TIMESTAMP | Data de criação do registro. |

### `tenant_limits`
Define cotas comerciais e vigência do tenant.

| Campo | Tipo | Descrição |
| --- | --- | --- |
| `id` | INT UNSIGNED | Identificador primário. |
| `tenant_id` | INT UNSIGNED | Tenant ao qual os limites pertencem. |
| `max_users` | INT UNSIGNED NULL | Limite de usuários ativos. `NULL` significa ilimitado. |
| `max_companies` | INT UNSIGNED | Limite de contribuintes cadastrados. Nome técnico atual do schema. |
| `subscription_expires_at` | DATETIME NULL | Vencimento da assinatura. `NULL` significa vitalício/cortesia sem expiração. |
| `created_at` | TIMESTAMP | Data de criação do registro. |
| `updated_at` | TIMESTAMP | Data da última atualização. |

### `audit_logs`
Registra ações sensíveis para rastreabilidade SaaS e diferencia ações reais do tenant de ações em modo suporte.

| Campo | Tipo | Descrição |
| --- | --- | --- |
| `id` | BIGINT UNSIGNED | Identificador primário. |
| `tenant_id` | INT UNSIGNED NULL | Tenant afetado pela ação. Fica `NULL` em eventos globais SHZ. |
| `user_id` | INT UNSIGNED | Usuário autenticado que executou a ação. |
| `impersonated_by` | INT UNSIGNED NULL | ID do `super_admin` quando a ação ocorreu em modo suporte. |
| `action` | VARCHAR(50) | Ação executada, como `LOGIN`, `CREATE`, `UPDATE`, `BLOCK` ou `IMPERSONATE_START`. |
| `entity_type` | VARCHAR(80) | Entidade afetada, como `users`, `tenants`, `companies` ou `contribution_rates`. |
| `entity_id` | INT UNSIGNED NULL | ID do registro afetado, quando aplicável. |
| `old_values` | JSON NULL | Snapshot parcial antes da alteração, sem senhas ou segredos. |
| `new_values` | JSON NULL | Snapshot parcial após a alteração, sem senhas ou segredos. |
| `created_at` | TIMESTAMP | Data do evento. |

Permissões relacionadas: `tenant.feature.audit` contrata/libera o módulo, `tenant.audit.view` consulta a trilha do próprio tenant e `tenant.audit.export` permite CSV auditado.

### `accountants`
Armazena escritórios de contabilidade vinculáveis aos contribuintes. São entidades operacionais de suporte, sem login no Core.

| Campo | Tipo | Descrição |
| --- | --- | --- |
| `id` | INT UNSIGNED | Identificador primário. |
| `tenant_id` | INT UNSIGNED | Escopo do escritório dentro do tenant. |
| `name` | VARCHAR(150) | Razão social/nome principal do escritório. |
| `document` | VARCHAR(20) NULL | Documento do escritório. |
| `document_type` | ENUM | Tipo de documento: `cnpj`, `cpf` ou `unknown`. Adicionado na migration 038. |
| `trade_name` | VARCHAR(150) NULL | Nome fantasia. |
| `crc` | VARCHAR(30) NULL | Campo legado de CRC, mantido como detalhe interno nullable e sem unicidade. |
| `crc_number` | VARCHAR(40) NULL | Registro opcional no Conselho Regional de Contabilidade; dado de conformidade, não chave única. |
| `crc_status` | ENUM | Situação operacional do CRC: `active`, `inactive` ou `unknown`. |
| `responsible_name` | VARCHAR(150) NULL | Responsável técnico principal. |
| `responsavel_rh` | VARCHAR(100) NULL | Responsável pelo departamento de RH do escritório. Adicionado na migration 023. |
| `email` | VARCHAR(180) NULL | E-mail legado de contato, preservado para transição interna. |
| `phone` | VARCHAR(30) NULL | Telefone legado de contato, preservado para transição interna. |
| `zip_code` | VARCHAR(12) NULL | CEP. |
| `address` | VARCHAR(180) NULL | Logradouro. |
| `number` | VARCHAR(20) NULL | Número. |
| `complement` | VARCHAR(80) NULL | Complemento. |
| `district` | VARCHAR(120) NULL | Bairro. |
| `city` | VARCHAR(120) NULL | Cidade textual do escritório. |
| `uf` | CHAR(2) NULL | UF. |
| `status` | TINYINT(1) | 1 = ativo, 0 = inativo. |
| `notes` | TEXT NULL | Observações internas. |
| `created_at` | TIMESTAMP | Data de criação do registro. |
| `updated_at` | TIMESTAMP | Data da última atualização. |

### `accountant_contacts`
Armazena contatos múltiplos de escritórios. Contatos são dados de comunicação, não identidades autenticáveis.

| Campo | Tipo | Descrição |
| --- | --- | --- |
| `id` | INT UNSIGNED | Identificador primário. |
| `tenant_id` | INT UNSIGNED | Escopo do contato. |
| `accountant_id` | INT UNSIGNED | FK para `accountants.id`. |
| `name` | VARCHAR(150) | Nome do contato. |
| `email` | VARCHAR(180) NULL | E-mail de comunicação, sem criação de usuário. |
| `phone` | VARCHAR(30) NULL | Telefone de comunicação. |
| `role` | VARCHAR(80) NULL | Função do contato dentro do escritório. |
| `is_primary` | TINYINT(1) | Indica contato principal. |
| `status` | TINYINT(1) | 1 = ativo, 0 = inativo. |
| `created_at` | TIMESTAMP | Data de criação. |
| `updated_at` | TIMESTAMP | Data da última atualização. |

### `companies`
Armazena contribuintes (entidade cadastral, sem login no Core). O nome físico atual da tabela é `companies`, mas a nomenclatura de produto, rotas e permissões é "Contribuintes".

| Campo | Tipo | Descrição |
| --- | --- | --- |
| `id` | INT UNSIGNED | Identificador primário. |
| `tenant_id` | INT UNSIGNED | Chave estrangeira obrigatória para `tenants.id`. |
| `cnpj` | VARCHAR(18) | CNPJ único do contribuinte dentro do tenant, armazenado como texto mascarado; aceita o formato numérico atual e o CNPJ alfanumérico (`[A-Z0-9]{12}[0-9]{2}`). |
| `ie` | VARCHAR(30) | Inscrição Estadual. |
| `nire` | VARCHAR(30) | Número de Identificação do Registro de Empresas. |
| `razao_social` | VARCHAR(180) | Razão social. |
| `nome_fantasia` | VARCHAR(180) | Nome fantasia. |
| `phone` | VARCHAR(30) NULL | Telefone operacional do contribuinte. |
| `email_1` | VARCHAR(180) NULL | E-mail principal de comunicação. |
| `email_2` | VARCHAR(180) NULL | E-mail secundário. |
| `email_3` | VARCHAR(180) NULL | Terceiro e-mail do legado. |
| `zip_code` | VARCHAR(9) NULL | CEP formatado. |
| `address` | VARCHAR(180) NULL | Logradouro. |
| `number` | VARCHAR(20) NULL | Número. |
| `district` | VARCHAR(120) NULL | Bairro. |
| `complement` | VARCHAR(80) NULL | Complemento. |
| `address_data` | JSON | Endereço e dados complementares estruturados. |
| `id_contador` | INT UNSIGNED | Chave estrangeira para `accountants.id`. |
| `status_repis` | TINYINT(1) | Indica adesão/status do REPIS. |
| `registered_at` | DATE NULL | Data operacional de cadastro/importação no sindicato. |
| `cancelled_at` | DATE NULL | Data de inativação/cancelamento operacional. |
| `cancellation_reason` | TEXT NULL | Motivo auditável da inativação. |
| `notes` | TEXT NULL | Observações internas. |
| `direct_mail_enabled` | TINYINT(1) | 1 = emitir mala direta. |
| `city_id` | INT UNSIGNED NULL | FK para `cities.id`; obrigatório em novas criações manuais. |
| `regime_id` | INT UNSIGNED NULL | FK para `regimes.id`; obrigatório em novas criações manuais. |
| `company_size_id` | INT UNSIGNED NULL | FK para `company_sizes.id`; obrigatório em novas criações manuais. |
| `main_activity_id` | INT UNSIGNED NULL | FK para `activities.id`; CNAE principal obrigatório em novas criações manuais. |
| `capital_social` | DECIMAL(14,2) NULL | Base econômica para cálculo das contribuições. |
| `quality_flags` | JSON NULL | Pendências de qualidade, especialmente em registros legados ainda não saneados. |
| `certificate_blocked` | TINYINT(1) | Indica bloqueio operacional para certificados. |
| `status` | TINYINT(1) | 1 = ativa, 0 = inativa. |
| `created_at` | TIMESTAMP | Data de criação do registro. |
| `updated_at` | TIMESTAMP | Data da última atualização. |

Fase 8 adicionou o perfil operacional do legado. `created_at` permanece trilha técnica; `registered_at` representa a data cadastral de negócio. E-mails são dados de comunicação e não criam usuário, sessão ou permissão. A melhoria de consulta de CNPJ usa BrasilAPI apenas como autocomplete; CNPJ permanece `VARCHAR` e é validado como identificador textual compatível com o modelo alfanumérico da Receita Federal.

## Cadastros Planejados e Implementados
Os cadastros abaixo compõem o motor de conformidade ativa mapeado a partir de `docs/ref/Auditoria 0.1 sind Admin.md`. Todos os cadastros operacionais devem ser isolados por `tenant_id` e geridos por usuários do sindicato conforme RBAC.

| Entidade | Status | Finalidade |
| --- | --- | --- |
| `companies` | Entregue Fase 4 | Contribuintes com vínculos estruturados de cidade, CNAE, regime, porte, capital social e contribuições aplicáveis. |
| `accountants` | Entregue Fase 5 | Escritórios de Contabilidade como entidades operacionais de suporte, com CRC, contatos e métricas de contribuintes vinculados. |
| `cities` | Entregue Fase 1 | Municípios da base territorial do sindicato. |
| `activities` | Entregue Fase 1 | CNAEs representados pelo sindicato. |
| `regimes` | Entregue Fase 1 | Regimes de apuração tributária usados em contribuintes e tipos de contribuição. |
| `company_sizes` | Entregue Fase 1 | Portes do contribuinte usados em REPIS, pisos e filtros financeiros. |
| `banks` | Entregue Fase 2 | Bancos homologados para arrecadação e retorno bancário. |
| `bank_branches` | Entregue Fase 2 | Agências vinculadas aos bancos. |
| `bank_accounts` | Entregue Fase 2 | Contas correntes, convênios e destinos de verba. |
| `contribution_types` | Entregue Fase 3 | Moldes das contribuições, com filtros por regime, porte e conta. |
| `contribution_rates` | Entregue Fase 3 | Tabelas de valores por exercício, faixa de capital social, alíquota e limites. |
| `holidays` | Entregue 2026-05-05 | Feriados nacionais e municipais usados para vencimento bancário efetivo. |
| `boletos` | Entregue Fase 6 | Títulos financeiros por contribuinte, tipo, exercício e tabela de valores; base de adimplência para REPIS. |
| `repis_authorizations` | Entregue Fase 7 | Snapshots internos de elegibilidade REPIS por contribuinte e exercício. |

Regras estruturais planejadas:
- `companies` depende de cidade, CNAE principal, regime, porte e opcionalmente escritório em novas criações manuais.
- `contribution_types` depende de conta corrente e pode filtrar aplicabilidade por regime e porte.
- `contribution_rates` depende de tipo de contribuição ativo e exercício.
- Boletos dependem de contribuinte, tipo de contribuição, tabela de valores e conta corrente.
- `repis_authorizations` deve depender de contribuinte, porte, base territorial/econômica e adimplência em `boletos`.
- Registros usados em histórico financeiro ou jurídico devem usar soft delete/status inativo, não exclusão física.

### `company_activities`
Vínculo entre contribuinte e CNAEs secundários.

| Campo | Tipo | Descrição |
| --- | --- | --- |
| `company_id` | INT UNSIGNED | FK para `companies.id`. |
| `activity_id` | INT UNSIGNED | FK para `activities.id`. |
| `tenant_id` | INT UNSIGNED | Escopo operacional do tenant. |
| `created_at` | TIMESTAMP | Data de criação. |

### `company_contribution_types`
Flags dinâmicas de tipos de contribuição aplicáveis ao contribuinte.

| Campo | Tipo | Descrição |
| --- | --- | --- |
| `company_id` | INT UNSIGNED | FK para `companies.id`. |
| `contribution_type_id` | INT UNSIGNED | FK para `contribution_types.id`. |
| `tenant_id` | INT UNSIGNED | Escopo operacional do tenant. |
| `status` | TINYINT(1) | 1 = aplicável/ativo. |
| `created_at` | TIMESTAMP | Data de criação. |
| `updated_at` | TIMESTAMP | Data da última atualização. |

## Relacionamentos
- Um tenant em `tenants` isola usuários de sindicato, `companies`, `accountants`, `contribution_types` e `contribution_rates`.
- Usuários `super_admin` são globais SHZ e usam `users.tenant_id = NULL`.
- Eventos em `audit_logs` podem ser globais (`tenant_id NULL`) ou operacionais (`tenant_id` preenchido).
- Um tenant em `tenants` também isola os registros de `accountants` e `accountant_contacts`.
- Um escritório em `accountants` pode estar vinculado a vários contribuintes em `companies`.
- A relação é feita por `companies.id_contador -> accountants.id`.
- Usuários do Core não possuem vínculo direto com `accountants`; escritórios e contatos são dados cadastrais, não perfis autenticáveis locais.
- E-mails em `accountant_contacts` não criam registros em `users`, permissões, sessões ou flags de acesso como `cl=1`.
- Quando um escritório é removido, os contribuintes permanecem cadastrados e o vínculo é definido como `NULL`.

## Logs técnicos em arquivo
- Os logs técnicos não criam tabela no banco.
- A aplicação grava arquivos semanais em `storage/logs/sindg_week_{W}_{Y}.log`.
- Esses logs complementam `audit_logs` e devem ser usados para diagnóstico de falhas, payloads sanitizados e respostas de erro.

## Seeders
- O seeder principal fica em `app/Database/Seeds/DatabaseSeeder.php`.
- Ele cria o tenant `Sincomercio Araraquara`, usuarios de teste e contribuintes ficticios.
- O usuário `super_admin` de seed é global SHZ e não pertence a nenhum tenant.
- Senhas devem ser persistidas com `password_hash`.
- O tenant inicial recebe `features = ["empresas","escritorios","mailing","arrecadacao","boletos","cct","repis","relatorios"]` em ambiente de desenvolvimento.
- Contribuintes legados podem manter dados antigos em `companies.address_data`; novas criações manuais usam FKs estruturadas de cidade, CNAE, regime e porte.

---

## Tabelas da Fase 1 — Utilitários de Conformidade (migration 010)

Entregues em 2026-04-28. Controller: `app/Controllers/MasterDataController.php`.

### `cities`
Municípios da base territorial do sindicato.

| Campo | Tipo | Descrição |
| --- | --- | --- |
| `id` | INT UNSIGNED | Identificador primário. |
| `tenant_id` | INT UNSIGNED | FK para `tenants.id`. |
| `code_ibge` | VARCHAR(10) NULL | Código IBGE do município (opcional). |
| `reference_zip_code` | VARCHAR(9) NULL | CEP de referência operacional para preenchimento via ViaCEP; não delimita território. |
| `name` | VARCHAR(150) | Nome do município. |
| `uf` | CHAR(2) | Unidade Federativa (ex: SP, MG). |
| `status` | TINYINT(1) | 1 = ativo, 0 = inativo. |
| `created_at` | TIMESTAMP | Data de criação. |
| `updated_at` | TIMESTAMP | Data da última atualização. |

### `activities`
Catálogo de CNAEs atendidos pelo sindicato (base econômica).

| Campo | Tipo | Descrição |
| --- | --- | --- |
| `id` | INT UNSIGNED | Identificador primário. |
| `tenant_id` | INT UNSIGNED | FK para `tenants.id`. |
| `cnae_code` | VARCHAR(10) | Código CNAE no formato `00.00-0-00`. |
| `description` | VARCHAR(255) | Descrição da atividade econômica. |
| `status` | TINYINT(1) | 1 = ativo, 0 = inativo. |
| `created_at` | TIMESTAMP | Data de criação. |
| `updated_at` | TIMESTAMP | Data da última atualização. |

---

## Tabelas da Fase 2 — Infraestrutura Bancária (migration 011)

Entregues em 2026-04-28. Controller: `app/Controllers/BankInfraController.php`.

### `banks`
Bancos homologados para arrecadação, remessa e retorno bancário.

| Campo | Tipo | Descrição |
| --- | --- | --- |
| `id` | INT UNSIGNED | Identificador primário. |
| `tenant_id` | INT UNSIGNED | FK para `tenants.id`. |
| `code_febraban` | CHAR(3) | Código FEBRABAN do banco, como `001`, `104` ou `756`. |
| `name` | VARCHAR(150) | Nome da instituição financeira. |
| `logo_path` | VARCHAR(255) NULL | Campo legado/compatibilidade. A logo efetiva do boleto é governada pela SHZ por código FEBRABAN, não pelo tenant. |
| `status` | TINYINT(1) | 1 = ativo, 0 = inativo. |
| `created_at` | TIMESTAMP | Data de criação. |
| `updated_at` | TIMESTAMP | Data da última atualização. |

Unicidade: `(tenant_id, code_febraban)`.

Uso em boleto: a marca da ficha bancária vem do catálogo global da SHZ por código FEBRABAN (`BankProviderRegistry::defaultLogoPath()`). O tenant não edita logo em Cadastros Base.

### `bank_branches`
Agências vinculadas a bancos do mesmo tenant.

| Campo | Tipo | Descrição |
| --- | --- | --- |
| `id` | INT UNSIGNED | Identificador primário. |
| `tenant_id` | INT UNSIGNED | FK para `tenants.id`. |
| `bank_id` | INT UNSIGNED | FK para `banks.id`. |
| `code` | VARCHAR(20) | Número da agência. |
| `digit` | VARCHAR(5) | Dígito verificador. |
| `name` | VARCHAR(150) | Nome ou identificação da agência. |
| `contact_name` | VARCHAR(120) NULL | Contato operacional/comercial da agência. Adicionado na migration 028. |
| `phone` | VARCHAR(30) NULL | Telefone da agência. Adicionado na migration 028. |
| `status` | TINYINT(1) | 1 = ativo, 0 = inativo. |
| `created_at` | TIMESTAMP | Data de criação. |
| `updated_at` | TIMESTAMP | Data da última atualização. |

Unicidade: `(tenant_id, bank_id, code, digit)`.
Proteção: banco com agência vinculada não pode ser excluído.

### `bank_accounts`
Contas bancárias usadas como destino das verbas e como contrato de integração bancária.

| Campo | Tipo | Descrição |
| --- | --- | --- |
| `id` | INT UNSIGNED | Identificador primário. |
| `tenant_id` | INT UNSIGNED | FK para `tenants.id`. |
| `branch_id` | INT UNSIGNED | FK para `bank_branches.id`. |
| `number` | VARCHAR(30) | Número da conta. |
| `digit` | VARCHAR(5) | Dígito verificador. |
| `account_type` | ENUM | `checking`, `investment` ou `unused`. `unused` identifica conta cadastrada apenas para histórico/referência, fora de novos vínculos operacionais. Atualizado na migration 039. |
| `agreement_code` | VARCHAR(60) NULL | Convênio, código do cedente ou beneficiário bancário. |
| `wallet_code` | VARCHAR(30) NULL | Carteira bancária usada em boletos/remessas. Adicionado na migration 028. |
| `wallet_variation` | VARCHAR(30) NULL | Variação da carteira bancária. Adicionado na migration 028. |
| `purpose` | VARCHAR(120) | Finalidade interna da conta. Não substitui Tipo de Contribuição; `contribution_types.bank_account_id` define o vínculo arrecadatório. |
| `boleto_fee` | DECIMAL(14,2) | Custo por boleto cobrado pelo banco no contrato. Adicionado na migration 025. |
| `boleto_registration_enabled` | TINYINT(1) | 1 = conta registra boletos no banco/remessa; 0 = conta interna sem remessa de registro. Adicionado na migration 039. |
| `bolepix_enabled` | TINYINT(1) | 1 = boletos API desta conta solicitam QR Code Pix/Bolepix ao banco. Adicionado na migration 053. |
| `pix_key` | VARCHAR(140) NULL | Chave Pix operacional da conta, com validação leve. Adicionado na migration 053. |
| `pix_key_type` | VARCHAR(20) NULL | `cpf`, `cnpj`, `email`, `phone` ou `random`. Adicionado na migration 053. |
| `pix_expiration_seconds` | INT UNSIGNED | Expiração operacional sugerida para Pix dinâmico. Adicionado na migration 053. |
| `next_batch_number` | INT UNSIGNED | Próximo lote operacional para remessa/geração bancária. Adicionado na migration 028. |
| `next_boleto_number` | INT UNSIGNED | Próximo número sequencial de boleto da conta. Adicionado na migration 028. |
| `status` | TINYINT(1) | 1 = ativo, 0 = inativo. |
| `created_at` | TIMESTAMP | Data de criação. |
| `updated_at` | TIMESTAMP | Data da última atualização. |

Unicidade: `(tenant_id, branch_id, number, digit)`.
Proteção: agência com conta vinculada não pode ser excluída.

Regras:
- Conta com `account_type = unused` não deve aparecer para novos tipos de contribuição nem para remessas CNAB.
- Remessa CNAB exige conta ativa e `boleto_registration_enabled = 1`.
- Conta com `boleto_registration_enabled = 0` pode ser usada para consulta de extrato/API bancária quando houver credencial configurada, mas não deve aparecer em Tipos de Contribuição nem em geração de boletos.

### `regimes`
Regimes de apuração tributária usados em filtros fiscais.

| Campo | Tipo | Descrição |
| --- | --- | --- |
| `id` | INT UNSIGNED | Identificador primário. |
| `tenant_id` | INT UNSIGNED | FK para `tenants.id`. |
| `name` | VARCHAR(100) | Nome do regime (ex: Simples Nacional). |
| `status` | TINYINT(1) | 1 = ativo, 0 = inativo. |
| `created_at` | TIMESTAMP | Data de criação. |
| `updated_at` | TIMESTAMP | Data da última atualização. |

### `company_sizes`
Portes do contribuinte para REPIS, pisos e contribuição.

| Campo | Tipo | Descrição |
| --- | --- | --- |
| `id` | INT UNSIGNED | Identificador primário. |
| `tenant_id` | INT UNSIGNED | FK para `tenants.id`. |
| `acronym` | VARCHAR(10) | Sigla do porte (ex: ME, EPP, DEMAIS). |
| `name` | VARCHAR(100) | Nome completo do porte. |
| `status` | TINYINT(1) | 1 = ativo, 0 = inativo. |
| `created_at` | TIMESTAMP | Data de criação. |
| `updated_at` | TIMESTAMP | Data da última atualização. |

---

## Tabelas da Fase 3 — Regras Financeiras (migration 012)

Entregues em 2026-04-28. Controller: `app/Controllers/ContributionRulesController.php`.

### `contribution_types`
Moldes operacionais de contribuição, vinculados a uma conta de arrecadação do tenant.

| Campo | Tipo | Descrição |
| --- | --- | --- |
| `id` | INT UNSIGNED | Identificador primário. |
| `tenant_id` | INT UNSIGNED | FK para `tenants.id`. |
| `description` | VARCHAR(180) | Descrição exibida nas telas e cálculos. |
| `bank_account_id` | INT UNSIGNED | FK para `bank_accounts.id`; validada pelo controller como conta do mesmo tenant. |
| `periodicity` | ENUM | `monthly`, `annual` ou `single`. |
| `calculation_strategy` | ENUM | `progressive` = fórmula por faixa de capital social; `fixed_by_size` = valor fixo por porte. Adicionado na migration 024. |
| `include_bank_fee` | TINYINT(1) | Se 1, soma `bank_accounts.boleto_fee` ao valor calculado. Adicionado na migration 025. |
| `fine_percent` | DECIMAL(9,6) | Percentual fixo de multa por atraso. Ex.: `10.000000` = 10%. Adicionado na migration 030. |
| `monthly_interest_percent` | DECIMAL(9,6) | Percentual mensal de juros de mora, calculado pro-rata mensal/30. Adicionado na migration 030. |
| `instruction_1` | VARCHAR(80) NULL | Linha 1 de instrução impressa no boleto (ex: multa/juros). Adicionado na migration 026. |
| `instruction_2` | VARCHAR(80) NULL | Linha 2 de instrução impressa no boleto. Adicionado na migration 026. |
| `instruction_3` | VARCHAR(80) NULL | Linha 3 de instrução impressa no boleto. Adicionado na migration 026. |
| `instruction_4` | VARCHAR(80) NULL | Linha 4 de instrução impressa no boleto. Adicionado na migration 026. |
| `is_required_for_certificate` | TINYINT(1) | Define se a adimplência será exigida para certificados futuros. |
| `status` | TINYINT(1) | 1 = ativo, 0 = inativo. Tipo inativo não deve receber novas tabelas. |
| `created_at` | TIMESTAMP | Data de criação. |
| `updated_at` | TIMESTAMP | Data da última atualização. |

Campo `code` e índice `uq_contribution_types_tenant_code` removidos na migration 025 — o id auto-increment é suficiente como identificador técnico.

### `contribution_type_regimes`
Vínculo N:N entre tipo de contribuição e regimes aplicáveis.

| Campo | Tipo | Descrição |
| --- | --- | --- |
| `contribution_type_id` | INT UNSIGNED | FK para `contribution_types.id`. |
| `regime_id` | INT UNSIGNED | FK para `regimes.id`. |
| `tenant_id` | INT UNSIGNED | Escopo operacional usado em validação e consulta. |
| `created_at` | TIMESTAMP | Data de criação. |

### `contribution_type_company_sizes`
Vínculo N:N entre tipo de contribuição e portes aplicáveis.

| Campo | Tipo | Descrição |
| --- | --- | --- |
| `contribution_type_id` | INT UNSIGNED | FK para `contribution_types.id`. |
| `company_size_id` | INT UNSIGNED | FK para `company_sizes.id`. |
| `tenant_id` | INT UNSIGNED | Escopo operacional usado em validação e consulta. |
| `created_at` | TIMESTAMP | Data de criação. |

### `contribution_rates`
Tabelas de valores por tipo, exercício, versão e faixa de capital social (progressivo) ou por porte (fixo).

| Campo | Tipo | Descrição |
| --- | --- | --- |
| `id` | INT UNSIGNED | Identificador primário. |
| `tenant_id` | INT UNSIGNED | FK para `tenants.id`. |
| `contribution_type_id` | INT UNSIGNED | FK para `contribution_types.id`. |
| `company_size_id` | INT UNSIGNED NULL | FK para `company_sizes.id`. `NULL` para tipos progressivos; preenchido para tipos `fixed_by_size`. Adicionado na migration 024. |
| `exercise_year` | SMALLINT UNSIGNED | Exercício financeiro. |
| `range_start` | DECIMAL(14,2) | Capital social inicial da faixa. Ignorado em registros `fixed_by_size`. |
| `range_end` | DECIMAL(14,2) NULL | Capital social final; `NULL` significa sem teto. Ignorado em `fixed_by_size`. |
| `aliquot` | DECIMAL(10,6) | Alíquota aplicada na fórmula progressiva. Zero em registros `fixed_by_size`. |
| `add_amount` | DECIMAL(14,2) | Parcela adicional da fórmula progressiva; também usado como **valor fixo** em `fixed_by_size`. |
| `min_amount` | DECIMAL(14,2) | Valor mínimo a cobrar. Zero em `fixed_by_size`. |
| `max_amount` | DECIMAL(14,2) NULL | Valor máximo; `NULL` significa sem limite. `NULL` em `fixed_by_size`. |
| `version` | INT UNSIGNED | Versão da tabela para preservar histórico jurídico. |
| `decision_date` | DATE NULL | Data da assembleia que aprovou a tabela de valores. Adicionado na migration 027. |
| `standard_due_date` | DATE NULL | Vencimento padrão definido na CCT. Adicionado na migration 027. |
| `row_description` | VARCHAR(150) NULL | Descrição textual da faixa ou classe (ex: "Capital de 0,01 a 37.232,00 — ME"). Adicionado na migration 027. |
| `status` | TINYINT(1) | 1 = ativa, 0 = inativa. |
| `created_at` | TIMESTAMP | Data de criação. |
| `updated_at` | TIMESTAMP | Data da última atualização. |

Regra de domínio no controller: faixas do mesmo tenant, tipo, exercício, versão e `company_size_id` (NULL-safe) não podem se sobrepor. Tabelas usadas por boletos devem ser tratadas como histórico financeiro e jurídico. A fórmula aplicada é determinada pelo `calculation_strategy` do tipo vinculado.

---

## Tabelas da Fase 6 — Fundação de Boletos e Adimplência (migration 020)

Entregues em 2026-04-29. Controller: `app/Controllers/BoletoController.php`.

### `billing_batches`
Lotes de geração de boletos para rastrear execução operacional.

| Campo | Tipo | Descrição |
| --- | --- | --- |
| `id` | INT UNSIGNED | Identificador primário. |
| `tenant_id` | INT UNSIGNED | FK para `tenants.id`. |
| `contribution_type_id` | INT UNSIGNED | Tipo de contribuição do lote. |
| `exercise_year` | SMALLINT UNSIGNED | Exercício financeiro. |
| `due_date` | DATE | Vencimento aplicado aos boletos gerados. |
| `status` | ENUM | `generated` ou `cancelled`. |
| `total_boletos` | INT UNSIGNED | Quantidade de boletos gerados. |
| `total_amount` | DECIMAL(14,2) | Valor total gerado. |
| `created_by` | INT UNSIGNED NULL | Usuário que gerou o lote. |
| `created_at` | TIMESTAMP | Data de criação. |
| `updated_at` | TIMESTAMP | Data da última atualização. |

### `boletos`
Títulos financeiros que representam a verdade mínima de adimplência do tenant.

| Campo | Tipo | Descrição |
| --- | --- | --- |
| `id` | INT UNSIGNED | Identificador primário. |
| `tenant_id` | INT UNSIGNED | FK para `tenants.id`. |
| `billing_batch_id` | INT UNSIGNED NULL | Lote que gerou o boleto. |
| `company_id` | INT UNSIGNED | Contribuinte. |
| `contribution_type_id` | INT UNSIGNED | Tipo de contribuição. |
| `contribution_rate_id` | INT UNSIGNED NULL | Tabela de valores usada no cálculo. |
| `bank_account_id` | INT UNSIGNED | Conta de arrecadação do tipo de contribuição. |
| `exercise_year` | SMALLINT UNSIGNED | Exercício financeiro. |
| `protocol` | VARCHAR(80) | Protocolo interno único por tenant. |
| `nosso_numero` | VARCHAR(80) NULL | Reservado para integração bancária futura. |
| `due_date` | DATE | Data de vencimento efetiva, já ajustada para o próximo dia útil bancário pelo `CalendarService`. |
| `amount_original` | DECIMAL(14,2) | Valor calculado/original. |
| `fine_amount` | DECIMAL(14,2) | Multa calculada na última baixa/cálculo de mora. Adicionado na migration 030. |
| `interest_amount` | DECIMAL(14,2) | Juros calculados na última baixa/cálculo de mora. Adicionado na migration 030. |
| `total_due_amount` | DECIMAL(14,2) | Total devido na última data de cálculo: nominal + multa + juros. Adicionado na migration 030. |
| `days_late` | INT UNSIGNED | Dias de atraso considerados na última data de cálculo. Adicionado na migration 030. |
| `charges_calculated_at` | TIMESTAMP NULL | Data/hora do último cálculo de encargos. Adicionado na migration 030. |
| `amount_paid` | DECIMAL(14,2) NULL | Valor pago na baixa. |
| `paid_at` | DATE NULL | Data de pagamento. |
| `payment_source` | ENUM NULL | `manual`, `bank_return`, `bank_instruction` ou `bank_api`. |
| `payment_notes` | VARCHAR(255) NULL | Justificativa da baixa manual ou observação de retorno. |
| `pix_txid` | VARCHAR(35) NULL | Identificador Pix vinculado ao Bolepix. Adicionado na migration 053. |
| `pix_qr_code` | TEXT NULL | Payload QR Code Pix retornado pelo banco. Adicionado na migration 053. |
| `pix_copy_paste` | TEXT NULL | Pix copia-e-cola retornado pelo banco. Adicionado na migration 053. |
| `pix_location_id` | VARCHAR(500) NULL | Location Pix ou URL Pix quando fornecida pelo banco. Adicionado na migration 053 e ampliado na 077 para suportar URLs Caixa. |
| `pix_status` | VARCHAR(20) | `none`, `active`, `paid` ou `error`. Adicionado na migration 053. |
| `pix_paid_at` | DATETIME NULL | Data/hora de confirmação Pix via webhook. Adicionado na migration 053. |
| `pix_end_to_end_id` | VARCHAR(40) NULL | EndToEndId do pagamento Pix confirmado. Adicionado na migration 053. |
| `status` | ENUM | `open`, `paid`, `partial` ou `cancelled`. |
| `created_at` | TIMESTAMP | Data de criação. |
| `updated_at` | TIMESTAMP | Data da última atualização. |

Regras:
- Geração exige contribuinte ativo, tipo ativo, capital social e faixa ativa em `contribution_rates`.
- Na geração, `total_due_amount` nasce igual a `amount_original`, com multa/juros zerados.
- Na baixa manual, multa e juros são calculados a partir dos percentuais oficiais em `contribution_types`, usando `paid_at` como data de referência.
- Linhas de instrução do boleto são texto operacional; não são fonte oficial dos percentuais.
- Bolepix é forma de pagamento vinculada ao boleto. A geração é solicitada apenas em contas com `bolepix_enabled = 1`; falha de Pix não apaga boleto já registrado.

### `cnab_remittance_files`
Arquivos de remessa gerados para registro bancário.

| Campo | Tipo | Descrição |
| --- | --- | --- |
| `id` | INT UNSIGNED | Identificador primário. |
| `tenant_id` | INT UNSIGNED | FK para `tenants.id`. |
| `bank_account_id` | INT UNSIGNED | Conta bancária usada na remessa. |
| `layout` | VARCHAR(40) | Layout do provider CNAB, como `sicoob_cnab240` ou `caixa_cnab240`. |
| `batch_number` | INT UNSIGNED | Sequencial da remessa por conta. |
| `filename` | VARCHAR(180) | Nome do arquivo `.rem`. |
| `storage_path` | VARCHAR(255) | Caminho relativo em `storage/cnab/remessas`. |
| `file_hash` | CHAR(64) | SHA-256 do arquivo gerado. |
| `status` | ENUM | `generated`. |
| `total_boletos` | INT UNSIGNED | Quantidade de boletos na remessa. |
| `total_amount` | DECIMAL(14,2) | Valor total da remessa. |
| `created_by` | INT UNSIGNED NULL | Usuário que gerou o arquivo. |
| `created_at` / `updated_at` | TIMESTAMP | Rastreabilidade técnica. |

### `cnab_remittance_items`
Vínculo entre remessa e boletos registrados.

| Campo | Tipo | Descrição |
| --- | --- | --- |
| `id` | INT UNSIGNED | Identificador primário. |
| `tenant_id` | INT UNSIGNED | FK para `tenants.id`. |
| `remittance_file_id` | INT UNSIGNED | FK para `cnab_remittance_files.id`. |
| `boleto_id` | INT UNSIGNED | FK para `boletos.id`; único por tenant nesta fase. |
| `nosso_numero` | VARCHAR(80) | Sequencial atribuído ao boleto. |
| `amount` | DECIMAL(14,2) | Valor nominal remetido. |
| `due_date` | DATE | Vencimento remetido. |
| `status` | ENUM | `registered`. |
| `created_at` | TIMESTAMP | Data de criação. |

Regras:
- Um boleto só entra em uma remessa de registro nesta fase.
- A geração atualiza `boletos.nosso_numero`.
- Retorno bancário, conciliação de divergências e instruções de baixa/cancelamento existem.

### `cnab_instruction_files`
Arquivos de instrução CNAB gerados para baixa/cancelamento bancário.

| Campo | Tipo | Descrição |
| --- | --- | --- |
| `id` | INT UNSIGNED | Identificador primário. |
| `tenant_id` | INT UNSIGNED | FK para `tenants.id`. |
| `bank_account_id` | INT UNSIGNED | Conta bancária usada na instrução. |
| `layout` | VARCHAR(40) | Layout do provider CNAB, como `sicoob_cnab240` ou `caixa_cnab240`. |
| `batch_number` | INT UNSIGNED | Sequencial do lote por conta. |
| `filename` / `storage_path` / `file_hash` | VARCHAR/CHAR | Arquivo em `storage/cnab/instrucoes`. |
| `status` | ENUM | `generated`. |
| `total_items` / `total_amount` | INT/DECIMAL | Totais da instrução. |
| `created_by` / timestamps | INT/TIMESTAMP | Usuário e rastreabilidade. |

### `cnab_instruction_items`
Itens de baixa/cancelamento enviados ao banco.

| Campo | Tipo | Descrição |
| --- | --- | --- |
| `id` | INT UNSIGNED | Identificador primário. |
| `tenant_id` | INT UNSIGNED | FK para `tenants.id`. |
| `instruction_file_id` | INT UNSIGNED | FK para `cnab_instruction_files.id`. |
| `boleto_id` | INT UNSIGNED | Boleto instruído. |
| `instruction` | ENUM | `cancel` nesta fase. |
| `nosso_numero` | VARCHAR(80) | Nosso número enviado. |
| `amount` / `due_date` | DECIMAL/DATE | Valor e vencimento do boleto. |
| `status` | ENUM | `sent`, `confirmed` ou `rejected`. |
| `message` | VARCHAR(255) NULL | Justificativa/resultado operacional. |
| `confirmed_return_item_id` | INT UNSIGNED NULL | Item de retorno que confirmou/rejeitou a instrução. |

Regras:
- Instrução não cancela boleto local imediatamente.
- Boleto local só muda para `cancelled` quando o retorno confirma a instrução.
- Rejeição de instrução mantém boleto inalterado e permite nova tentativa futura.

### `cnab_return_files`
Arquivos de retorno importados para baixa bancária.

| Campo | Tipo | Descrição |
| --- | --- | --- |
| `id` | INT UNSIGNED | Identificador primário. |
| `tenant_id` | INT UNSIGNED | FK para `tenants.id`. |
| `bank_account_id` | INT UNSIGNED | Conta bancária relacionada ao retorno. |
| `layout` | VARCHAR(40) | Layout do provider CNAB, como `sicoob_cnab240` ou `caixa_cnab240`. |
| `filename` | VARCHAR(180) | Nome sanitizado do arquivo importado. |
| `storage_path` | VARCHAR(255) | Caminho relativo em `storage/cnab/retornos`. |
| `file_hash` | CHAR(64) | SHA-256 usado para bloquear reprocessamento. |
| `status` | ENUM | `processed`. |
| `total_items`, `total_applied`, `total_partial`, `total_divergent`, `total_ignored` | INT UNSIGNED | Contadores do processamento. |
| `total_amount` | DECIMAL(14,2) | Soma dos valores informados no retorno. |
| `created_by` | INT UNSIGNED NULL | Usuário que importou o arquivo. |
| `created_at` / `updated_at` | TIMESTAMP | Rastreabilidade técnica. |

### `cnab_return_items`
Itens extraídos do retorno e resultado de aplicação.

| Campo | Tipo | Descrição |
| --- | --- | --- |
| `id` | INT UNSIGNED | Identificador primário. |
| `tenant_id` | INT UNSIGNED | FK para `tenants.id`. |
| `return_file_id` | INT UNSIGNED | FK para `cnab_return_files.id`. |
| `boleto_id` | INT UNSIGNED NULL | Boleto localizado; `NULL` quando divergente sem vínculo. |
| `nosso_numero` | VARCHAR(80) | Nosso número informado pelo banco. |
| `protocol` | VARCHAR(80) NULL | Protocolo quando disponível no retorno. |
| `paid_amount` | DECIMAL(14,2) | Valor pago informado. |
| `paid_at` | DATE NULL | Data de pagamento/liquidação. |
| `occurrence_code` / `occurrence_description` | VARCHAR | Ocorrência bancária interpretada. |
| `status` | ENUM | `applied`, `partial`, `divergent` ou `ignored`. |
| `message` | VARCHAR(255) NULL | Mensagem operacional da aplicação/divergência. |
| `resolution_status` | ENUM | `pending`, `resolved` ou `ignored`; controla a fila de conciliação. |
| `resolved_boleto_id` | INT UNSIGNED NULL | Boleto escolhido manualmente na conciliação. |
| `resolution_action` | VARCHAR(40) NULL | `apply_payment` ou `ignore`. |
| `resolution_reason` | VARCHAR(255) NULL | Justificativa obrigatória informada pelo operador. |
| `resolved_by` | INT UNSIGNED NULL | Usuário que resolveu a divergência. |
| `resolved_at` | TIMESTAMP NULL | Data/hora da resolução. |

Regras:
- Retorno aplica pagamento apenas quando o boleto é localizado com segurança.
- Boletos cancelados, inexistentes ou de outra conta geram divergência.
- Arquivo com mesmo hash por tenant/conta não é reprocessado.
- Conciliação permite resolver apenas itens `divergent` e `pending`.
- `apply_payment` exige boleto `open` ou `partial` da mesma conta bancária e recalcula encargos.
- `ignore` encerra a divergência sem alterar boleto, sempre com justificativa.

---

## Tabelas de Integração API Bancária (migrations 040, 044, 049, 050, 051, 052)

### `bank_api_credentials`
Armazena credenciais criptografadas para integração com APIs bancárias (Sicoob v3, BB v2). Um registro por conta bancária.

| Campo | Tipo | Descrição |
| --- | --- | --- |
| `id` | INT UNSIGNED | Identificador primário. |
| `bank_account_id` | INT UNSIGNED | FK para `bank_accounts.id`. Índice único — uma linha por conta. |
| `provider` | VARCHAR(40) | Provider de integração: `sicoob_api`, `bb_api`; futuro Caixa mapeado como `caixa_sigcb` para SOAP/XML SIGCB. |
| `environment` | ENUM | `production` ou `sandbox`. |
| `client_id_enc` | TEXT | Client ID criptografado (AES via `CredentialService`). |
| `client_secret_enc` | TEXT | Client Secret criptografado. Quando `token_type='static'`, armazena o Client ID como placeholder (satisfaz NOT NULL). |
| `app_key_enc` | TEXT NULL | **BB:** `gw-dev-app-key` criptografado. Quando NULL, `BBApiProvider` usa o Client ID descriptografado como App Key (equivalência em produção). Migration 049. |
| `registration_token_enc` | TEXT NULL | **BB:** Registration Access Token criptografado. Usado para renovação programática de credenciais OAuth no portal BB Developer. Migration 050. |
| `webhook_secret_enc` | TEXT NULL | Segredo HMAC para validação de webhooks, criptografado. |
| `token_type` | ENUM | `oauth2` (padrão — fluxo client_credentials) ou `static` (Bearer pré-emitido pelo sandbox, sem fluxo OAuth). Migration 049. |
| `oauth_scope` | VARCHAR(255) NULL | Escopos OAuth2 enviados no fluxo `client_credentials`. Quando NULL, o provider usa seu padrão. Migration 051. |
| `statement_oauth_scope` | VARCHAR(255) NULL | Escopo OAuth2 usado exclusivamente pelas APIs de Extrato. BB usa `extrato-info` quando NULL; Sicoob usa o padrão configurado no provider de conta corrente. Migration 052. |
| `access_token_enc` | TEXT NULL | Token de acesso em cache, criptografado. Gerenciado pelo provider — renovado automaticamente ao expirar (oauth2) ou pelo operador via form (static). |
| `token_expires_at` | DATETIME NULL | Validade do `access_token_enc`. Provider verifica com buffer de 60 s antes de renovar. |
| `certificate_path` | VARCHAR(255) NULL | Caminho relativo do certificado em `storage/certs/{tenant_id}/{account_id}/cert.pem`; usado em chamadas bancárias quando o provider/convênio exigir mTLS. |
| `certificate_expires_at` | DATETIME NULL | Validade do certificado mTLS. Alerta visual no painel 60 dias antes. |
| `certificate_password_enc` | TEXT NULL | Senha do certificado .p12, criptografada. |
| `status` | ENUM | `configured`, `testing`, `active` ou `error`. |
| `environment` | ENUM | `sandbox`, `testing` ou `production`; Caixa SIGCB usa `testing`/`production` nas mesmas URLs, com modo controlado pelo convênio. |
| `last_error` | TEXT NULL | Mensagem do último erro de comunicação, atualizada a cada tentativa com falha. |
| `created_at` / `updated_at` | TIMESTAMP | Rastreabilidade técnica. |

Regras:
- Todos os valores sensíveis usam `CredentialService::encrypt()` / `decrypt()` (AES-256-CBC, chave via `APP_ENCRYPTION_KEY`).
- O provider deve ser compatível com o banco da conta por FEBRABAN: `001 -> bb_api`, `756 -> sicoob_api`, `104 -> caixa_sigcb`. A UI filtra as opções e o backend bloqueia combinações incompatíveis.
- `token_type='static'` só é permitido com `environment='sandbox'`; em produção o controller força `oauth2`.
- Quando `token_type='static'` e o token expira, o provider lança `BankingApiException` com HTTP 401 — sem tentativa de renovação automática.
- `oauth_scope` permite ajustar escopos de cobrança exigidos pelo banco sem alteração de código; BB usa por padrão `cobrancas.boletos-info cobrancas.boletos-requisicao`, conforme OpenAPI Cobranças v2.
- `statement_oauth_scope` separa o produto Extrato do produto Cobrança, evitando quebrar os fluxos de boletos já homologados.
- Caixa SIGCB não usa OAuth2; quando implementada, deve reaproveitar a tabela para credencial de serviço/certificado, com `provider = caixa_sigcb`, sem exigir nova modelagem nesta documentação.
- Campos já existentes que devem ser reaproveitados pela Caixa: `certificate_path`, `certificate_password_enc`, `certificate_expires_at`, `status`, `last_error` e dados bancários/convênio existentes em `bank_accounts`.
- O form de configurações gerencia a maioria dos campos; `access_token_enc` e `token_expires_at` também são gravados pelo provider após cada renovação OAuth bem-sucedida.

### `bank_api_token_cache`
Cache criptografado de tokens por credencial e produto bancário. Criado pela migration 052 para que Extrato não reaproveite tokens de Cobrança.

| Campo | Tipo | Descrição |
| --- | --- | --- |
| `credential_id` | INT UNSIGNED | FK para `bank_api_credentials.id`. |
| `product` | ENUM | `cobranca` ou `extrato`. |
| `scope` | VARCHAR(255) NULL | Escopo usado na emissão do token. |
| `access_token_enc` | TEXT | Token criptografado. |
| `token_expires_at` | DATETIME | Expiração do token. |

### `bank_statement_queries`
Snapshots de consultas de extrato bancário em `/app/arrecadacao/`, aba Extrato Bancário.

| Campo | Tipo | Descrição |
| --- | --- | --- |
| `tenant_id` | INT UNSIGNED | Tenant da consulta. |
| `bank_account_id` | INT UNSIGNED | Conta consultada. |
| `provider` | VARCHAR(40) | Layout/provider usado, como `bb_extratos_v1` ou `sicoob_conta_corrente_v4`. |
| `date_from` / `date_to` | DATE | Período solicitado. |
| `status` | ENUM | `success` ou `error`. |
| `saldo_atual`, `saldo_anterior`, `saldo_bloqueado` | DECIMAL NULL | Saldos retornados quando disponíveis. |
| `total_credit`, `total_debit` | DECIMAL | Totais normalizados dos lançamentos. |
| `entry_count` | INT | Quantidade de lançamentos retornados. |
| `error_message` | TEXT NULL | Erro de comunicação quando houver. |
| `created_by` | INT UNSIGNED NULL | Usuário que executou a consulta. |

### `bank_statement_entries`
Lançamentos normalizados do extrato. Eles alimentam a conciliação automática, mas não substituem retorno bancário nem webhook.

| Campo | Tipo | Descrição |
| --- | --- | --- |
| `statement_query_id` | INT UNSIGNED | Snapshot de origem. |
| `transaction_id` | VARCHAR(120) NULL | Identificador do banco, quando disponível. |
| `posted_at` / `movement_at` | DATE NULL | Datas normalizadas do lançamento. |
| `description` | VARCHAR(255) NULL | Histórico/descrição. |
| `document_number` | VARCHAR(80) NULL | Documento do lançamento. |
| `direction` | ENUM | `credit`, `debit` ou `unknown`. |
| `amount` | DECIMAL | Valor do lançamento. |
| `counterparty_document_masked` | VARCHAR(32) NULL | CPF/CNPJ mascarado, quando retornado pelo banco. |
| `payload_normalized` | JSON NULL | Payload normalizado para auditoria técnica. |

### `bank_reconciliation_runs`
Execuções de conciliação por extrato bancário.

| Campo | Tipo | Descrição |
| --- | --- | --- |
| `tenant_id` | INT UNSIGNED | Tenant da execução. |
| `bank_account_id` | INT UNSIGNED | Conta conciliada. |
| `provider` | VARCHAR(40) | Provider associado. |
| `date_from` / `date_to` | DATE | Período conciliado. |
| `status` | ENUM | `completed` ou `error`. |
| `total_entries` | INT UNSIGNED | Lançamentos analisados. |
| `matched_count`, `possible_count`, `unmatched_count`, `fee_count`, `refund_count`, `direct_count` | INT UNSIGNED | Totais por classificação. |
| `created_by` | INT UNSIGNED NULL | Usuário executor. |

### `bank_reconciliation_items`
Classificação de cada lançamento analisado na conciliação.

| Campo | Tipo | Descrição |
| --- | --- | --- |
| `reconciliation_run_id` | INT UNSIGNED | Execução de origem. |
| `bank_statement_entry_id` | INT UNSIGNED | Lançamento de extrato analisado. |
| `boleto_id` | INT UNSIGNED NULL | Boleto vinculado automática ou manualmente. |
| `status` | ENUM | `matched`, `possible_match`, `unmatched`, `fee`, `refund`, `direct_deposit` ou `ignored`. |
| `match_score` | INT UNSIGNED | Pontuação consultiva. |
| `match_reason` | VARCHAR(255) NULL | Motivo da classificação. |
| `action` | VARCHAR(40) NULL | Ação aplicada, como `auto_payment` ou `apply_payment`. |
| `resolution_reason` | TEXT NULL | Justificativa da resolução manual. |
| `resolved_by`, `resolved_at` | INT/DATETIME NULL | Usuário e momento da resolução. |

Regra: match forte por Pix, EndToEndId, nosso número ou protocolo pode aplicar baixa com `payment_source = bank_reconciliation`; match ambíguo exige operador.

### `bank_api_logs`
Log imutável de todas as chamadas às APIs bancárias. Usado para auditoria, diagnóstico e cálculo de latência.

| Campo | Tipo | Descrição |
| --- | --- | --- |
| `id` | BIGINT UNSIGNED | Identificador primário. |
| `tenant_id` | INT UNSIGNED | FK para `tenants.id`. |
| `bank_account_id` | INT UNSIGNED NULL | Conta bancária chamante. |
| `provider` | VARCHAR(40) | Provider que gerou o log. |
| `operation` | VARCHAR(60) | Nome do método: `registerBoleto`, `cancelBoleto`, `queryBoletoStatus`, `alterarVencimento`, `testConnection`, `fetchStatement`. |
| `boleto_id` | INT UNSIGNED NULL | Boleto relacionado (quando aplicável). |
| `request_payload` | JSON NULL | Corpo da requisição enviada, com campos sensíveis mascarados. |
| `response_payload` | JSON NULL | Corpo da resposta recebida. |
| `http_status` | SMALLINT UNSIGNED NULL | Código HTTP retornado pelo banco. |
| `duration_ms` | INT UNSIGNED NULL | Latência da chamada em milissegundos. |
| `success` | TINYINT(1) | 1 = sucesso, 0 = falha. |
| `error_message` | TEXT NULL | Mensagem técnica de erro quando `success = 0`, com tokens, chaves e CPF/CNPJ mascarados. |
| `created_at` | TIMESTAMP | Data/hora da chamada. |

Regras:
- Registros são apenas inseridos — nunca atualizados ou deletados pelo sistema.
- Payloads sensíveis (tokens, chaves) são mascarados antes da escrita.
- A resposta ao usuário final não expõe o corpo bruto do banco; controllers devolvem `bank_error` estruturado com categoria, código bancário, retry e dica de ação.
- Consultável via painel em Configurações → Integrações Bancárias → Logs.

### `holidays`
Feriados usados pelo Oráculo de Datas para calcular vencimentos bancários efetivos.

| Campo | Tipo | Descrição |
| --- | --- | --- |
| `id` | BIGINT UNSIGNED | Identificador primário. |
| `tenant_id` | INT UNSIGNED NULL | `NULL` para feriados nacionais globais; tenant para feriados municipais. |
| `city_id` | INT UNSIGNED NULL | Cidade interna do tenant para feriado municipal. |
| `name` | VARCHAR(150) | Nome do feriado. |
| `holiday_date` | DATE | Data do feriado. |
| `scope` | ENUM | `national` ou `municipal`. |
| `source` | VARCHAR(60) | Origem: `manual`, `brasilapi`, `municipal_api` ou equivalente. |
| `created_at` | TIMESTAMP | Data de criação. |
| `updated_at` | TIMESTAMP | Data da última atualização. |

Regras:
- Feriados nacionais têm `tenant_id IS NULL` e são visíveis para todos os tenants.
- Feriados municipais usam `tenant_id` e `city_id` para escopo territorial.
- APIs externas sincronizam a tabela, mas o runtime consulta sempre a base local.
- Feriados municipais manuais são geridos em `/app/master-data/`, aba Feriados.
- Escritas manuais limpam o cache do `CalendarService`.
- Baixa manual exige data, valor e justificativa, com `audit_logs` e log técnico.
- CNAB/remessa Sicoob 240 foi iniciado na Fase 15A; retorno bancário na Fase 15B; conciliação de divergências na Fase 15C.
- REPIS consumirá os boletos pagos em fase posterior; SindG não emite certificado.

### Uso pela Arrecadação Operacional — Fase 9

Entregue em 2026-04-30, sem nova migration. O módulo `/app/arrecadacao/` usa `boletos`, `billing_batches`, `contribution_types` e `companies` para consultas financeiras.

Regras de leitura:
- `emitidos` considera boletos não cancelados.
- `previsto` soma `amount_original` de boletos não cancelados.
- `recebido` soma `amount_paid` de boletos `paid` ou `partial`.
- `em aberto` calcula o saldo de boletos `open` e `partial`.
- `vencido` calcula o saldo de boletos `open` e `partial` com `due_date < CURDATE()`.
- `cancelled` é informado em contagem própria, mas não entra em previsto, recebido ou vencido.
- Exportações CSV são registradas no log técnico semanal.

### Uso pela Central de Relatórios — Fase 16

Entregue em 2026-05-06 pela migration 035, sem criar novas tabelas operacionais. A entrega adiciona permissões:
- `tenant.feature.relatorios`
- `tenant.relatorios.view`
- `tenant.relatorios.export`

O módulo `/app/relatorios/` lê `boletos`, `billing_batches`, `contribution_types`, `companies`, `cities`, `activities`, `regimes`, `company_sizes`, `accountants` e `accountant_contacts`.

Regras:
- Todos os relatórios são tenant-scoped pela sessão.
- Relatórios são somente leitura.
- Exportações CSV usam `;`, limite de 10.000 linhas e registram `REPORT_EXPORT` em `audit_logs`.
- Saldos financeiros usam `total_due_amount` quando preenchido; caso contrário, usam `amount_original`.

### Uso pela Mala Direta — Fase 17

Entregue em 2026-05-07 pela migration 036, sem criar novas tabelas operacionais. A entrega adiciona permissões:
- `tenant.feature.mailing`
- `tenant.mailing.view`
- `tenant.mailing.export`

O módulo `/app/mala-direta/` lê `companies` e seus vínculos com `cities`, `activities`, `regimes`, `company_sizes` e `accountants`.

Em 2026-05-21, a migration 061 adicionou `mailing_label_templates` para modelos configuráveis de impressão por tenant.

#### `mailing_label_templates`
| Campo | Tipo | Descrição |
| --- | --- | --- |
| `tenant_id` | FK | Sindicato dono do modelo. |
| `name` | VARCHAR(120) | Nome operacional do modelo. |
| `template_type` | ENUM | `adhesive`, `envelope` ou `malote`. |
| `paper_size`, `orientation` | VARCHAR/ENUM | Papel e orientação de impressão. |
| `columns_count`, `rows_count` | INT | Grade da folha adesiva. |
| `label_width_mm`, `label_height_mm`, `gap_x_mm`, `gap_y_mm` | DECIMAL | Dimensões da etiqueta e espaçamentos. |
| `margin_*_mm`, `font_size_pt` | DECIMAL | Margens e corpo de fonte do modelo. |
| `show_sender`, `show_document`, `show_contact`, `show_contribution_info`, `uppercase_name` | TINYINT | Campos opcionais exibidos na etiqueta. |
| `extra_text` | TEXT | Texto complementar por modelo. |
| `is_default`, `status` | TINYINT | Modelo padrão e status ativo/inativo. |

Regras:
- A elegibilidade vem de `companies.status = 1` e `companies.direct_mail_enabled = 1`.
- Exportações CSV e etiquetas são somente leitura e registram auditoria.
- Campanhas digitais usam templates, fila, logs e opt-out; a criação de campanha não dispara e-mails imediatamente.
- Modelos de impressão não alteram destinatários; apenas definem a apresentação de etiquetas, envelopes e malotes.

Em 2026-05-25, a migration 063 adicionou o motor de envio digital da Mala Direta.

#### `mailing_email_templates`
| Campo | Tipo | Descrição |
| --- | --- | --- |
| `tenant_id` | FK | Sindicato dono do template. |
| `name` | VARCHAR(120) | Nome operacional. |
| `subject` | VARCHAR(180) | Assunto com suporte a variáveis. |
| `body_html` | MEDIUMTEXT | Corpo HTML. |
| `body_text` | MEDIUMTEXT NULL | Corpo texto puro opcional. |
| `is_default`, `status` | TINYINT | Template padrão e ativo/inativo. |
| `created_by`, `updated_by` | FK | Usuários responsáveis. |

#### `mailing_email_campaigns`
| Campo | Tipo | Descrição |
| --- | --- | --- |
| `tenant_id`, `template_id` | FK | Tenant e template usado. |
| `name`, `subject` | VARCHAR | Identificação da campanha. |
| `filters_json` | JSON NULL | Filtros usados para montar a fila. |
| `status` | ENUM | `draft`, `queued`, `processing`, `sent`, `partial`, `failed`, `cancelled`. |
| `queued_count`, `sent_count`, `failed_count`, `skipped_count` | INT | Contadores operacionais. |

#### `mailing_opt_outs`
| Campo | Tipo | Descrição |
| --- | --- | --- |
| `tenant_id`, `company_id` | FK | Escopo do descadastro. |
| `email_hash` | CHAR(64) | Hash SHA-256 do e-mail normalizado; dado usado para bloqueio. |
| `email_masked` | VARCHAR(180) | E-mail mascarado para auditoria. |
| `reason`, `source`, `opted_out_at` | Metadados | Justificativa, origem e data do opt-out. `source = bounce` fica reservado para integração futura por webhook/API de provedor transacional; não implica POP/IMAP. |

#### `mailing_email_queue`
| Campo | Tipo | Descrição |
| --- | --- | --- |
| `campaign_id`, `company_id` | FK | Campanha e contribuinte destinatário. |
| `recipient_email`, `recipient_name` | VARCHAR | Destinatário operacional. |
| `subject`, `body_html`, `body_text` | Conteúdo | Mensagem renderizada no momento da criação da campanha. |
| `opt_out_token` | CHAR(64) | Token público usado no link de descadastro. |
| `status` | ENUM | `queued`, `sending`, `sent`, `failed`, `skipped`, `opted_out`. |
| `attempts`, `last_error`, `message_id`, `next_attempt_at`, `sent_at` | Metadados | Controle de retentativa, falha e envio. |

#### `mailing_email_logs`
| Campo | Tipo | Descrição |
| --- | --- | --- |
| `tenant_id`, `campaign_id`, `queue_id`, `company_id` | FK | Contexto do evento. |
| `event` | ENUM | `queued`, `sent`, `failed`, `skipped`, `opted_out`, `test`. |
| `status`, `recipient_email_masked`, `message` | Metadados | Resultado e mensagem auditável sem expor e-mail bruto. |

Em 2026-05-28, a migration 068 adicionou o log de envio de boletos por e-mail.

#### `boleto_email_logs`
Log por envio individual de boleto por e-mail (envio manual ou lote). Separado dos logs da Mala Direta por ser transacional, sem campanha ou opt-out.

| Campo | Tipo | Descrição |
| --- | --- | --- |
| `id` | BIGINT UNSIGNED | Identificador primário. |
| `tenant_id` | INT UNSIGNED | FK para `tenants.id`. |
| `boleto_id` | BIGINT UNSIGNED | Boleto enviado. |
| `user_id` | INT UNSIGNED | Usuário que disparou o envio. |
| `recipient_email_masked` | VARCHAR(255) | E-mail mascarado via `DataMasker::maskEmail()`; nunca armazena o e-mail bruto. |
| `recipient_name` | VARCHAR(255) | Nome do destinatário. |
| `subject` | VARCHAR(255) | Assunto do e-mail. |
| `status` | ENUM | `sent` ou `failed`. |
| `error_message` | TEXT NULL | Mensagem de erro SMTP em caso de falha. |
| `message_id` | VARCHAR(255) NULL | Message-ID SMTP retornado pelo servidor em envios bem-sucedidos. |
| `created_at` | DATETIME | Data e hora do envio. |

Regras:
- Requer permissão `tenant.boletos.email`.
- Requer SMTP configurado e `enabled = 1` (`"Liberar esta conta para enviar e-mail"`).
- O corpo do e-mail contém protocolo, vencimento, valor e link para a segunda via pública (token).
- Envio em lote respeita os filtros ativos da listagem (status, exercício, tipo, contribuinte, escritório) e limita a quantidade de boletos pelo campo `tenant_smtp_settings.boleto_email_batch_limit`.
- `allow_mailing` não é exigido — envio de boleto é transacional, não campanha de Mala Direta.

#### `boleto_public_tokens`
Token de acesso público para segunda via de boleto. Gerado no momento do envio por e-mail; entregue no corpo da mensagem como magic link (`/boleto/{token}`). Sem autenticação necessária para acesso.

| Campo | Tipo | Descrição |
| --- | --- | --- |
| `id` | BIGINT UNSIGNED | Identificador primário. |
| `tenant_id` | INT UNSIGNED | FK para `tenants.id`. |
| `boleto_id` | BIGINT UNSIGNED | Boleto associado ao token. |
| `token` | CHAR(64) | Token hex de 64 caracteres gerado por `bin2hex(random_bytes(32))`. Único. |
| `expires_at` | DATETIME | Data de expiração: 60 dias a partir da criação. |
| `access_count` | INT UNSIGNED | Número de acessos via URL pública. |
| `last_accessed_at` | DATETIME NULL | Data e hora do último acesso. |
| `created_at` | DATETIME | Data de criação do token. |

Regras:
- Token é criado por `BoletoController::generatePublicToken()` no momento do envio do e-mail.
- Reuso automático: se já existe token não expirado para o mesmo `(tenant_id, boleto_id)`, ele é reutilizado (evita proliferação em reenvios).
- Expira em 60 dias — boleto pago antes da expiração retorna mensagem amigável via `secondCopyData()` (que só aceita `open`/`partial`).
- A página pública `/boleto/?token={token}` não requer sessão; calcula encargos do dia do acesso.
- `<meta name="robots" content="noindex">` é emitido pelo controller para não indexar.

#### `tenant_boleto_email_settings`
Configuração de template e preferência de destinatário de e-mail de boleto por tenant. Migrations 070 e 071.

| Campo | Tipo | Descrição |
| --- | --- | --- |
| `tenant_id` | INT UNSIGNED | PK e FK para `tenants.id`. |
| `default_subject` | VARCHAR(255) | Assunto padrão do e-mail. Suporta variáveis `{vencimento}`, `{sindicato}`, etc. Default: `Boleto de Contribuição — Vcto {vencimento}`. |
| `intro_text` | TEXT NULL | Texto introdutório exibido no corpo do e-mail antes dos dados do boleto. Suporta variáveis. Null = sem texto introdutório. |
| `button_label` | VARCHAR(100) | Label do botão de segunda via no e-mail. Default: `Visualizar / Imprimir Boleto`. |
| `signature_text` | TEXT NULL | Assinatura exibida no rodapé do corpo do e-mail. Suporta variáveis. Null = sem assinatura. |
| `email_recipient` | ENUM('company','accountant') | Destinatário dos e-mails de boleto. `'company'` = `companies.email_1`; `'accountant'` = e-mail do escritório vinculado (com fallback para `companies.email_1`). Default: `'company'`. |
| `updated_by` | INT UNSIGNED NULL | FK para `users.id` — último usuário a salvar. |
| `updated_at` | DATETIME | Atualizado automaticamente em cada `UPDATE`. |

Variáveis disponíveis nos campos de texto: `{contribuinte}`, `{protocolo}`, `{vencimento}`, `{valor}`, `{exercicio}`, `{cnpj}`, `{tipo_contribuicao}`, `{sindicato}`, `{link_segunda_via}`.

Regras:
- Tenant sem linha nesta tabela recebe defaults em `BoletoController::boletoEmailSettings()` — nunca hardcoded no PHP.
- `email_recipient = 'accountant'`: resolve `accountant_contacts` (is_primary DESC) → `accountants.email` → `companies.email_1`.
- Tenant edita apenas os campos de texto plain; a estrutura HTML do e-mail é definida pela SHZ.
- `intro_text` e `signature_text` recebem `nl2br()` antes de serem injetados no HTML.
- Configurável na aba "E-mail e SMTP" do painel institucional.

#### `tenant_mailing_settings`
Preferência de destinatário das campanhas de Mala Direta por tenant. Migration 071.

| Campo | Tipo | Descrição |
| --- | --- | --- |
| `tenant_id` | INT UNSIGNED | PK e FK para `tenants.id`. |
| `email_recipient` | ENUM('company','accountant') | Destinatário das campanhas. `'company'` = `companies.email_1`; `'accountant'` = e-mail do escritório vinculado (fallback: `companies.email_1`). Default: `'company'`. |
| `updated_by` | INT UNSIGNED NULL | FK para `users.id` — último usuário a salvar. |
| `updated_at` | DATETIME | Atualizado automaticamente em cada `UPDATE`. |

Regras:
- Preferência independente de `tenant_boleto_email_settings` — boleto e Mala Direta podem ter destinatários diferentes.
- Tenant sem linha recebe default `'company'` via `MailingController::mailingSettings()`.
- Quando `email_recipient = 'accountant'`, campanhas agrupam destinatários por e-mail de escritório. Um escritório com 500 contribuintes filtrados recebe uma mensagem consolidada por endereço resolvido, não 500 mensagens idênticas; variáveis de template podem usar `{escritorio}`, `{quantidade_contribuintes}` e `{contribuintes_lista}`.
- Configurável na aba "E-mail e SMTP" do painel institucional (card "Mala Direta — Destinatário").

---

## Tabelas da Fase 7 — REPIS Gatekeeper (migration 021)

Entregues em 2026-04-30. Controller: `app/Controllers/RepisController.php`. Serviço: `app/Services/ComplianceService.php`.

### `repis_settings`
Configuração tenant-scoped do gatekeeper REPIS.

| Campo | Tipo | Descrição |
| --- | --- | --- |
| `id` | INT UNSIGNED | Identificador primário. |
| `tenant_id` | INT UNSIGNED | FK para `tenants.id`. |
| `default_exercise_year` | SMALLINT UNSIGNED | Exercício padrão da tela REPIS. |
| `policy` | JSON NULL | Reservado para políticas operacionais futuras. |
| `created_at` | TIMESTAMP | Data de criação. |
| `updated_at` | TIMESTAMP | Data da última atualização. |

### `repis_allowed_company_sizes`
Define quais portes do contribuinte são elegíveis ao REPIS em cada tenant.

| Campo | Tipo | Descrição |
| --- | --- | --- |
| `tenant_id` | INT UNSIGNED | FK para `tenants.id`. |
| `company_size_id` | INT UNSIGNED | FK para `company_sizes.id`. |
| `created_at` | TIMESTAMP | Data de criação. |

Regra: se nenhum porte estiver configurado para o tenant, todos os contribuintes ficam inaptos até configuração explícita.

### `repis_authorizations`
Snapshots auditáveis de elegibilidade REPIS. O SindG não emite certificado; esta tabela registra se o contribuinte está apto a solicitar certificado em sistema externo.

| Campo | Tipo | Descrição |
| --- | --- | --- |
| `id` | INT UNSIGNED | Identificador primário. |
| `tenant_id` | INT UNSIGNED | FK para `tenants.id`. |
| `company_id` | INT UNSIGNED | FK para `companies.id`. |
| `exercise_year` | SMALLINT UNSIGNED | Exercício validado. |
| `status` | ENUM | `eligible` ou `ineligible`. |
| `authorization_hash` | CHAR(64) | Hash interno do snapshot. Não há endpoint público nesta fase. |
| `checked_values` | JSON NULL | Dados considerados pela validação. |
| `pending_items` | JSON NULL | Pendências que deixam o contribuinte inapto. |
| `manual_override` | TINYINT(1) | Indica se o status foi alterado manualmente. |
| `override_reason` | VARCHAR(255) NULL | Justificativa obrigatória do override. |
| `created_by` | INT UNSIGNED NULL | Usuário que validou. |
| `overridden_by` | INT UNSIGNED NULL | Usuário que aplicou override. |
| `validated_at` | TIMESTAMP NULL | Data da validação. |
| `overridden_at` | TIMESTAMP NULL | Data do override. |
| `created_at` | TIMESTAMP | Data de criação. |
| `updated_at` | TIMESTAMP | Data da última atualização. |

Unicidade: `(tenant_id, company_id, exercise_year)`.
