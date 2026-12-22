# Roadmap e Dívida Técnica

> **Ambiente:** o SindG em `/var/www/shzdev/sindG` (sindgd.shz.com.br) é **produção**. Itens de roadmap não autorizam ações destrutivas no ambiente vivo. Ver [Ambiente operacional](../AMBIENTE-OPERACIONAL.md).

Esta pasta registra o caminho de evolução do SindG-SHZ a partir da auditoria legada em
`docs/ref/Auditoria 0.1 sind Admin.md`, já adaptado às decisões arquiteturais do v2.0:

- SindG é motor de cadastro, arrecadação, conformidade e gatekeeper.
- SindG não emite certificados; certificados pertencem a sistema externo.
- Contribuintes e escritórios não são usuários do Core.
- Escritórios são entidades operacionais de suporte.
- Tipos de Contribuição configuram o molde; CCT configura faixas, valores e vencimentos.
- Baixa manual é exceção/homologação auditada; retorno bancário é o caminho maduro.

Cada item de roadmap deve descrever:
- contexto;
- problema atual;
- proposta de evolução;
- impacto esperado;
- critério de aceite.

## Roadmap Base

| Fase | Tema | Status |
| --- | --- | --- |
| 0 | Fundação SaaS: tenants, usuários, RBAC, limites, auditoria e logs | Entregue |
| 1 | Cadastros Base: cidades, CNAEs, regimes e portes | Entregue |
| 2 | Infraestrutura bancária: bancos, agências e contas | Entregue |
| 3 | Tipos de contribuição e CCT/tabelas de valores | Entregue |
| 4 | Cadastro de Contribuintes estruturado | Entregue |
| 5 | Escritórios como entidade operacional, sem login | Entregue |
| 6 | Boletos e base de adimplência | Entregue |
| 7 | REPIS Gatekeeper interno | Entregue |
| 8 | Wizard legado de Contribuintes e histórico financeiro | Entregue |
| 9 | Arrecadação operacional | Entregue |
| 10 | Help CCT, navegação e polimento legado | Entregue |
| 11 | CalendarService e infraestrutura de feriados | Entregue |
| 12 | Motor de encargos de mora: multa e juros | Entregue |
| 13 | Validação de gaps entre faixas CCT | Entregue |
| 14 | Segunda via e impressão de boletos atualizados | Entregue |
| 15 | CNAB + Ecossistema de Integração Bancária API-First | **Homologado em produção (2026-08-03)** — Sicoob API: boletos gerados, registrados, pagos e conciliados sem erros em ambiente real; 15H (Caixa SIGCB) preservada para boleto comum |
| 16 | Relatórios financeiros e cadastrais completos | Entregue |
| 17 | Mala direta, etiquetas e comunicação | Entregue |
| 18 | Importação CSV (contribuintes, escritórios, cadastros base) | Entregue |
| 19 | Calendário global lateral (feriados, notas, eventos) | Aberto |
| 20 | Migração de dados legados para o SindG v2.0 | Entregue — primeira migração real concluída (tenant 13, SCVA Araraquara); `MOVIMENTACOES` (histórico de boletos) fica para avaliação futura. Detalhes em `docs/roadmap/migracao-dados-legados.md` |
| 21 | Integração SindG -> sistema externo de certificados | 21A CSV compatível entregue; 21B/21C entregues com elegibilidade REPIS, detalhes pontuais, sincronização incremental, rate limit configurável e OpenAPI |
| 22 | Solicitações de alteração cadastral (via portal externo) | Futuro — escopo da integração externa |
| 23 | LGPD, privacidade e governança de dados | Em implementação por milestones — aviso público por tenant + modelo global SHZ entregues |
| 24 | Módulo de auditoria do tenant (filtros, diff de snapshots, exportação) | Entregue — consulta tenant-scoped, filtros, detalhes e CSV |
| 25 | Documentação da API — OpenAPI 3.x + renderização interativa | Entregue — OpenAPI 3.1 + Scalar UI |
| 26 | SHZ Master — Servidor e Observabilidade | Futuro — item “Servidor” já aparece como Em Breve na sidebar Master |
| 27 | SHZ Master — Licenças, Trials e Planos | Futuro — item “Licenças e Trials” já aparece como Em Breve na sidebar Master |
| 28 | Arquitetura Modular Progressiva | Em andamento — monólito modular como preparação segura para microserviços futuros |
| 29 | Caixa SITCS: Guias de Contribuição Sindical Urbana via CNAB240 | **Homologado em produção (2026-08-03)** — remessa aceita, boletos gerados e pagos sem erros em ambiente real com convênio e conta definitivos do tenant 13 |
| 30 | Helper global de responsividade (grids de filtro, sidebar, gráficos) | Entregue — `.sindg-filter-grid` única para toolbars/filtros (corrigiu overflow real em escritórios/contribuintes), sidebar colapsa em tablet, gráficos do dashboard com altura responsiva. Validação visual final fica com o usuário. Detalhes em `responsividade-helper-global.md` |
| 31 | Autenticação: 2FA por e-mail, recuperação de senha e perfil do usuário | **Completa (2026-07-06):** 31A — SMTP global SHZ + `AuthMailerService`; 31B — recuperação de senha por token e-mail + página de perfil; 31C — 2FA obrigatório por e-mail com bloqueio por tentativas e rate limit de reenvio. |
| 32 | Portal do Contribuinte para boletos e guias | Em implementação — portal público por tenant + configuração SHZ de tipos publicados + Fase 32B com lista de providers anti-bot configuráveis; tenant 13 inicia somente com Patronal selecionado e Sindical/SITCS oculto |
| 15M | Mensagens amigáveis para erros bancários BB/Sicoob | Entregue |
| 15N | Fundação Bolepix BB/Sicoob | Entregue |
| 15O | Conciliação automática por extrato bancário | Entregue |
| 15P | Painel SHZ de gerenciamento de providers bancários | Entregue |

