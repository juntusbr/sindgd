# Arquitetura Modular Progressiva

## Contexto

O SindG-SHZ nasceu como um monólito PHP com front controller único em `public/index.php`, controllers por domínio, serviços compartilhados e banco único. Essa arquitetura continua adequada para a fase atual do produto, mas alguns controllers cresceram muito e o roteamento carregava todos os controllers em toda requisição, aumentando o risco de uma alteração em um módulo afetar páginas não relacionadas.

A direção definida é evoluir para um **monólito modular** antes de qualquer extração para microserviços.

## Problema Atual

- Controllers grandes concentram HTTP, SQL, orquestração e regra de negócio.
- `public/index.php` mantinha instanciação antecipada de todos os controllers.
- Alterações em módulos grandes, como Boletos, SHZ Master, Mala Direta e CSV, têm maior risco de regressão transversal.
- As fronteiras entre módulos existem na prática, mas ainda não estão formalizadas como contrato de arquitetura.

## Decisão Técnica

Modularizar primeiro dentro do mesmo deploy e banco:

- manter URLs, sessão, RBAC, feature flags e banco único;
- carregar controllers sob demanda;
- reduzir controllers progressivamente;
- mover regra de negócio para services;
- mover consultas complexas para repositories/query services;
- documentar fronteiras de módulo e dependências permitidas.

Microserviços ficam como objetivo futuro possível, não como entrega imediata. A modularização é o caminho que torna uma extração futura mais segura, pois cria contratos, testes e limites de responsabilidade antes de distribuir o sistema.

## Módulos Alvo

- SHZ Master;
- Tenant Core;
- Contribuintes e Escritórios;
- Cadastros Base;
- CCT e Tabelas de Valores;
- Boletos, Arrecadação e Bancos;
- Comunicação e Mala Direta;
- Relatórios;
- Auditoria, LGPD e Segurança;
- Integrações Externas.

## Regra Arquitetural

- **Controller:** entrada HTTP, permissões, validação superficial e resposta.
- **Service:** regra de negócio e orquestração do caso de uso.
- **Repository/Query:** acesso ao banco e consultas pesadas.
- **View/JS:** interface, estados visuais e chamadas HTTP.
- **Provider:** integração externa isolada por banco, API ou sistema terceiro.

## Entregas

### 28A — Carregamento sob demanda

- `public/index.php` passa a usar proxies preguiçosos para controllers, mantendo a tabela de rotas estável.
- A requisição só instancia o controller do módulo efetivamente acionado.
- A documentação de arquitetura passa a registrar o monólito modular como alvo.

### 28B — Fronteiras de módulo

- `docs/architecture/module_boundaries.md` registra responsabilidades, dependências permitidas e dependências a evitar.
- O checklist de novas features passa a orientar se a regra fica em Controller, Service, Repository/Query ou Provider.
- A arquitetura central passa a apontar para o mapa de fronteiras, tornando a regra parte do padrão oficial de desenvolvimento.

### 28C — Primeiro corte do `BoletoController`