## Próxima Ordem Sugerida

1. Continuar a Arquitetura Modular Progressiva (Fase 28): encerrar os cortes de controllers grandes, ampliar smoke tests e manter rotas públicas estáveis.
2. Habilitar e monitorar o **Portal do Contribuinte** (Fase 32) em produção para o tenant 13; avaliar feedback antes de expandir para outros tenants.
3. Executar próximos milestones de LGPD: inventário de dados, retenção, fluxo de titulares, validação jurídica por sindicato e ligação com portais públicos.
4. Planejar SHZ Master — Servidor e Observabilidade: saúde PHP-FPM/Apache/MySQL, filas, workers, armazenamento, logs técnicos e alertas internos.
5. Planejar SHZ Master — Licenças, Trials e Planos: regras comerciais, vencimento, limites contratados, trial, bloqueios, upgrade e histórico de alterações.
6. Implementar solicitações de alteração cadastral via portal externo.
7. Avaliar, após homologação real com o sistema de certificados, se ainda é necessário criar `/api/integrations/certificates/changes` genérico multi-entidade; os endpoints por entidade, detalhe pontual, paginação e rate limit já estão entregues.
8. Mapear lacunas de log/entrypoints físicos: endpoints registrados no router que ainda podem retornar 404 direto do Apache sem passar por `Logger::write()`.

## Entregas Incrementais Recentes

- 2026-08-03: **Homologação Sicoob API em produção** — boletos gerados, registrados, pagos e conciliados sem erros em ambiente real; Fase 15 considerada encerrada operacionalmente.
- 2026-08-03: **Homologação Caixa SITCS em produção** — Guias CNAB240 (remessa, retorno D+1/Banco de Guias) operando com convênio e conta definitivos do tenant 13; Fase 29 encerrada.
- 2026-08-03: Porte PREF para tenant 13 — novo porte "Autônomos, Feirantes e Vendedores Ambulantes (Prefeitura)" com taxas históricas 2010–2026 inseridas em `contribution_rates`; vinculado ao tipo Patronal (`fixed_by_size`). Segmento não existia no SCVA com boletos reais — operacionalização exige atribuição manual pelo sindicato.
- 2026-08-03: Melhorias no lookup CNPJ em Novo Contribuinte — hint de situação cadastral (ativa/inativa) com cor; auto-seleção de Regime Simples Nacional; resolução correta de MEI vs ME (flag `opcao_pelo_mei` passado ao resolver PHP); Porte/Simples/MEI exibidos no modal de consulta; filtro de boletos aceita CNPJ sem máscara.
- 2026-08-03: Relatório Mês a Mês — resumo do relatório substituído por tabela Mês / Valor recebido + Total Geral, tanto na tela quanto na impressão; KPI tiles agregados ocultados nesse modo.
- 2026-08-03: Listagem de Contribuintes agrupada por município — tela e impressão seguem o mesmo padrão de Escritórios: linhas de cabeçalho de grupo por cidade, ordenação cidade → razao_social, coluna sort desabilitada; modo "cancelados" não afetado.
- 2026-07-27: Balanço de Arrecadação — nova aba em Arrecadação para comparar dois exercícios, com blocos de até o vencimento, recuperados, total geral, comparativo ano a ano e recuperados mês a mês; campos REPIS permanecem manuais por serem externos ao SindG.
- 2026-07-20: Elegibilidade Bancária e Geração Segura — validação local antes de gerar boletos Sicoob API e Guias Caixa SITCS; geração Sicoob passa por job assíncrono; geração/remessa SITCS separa válidos e inválidos antes de criar arquivos.
- 2026-07-08: Caixa SITCS ajustada contra remessa real SCVA — convênio `0099096`, código sindical `02447-2`, modalidade `00`, Nosso Número zerado e aceite `A`; próxima remessa operacional tenant 13 alinhada ao contador do SM-EDI.
- 2026-07-06: Fase 31 — autenticação concluída com SMTP global SHZ, recuperação de senha, perfil do usuário e 2FA obrigatório por e-mail.
- 2026-06-30: Boletos reestruturado para separar **Guias Caixa**; CNAB genérico saiu do fluxo operacional e SITCS ganhou aba própria para remessa, LOG de pré-crítica, retorno D+1/Banco de Guias e conciliação.
- 2026-06-26: Fase 29 — Caixa 104 passa a ter trilha operacional de Guias SITCS CNAB240 para Contribuição Sindical Urbana; contas Caixa ganham seção “Guias SITCS”; `ProviderFactory::forCnab()` roteia Caixa para `CaixaSitcsCnabProvider` apenas quando habilitada; remessas usam layout SITCS (`101`/`060`) com segmentos P/Q e Y-53 condicional; LOG de pré-crítica SITCS pode ser importado sem baixar pagamento; retorno D+1/banco de guias segue pelo importador CNAB.
- 2026-06-25: Fase 30 — Helper global de responsividade: `.sindg-filter-grid` (CSS Grid `auto-fit`/`minmax`) substitui grids de filtro duplicados em escritórios, CCT, mala direta, arrecadação, boletos, contribuintes e relatórios; corrigiu overflow real de colunas Bootstrap em escritórios (15/12) e contribuintes (22/12) em tablet; sidebar passa a colapsar em `navbar-expand-md` (768px, igual ao topbar); gráficos do dashboard ganham altura responsiva via `responsive` nativo do ApexCharts.
- 2026-06-25: CCT/Tabelas de Valores — badges (`Em uso`, `Gaps`, `Incompleta`) passam a usar o padrão de tooltip do sistema (`data-bs-toggle="tooltip"`); alerta de lacunas/faixas sem teto ganhou botão "Dispensar" (escopado por tenant via `localStorage`), reaparecendo automaticamente se surgir um grupo novo não visto antes.
- 2026-06-19: Performance de listas — Contribuintes e Boletos passam a usar paginação server-side com metadados de total/páginas; busca de Contribuintes passa a ser feita no backend, evitando carregar milhares de registros no navegador em tenants grandes.
- 2026-06-19: Fase 28 iniciada — Arquitetura Modular Progressiva passa a ser prioridade; `public/index.php` deixa de instanciar todos os controllers antecipadamente e passa a carregar controllers sob demanda por rota, reduzindo risco entre módulos.
- 2026-06-19: Fase 28B — Fronteiras de módulos documentadas em `docs/architecture/module_boundaries.md`, com responsabilidades, dependências permitidas e checklist para novas features/refatorações.
- 2026-06-19: Fase 28C iniciada — listagem paginada, histórico de e-mails e consulta de candidatos para envio em lote extraídos para repositories (`BoletoListRepository` e `BoletoEmailRepository`), mantendo `/api/boletos`, `/api/boletos/email/history` e a prévia de envio em lote compatíveis.
- 2026-06-19: Fase 28C continuada — configurações de e-mail de boleto e SMTP foram centralizadas em repositories (`BoletoEmailRepository` e `TenantSmtpRepository`), reaproveitando a mesma leitura por Boletos e Mala Direta sem alterar rotas ou telas.
- 2026-06-19: Fase 28C continuada — resolução de destinatários e prévia de envio em lote de boletos extraídas para `BoletoEmailRecipientService`; envio real permanece intacto para evitar regressão em SMTP, logs e auditoria.
- 2026-06-22: Fase 28C continuada — dados auxiliares de `/api/boletos/form-data` extraídos para `BoletoFormDataRepository`, reduzindo consultas diretas no controller e mantendo o contrato dos selects.
- 2026-06-22: Fase 28C continuada — consultas de leitura de boleto e segunda via extraídas para `BoletoLookupRepository`; cálculo, auditoria e renderização seguem no controller por segurança.
- 2026-06-22: Fase 28C continuada — consultas de elegibilidade e diagnóstico de geração extraídas para `BoletoGenerationRepository`, mantendo `/api/boletos/generation-diagnostics` estável.
- 2026-06-22: Fase 28C continuada — criação local transacional de lote/boletos extraída para `BoletoGenerationService`; pós-registro bancário API continua no controller por segurança operacional.
- 2026-06-22: Fase 28C continuada — pós-registro bancário API de boletos extraído para `BoletoBankRegistrationService`, preservando contadores `api_registered/api_attempted/api_errors`.
- 2026-06-22: Fase 28C continuada — criado smoke test `tasks/test_boleto_generation_services.php` para validar consultas de geração, geração local sem itens, pós-registro bancário sem itens, credencial incompatível não retentável e indisponibilidade controlada de API Sicoob com retry transacional; evidência em `docs/test/2026-06-22_boleto-generation-services-run1.md`.
- 2026-06-22: Fase 28C continuada — envio real de boletos por e-mail extraído para `BoletoEmailSendService` (individual, lote e lote consolidado por escritório); smoke test `tasks/test_boleto_email_send_service.php` valida falha SMTP amigável com rollback de log.
- 2026-06-22: Fase 28C continuada — Mala Direta avançou no mesmo padrão modular: destinatários/filtros/opções foram extraídos para `MailingRecipientRepository` e templates de e-mail para `MailingEmailTemplateRepository`, com smoke tests transacionais dedicados.
- 2026-06-22: Fase 28C continuada — prévia e criação de campanhas digitais da Mala Direta extraídas para `MailingCampaignService`, cobrindo resolução de destinatários, agrupamento por escritório, opt-out, renderização de variáveis, fila e logs; smoke test transacional validou criação e bloqueio de duplicidade.
- 2026-06-22: Fase 28C continuada — listagem de campanhas e consulta de fila da Mala Direta extraídas para `MailingCampaignRepository`, mantendo e-mails mascarados e com smoke test transacional dedicado.
- 2026-06-22: Fase 28C continuada — modelos de etiqueta da Mala Direta extraídos para `MailingLabelTemplateRepository`; criação, edição, inativação e seleção para impressão validadas com smoke test transacional.
- 2026-06-22: Fase 28C continuada — renderização HTML imprimível das etiquetas extraída para `MailingLabelHtmlRenderer`, com smoke test sem banco validando remetente, destinatário, contexto e pendências de endereço.
- 2026-06-22: Fase 28C continuada — opt-out público da Mala Direta extraído para `MailingOptOutService` e `MailingOptOutPageRenderer`; smoke transacional validou hash/máscara de e-mail e mudança da fila para `opted_out`.
- 2026-06-22: Fase 28C continuada — iniciado corte em CSV: presets de exportação extraídos para `CsvExportPresetRepository`; smoke transacional validou CRUD lógico e corrigiu placeholder PDO repetido que podia gerar `HY093`.
- 2026-06-22: Fase 28C continuada — exportação CSV de contribuintes/escritórios em formatos básico, completo, legado e certificados, cadastros base, vínculos de contribuição, tipos de contribuição e CCT/tabelas extraída para `CsvExportRepository`; smoke somente leitura validou cabeçalhos/filtro de status e corrigiu warning em `regimes.code`.
- 2026-06-22: Fase 28C continuada — parsing da importação CSV extraído para `CsvImportParser` e catálogo de tipos/templates/aliases extraído para `CsvImportCatalog`; smoke sem banco validou delimitadores `;`/`,`, campos entre aspas, aliases legados, templates e mapeamento de linhas.
- 2026-06-22: Fase 28C continuada — importação CSV de cadastros base (`cidades`, `cnaes`, `regimes`, `portes`) extraída para `CsvMasterDataImportService`; smoke transacional com rollback validou criação, rejeição e update detectado na mesma transação.
- 2026-06-22: Fase 28C continuada — importação CSV de vínculos de contribuição, tipos de contribuição e CCT/tabelas extraída para `CsvContributionImportService`; smoke transacional com rollback validou upsert, rejeições e CCT, e corrigiu validação de tipo sem conta bancária.
- 2026-06-22: Fase 28C continuada — importação CSV de escritórios extraída para `CsvAccountantImportService`; smoke transacional com rollback validou criação, rejeição, saneamento leve de documento, update e upsert de contato principal.
- 2026-06-22: Fase 28C continuada — importação CSV de contribuintes extraída para `CsvCompanyImportService`; smoke transacional com rollback validou duplicidade, saneamento, lookups de cadastros base/escritório, criação, update e vínculo de contribuição.
- 2026-06-22: Fase 28C continuada — batch temporário de preview/apply CSV extraído para `CsvImportBatchService` e seleção de colunas de exportação extraída para `CsvExportColumnSelectionService`; smokes sem banco validaram token/resumo e filtragem de colunas.
- 2026-06-22: Fase 28C continuada — auditoria tenant-scoped extraída de `TenantModuleController` para `TenantAuditRepository`; smoke transacional validou paginação, filtros, exportRows, labels e mascaramento, corrigindo placeholder repetido no filtro livre.
- 2026-06-22: Fase 28C continuada — CRUD legado de CNAEs extraído de `TenantModuleController` para `TenantCnaeRepository`; smoke transacional validou criação, listagem, atualização, status normalizado e isolamento por tenant.
- 2026-06-22: Fase 28C continuada — leitura e persistência do Perfil do Sindicato extraídas de `TenantModuleController` para `TenantSettingsRepository`; smoke transacional validou snapshot, update institucional, logo e bloqueio de slot inválido.
- 2026-06-23: Fase 28C continuada — textos/templates de boleto do tenant extraídos de `TenantModuleController` para `TenantBoletoTemplateRepository`; smoke transacional validou catálogo, fallback `legacy_a4`, upsert geral, textos por tipo e transação externa.
- 2026-06-23: Fase 28C continuada — configuração SMTP do tenant consolidada em `TenantSmtpRepository`; smoke transacional validou form-data sem senha, snapshot mascarado, limites, status de teste e corrigiu reset ao alterar host/porta/usuário.
- 2026-06-23: Fase 28C continuada — preferências de e-mail de boleto e Mala Direta extraídas para repositories (`BoletoEmailRepository` e `TenantMailingSettingsRepository`); smoke transacional validou políticas de destinatário, seleção de e-mails e cópia ao contribuinte.
- 2026-06-23: Fase 28C continuada — `TenantModuleController` ficou sem consultas SQL diretas, mantendo camada HTTP/permissões/validações e delegando persistência para repositories.
- 2026-06-23: Fase 28C continuada — `MasterDataController` ficou sem consultas SQL diretas; cidades, CNAEs, regimes, portes e helpers genéricos whitelistados foram extraídos para `MasterDataRepository`, com smoke transacional cobrindo isolamento por tenant e rollback.
- 2026-06-23: Fase 28C continuada — iniciado corte em `ShzAdminController`; `provider_settings` foi extraído para `ShzProviderSettingsRepository`, com smoke transacional validando update, certificado de parceria e sanitização da listagem.
- 2026-06-23: Fase 28C continuada — logos bancárias globais e templates globais de boleto foram extraídos para `ShzVisualCatalogRepository`, com smoke transacional validando upserts e template padrão.
- 2026-06-23: Fase 28C continuada — administração SHZ de LGPD global/exceções por tenant extraída para `ShzPrivacyNoticeRepository`, com smoke transacional validando upsert global, exceção e restauração.
- 2026-06-23: Fase 28C continuada — cards e série de crescimento do dashboard SHZ extraídos para `ShzDashboardRepository`, com smoke somente leitura validando chaves e série de 6 pontos.
- 2026-06-23: Política de soft delete por domínio — `accountants` passa a usar `deleted_at` como entidade operacional; cadastros base/CCT passam a inativar por `status=0`; CSV restaura contribuintes/escritórios arquivados quando reencontrados por código/documento; API de certificados emite arquivados como `status=0` no feed incremental.
  - Pendência mapeada: `holidays` ainda não possui coluna `status`; feriados municipais manuais continuam como exceção de exclusão física até uma migration específica de inativação de feriados.