- A listagem paginada de boletos foi extraída para `App\Repositories\BoletoListRepository`.
- `BoletoController::list()` mantém apenas permissão, filtros, paginação e resposta HTTP.
- O contrato de `/api/boletos` foi preservado: filtros, ordenação, campos retornados e metadados de paginação continuam iguais.
- O histórico de envios de boletos por e-mail foi extraído para `App\Repositories\BoletoEmailRepository`.
- `BoletoController::emailHistory()` mantém apenas permissão, filtro de boleto e resposta HTTP.
- A consulta de candidatos para envio em lote por e-mail também foi movida para `BoletoEmailRepository::batchCandidates()`.
- As configurações de e-mail de boleto e limite de lote também foram centralizadas em `BoletoEmailRepository`.
- A leitura de SMTP e limite de processamento de Mala Direta foi extraída para `App\Repositories\TenantSmtpRepository`, compartilhável por Boletos e Mala Direta.
- A regra de destinatários e preview de envio em lote foi movida para `App\Services\BoletoEmailRecipientService`.
- Os dados auxiliares do formulário de boletos foram extraídos para `App\Repositories\BoletoFormDataRepository`, preservando `/api/boletos/form-data`.
- As consultas de leitura de boleto e segunda via foram extraídas para `App\Repositories\BoletoLookupRepository`, mantendo as regras de cálculo/renderização no controller nesta etapa.
- As consultas de elegibilidade/diagnóstico de geração foram extraídas para `App\Repositories\BoletoGenerationRepository`, preservando `/api/boletos/generation-diagnostics` e preparando a futura extração da criação efetiva de boletos.
- A criação local transacional de lote/boletos foi extraída para `App\Services\BoletoGenerationService`.
- O pós-registro bancário via API foi extraído para `App\Services\BoletoBankRegistrationService`, mantendo o mesmo contrato de retorno para `api_registered`, `api_attempted` e `api_errors`.
- Providers BB/Sicoob/Caixa, retry queue e erros bancários continuam isolados nesse service e devem receber smoke tests dedicados antes de novas alterações.
- Criado o smoke test `tasks/test_boleto_generation_services.php`, cobrindo consultas de geração, geração local sem itens, pós-registro bancário sem itens, credencial incompatível não retentável e indisponibilidade controlada de API Sicoob com retry transacional, sem deixar lote/boleto persistido.
- O envio real de boletos por e-mail foi extraído para `App\Services\BoletoEmailSendService`, incluindo montagem de HTML, envio individual, lote normal, lote consolidado por escritório e log em `boleto_email_logs`.
- Criado o smoke test `tasks/test_boleto_email_send_service.php`, usando SMTP falso transacional para validar falha amigável e rollback de log sem disparo real.
- Iniciado o mesmo padrão em Mala Direta: consultas de destinatários, filtros de base e opções auxiliares foram extraídas para `App\Repositories\MailingRecipientRepository`.
- Criado o smoke test `tasks/test_mailing_recipient_repository.php`, cobrindo opções de filtro, consulta de destinatários, normalização de endereço e filtro de pagantes.
- O CRUD de templates de e-mail da Mala Direta foi extraído para `App\Repositories\MailingEmailTemplateRepository`, mantendo o controller responsável por permissão, validação, auditoria e resposta HTTP.
- Criado o smoke test `tasks/test_mailing_email_template_repository.php`, cobrindo template padrão, criação, edição, mudança de padrão, inativação e rollback transacional.
- A prévia e criação de campanhas digitais da Mala Direta foram extraídas para `App\Services\MailingCampaignService`, incluindo resolução de destinatários, agrupamento por escritório, opt-out, renderização de variáveis, criação de fila e logs de enfileiramento.
- Criado o smoke test `tasks/test_mailing_campaign_service.php`, cobrindo prévia, campanha/fila/log transacional e bloqueio de campanha duplicada pendente.
- A listagem de campanhas e consulta de fila foram extraídas para `App\Repositories\MailingCampaignRepository`, mantendo mascaramento de e-mails na fila.
- Criado o smoke test `tasks/test_mailing_campaign_repository.php`, cobrindo listagem, fila mascarada e rollback de campanha temporária.
- O CRUD e a seleção para impressão de modelos de etiqueta foram extraídos para `App\Repositories\MailingLabelTemplateRepository`, preservando modelos padrão e normalização numérica.
- Criado o smoke test `tasks/test_mailing_label_template_repository.php`, cobrindo default/listagem, criação, edição, seleção para impressão, inativação e rollback.
- A renderização HTML imprimível das etiquetas foi extraída para `App\Services\MailingLabelHtmlRenderer`, removendo CSS/HTML de impressão do `MailingController`.
- Criado o smoke test `tasks/test_mailing_label_html_renderer.php`, cobrindo saída HTML mínima, remetente, destinatário, contexto da contribuição e aviso de endereço incompleto sem dependência de banco.
- O opt-out público da Mala Direta foi extraído para `App\Services\MailingOptOutService` e `App\Services\MailingOptOutPageRenderer`, removendo SQL direto e HTML público do controller.
- Criado o smoke test `tasks/test_mailing_opt_out_service.php`, cobrindo token inválido, token inexistente, gravação de opt-out por hash/máscara, atualização da fila para `opted_out` e renderização da página pública.
- Iniciado o mesmo padrão em CSV: presets de exportação foram extraídos para `App\Repositories\CsvExportPresetRepository`, removendo SQL direto de listagem, seleção, gravação e inativação do `CsvImportController`.
- Criado o smoke test `tasks/test_csv_export_preset_repository.php`, cobrindo listagem, criação, leitura de colunas por preset, atualização, inativação e rollback.
- O smoke test encontrou e corrigiu um bug real de placeholders PDO repetidos no `INSERT` de presets (`SQLSTATE[HY093]` com prepares nativos).
- A exportação CSV de contribuintes, escritórios, cadastros base (`cidades`, `cnaes`, `regimes`, `portes`), vínculos de contribuição, tipos de contribuição e CCT/tabelas foi extraída para `App\Repositories\CsvExportRepository`, incluindo formatos básicos, completos, legado e certificados.
- Criado o smoke test `tasks/test_csv_export_repository.php`, cobrindo cabeçalhos, filtro de status e tipo inválido.
- O smoke test encontrou e corrigiu warning em `regimes` quando o campo `code` não estava disponível na linha exportada.
- O smoke test foi ampliado para validar vínculos de contribuição, tipos de contribuição e CCT/tabelas, fechando a fatia de exportação CSV dentro do repositório.
- O parsing da importação CSV foi extraído para `App\Services\CsvImportParser`, cobrindo detecção de delimitador, normalização de cabeçalhos e mapeamento de linhas.
- Criado o smoke test `tasks/test_csv_import_parser.php`, sem dependência de banco, validando CSV com `;`, CSV com `,`, aspas, aliases e preenchimento de colunas ausentes.
- O catálogo de tipos CSV foi extraído para `App\Services\CsvImportCatalog`, concentrando templates, aliases, formatos de certificado e delimitadores fora do controller.
- Criado o smoke test `tasks/test_csv_import_catalog.php`, sem dependência de banco, validando tipos, templates, aliases legados e delimitadores.
- A importação CSV de cadastros base (`cidades`, `cnaes`, `regimes`, `portes`) foi extraída para `App\Services\CsvMasterDataImportService`, cobrindo validação de preview e aplicação.
- Criado o smoke test `tasks/test_csv_master_data_import_service.php`, transacional com rollback, validando criação, rejeição e update detectado na mesma transação.
- A importação CSV de vínculos de contribuição, tipos de contribuição e CCT/tabelas foi extraída para `App\Services\CsvContributionImportService`, cobrindo validação de preview e aplicação.
- Criado o smoke test `tasks/test_csv_contribution_import_service.php`, transacional com rollback, validando tipos, vínculos, CCT, rejeições e update detectado na mesma transação.
- O smoke test encontrou e corrigiu uma lacuna real: tipo de contribuição sem `bank_account_id` agora é rejeitado no preview como `Conta bancária obrigatória`, em vez de falhar no banco durante a aplicação.
- A importação CSV de escritórios (`escritorios`, `escritorios_completo`, `escritorios_legado` e `escritorios_certificados`) foi extraída para `App\Services\CsvAccountantImportService`, cobrindo validação, aplicação, saneamento leve de documento e contato principal.
- Criado o smoke test `tasks/test_csv_accountant_import_service.php`, transacional com rollback, validando criação, rejeição, aviso de saneamento, update detectado na mesma transação e upsert do contato principal.
- A importação CSV de contribuintes (`contribuintes`, `contribuintes_completo`, `contribuintes_legado` e `contribuintes_certificados`) foi extraída para `App\Services\CsvCompanyImportService`, cobrindo saneamento de CNPJ, lookups de cadastros base, escritório e vínculos de contribuição.
- Criado o smoke test `tasks/test_csv_company_import_service.php`, transacional com rollback, validando duplicidade, saneamento, criação, update, normalização de capital/data e vínculo em `company_contribution_types`.
- O armazenamento temporário de preview/apply CSV foi extraído para `App\Services\CsvImportBatchService`, removendo do controller regras de diretório, TTL, token e serialização do lote.
- Criado o smoke test `tasks/test_csv_import_batch_service.php`, sem dependência de banco, validando resumo, token, isolamento por tenant e exclusão.
- A seleção de colunas da exportação CSV foi extraída para `App\Services\CsvExportColumnSelectionService`, mantendo compatibilidade com `columns[]`, string separada por vírgula e `preset_id`.
- Criado o smoke test `tasks/test_csv_export_column_selection_service.php`, sem dependência de banco, validando filtragem por colunas explícitas e fallback para exportação original.
- Iniciado o corte em `TenantModuleController`: consultas, filtros, paginação, labels e mascaramento da auditoria do tenant foram extraídos para `App\Repositories\TenantAuditRepository`.
- Criado o smoke test `tasks/test_tenant_audit_repository.php`, transacional com rollback, validando listagem, filtros, exportRows, labels, JSON decodificado e e-mail mascarado.
- O smoke test encontrou e corrigiu um bug real de placeholders PDO repetidos no filtro `q` da auditoria (`SQLSTATE[HY093]` com prepares nativos).
- O CRUD legado de CNAEs do tenant foi extraído para `App\Repositories\TenantCnaeRepository`, mantendo validação, permissões e resposta HTTP no `TenantModuleController`.
- Criado o smoke test `tasks/test_tenant_cnae_repository.php`, transacional com rollback, validando criação, listagem, atualização, normalização de status e isolamento por tenant.
- A leitura, snapshots e persistência do Perfil do Sindicato foram extraídos para `App\Repositories\TenantSettingsRepository`, mantendo upload, validação, auditoria e resposta HTTP no controller.
- Criado o smoke test `tasks/test_tenant_settings_repository.php`, transacional com rollback, validando leitura, snapshot, atualização institucional, atualização de logo e bloqueio de slot inválido.
- A leitura, snapshot e persistência dos textos/templates de boleto do tenant foram extraídas para `App\Repositories\TenantBoletoTemplateRepository`, mantendo validação, limpeza dos textos, auditoria e resposta HTTP no controller.
- Criado o smoke test `tasks/test_tenant_boleto_template_repository.php`, transacional com rollback, validando catálogo, fallback de template, upsert geral, textos por tipo de contribuição e uso seguro dentro de transação externa.
- A configuração SMTP do tenant foi concentrada em `App\Repositories\TenantSmtpRepository`, incluindo form-data seguro, persistência, snapshot interno e atualização de status de teste.
- Criado o smoke test `tasks/test_tenant_smtp_repository.php`, transacional com rollback, validando senha não exposta para UI, mascaramento em auditoria, limites, status de teste e reset quando host/porta/usuário mudam.
- O smoke test encontrou e corrigiu uma falha real: alteração de conexão SMTP podia manter status anterior de teste; agora volta para `not_tested` e limpa a mensagem.
- As preferências de envio de boleto por e-mail foram completadas em `App\Repositories\BoletoEmailRepository`, incluindo persistência e lista de variáveis disponíveis.
- As preferências de destinatário da Mala Direta foram extraídas para `App\Repositories\TenantMailingSettingsRepository`.
- Criado o smoke test `tasks/test_tenant_email_preferences_repository.php`, transacional com rollback, validando políticas de destinatário/e-mails e cópia ao contribuinte para Boletos e Mala Direta.
- Após estes cortes, `TenantModuleController` ficou sem consultas SQL diretas (`Database::getConnection()`/`prepare()`), mantendo responsabilidades de HTTP, permissões, validação, auditoria e renderização.
- O corte de cadastros base puros em `MasterDataController` foi concluído: cidades, CNAEs, regimes, portes e helpers genéricos whitelistados de leitura/status/exclusão foram extraídos para `App\Repositories\MasterDataRepository`.
- Criado o smoke test `tasks/test_master_data_repository.php`, transacional com rollback, validando criação/listagem/resolução/edição de cidades, CNAEs, regimes, portes, isolamento por tenant, whitelist de tabelas e exclusão.
- Após estes cortes, `MasterDataController` ficou sem consultas SQL diretas (`Database::getConnection()`/`prepare()`), mantendo responsabilidades de HTTP, permissões, validação, auditoria e renderização.
- Iniciado o corte em `ShzAdminController`: persistência/listagem de `provider_settings` foi extraída para `App\Repositories\ShzProviderSettingsRepository`, preservando upload de certificado e respostas HTTP no controller.
- Criado o smoke test `tasks/test_shz_provider_settings_repository.php`, transacional com rollback, validando listagem segura, update de provider, metadados de certificado de parceria e ocultação do caminho interno do certificado.
- Logos bancárias globais e templates globais de boleto foram extraídos para `App\Repositories\ShzVisualCatalogRepository`, preservando validação de arquivo/caminho e fallback técnico no controller.
- Criado o smoke test `tasks/test_shz_visual_catalog_repository.php`, transacional com rollback, validando upsert de logo, listagem, upsert de template e alteração de template padrão.
- Administração SHZ do modelo global/exceções LGPD foi extraída para `App\Repositories\ShzPrivacyNoticeRepository`, preservando sanitização/renderização em `PrivacyNoticeService`.
- Criado o smoke test `tasks/test_shz_privacy_notice_repository.php`, transacional com rollback, validando tabela, tenants, upsert global, upsert de exceção e restauração do modelo global.
- Cards e série de crescimento do dashboard SHZ foram extraídos para `App\Repositories\ShzDashboardRepository`.
- Criado o smoke test `tasks/test_shz_dashboard_repository.php`, somente leitura, validando chaves dos cards, valores não negativos e série de 6 pontos.

## Próximos Milestones

1. **28C:** Expandir smoke tests de pós-registro bancário para provider sem API com massa dedicada e erro bancário 4xx não retryable.
2. **28C:** Revisar o restante do `MailingController` e deixar para nova etapa apenas helpers de apresentação, normalização de payload e rotas HTTP já pequenas.
3. **28C:** Encerrar o corte CSV com smoke HTTP das rotas `/api/csv-import/template`, `/preview`, `/apply`, `/export` e presets, se houver sessão de teste disponível.
4. **28C:** Continuar `ShzAdminController`, priorizando usuários/permissões, tenants/limites ou modo suporte em fatias pequenas.
5. **28D:** Criar smoke tests por módulo para detectar regressões sem depender de teste manual completo.
6. **28D:** Documentar contratos internos dos módulos que podem virar APIs no futuro.

## Critérios de Aceite

- Nenhuma rota pública muda.
- Nenhuma tela muda por causa da modularização.
- Rotas simples, como `/api/health`, não dependem da construção de controllers de domínio.
- Controllers novos ou refatorados seguem a regra Controller/Service/Repository.
- A documentação deixa explícito que microserviços são uma etapa futura, não uma mudança imediata de deploy.