- 2026-06-11: Caixa SIGCB — `CaixaSigcbProvider` implementado (INCLUI/CONSULTA/BAIXA/ALTERA via SOAP/XML); front-end de configuração atualizado para ambiente `testing` e labels Caixa-específicos; documentação completa em `docs/test/` e `docs/roadmap/caixa-sigcb-soap-cnab.md`.
- 2026-06-12: Caixa SIGCB hardening — migration 077 adiciona `environment=testing` e amplia `pix_location_id`; provider Caixa passa a usar certificado cadastrado quando houver, bloqueia pagador sem CPF/CNPJ válido, preserva URL QR Code sem truncamento e traduz erros SIBAR/SIGCB com código bancário estruturado.
- 2026-06-15: Padrões de segurança Sicoob registrados — modelo atual por Client ID + certificado digital A1 do cooperado; SHZ Master passa a suportar certificado de parceria por provider com fallback para certificado do tenant, enquanto a parceria formal Sicoob segue dependente de homologação/liberação bancária.
- 2026-06-15: LGPD pública por tenant entregue — `/privacidade/?tenant={subdominio}` funciona como fallback estável e `/privacidade/{subdominio}/` fica pronta no Router para quando o rewrite do Apache estiver ativo; SHZ Master possui tela “LGPD Global” para modelo global e exceções por sindicato.
- 2026-06-16: Importação CSV evoluída para modelos completos, modo saneamento, formato legado de contribuintes, exportação com seleção de colunas e presets por tenant; compatibilidade específica com o sistema legado de certificados registrada como fase futura.
- 2026-06-17: CSV e certificados externos — `companies.external_code` e `accountants.external_code` passam a preservar códigos legados; novos contribuintes/escritórios criados no SindG recebem o próximo código externo numérico disponível do tenant, mantendo contrato exportável para o futuro sistema de certificados.
- 2026-06-17: Estratégia de certificados definida — não alterar o sistema externo nesta etapa; SindG será fonte de dados via CSV compatível e, em fase futura, API consultiva versionada para contribuintes, escritórios e elegibilidade REPIS.
- 2026-06-17: Importação CSV ganhou aliases operacionais `contribuintes_certificados` e `escritorios_certificados`, com opções visíveis na UI e presets sugeridos para exportação ao sistema externo de certificados.
- 2026-06-17: Fase 21B documentada — API consultiva SindG para sistema externo de certificados, com token técnico, endpoints read-only, auditoria e primeira entrega sugerida em REPIS/adimplência.
- 2026-06-17: Fase 21B Milestone 1/2 entregue — SHZ Master gera/rotaciona/revoga tokens técnicos por tenant; endpoint `GET /api/integrations/certificates/repis/eligibility` consulta elegibilidade REPIS/adimplência por `external_code` ou documento, com auditoria em `integration_api_logs`.
- 2026-06-17: Fase 21C entregue — rate limit padrão de 30 req/60s por token, agora configurável pela SHZ Master, fecha a lacuna de enumeração da 21B; novos endpoints `GET /api/integrations/certificates/companies/changes` e `.../accountants/changes` permitem sincronização incremental por `updated_since` com paginação por cursor; endpoints pontuais `GET /api/integrations/certificates/companies` e `.../accountants` consultam por `external_code` ou documento; elegibilidade REPIS gera/reaproveita link público apenas para boletos pendentes; a API técnica ganhou anotação OpenAPI completa na Fase 25, com `SecurityScheme` Bearer dedicado (`certificateBearerToken`).
- 2026-06-11: Guard de permissões do Modo Suporte para garantir que `super_admin` enxergue botões novos ligados a permissões tenant recém-criadas.
- 2026-06-11: Envio de boletos por e-mail com consolidação opcional por escritório, mantendo link público e log individual por boleto.
- 2026-06-10: Corrigido entrypoint físico de upload de logo institucional e registrada pendência de mapear rotas que escapam do log por 404 do Apache.
- 2026-06-09: Dashboard de governança com filtros por período, contribuintes pagantes e drilldowns.
- 2026-06-09: Boletos por escritório, exercícios CCT elegíveis e bloqueio de geração sem CCT ativa.
- 2026-06-09: Auditoria do tenant ativada com filtros, detalhes de snapshots e exportação CSV.
- 2026-06-09: Diagnóstico de geração de boletos para identificar contribuintes associados ao tipo/exercício que estão com boleto, sem boleto ou sem valor CCT aplicável.
- 2026-06-09: Arrecadação com governança por carteiras, filtros por escritório/contribuinte/cidade, KPIs complementares e abas por escritório/cidade.
- 2026-07-29: Fase 32 iniciada — Portal Público de Boletos por Tenant com configuração SHZ Master, publicação por Tipo de Contribuição, captcha simples local, rate limit público e separação Boleto vs Guia Caixa por `bank_registration_method`.
- 2026-07-29: Fase 32B — anti-bot configurável no SHZ Master com opções internas (`Nenhum`, `Captcha simples`) e lista de providers externos (`reCAPTCHA Enterprise`, `Cloudflare Turnstile`) com credenciais próprias; override por tenant na aba **Portal Público**, link copiável/acionável em Institucional e LGPD pública mantida oculta por configuração.
- 2026-07-30: Preferências de Exibição por tenant — SHZ Master ganhou aba **Exibição** no detalhe do sindicato; primeira preferência controla se a Central de Relatórios mostra KPIs gerais, mantendo filtros, impressão, exportação e resumo específico de pagamentos intactos.

## Itens Detalhados

- [Validação de gaps entre faixas CCT](validacao-gaps-faixas-cct.md)
- [Segunda via e impressão de boletos atualizados](segunda-via-boletos-atualizados.md)
- [Template de boleto por tenant](template-boleto-tenant.md)
- [CNAB, remessa, retorno e conciliação bancária](cnab-remessa-retorno-bancario.md)
- [Caixa SIGCB SOAP/XML e CNAB 240](caixa-sigcb-soap-cnab.md)
- [Caixa SITCS — Guias CNAB240](../features/2026-06-26_caixa-sitcs-guias-cnab240.md)
- [Atenção: Homologação Bancária e Produção](atencao-homologacao-bancaria-producao.md)
- [Atenção: Rotas amigáveis, `.htaccess` e 404 personalizado](atencao-rotas-amigaveis-apache.md)
- [Extrato Bancário BB/Sicoob](extrato-bancario-bb-sicoob.md)
- [Relatórios financeiros e cadastrais](relatorios-financeiros-cadastrais.md)
- [Engine de Comunicação — Mala Direta](engine-mala-direta.md)
- [Envio de boletos por e-mail](envio-boletos-email.md)
- [Importação e exportação CSV](importacao-csv-saneamento.md)
- [Migração de dados legados](migracao-dados-legados.md)
- [Solicitações de alteração cadastral — via integração externa](solicitacoes-alteracao-cadastral.md)
- [Histórico de certificados externos](historico-certificados-externo.md)
- [Integração SindG -> Sistema de Certificados](integracao-sindg-certificados.md)
- [Fase 21B: API Consultiva para Sistema de Certificados](api-consultiva-certificados.md)
- [Consulta fiscal avançada: IE e NIRE](consulta-fiscal-ie-nire.md)
- [Logger por canal/módulo](logger-canais-modulos.md)
- [Renomeação física de `companies` para `contribuintes`](renomeacao-fisica-companies-contribuintes.md)
- [Proteção e versionamento de tabelas CCT usadas](protecao-versionamento-tabelas-cct.md)
- [Calendário global lateral](calendario-global-lateral.md)
- [Impressão de cheques do legado](impressao-cheques-legado.md)
- [LGPD, privacidade e dados sensíveis](lgpd-privacidade-dados-sensiveis.md)
- [Módulo de auditoria do tenant](modulo-auditoria-tenant.md)
- [Documentação da API — OpenAPI 3.x](documentacao-api-openapi.md)
- [Arquitetura Modular Progressiva](arquitetura-modular-progressiva.md)
- [Autenticação: 2FA por e-mail, recuperação de senha e perfil do usuário](autenticacao-2fa-recuperacao-senha-perfil.md)
- [Portal do Contribuinte para boletos e guias](portal-contribuinte-boletos-guias.md)
- [Helper global de responsividade](responsividade-helper-global.md)
- [Captação de empresas novas via Dados Abertos JUCESP](captacao-empresas-novas-jucesp.md)
- [Validação automática de CRC dos escritórios via JUCESP](validacao-crc-contadores-jucesp.md)

## Decisões Diferentes do Legado

- A regra legada de e-mail de escritório ganhar acesso automático foi removida.
- REPIS no SindG valida elegibilidade, mas não emite certificado.
- Certificados ficam como integração externa futura.
- IE e NIRE seguem manuais até existir fonte fiscal confiável.
- A tabela física `companies` permanece documentada como detalhe interno enquanto a linguagem de produto é Contribuintes.
