# Inventário de superfície para auditoria AppSec

> **Ambiente:** auditorias e correções são aplicadas no **sindGD (produção)**. Não usar este ambiente para pentest destrutivo ou limpeza de dados sem autorização. Ver [Ambiente operacional](../AMBIENTE-OPERACIONAL.md).

- Data do levantamento: 2026-08-13
- Fonte de verdade de rotas dinâmicas: `public/index.php`
- Roteador: `app/Core/Router.php`
- Document root observado: `public/`
- Estado inicial: nenhum endpoint ou tela foi auditado nesta etapa.
- Convenção: `[ ] Pendente`; `[x] Concluído`.

## Critérios do inventário

- Cada combinação de método HTTP e rota é um item de auditoria independente.
- Rotas com parâmetros, como `{id}`, representam uma família de URLs e serão auditadas como um item.
- Query strings não criam itens separados; fazem parte da entrada do endpoint correspondente.
- O roteador normaliza barras finais. A declaração duplicada `GET /api/boletos/email/history` foi consolidada no item canônico sem barra final.
- Arquivos `public/**/index.php` que apenas encaminham ao front controller não criam uma rota adicional.
- Assets, uploads e arquivos de documentação não renderizados como tela foram excluídos.
- Foram incluídas ações HTTP fora de `/api` (login, logout, impersonação e webhooks), pois integram a superfície de ataque do servidor.
- Foram encontradas três entradas físicas sem rota ativa no roteador: `/api/configuracoes`, `/app/contribution-types` e `/users`. Hoje elas chegam ao handler 404 e não entram na fila de auditoria como endpoint/tela funcional.
- Componentes frontend compartilhados sem rota própria foram inventariados separadamente, para que código reutilizado não fique sem uma unidade de auditoria.
- As views `views/pages/Dashboard.php` e `views/pages/contribuintes_duplicatas.php` não possuem referência ativa no código atual. Foram registradas como artefatos órfãos, mas não como telas funcionais na fila.

## Resumo

| Categoria | Quantidade | Concluídos | Pendentes |
| --- | ---: | ---: | ---: |
| Endpoints HTTP/API | 315 | 92 | 223 |
| Telas/rotas frontend registradas no roteador | 51 | 14 | 37 |
| Telas standalone/estáticas | 3 | 0 | 3 |
| Componentes frontend compartilhados | 18 | 0 | 18 |
| **Total** | **387** | **106** | **281** |

## Endpoints HTTP/API

### Ações HTTP fora do namespace `/api`

| Status | Método | Rota | Arquivo/controller | Registro da rota |
| --- | --- | --- | --- | --- |
| [x] Concluído | POST | `/auth/login` | `app/Controllers/AuthController.php::authenticate` | `public/index.php:277` |
| [x] Concluído | POST | `/logout` | `app/Controllers/AuthController.php::logout` | `public/index.php:281` |
| [x] Concluído | POST | `/auth/2fa/verificar` | `app/Controllers/AuthController.php::verify2fa` | `public/index.php:280` |
| [x] Concluído | POST | `/auth/2fa/reenviar` | `app/Controllers/AuthController.php::resend2fa` | `public/index.php:281` |
| [x] Concluído | POST | `/auth/senha/recuperar` | `app/Controllers/AuthController.php::requestReset` | `public/index.php:283` |
| [x] Concluído | POST | `/auth/senha/redefinir` | `app/Controllers/AuthController.php::doReset` | `public/index.php:285` |
| [x] Concluído | POST | `/admin/shz/impersonate` | `app/Controllers/ShzAdminController.php::impersonate` | `public/index.php:374` |
| [x] Concluído | POST | `/admin/shz/stop-impersonate` | `app/Controllers/ShzAdminController.php::stopImpersonating` | `public/index.php:375` |

### Perfil do usuário

| Status | Método | Rota | Arquivo/controller | Registro da rota |
| --- | --- | --- | --- | --- |
| [x] Concluído | POST | `/api/perfil` | `app/Controllers/UserController.php::updateOwnProfile` | `public/index.php:292` |
| [x] Concluído | POST | `/api/perfil/senha` | `app/Controllers/UserController.php::changeOwnPassword` | `public/index.php:288` |

### API pública

| Status | Método | Rota | Arquivo/controller | Registro da rota |
| --- | --- | --- | --- | --- |
| [ ] Pendente | POST | `/api/public/boletos/search` | `app/Controllers/PublicController.php::boletoPortalSearch` | `public/index.php:293` |

### Saúde da aplicação

| Status | Método | Rota | Arquivo/controller | Registro da rota |
| --- | --- | --- | --- | --- |
| [ ] Pendente | GET | `/api/health` | `public/index.php:295 (closure inline)` | `public/index.php:295` |

### Dashboard

| Status | Método | Rota | Arquivo/controller | Registro da rota |
| --- | --- | --- | --- | --- |
| [ ] Pendente | GET | `/api/dashboard/stats` | `app/Controllers/DashboardController.php::stats` | `public/index.php:306` |

### Integrações consultivas

| Status | Método | Rota | Arquivo/controller | Registro da rota |
| --- | --- | --- | --- | --- |
| [x] Concluído | GET | `/api/integrations/certificates/repis/eligibility` | `app/Controllers/CertificateIntegrationController.php::repisEligibility` | `public/index.php:312` |
| [x] Concluído | GET | `/api/integrations/certificates/companies/changes` | `app/Controllers/CertificateIntegrationController.php::companiesChanges` | `public/index.php:313` |
| [x] Concluído | GET | `/api/integrations/certificates/accountants/changes` | `app/Controllers/CertificateIntegrationController.php::accountantsChanges` | `public/index.php:314` |
| [x] Concluído | GET | `/api/integrations/certificates/companies` | `app/Controllers/CertificateIntegrationController.php::companiesDetail` | `public/index.php:315` |
| [x] Concluído | GET | `/api/integrations/certificates/accountants` | `app/Controllers/CertificateIntegrationController.php::accountantsDetail` | `public/index.php:316` |

> **Revalidação extraordinária encerrada (2026-08-28):** o controlador da integração e o registro de rotas foram modificados em 2026-08-27, depois das análises originais. `GET /api/integrations/certificates/companies/changes` foi revalidado, mantendo quatro achados anteriores e acrescentando `DADOS-125`. `GET /api/integrations/certificates/accountants/changes` também foi revalidado: a remoção do documento corrige parte de `DADOS-079`, mas `DADOS-079`, `DADOS-080` e riscos compartilhados permanecem ativos, sem novo ID. As marcações concluídas preservam a contagem única do inventário e não duplicam os endpoints.

### API administrativa SHZ (`/admin/shz/api`)

| Status | Método | Rota | Arquivo/controller | Registro da rota |
| --- | --- | --- | --- | --- |
| [ ] Pendente | GET | `/admin/shz/api/stats` | `app/Controllers/ShzAdminController.php::stats` | `public/index.php:315` |
| [ ] Pendente | GET | `/admin/shz/api/users` | `app/Controllers/UserController.php::masterList` | `public/index.php:316` |
| [x] Concluído | POST | `/admin/shz/api/users` | `app/Controllers/UserController.php::masterStore` | `public/index.php:317` |
| [ ] Pendente | PUT | `/admin/shz/api/users/{id}` | `app/Controllers/UserController.php::masterUpdate` | `public/index.php:318` |
| [ ] Pendente | PUT | `/admin/shz/api/users/update` | `app/Controllers/UserController.php::masterUpdate` | `public/index.php:319` |
| [ ] Pendente | PATCH | `/admin/shz/api/users/{id}/status` | `app/Controllers/UserController.php::masterToggleStatus` | `public/index.php:320` |
| [ ] Pendente | PATCH | `/admin/shz/api/users/status` | `app/Controllers/UserController.php::masterToggleStatus` | `public/index.php:321` |
| [ ] Pendente | POST | `/admin/shz/api/users/{id}/block` | `app/Controllers/UserController.php::masterBlock` | `public/index.php:322` |
| [ ] Pendente | POST | `/admin/shz/api/users/block` | `app/Controllers/UserController.php::masterBlock` | `public/index.php:323` |
| [x] Concluído | POST | `/admin/shz/api/users/{id}/reset-password` | `app/Controllers/UserController.php::masterResetPassword` | `public/index.php:324` |
| [x] Concluído | POST | `/admin/shz/api/users/reset-password` | `app/Controllers/UserController.php::masterResetPassword` | `public/index.php:325` |
| [ ] Pendente | GET | `/admin/shz/api/sindicatos` | `app/Controllers/ShzAdminController.php::sindicatosList` | `public/index.php:328` |
| [x] Concluído | POST | `/admin/shz/api/sindicatos` | `app/Controllers/ShzAdminController.php::sindicatosStore` | `public/index.php:329` |
| [ ] Pendente | GET | `/admin/shz/api/sindicato/{id}/geral` | `app/Controllers/ShzAdminController.php::sindicatoDetailsGeneral` | `public/index.php:332` |
| [ ] Pendente | GET | `/admin/shz/api/sindicato/geral` | `app/Controllers/ShzAdminController.php::sindicatoDetailsGeneral` | `public/index.php:333` |
| [ ] Pendente | PUT | `/admin/shz/api/sindicato/{id}/geral` | `app/Controllers/ShzAdminController.php::sindicatoSaveGeneral` | `public/index.php:334` |
| [ ] Pendente | PUT | `/admin/shz/api/sindicato/geral` | `app/Controllers/ShzAdminController.php::sindicatoSaveGeneral` | `public/index.php:335` |
| [ ] Pendente | GET | `/admin/shz/api/sindicato/{id}/usuarios` | `app/Controllers/ShzAdminController.php::sindicatoDetailsUsers` | `public/index.php:336` |
| [ ] Pendente | GET | `/admin/shz/api/sindicato/usuarios` | `app/Controllers/ShzAdminController.php::sindicatoDetailsUsers` | `public/index.php:337` |
| [x] Concluído | POST | `/admin/shz/api/sindicato/{id}/usuarios` | `app/Controllers/ShzAdminController.php::sindicatoCreateUser` | `public/index.php:338` |
| [x] Concluído | POST | `/admin/shz/api/sindicato/usuarios` | `app/Controllers/ShzAdminController.php::sindicatoCreateUser` | `public/index.php:339` |
| [ ] Pendente | PUT | `/admin/shz/api/sindicato/{id}/usuarios/{user_id}` | `app/Controllers/ShzAdminController.php::sindicatoUpdateUser` | `public/index.php:340` |
| [ ] Pendente | PUT | `/admin/shz/api/sindicato/usuario` | `app/Controllers/ShzAdminController.php::sindicatoUpdateUser` | `public/index.php:341` |
| [x] Concluído | POST | `/admin/shz/api/sindicato/{id}/usuarios/{user_id}/reset-password` | `app/Controllers/ShzAdminController.php::sindicatoResetUserPassword` | `public/index.php:342` |
| [x] Concluído | POST | `/admin/shz/api/sindicato/usuario/reset-password` | `app/Controllers/ShzAdminController.php::sindicatoResetUserPassword` | `public/index.php:343` |
| [ ] Pendente | GET | `/admin/shz/api/sindicato/{id}/usuarios/{user_id}/permissoes` | `app/Controllers/ShzAdminController.php::sindicatoUserPermissions` | `public/index.php:344` |
| [ ] Pendente | GET | `/admin/shz/api/sindicato/usuario/permissoes` | `app/Controllers/ShzAdminController.php::sindicatoUserPermissions` | `public/index.php:345` |
| [ ] Pendente | POST | `/admin/shz/api/sindicato/{id}/usuarios/{user_id}/permissoes` | `app/Controllers/ShzAdminController.php::sindicatoSaveUserPermissions` | `public/index.php:346` |
| [ ] Pendente | POST | `/admin/shz/api/sindicato/usuario/permissoes` | `app/Controllers/ShzAdminController.php::sindicatoSaveUserPermissions` | `public/index.php:347` |
| [ ] Pendente | GET | `/admin/shz/api/sindicato/{id}/limites-modulos` | `app/Controllers/ShzAdminController.php::sindicatoDetailsLimitsFeatures` | `public/index.php:348` |
| [ ] Pendente | GET | `/admin/shz/api/sindicato/limites-modulos` | `app/Controllers/ShzAdminController.php::sindicatoDetailsLimitsFeatures` | `public/index.php:349` |
| [ ] Pendente | POST | `/admin/shz/api/sindicato/{id}/limites-modulos` | `app/Controllers/ShzAdminController.php::sindicatoSaveLimitsFeatures` | `public/index.php:350` |
| [ ] Pendente | POST | `/admin/shz/api/sindicato/limites-modulos` | `app/Controllers/ShzAdminController.php::sindicatoSaveLimitsFeatures` | `public/index.php:351` |
| [ ] Pendente | GET | `/admin/shz/api/sindicato/{id}/auditoria` | `app/Controllers/ShzAdminController.php::sindicatoAudit` | `public/index.php:352` |
| [ ] Pendente | GET | `/admin/shz/api/sindicato/auditoria` | `app/Controllers/ShzAdminController.php::sindicatoAudit` | `public/index.php:353` |
| [ ] Pendente | POST | `/admin/shz/api/sindicato/{id}/quick-action` | `app/Controllers/ShzAdminController.php::sindicatoQuickAction` | `public/index.php:354` |
| [ ] Pendente | POST | `/admin/shz/api/sindicato/quick-action` | `app/Controllers/ShzAdminController.php::sindicatoQuickAction` | `public/index.php:355` |
| [x] Concluído | GET | `/admin/shz/api/sindicato/{tenant_id}/integration-tokens` | `app/Controllers/CertificateIntegrationController.php::tokensList` | `public/index.php:356` |
| [x] Concluído | GET | `/admin/shz/api/sindicato/integration-tokens` | `app/Controllers/CertificateIntegrationController.php::tokensList` | `public/index.php:357` |
| [x] Concluído | POST | `/admin/shz/api/sindicato/{tenant_id}/integration-tokens` | `app/Controllers/CertificateIntegrationController.php::tokensStore` | `public/index.php:358` |
| [x] Concluído | POST | `/admin/shz/api/sindicato/integration-tokens` | `app/Controllers/CertificateIntegrationController.php::tokensStore` | `public/index.php:359` |
| [x] Concluído | POST | `/admin/shz/api/sindicato/{tenant_id}/integration-tokens/{token_id}/revoke` | `app/Controllers/CertificateIntegrationController.php::tokensRevoke` | `public/index.php:360` |
| [x] Concluído | POST | `/admin/shz/api/sindicato/integration-tokens/revoke` | `app/Controllers/CertificateIntegrationController.php::tokensRevoke` | `public/index.php:361` |
| [x] Concluído | POST | `/admin/shz/api/sindicato/{tenant_id}/integration-tokens/{token_id}/rotate` | `app/Controllers/CertificateIntegrationController.php::tokensRotate` | `public/index.php:362` |
| [x] Concluído | POST | `/admin/shz/api/sindicato/integration-tokens/rotate` | `app/Controllers/CertificateIntegrationController.php::tokensRotate` | `public/index.php:363` |
| [x] Concluído | GET | `/admin/shz/api/sindicato/{tenant_id}/integration-logs` | `app/Controllers/CertificateIntegrationController.php::integrationLogsList` | `public/index.php:364` |
| [x] Concluído | GET | `/admin/shz/api/sindicato/integration-logs` | `app/Controllers/CertificateIntegrationController.php::integrationLogsList` | `public/index.php:365` |
| [ ] Pendente | GET | `/admin/shz/api/sindicato/{id}/public-boleto-portal` | `app/Controllers/ShzAdminController.php::sindicatoPublicBoletoPortal` | `public/index.php:366` |
| [ ] Pendente | GET | `/admin/shz/api/sindicato/public-boleto-portal` | `app/Controllers/ShzAdminController.php::sindicatoPublicBoletoPortal` | `public/index.php:367` |
| [ ] Pendente | POST | `/admin/shz/api/sindicato/{id}/public-boleto-portal` | `app/Controllers/ShzAdminController.php::sindicatoSavePublicBoletoPortal` | `public/index.php:368` |
| [ ] Pendente | POST | `/admin/shz/api/sindicato/public-boleto-portal` | `app/Controllers/ShzAdminController.php::sindicatoSavePublicBoletoPortal` | `public/index.php:369` |
| [ ] Pendente | GET | `/admin/shz/api/sindicato/{id}/ui-preferences` | `app/Controllers/ShzAdminController.php::sindicatoUiPreferences` | `public/index.php:370` |
| [ ] Pendente | GET | `/admin/shz/api/sindicato/ui-preferences` | `app/Controllers/ShzAdminController.php::sindicatoUiPreferences` | `public/index.php:371` |
| [ ] Pendente | POST | `/admin/shz/api/sindicato/{id}/ui-preferences` | `app/Controllers/ShzAdminController.php::sindicatoSaveUiPreferences` | `public/index.php:372` |
| [ ] Pendente | POST | `/admin/shz/api/sindicato/ui-preferences` | `app/Controllers/ShzAdminController.php::sindicatoSaveUiPreferences` | `public/index.php:373` |
| [ ] Pendente | GET | `/admin/shz/api/privacy-notices` | `app/Controllers/ShzAdminController.php::privacyNoticesList` | `public/index.php:377` |
| [ ] Pendente | POST | `/admin/shz/api/privacy-notices` | `app/Controllers/ShzAdminController.php::privacyNoticesSave` | `public/index.php:378` |
| [ ] Pendente | DELETE | `/admin/shz/api/privacy-notices` | `app/Controllers/ShzAdminController.php::privacyNoticesDelete` | `public/index.php:379` |
| [ ] Pendente | GET | `/admin/shz/api/security/antibot` | `app/Controllers/ShzAdminController.php::antiBotSettings` | `public/index.php:385` |
| [ ] Pendente | POST | `/admin/shz/api/security/antibot` | `app/Controllers/ShzAdminController.php::saveAntiBotSettings` | `public/index.php:386` |
| [ ] Pendente | GET | `/admin/shz/api/provider-settings` | `app/Controllers/ShzAdminController.php::providerSettingsList` | `public/index.php:388` |
| [ ] Pendente | POST | `/admin/shz/api/provider-settings` | `app/Controllers/ShzAdminController.php::providerSettingsUpdate` | `public/index.php:389` |
| [ ] Pendente | PUT | `/admin/shz/api/provider-settings` | `app/Controllers/ShzAdminController.php::providerSettingsUpdate` | `public/index.php:390` |
| [ ] Pendente | POST | `/admin/shz/api/provider-settings/certificate` | `app/Controllers/ShzAdminController.php::providerSettingsUploadCertificate` | `public/index.php:391` |
| [ ] Pendente | GET | `/admin/shz/api/bank-logos` | `app/Controllers/ShzAdminController.php::bankLogosList` | `public/index.php:392` |
| [ ] Pendente | PUT | `/admin/shz/api/bank-logos` | `app/Controllers/ShzAdminController.php::bankLogosUpdate` | `public/index.php:393` |
| [ ] Pendente | GET | `/admin/shz/api/boleto-templates` | `app/Controllers/ShzAdminController.php::boletoTemplatesList` | `public/index.php:394` |
| [ ] Pendente | PUT | `/admin/shz/api/boleto-templates` | `app/Controllers/ShzAdminController.php::boletoTemplatesUpdate` | `public/index.php:395` |

### Configuração global SHZ (`/api/admin`)

| Status | Método | Rota | Arquivo/controller | Registro da rota |
| --- | --- | --- | --- | --- |
| [ ] Pendente | GET | `/api/admin/shz/smtp` | `app/Controllers/ShzAdminController.php::getSmtp` | `public/index.php:381` |
| [ ] Pendente | POST | `/api/admin/shz/smtp` | `app/Controllers/ShzAdminController.php::saveSmtp` | `public/index.php:382` |
| [ ] Pendente | POST | `/api/admin/shz/smtp/test` | `app/Controllers/ShzAdminController.php::testSmtp` | `public/index.php:383` |

### Contribuintes

| Status | Método | Rota | Arquivo/controller | Registro da rota |
| --- | --- | --- | --- | --- |
| [x] Concluído | GET | `/api/contribuintes/duplicatas` | `app/Controllers/TenantModuleController.php::duplicatasDecisoes` | `public/index.php:407` |
| [x] Concluído | POST | `/api/contribuintes/duplicatas` | `app/Controllers/TenantModuleController.php::duplicatasDecisao` | `public/index.php:408` |
| [x] Concluído | POST | `/api/contribuintes/duplicatas/arquivar` | `app/Controllers/TenantModuleController.php::duplicatasArquivar` | `public/index.php:409` |
| [x] Concluído | GET | `/api/contribuintes` | `app/Controllers/CompanyController.php::list` | `public/index.php:444` |
| [x] Concluído | POST | `/api/contribuintes` | `app/Controllers/CompanyController.php::store` | `public/index.php:445` |
| [x] Concluído | PUT | `/api/contribuintes` | `app/Controllers/CompanyController.php::update` | `public/index.php:446` |
| [x] Concluído | PATCH | `/api/contribuintes/status` | `app/Controllers/CompanyController.php::toggleStatus` | `public/index.php:447` |
| [x] Concluído | DELETE | `/api/contribuintes` | `app/Controllers/CompanyController.php::destroy` | `public/index.php:448` |
| [x] Concluído | GET | `/api/contribuintes/form-data` | `app/Controllers/CompanyController.php::formData` | `public/index.php:449` |

### Usuários

| Status | Método | Rota | Arquivo/controller | Registro da rota |
| --- | --- | --- | --- | --- |
| [ ] Pendente | GET | `/api/users` | `app/Controllers/UserController.php::list` | `public/index.php:425` |
| [ ] Pendente | GET | `/api/users/usage` | `app/Controllers/UserController.php::usage` | `public/index.php:426` |
| [x] Concluído | POST | `/api/users` | `app/Controllers/UserController.php::store` | `public/index.php:427` |
| [ ] Pendente | PUT | `/api/users/{id}` | `app/Controllers/UserController.php::update` | `public/index.php:428` |
| [ ] Pendente | PUT | `/api/users` | `app/Controllers/UserController.php::update` | `public/index.php:429` |
| [ ] Pendente | PATCH | `/api/users/{id}/status` | `app/Controllers/UserController.php::toggleStatus` | `public/index.php:430` |
| [ ] Pendente | PATCH | `/api/users/status` | `app/Controllers/UserController.php::toggleStatus` | `public/index.php:431` |
| [ ] Pendente | POST | `/api/users/{id}/block` | `app/Controllers/UserController.php::block` | `public/index.php:432` |
| [ ] Pendente | POST | `/api/users/block` | `app/Controllers/UserController.php::block` | `public/index.php:433` |
| [x] Concluído | POST | `/api/users/{id}/reset-password` | `app/Controllers/UserController.php::resetPassword` | `public/index.php:434` |
| [x] Concluído | POST | `/api/users/reset-password` | `app/Controllers/UserController.php::resetPassword` | `public/index.php:435` |

### Tenants

| Status | Método | Rota | Arquivo/controller | Registro da rota |
| --- | --- | --- | --- | --- |
| [ ] Pendente | GET | `/api/tenants` | `app/Controllers/UserController.php::tenants` | `public/index.php:436` |

### Auditoria

| Status | Método | Rota | Arquivo/controller | Registro da rota |
| --- | --- | --- | --- | --- |
| [ ] Pendente | GET | `/api/audit` | `app/Controllers/TenantModuleController.php::auditList` | `public/index.php:437` |
| [ ] Pendente | GET | `/api/audit/export` | `app/Controllers/TenantModuleController.php::auditExport` | `public/index.php:438` |

### Escritórios

| Status | Método | Rota | Arquivo/controller | Registro da rota |
| --- | --- | --- | --- | --- |
| [x] Concluído | GET | `/api/escritorios` | `app/Controllers/EscritorioController.php::list` | `public/index.php:450` |
| [x] Concluído | POST | `/api/escritorios` | `app/Controllers/EscritorioController.php::store` | `public/index.php:451` |
| [x] Concluído | PUT | `/api/escritorios` | `app/Controllers/EscritorioController.php::update` | `public/index.php:452` |
| [x] Concluído | PATCH | `/api/escritorios/status` | `app/Controllers/EscritorioController.php::toggleStatus` | `public/index.php:453` |
| [x] Concluído | DELETE | `/api/escritorios` | `app/Controllers/EscritorioController.php::destroy` | `public/index.php:454` |
| [x] Concluído | GET | `/api/escritorios/active-companies` | `app/Controllers/EscritorioController.php::activeCompanies` | `public/index.php:455` |
| [x] Concluído | POST | `/api/escritorios/reassign-companies` | `app/Controllers/EscritorioController.php::reassignCompanies` | `public/index.php:456` |

### Regiões

| Status | Método | Rota | Arquivo/controller | Registro da rota |
| --- | --- | --- | --- | --- |
| [ ] Pendente | GET | `/api/regions` | `app/Controllers/TenantModuleController.php::regionsList` | `public/index.php:452` |

### CNAEs

| Status | Método | Rota | Arquivo/controller | Registro da rota |
| --- | --- | --- | --- | --- |
| [ ] Pendente | GET | `/api/cnaes` | `app/Controllers/TenantModuleController.php::cnaesList` | `public/index.php:453` |
| [ ] Pendente | POST | `/api/cnaes` | `app/Controllers/TenantModuleController.php::cnaesStore` | `public/index.php:454` |
| [ ] Pendente | PUT | `/api/cnaes` | `app/Controllers/TenantModuleController.php::cnaesUpdate` | `public/index.php:455` |

### Arrecadação

| Status | Método | Rota | Arquivo/controller | Registro da rota |
| --- | --- | --- | --- | --- |
| [ ] Pendente | GET | `/api/arrecadacao/stats` | `app/Controllers/ArrecadacaoController.php::stats` | `public/index.php:456` |
| [ ] Pendente | GET | `/api/arrecadacao/by-type` | `app/Controllers/ArrecadacaoController.php::byType` | `public/index.php:457` |
| [ ] Pendente | GET | `/api/arrecadacao/by-accountant` | `app/Controllers/ArrecadacaoController.php::byAccountant` | `public/index.php:458` |
| [ ] Pendente | GET | `/api/arrecadacao/by-city` | `app/Controllers/ArrecadacaoController.php::byCity` | `public/index.php:459` |
| [ ] Pendente | GET | `/api/arrecadacao/overdue` | `app/Controllers/ArrecadacaoController.php::overdue` | `public/index.php:460` |
| [ ] Pendente | GET | `/api/arrecadacao/batches` | `app/Controllers/ArrecadacaoController.php::batches` | `public/index.php:461` |
| [ ] Pendente | GET | `/api/arrecadacao/payments` | `app/Controllers/ArrecadacaoController.php::payments` | `public/index.php:462` |
| [ ] Pendente | GET | `/api/arrecadacao/export` | `app/Controllers/ArrecadacaoController.php::export` | `public/index.php:463` |
| [ ] Pendente | GET | `/api/arrecadacao/bank-statements/accounts` | `app/Controllers/ArrecadacaoController.php::bankStatementAccounts` | `public/index.php:464` |
| [ ] Pendente | GET | `/api/arrecadacao/bank-statements` | `app/Controllers/ArrecadacaoController.php::bankStatements` | `public/index.php:465` |
| [ ] Pendente | POST | `/api/arrecadacao/bank-statements/query` | `app/Controllers/ArrecadacaoController.php::bankStatementQuery` | `public/index.php:466` |
| [ ] Pendente | GET | `/api/arrecadacao/bank-statements/entries` | `app/Controllers/ArrecadacaoController.php::bankStatementEntries` | `public/index.php:467` |
| [ ] Pendente | GET | `/api/arrecadacao/bank-statements/export` | `app/Controllers/ArrecadacaoController.php::bankStatementExport` | `public/index.php:468` |
| [ ] Pendente | GET | `/api/arrecadacao/reconciliation/runs` | `app/Controllers/ArrecadacaoController.php::reconciliationRuns` | `public/index.php:469` |
| [ ] Pendente | POST | `/api/arrecadacao/reconciliation/run` | `app/Controllers/ArrecadacaoController.php::reconciliationRun` | `public/index.php:470` |
| [ ] Pendente | GET | `/api/arrecadacao/reconciliation/items` | `app/Controllers/ArrecadacaoController.php::reconciliationItems` | `public/index.php:471` |
| [ ] Pendente | GET | `/api/arrecadacao/reconciliation/candidates` | `app/Controllers/ArrecadacaoController.php::reconciliationCandidates` | `public/index.php:472` |
| [ ] Pendente | POST | `/api/arrecadacao/reconciliation/resolve` | `app/Controllers/ArrecadacaoController.php::reconciliationResolve` | `public/index.php:473` |
| [ ] Pendente | GET | `/api/arrecadacao/collection-balance` | `app/Controllers/ArrecadacaoController.php::collectionBalance` | `public/index.php:474` |

### Relatórios

| Status | Método | Rota | Arquivo/controller | Registro da rota |
| --- | --- | --- | --- | --- |
| [x] Concluído | GET | `/api/relatorios/form-data` | `app/Controllers/RelatoriosController.php::formData` | `public/index.php:481` |
| [ ] Pendente | GET | `/api/relatorios/financial` | `app/Controllers/RelatoriosController.php::financial` | `public/index.php:477` |
| [ ] Pendente | GET | `/api/relatorios/payments` | `app/Controllers/RelatoriosController.php::payments` | `public/index.php:478` |
| [ ] Pendente | GET | `/api/relatorios/open` | `app/Controllers/RelatoriosController.php::open` | `public/index.php:479` |
| [ ] Pendente | GET | `/api/relatorios/overdue` | `app/Controllers/RelatoriosController.php::overdue` | `public/index.php:480` |
| [ ] Pendente | GET | `/api/relatorios/by-dimension` | `app/Controllers/RelatoriosController.php::byDimension` | `public/index.php:481` |
| [ ] Pendente | GET | `/api/relatorios/company-summary` | `app/Controllers/RelatoriosController.php::companySummary` | `public/index.php:482` |
| [x] Concluído | GET | `/api/relatorios/contribuintes` | `app/Controllers/RelatoriosController.php::contribuintes` | `public/index.php:483` |
| [x] Concluído | GET | `/api/relatorios/escritorios` | `app/Controllers/RelatoriosController.php::escritorios` | `public/index.php:484` |
| [ ] Pendente | GET | `/api/relatorios/master-data` | `app/Controllers/RelatoriosController.php::masterData` | `public/index.php:485` |
| [x] Concluído | GET | `/api/relatorios/repis-protocols` | `app/Controllers/RelatoriosController.php::repisProtocols` | `public/index.php:491` |
| [x] Concluído | GET | `/api/relatorios/export` | `app/Controllers/RelatoriosController.php::export` | `public/index.php:487` |

### Mala direta e e-mail

| Status | Método | Rota | Arquivo/controller | Registro da rota |
| --- | --- | --- | --- | --- |
| [x] Concluído | GET | `/api/mailing/form-data` | `app/Controllers/MailingController.php::formData` | `public/index.php:499` |
| [x] Concluído | GET | `/api/mailing/recipients` | `app/Controllers/MailingController.php::recipients` | `public/index.php:500` |
| [x] Concluído | GET | `/api/mailing/export` | `app/Controllers/MailingController.php::export` | `public/index.php:501` |
| [x] Concluído | GET | `/api/mailing/templates` | `app/Controllers/MailingController.php::templates` | `public/index.php:502` |
| [x] Concluído | POST | `/api/mailing/templates` | `app/Controllers/MailingController.php::templateStore` | `public/index.php:503` |
| [x] Concluído | PUT | `/api/mailing/templates` | `app/Controllers/MailingController.php::templateUpdate` | `public/index.php:504` |
| [x] Concluído | DELETE | `/api/mailing/templates` | `app/Controllers/MailingController.php::templateDelete` | `public/index.php:505` |
| [x] Concluído | GET | `/api/mailing/email-templates` | `app/Controllers/MailingController.php::emailTemplates` | `public/index.php:506` |
| [x] Concluído | POST | `/api/mailing/email-templates` | `app/Controllers/MailingController.php::emailTemplateStore` | `public/index.php:507` |
| [x] Concluído | PUT | `/api/mailing/email-templates` | `app/Controllers/MailingController.php::emailTemplateUpdate` | `public/index.php:508` |
| [x] Concluído | DELETE | `/api/mailing/email-templates` | `app/Controllers/MailingController.php::emailTemplateDelete` | `public/index.php:509` |
| [x] Concluído | GET | `/api/mailing/campaigns` | `app/Controllers/MailingController.php::campaigns` | `public/index.php:510` |
| [x] Concluído | GET | `/api/mailing/campaigns/preview` | `app/Controllers/MailingController.php::campaignPreview` | `public/index.php:511` |
| [x] Concluído | POST | `/api/mailing/campaigns` | `app/Controllers/MailingController.php::campaignCreate` | `public/index.php:512` |
| [x] Concluído | GET | `/api/mailing/queue` | `app/Controllers/MailingController.php::queue` | `public/index.php:513` |
| [x] Concluído | DELETE | `/api/mailing/campaigns` | `app/Controllers/MailingController.php::campaignCancel` | `public/index.php:514` |
| [x] Concluído | POST | `/api/mailing/email-templates/preview` | `app/Controllers/MailingController.php::emailTemplatePreview` | `public/index.php:515` |
| [x] Concluído | POST | `/api/mailing/process` | `app/Controllers/MailingController.php::processEmailQueue` | `public/index.php:516` |

### Tipos de contribuição

| Status | Método | Rota | Arquivo/controller | Registro da rota |
| --- | --- | --- | --- | --- |
| [ ] Pendente | GET | `/api/contribution-types` | `app/Controllers/ContributionRulesController.php::typesList` | `public/index.php:506` |
| [ ] Pendente | POST | `/api/contribution-types` | `app/Controllers/ContributionRulesController.php::typesStore` | `public/index.php:507` |
| [ ] Pendente | PUT | `/api/contribution-types` | `app/Controllers/ContributionRulesController.php::typesUpdate` | `public/index.php:508` |
| [ ] Pendente | DELETE | `/api/contribution-types` | `app/Controllers/ContributionRulesController.php::typesDestroy` | `public/index.php:509` |
| [ ] Pendente | PATCH | `/api/contribution-types/status` | `app/Controllers/ContributionRulesController.php::typesToggleStatus` | `public/index.php:510` |
| [ ] Pendente | POST | `/api/contribution-types/apply-companies` | `app/Controllers/ContributionRulesController.php::typesApplyToCompanies` | `public/index.php:511` |
| [ ] Pendente | GET | `/api/contribution-types/form-data` | `app/Controllers/ContributionRulesController.php::typesFormData` | `public/index.php:512` |

### Tabelas de contribuição/CCT

| Status | Método | Rota | Arquivo/controller | Registro da rota |
| --- | --- | --- | --- | --- |
| [ ] Pendente | GET | `/api/contribution-rates` | `app/Controllers/ContributionRulesController.php::ratesList` | `public/index.php:513` |
| [ ] Pendente | POST | `/api/contribution-rates` | `app/Controllers/ContributionRulesController.php::ratesStore` | `public/index.php:514` |
| [ ] Pendente | PUT | `/api/contribution-rates` | `app/Controllers/ContributionRulesController.php::ratesUpdate` | `public/index.php:515` |
| [ ] Pendente | DELETE | `/api/contribution-rates` | `app/Controllers/ContributionRulesController.php::ratesDestroy` | `public/index.php:516` |
| [ ] Pendente | PATCH | `/api/contribution-rates/description` | `app/Controllers/ContributionRulesController.php::ratesDescriptionUpdate` | `public/index.php:517` |
| [ ] Pendente | PATCH | `/api/contribution-rates/status` | `app/Controllers/ContributionRulesController.php::ratesToggleStatus` | `public/index.php:518` |
| [ ] Pendente | GET | `/api/contribution-rates/form-data` | `app/Controllers/ContributionRulesController.php::ratesFormData` | `public/index.php:519` |

### Boletos

| Status | Método | Rota | Arquivo/controller | Registro da rota |
| --- | --- | --- | --- | --- |
| [ ] Pendente | GET | `/api/boletos` | `app/Controllers/BoletoController.php::list` | `public/index.php:520` |
| [ ] Pendente | POST | `/api/boletos/generate` | `app/Controllers/BoletoController.php::generate` | `public/index.php:521` |
| [ ] Pendente | GET | `/api/boletos/generation-diagnostics` | `app/Controllers/BoletoController.php::generationDiagnostics` | `public/index.php:522` |
| [ ] Pendente | GET | `/api/boletos/generation-jobs/status` | `app/Controllers/BoletoController.php::generationJobStatus` | `public/index.php:523` |
| [ ] Pendente | POST | `/api/boletos/generation-jobs/process` | `app/Controllers/BoletoController.php::processGenerationJob` | `public/index.php:524` |
| [ ] Pendente | GET | `/api/boletos/tools/print-list` | `app/Controllers/BoletoController.php::toolsPrintList` | `public/index.php:525` |
| [ ] Pendente | POST | `/api/boletos/tools/cancel-batch` | `app/Controllers/BoletoController.php::toolsCancelBatch` | `public/index.php:526` |
| [ ] Pendente | GET | `/api/boletos/payment-preview` | `app/Controllers/BoletoController.php::paymentPreview` | `public/index.php:527` |
| [ ] Pendente | PATCH | `/api/boletos/payment` | `app/Controllers/BoletoController.php::payment` | `public/index.php:528` |
| [ ] Pendente | PATCH | `/api/boletos/void` | `app/Controllers/BoletoController.php::voidPayment` | `public/index.php:529` |
| [ ] Pendente | PATCH | `/api/boletos/void/restore` | `app/Controllers/BoletoController.php::restoreVoidedPayment` | `public/index.php:530` |
| [ ] Pendente | PATCH | `/api/boletos/status` | `app/Controllers/BoletoController.php::status` | `public/index.php:531` |
| [ ] Pendente | PATCH | `/api/boletos/due-date` | `app/Controllers/BoletoController.php::updateDueDate` | `public/index.php:532` |
| [ ] Pendente | GET | `/api/boletos/second-copy` | `app/Controllers/BoletoController.php::secondCopy` | `public/index.php:533` |
| [ ] Pendente | GET | `/api/boletos/remittances` | `app/Controllers/BoletoController.php::remittances` | `public/index.php:534` |
| [ ] Pendente | GET | `/api/boletos/remittances/eligible` | `app/Controllers/BoletoController.php::remittanceEligible` | `public/index.php:535` |
| [ ] Pendente | POST | `/api/boletos/remittances/generate` | `app/Controllers/BoletoController.php::generateRemittance` | `public/index.php:536` |
| [ ] Pendente | GET | `/api/boletos/remittances/download` | `app/Controllers/BoletoController.php::downloadRemittance` | `public/index.php:537` |
| [ ] Pendente | GET | `/api/boletos/remittances/items` | `app/Controllers/BoletoController.php::remittanceItems` | `public/index.php:538` |
| [ ] Pendente | GET | `/api/boletos/remittances/export` | `app/Controllers/BoletoController.php::exportRemittanceItems` | `public/index.php:539` |
| [ ] Pendente | GET | `/api/boletos/instructions` | `app/Controllers/BoletoController.php::instructions` | `public/index.php:540` |
| [ ] Pendente | GET | `/api/boletos/instructions/eligible` | `app/Controllers/BoletoController.php::instructionEligible` | `public/index.php:541` |
| [ ] Pendente | POST | `/api/boletos/instructions/generate` | `app/Controllers/BoletoController.php::generateInstruction` | `public/index.php:542` |
| [ ] Pendente | GET | `/api/boletos/instructions/download` | `app/Controllers/BoletoController.php::downloadInstruction` | `public/index.php:543` |
| [ ] Pendente | GET | `/api/boletos/returns` | `app/Controllers/BoletoController.php::returns` | `public/index.php:544` |
| [ ] Pendente | GET | `/api/boletos/returns/items` | `app/Controllers/BoletoController.php::returnItems` | `public/index.php:545` |
| [ ] Pendente | GET | `/api/boletos/returns/divergences` | `app/Controllers/BoletoController.php::returnDivergences` | `public/index.php:546` |
| [ ] Pendente | GET | `/api/boletos/returns/candidates` | `app/Controllers/BoletoController.php::returnCandidates` | `public/index.php:547` |
| [ ] Pendente | POST | `/api/boletos/returns/upload` | `app/Controllers/BoletoController.php::uploadReturn` | `public/index.php:548` |
| [ ] Pendente | POST | `/api/boletos/returns/sitcs-log` | `app/Controllers/BoletoController.php::uploadSitcsLog` | `public/index.php:549` |
| [ ] Pendente | POST | `/api/boletos/returns/reconcile` | `app/Controllers/BoletoController.php::reconcileReturnItem` | `public/index.php:550` |
| [ ] Pendente | POST | `/api/boletos/email` | `app/Controllers/BoletoController.php::sendEmail` | `public/index.php:551` |
| [ ] Pendente | GET | `/api/boletos/email/batch` | `app/Controllers/BoletoController.php::countEmailBatch` | `public/index.php:552` |
| [ ] Pendente | POST | `/api/boletos/email/batch` | `app/Controllers/BoletoController.php::sendEmailBatch` | `public/index.php:553` |
| [ ] Pendente | GET | `/api/boletos/email/history` | `app/Controllers/BoletoController.php::emailHistory` | `public/index.php:554` |
| [ ] Pendente | GET | `/api/boletos/form-data` | `app/Controllers/BoletoController.php::formData` | `public/index.php:556` |
| [ ] Pendente | GET | `/api/boletos/retry-queue/pending` | `app/Controllers/BoletoController.php::retryQueuePending` | `public/index.php:596` |
| [ ] Pendente | POST | `/api/boletos/retry-queue/process` | `app/Controllers/BoletoController.php::processApiRetryQueue` | `public/index.php:597` |
| [ ] Pendente | POST | `/api/boletos/sync-bank-status` | `app/Controllers/BoletoController.php::syncBankStatus` | `public/index.php:598` |
| [ ] Pendente | POST | `/api/boletos/poll-payments` | `app/Controllers/BoletoController.php::pollPayments` | `public/index.php:599` |

### REPIS

| Status | Método | Rota | Arquivo/controller | Registro da rota |
| --- | --- | --- | --- | --- |
| [x] Concluído | GET | `/api/repis` | `app/Controllers/RepisController.php::list` | `public/index.php:572` |
| [x] Concluído | GET | `/api/repis/form-data` | `app/Controllers/RepisController.php::formData` | `public/index.php:573` |
| [x] Concluído | POST | `/api/repis/validate` | `app/Controllers/RepisController.php::validate` | `public/index.php:574` |
| [x] Concluído | POST | `/api/repis/validate-batch` | `app/Controllers/RepisController.php::validateBatch` | `public/index.php:575` |
| [x] Concluído | POST | `/api/repis/override` | `app/Controllers/RepisController.php::override` | `public/index.php:576` |
| [x] Concluído | POST | `/api/repis/settings` | `app/Controllers/RepisController.php::settingsSave` | `public/index.php:577` |
| [x] Concluído | GET | `/api/repis/companies` | `app/Controllers/RepisController.php::companySearch` | `public/index.php:578` |
| [x] Concluído | GET | `/api/repis/protocols` | `app/Controllers/RepisController.php::listProtocols` | `public/index.php:579` |
| [x] Concluído | POST | `/api/repis/protocols` | `app/Controllers/RepisController.php::createProtocol` | `public/index.php:580` |
| [x] Concluído | PATCH | `/api/repis/protocols` | `app/Controllers/RepisController.php::updateProtocol` | `public/index.php:581` |
| [x] Concluído | DELETE | `/api/repis/protocols` | `app/Controllers/RepisController.php::deleteProtocol` | `public/index.php:582` |
| [x] Concluído | GET | `/api/repis/sindg-balance` | `app/Controllers/RepisController.php::sindgBalance` | `public/index.php:583` |

### Calculadora

| Status | Método | Rota | Arquivo/controller | Registro da rota |
| --- | --- | --- | --- | --- |
| [ ] Pendente | GET | `/api/calculator` | `app/Controllers/TenantModuleController.php::calculatorData` | `public/index.php:571` |

### Configurações do tenant

| Status | Método | Rota | Arquivo/controller | Registro da rota |
| --- | --- | --- | --- | --- |
| [ ] Pendente | GET | `/api/settings` | `app/Controllers/TenantModuleController.php::settingsData` | `public/index.php:572` |
| [ ] Pendente | POST | `/api/settings/profile` | `app/Controllers/TenantModuleController.php::profileSave` | `public/index.php:573` |
| [ ] Pendente | POST | `/api/settings/profile-logo` | `app/Controllers/TenantModuleController.php::profileLogoUpload` | `public/index.php:574` |
| [ ] Pendente | POST | `/api/settings/public-portal` | `app/Controllers/TenantModuleController.php::publicPortalSettingsSave` | `public/index.php:575` |
| [ ] Pendente | GET | `/api/settings/boleto-template` | `app/Controllers/TenantModuleController.php::boletoTemplateData` | `public/index.php:576` |
| [ ] Pendente | POST | `/api/settings/boleto-template` | `app/Controllers/TenantModuleController.php::boletoTemplateSave` | `public/index.php:577` |
| [ ] Pendente | GET | `/api/settings/boleto-email` | `app/Controllers/TenantModuleController.php::boletoEmailSettingsData` | `public/index.php:578` |
| [ ] Pendente | POST | `/api/settings/boleto-email` | `app/Controllers/TenantModuleController.php::boletoEmailSettingsSave` | `public/index.php:579` |
| [ ] Pendente | GET | `/api/settings/mailing` | `app/Controllers/TenantModuleController.php::mailingSettingsData` | `public/index.php:580` |
| [ ] Pendente | POST | `/api/settings/mailing` | `app/Controllers/TenantModuleController.php::mailingSettingsSave` | `public/index.php:581` |
| [ ] Pendente | GET | `/api/settings/operator-permissions` | `app/Controllers/TenantModuleController.php::operatorPermissionsData` | `public/index.php:582` |
| [ ] Pendente | POST | `/api/settings/operator-permissions` | `app/Controllers/TenantModuleController.php::operatorPermissionsSave` | `public/index.php:583` |
| [ ] Pendente | GET | `/api/settings/smtp` | `app/Controllers/TenantModuleController.php::smtpSettingsData` | `public/index.php:584` |
| [ ] Pendente | POST | `/api/settings/smtp` | `app/Controllers/TenantModuleController.php::smtpSettingsSave` | `public/index.php:585` |
| [ ] Pendente | POST | `/api/settings/smtp/test` | `app/Controllers/TenantModuleController.php::smtpSettingsTest` | `public/index.php:586` |

### Configurações bancárias

| Status | Método | Rota | Arquivo/controller | Registro da rota |
| --- | --- | --- | --- | --- |
| [ ] Pendente | GET | `/api/configuracoes/banking-accounts` | `app/Controllers/ConfiguracoesController.php::bankingAccounts` | `public/index.php:589` |
| [ ] Pendente | POST | `/api/configuracoes/banking-credentials` | `app/Controllers/ConfiguracoesController.php::saveCredentials` | `public/index.php:590` |
| [ ] Pendente | POST | `/api/configuracoes/banking-certificate` | `app/Controllers/ConfiguracoesController.php::uploadCertificate` | `public/index.php:591` |
| [ ] Pendente | POST | `/api/configuracoes/banking-test` | `app/Controllers/ConfiguracoesController.php::testConnection` | `public/index.php:592` |
| [ ] Pendente | DELETE | `/api/configuracoes/banking-credentials` | `app/Controllers/ConfiguracoesController.php::deleteCredentials` | `public/index.php:593` |
| [ ] Pendente | GET | `/api/configuracoes/banking-logs` | `app/Controllers/ConfiguracoesController.php::bankingLogs` | `public/index.php:594` |

### Cadastros base

| Status | Método | Rota | Arquivo/controller | Registro da rota |
| --- | --- | --- | --- | --- |
| [ ] Pendente | GET | `/api/master-data/cities` | `app/Controllers/MasterDataController.php::citiesList` | `public/index.php:605` |
| [ ] Pendente | POST | `/api/master-data/cities` | `app/Controllers/MasterDataController.php::citiesStore` | `public/index.php:606` |
| [ ] Pendente | POST | `/api/master-data/cities/resolve` | `app/Controllers/MasterDataController.php::citiesResolve` | `public/index.php:607` |
| [ ] Pendente | PUT | `/api/master-data/cities` | `app/Controllers/MasterDataController.php::citiesUpdate` | `public/index.php:608` |
| [ ] Pendente | PATCH | `/api/master-data/cities/status` | `app/Controllers/MasterDataController.php::citiesToggleStatus` | `public/index.php:609` |
| [ ] Pendente | DELETE | `/api/master-data/cities` | `app/Controllers/MasterDataController.php::citiesDestroy` | `public/index.php:610` |
| [ ] Pendente | GET | `/api/master-data/activities` | `app/Controllers/MasterDataController.php::activitiesList` | `public/index.php:612` |
| [ ] Pendente | POST | `/api/master-data/activities` | `app/Controllers/MasterDataController.php::activitiesStore` | `public/index.php:613` |
| [ ] Pendente | POST | `/api/master-data/activities/resolve` | `app/Controllers/MasterDataController.php::activitiesResolve` | `public/index.php:614` |
| [ ] Pendente | PUT | `/api/master-data/activities` | `app/Controllers/MasterDataController.php::activitiesUpdate` | `public/index.php:615` |
| [ ] Pendente | PATCH | `/api/master-data/activities/status` | `app/Controllers/MasterDataController.php::activitiesToggleStatus` | `public/index.php:616` |
| [ ] Pendente | DELETE | `/api/master-data/activities` | `app/Controllers/MasterDataController.php::activitiesDestroy` | `public/index.php:617` |
| [ ] Pendente | GET | `/api/master-data/regimes` | `app/Controllers/MasterDataController.php::regimesList` | `public/index.php:619` |
| [ ] Pendente | POST | `/api/master-data/regimes` | `app/Controllers/MasterDataController.php::regimesStore` | `public/index.php:620` |
| [ ] Pendente | PUT | `/api/master-data/regimes` | `app/Controllers/MasterDataController.php::regimesUpdate` | `public/index.php:621` |
| [ ] Pendente | PATCH | `/api/master-data/regimes/status` | `app/Controllers/MasterDataController.php::regimesToggleStatus` | `public/index.php:622` |
| [ ] Pendente | DELETE | `/api/master-data/regimes` | `app/Controllers/MasterDataController.php::regimesDestroy` | `public/index.php:623` |
| [ ] Pendente | GET | `/api/master-data/company-sizes` | `app/Controllers/MasterDataController.php::companySizesList` | `public/index.php:625` |
| [ ] Pendente | POST | `/api/master-data/company-sizes` | `app/Controllers/MasterDataController.php::companySizesStore` | `public/index.php:626` |
| [ ] Pendente | POST | `/api/master-data/company-sizes/resolve` | `app/Controllers/MasterDataController.php::companySizesResolve` | `public/index.php:627` |
| [ ] Pendente | PUT | `/api/master-data/company-sizes` | `app/Controllers/MasterDataController.php::companySizesUpdate` | `public/index.php:628` |
| [ ] Pendente | PATCH | `/api/master-data/company-sizes/status` | `app/Controllers/MasterDataController.php::companySizesToggleStatus` | `public/index.php:629` |
| [ ] Pendente | DELETE | `/api/master-data/company-sizes` | `app/Controllers/MasterDataController.php::companySizesDestroy` | `public/index.php:630` |
| [ ] Pendente | GET | `/api/master-data/banks` | `app/Controllers/BankInfraController.php::banksList` | `public/index.php:633` |
| [ ] Pendente | POST | `/api/master-data/banks` | `app/Controllers/BankInfraController.php::banksStore` | `public/index.php:634` |
| [ ] Pendente | PUT | `/api/master-data/banks` | `app/Controllers/BankInfraController.php::banksUpdate` | `public/index.php:635` |
| [ ] Pendente | PATCH | `/api/master-data/banks/status` | `app/Controllers/BankInfraController.php::banksToggleStatus` | `public/index.php:636` |
| [ ] Pendente | DELETE | `/api/master-data/banks` | `app/Controllers/BankInfraController.php::banksDestroy` | `public/index.php:637` |
| [ ] Pendente | GET | `/api/master-data/bank-branches` | `app/Controllers/BankInfraController.php::branchesList` | `public/index.php:639` |
| [ ] Pendente | POST | `/api/master-data/bank-branches` | `app/Controllers/BankInfraController.php::branchesStore` | `public/index.php:640` |
| [ ] Pendente | PUT | `/api/master-data/bank-branches` | `app/Controllers/BankInfraController.php::branchesUpdate` | `public/index.php:641` |
| [ ] Pendente | PATCH | `/api/master-data/bank-branches/status` | `app/Controllers/BankInfraController.php::branchesToggleStatus` | `public/index.php:642` |
| [ ] Pendente | DELETE | `/api/master-data/bank-branches` | `app/Controllers/BankInfraController.php::branchesDestroy` | `public/index.php:643` |
| [ ] Pendente | GET | `/api/master-data/bank-accounts` | `app/Controllers/BankInfraController.php::accountsList` | `public/index.php:645` |
| [ ] Pendente | POST | `/api/master-data/bank-accounts` | `app/Controllers/BankInfraController.php::accountsStore` | `public/index.php:646` |
| [ ] Pendente | PUT | `/api/master-data/bank-accounts` | `app/Controllers/BankInfraController.php::accountsUpdate` | `public/index.php:647` |
| [ ] Pendente | PATCH | `/api/master-data/bank-accounts/status` | `app/Controllers/BankInfraController.php::accountsToggleStatus` | `public/index.php:648` |
| [ ] Pendente | DELETE | `/api/master-data/bank-accounts` | `app/Controllers/BankInfraController.php::accountsDestroy` | `public/index.php:649` |
| [ ] Pendente | GET | `/api/master-data/holidays` | `app/Controllers/HolidayController.php::holidaysList` | `public/index.php:651` |
| [ ] Pendente | POST | `/api/master-data/holidays` | `app/Controllers/HolidayController.php::store` | `public/index.php:652` |
| [ ] Pendente | PUT | `/api/master-data/holidays` | `app/Controllers/HolidayController.php::update` | `public/index.php:653` |
| [ ] Pendente | DELETE | `/api/master-data/holidays` | `app/Controllers/HolidayController.php::destroy` | `public/index.php:654` |

### Importação e exportação CSV

| Status | Método | Rota | Arquivo/controller | Registro da rota |
| --- | --- | --- | --- | --- |
| [ ] Pendente | GET | `/api/csv-import/template` | `app/Controllers/CsvImportController.php::template` | `public/index.php:672` |
| [x] Concluído | GET | `/api/csv-import/export` | `app/Controllers/CsvImportController.php::export` | `public/index.php:673` |
| [ ] Pendente | GET | `/api/csv-import/export-presets` | `app/Controllers/CsvImportController.php::exportPresetsIndex` | `public/index.php:674` |
| [ ] Pendente | POST | `/api/csv-import/export-presets` | `app/Controllers/CsvImportController.php::exportPresetsStore` | `public/index.php:675` |
| [ ] Pendente | PUT | `/api/csv-import/export-presets/{id}` | `app/Controllers/CsvImportController.php::exportPresetsUpdate` | `public/index.php:676` |
| [ ] Pendente | DELETE | `/api/csv-import/export-presets/{id}` | `app/Controllers/CsvImportController.php::exportPresetsDestroy` | `public/index.php:677` |
| [x] Concluído | POST | `/api/csv-import/preview` | `app/Controllers/CsvImportController.php::preview` | `public/index.php:678` |
| [x] Concluído | POST | `/api/csv-import/revalidate` | `app/Controllers/CsvImportController.php::revalidate` | `public/index.php:679` |
| [x] Concluído | POST | `/api/csv-import/apply` | `app/Controllers/CsvImportController.php::apply` | `public/index.php:680` |

### Webhooks bancários

| Status | Método | Rota | Arquivo/controller | Registro da rota |
| --- | --- | --- | --- | --- |
| [ ] Pendente | POST | `/webhook/sicoob/{tenant_id}` | `app/Controllers/WebhookController.php::sicoob` | `public/index.php:666` |
| [ ] Pendente | POST | `/webhook/bb/{tenant_id}` | `app/Controllers/WebhookController.php::bb` | `public/index.php:667` |
| [ ] Pendente | POST | `/webhook/sicoob` | `app/Controllers/WebhookController.php::sicoob` | `public/index.php:668` |
| [ ] Pendente | POST | `/webhook/bb` | `app/Controllers/WebhookController.php::bb` | `public/index.php:669` |

## Telas e rotas do frontend

### Rotas registradas no front controller

| Status | Método | Rota | Controller/handler | View ou artefato renderizado | Registro da rota |
| --- | --- | --- | --- | --- | --- |
| [ ] Pendente | GET | `/` | `public/index.php:272 (closure inline)` | Redirecionamento inline para `/login/` | `public/index.php:272` |
| [x] Concluído | GET | `/login` | `app/Controllers/AuthController.php::login` | `views/auth/login.php` | `public/index.php:276` |
| [x] Concluído | GET | `/auth/2fa` | `app/Controllers/AuthController.php::twoFactorForm` | `views/auth/2fa.php` | `public/index.php:279` |
| [x] Concluído | GET | `/senha/recuperar` | `app/Controllers/AuthController.php::forgotPasswordForm` | `views/auth/recuperar_senha.php` | `public/index.php:282` |
| [x] Concluído | GET | `/senha/redefinir` | `app/Controllers/AuthController.php::resetForm` | `views/auth/redefinir_senha.php` | `public/index.php:284` |
| [x] Concluído | GET | `/app/perfil` | `app/Controllers/UserController.php::profilePage` | `views/pages/perfil.php` | `public/index.php:291` |
| [ ] Pendente | GET | `/privacidade/{subdominio}` | `app/Controllers/PublicController.php::privacy` | `views/public/privacy.php ou privacy_not_found.php` | `public/index.php:289` |
| [ ] Pendente | GET | `/privacidade` | `app/Controllers/PublicController.php::privacy` | `views/public/privacy.php ou privacy_not_found.php` | `public/index.php:290` |
| [ ] Pendente | GET | `/portal/{subdominio}/boletos` | `app/Controllers/PublicController.php::boletoPortal` | `views/public/boleto_portal.php ou privacy_not_found.php` | `public/index.php:291` |
| [ ] Pendente | GET | `/portal/boletos` | `app/Controllers/PublicController.php::boletoPortal` | `views/public/boleto_portal.php ou privacy_not_found.php` | `public/index.php:292` |
| [ ] Pendente | GET | `/admin/shz` | `app/Controllers/ShzAdminController.php::index` | `views/pages/shz_dashboard.php` | `public/index.php:313` |
| [ ] Pendente | GET | `/admin/shz/users` | `app/Controllers/UserController.php::masterIndex` | `views/pages/users.php` | `public/index.php:314` |
| [ ] Pendente | GET | `/admin/shz/tenants` | `app/Controllers/ShzAdminController.php::tenants` | `views/pages/shz_tenants.php` | `public/index.php:326` |
| [ ] Pendente | GET | `/admin/shz/sindicatos` | `app/Controllers/ShzAdminController.php::tenants` | `views/pages/shz_tenants.php` | `public/index.php:327` |
| [ ] Pendente | GET | `/admin/shz/sindicato/detalhes/{id}` | `app/Controllers/ShzAdminController.php::sindicatoDetails` | `views/pages/shz_sindicato_details.php` | `public/index.php:330` |
| [ ] Pendente | GET | `/admin/shz/sindicato/detalhes` | `app/Controllers/ShzAdminController.php::sindicatoDetails` | `views/pages/shz_sindicato_details.php` | `public/index.php:331` |
| [ ] Pendente | GET | `/admin/shz/privacy-notices` | `app/Controllers/ShzAdminController.php::privacyNoticesPage` | `views/pages/shz_privacy_notices.php` | `public/index.php:376` |
| [ ] Pendente | GET | `/admin/shz/email` | `app/Controllers/ShzAdminController.php::smtpPage` | `views/pages/shz_email.php` | `public/index.php:380` |
| [ ] Pendente | GET | `/admin/shz/security` | `app/Controllers/ShzAdminController.php::antiBotPage` | `views/pages/shz_antibot.php` | `public/index.php:384` |
| [ ] Pendente | GET | `/admin/shz/provider-settings` | `app/Controllers/ShzAdminController.php::providerSettingsPage` | `views/pages/shz_provider_settings.php` | `public/index.php:387` |
| [ ] Pendente | GET | `/app/home` | `app/Controllers/HomeController.php::index` | `views/pages/home.php` | `public/index.php:397` |
| [ ] Pendente | GET | `/app/dashboard` | `app/Controllers/TenantDashboardController.php::index` | `views/pages/tenant_dashboard.php` | `public/index.php:398` |
| [x] Concluído | GET | `/app/repis` | `app/Controllers/RepisController.php::index` | `views/pages/repis.php` | `public/index.php:411` |
| [x] Concluído | GET | `/app/contribuintes` | `app/Controllers/TenantModuleController.php::companies` | `views/pages/companies.php` | `public/index.php:412` |
| [x] Concluído | GET | `/app/contribuintes/duplicatas` | `app/Controllers/TenantModuleController.php::duplicatasReview` | `storage/imports/duplicates_report.html (gerado)` | `public/index.php:413` |
| [x] Concluído | GET | `/app/escritorios` | `app/Controllers/EscritorioController.php::index` | `views/pages/escritorios.php` | `public/index.php:417` |
| [ ] Pendente | GET | `/app/regions` | `app/Controllers/TenantModuleController.php::regions` | `views/pages/regions.php` | `public/index.php:406` |
| [ ] Pendente | GET | `/app/cnaes` | `app/Controllers/TenantModuleController.php::cnaes` | `views/pages/cnaes.php` | `public/index.php:407` |
| [ ] Pendente | GET | `/app/arrecadacao` | `app/Controllers/TenantDashboardController.php::arrecadacao` | `views/pages/arrecadacao.php` | `public/index.php:408` |
| [ ] Pendente | GET | `/app/arrecadacao/imprimir` | `app/Controllers/ArrecadacaoController.php::printDashboard` | `views/arrecadacao/templates/print.php` | `public/index.php:409` |
| [x] Concluído | GET | `/app/relatorios` | `app/Controllers/TenantDashboardController.php::relatorios` | `views/pages/relatorios.php` | `public/index.php:422` |
| [x] Concluído | GET | `/app/relatorios/imprimir` | `app/Controllers/RelatoriosController.php::printReport` | `views/relatorios/templates/print.php` | `public/index.php:423` |
| [ ] Pendente | GET | `/app/mala-direta` | `app/Controllers/MailingController.php::index` | `views/pages/mala_direta.php` | `public/index.php:412` |
| [x] Concluído | GET | `/app/mala-direta/etiquetas` | `app/Controllers/MailingController.php::labels` | `app/Services/MailingLabelHtmlRenderer.php` | `public/index.php:413` |
| [x] Concluído | GET | `/app/malling` | `app/Controllers/MailingController.php::mailingIndex` | `views/pages/malling.php` | `public/index.php:414` |
| [x] Concluído | GET | `/mala-direta/descadastro` | `app/Controllers/MailingController.php::optOut` | `app/Services/MailingOptOutPageRenderer.php` | `public/index.php:427` |
| [ ] Pendente | GET | `/app/boletos` | `app/Controllers/TenantModuleController.php::boletos` | `views/pages/boletos.php` | `public/index.php:416` |
| [ ] Pendente | GET | `/app/calculator` | `app/Controllers/TenantModuleController.php::calculator` | `views/pages/calculator.php` | `public/index.php:417` |
| [ ] Pendente | GET | `/app/cct` | `app/Controllers/TenantDashboardController.php::cct` | `views/pages/cct.php` | `public/index.php:418` |
| [ ] Pendente | GET | `/app/audit` | `app/Controllers/TenantModuleController.php::audit` | `views/pages/audit.php` | `public/index.php:419` |
| [ ] Pendente | GET | `/app/auditoria` | `app/Controllers/TenantModuleController.php::audit` | `views/pages/audit.php` | `public/index.php:420` |
| [ ] Pendente | GET | `/app/audit/index.php` | `app/Controllers/TenantModuleController.php::audit` | `views/pages/audit.php` | `public/index.php:421` |
| [ ] Pendente | GET | `/app/auditoria/index.php` | `app/Controllers/TenantModuleController.php::audit` | `views/pages/audit.php` | `public/index.php:422` |
| [ ] Pendente | GET | `/app/institucional` | `app/Controllers/TenantModuleController.php::institucional` | `views/pages/institucional/index.php` | `public/index.php:423` |
| [ ] Pendente | GET | `/app/arrecadacao/print-balance` | `app/Controllers/ArrecadacaoController.php::printBalance` | `views/arrecadacao/templates/print_balance.php` | `public/index.php:475` |
| [ ] Pendente | GET | `/app/boletos/segunda-via` | `app/Controllers/BoletoController.php::secondCopyPrint` | `views/boletos/templates/*.php (seleção dinâmica)` | `public/index.php:557` |
| [ ] Pendente | GET | `/boleto` | `app/Controllers/BoletoController.php::publicSecondCopy` | `views/boletos/templates/*.php (seleção dinâmica)` | `public/index.php:558` |
| [ ] Pendente | GET | `/app/boletos/impressao-lote` | `app/Controllers/BoletoController.php::toolsBatchPrint` | `views/boletos/templates/*.php (seleção dinâmica)` | `public/index.php:559` |
| [ ] Pendente | GET | `/app/configuracoes` | `app/Controllers/ConfiguracoesController.php::index` | `views/pages/configuracoes.php` | `public/index.php:588` |
| [ ] Pendente | GET | `/app/master-data` | `app/Controllers/MasterDataController.php::index` | `views/pages/master_data.php` | `public/index.php:601` |
| [x] Concluído | GET | `/app/importacao-csv` | `app/Controllers/CsvImportController.php::page` | `views/pages/importacao-csv.php` | `public/index.php:671` |

### Telas standalone/estáticas

| Status | Método | Rota | Arquivo/controller | Artefato |
| --- | --- | --- | --- | --- |
| [ ] Pendente | GET | `/admin/shz/api-docs` | `public/admin/shz/api-docs/index.php (standalone)` | OpenAPI/Scalar gerado a partir de `app/` |
| [ ] Pendente | GET | `/erro/404` | `public/erro/404/index.php (standalone)` | HTML inline no próprio arquivo |
| [ ] Pendente | GET | `/roteiro` | `public/roteiro/index.html (estático)` | public/roteiro/index.html |

### Componentes frontend compartilhados sem rota própria

| Status | Componente | Arquivo | Uso principal |
| --- | --- | --- | --- |
| [ ] Pendente | Layout principal autenticado | `views/layouts/main.php` | Estrutura comum das telas autenticadas |
| [ ] Pendente | Layout mínimo | `views/layouts/bare.php` | Estrutura de páginas sem navegação completa |
| [ ] Pendente | Layout público | `views/layouts/public.php` | Estrutura das páginas públicas |
| [ ] Pendente | Erro de autorização | `views/errors/403.php` | Resposta HTML compartilhada para acesso negado |
| [ ] Pendente | Erro de rota do front controller | `views/errors/404.php` | Resposta HTML compartilhada para rota inexistente |
| [ ] Pendente | Botões de ação | `public/assets/js/action_buttons.js` | Ações reutilizáveis em tabelas e formulários |
| [ ] Pendente | Consulta de bancos | `public/assets/js/bank_lookup.js` | Preenchimento de dados bancários |
| [ ] Pendente | Geração de boletos | `public/assets/js/boleto_generator.js` | Fluxo cliente de geração de boletos |
| [ ] Pendente | Estado de carregamento de botões | `public/assets/js/button_loading.js` | Feedback reutilizável de submissão |
| [ ] Pendente | Consulta de CEP | `public/assets/js/cep_lookup.js` | Preenchimento de endereço |
| [ ] Pendente | Consulta de CNAE | `public/assets/js/cnae_lookup.js` | Preenchimento de atividade econômica |
| [ ] Pendente | Consulta de CNPJ | `public/assets/js/cnpj_lookup.js` | Preenchimento de dados cadastrais |
| [ ] Pendente | Cópia para clipboard | `public/assets/js/copy_helper.js` | Cópia de valores exibidos |
| [ ] Pendente | Wrapper de fetch/CSRF | `public/assets/js/csrf_fetch.js` | Requisições autenticadas e token CSRF |
| [ ] Pendente | Estado de carregamento geral | `public/assets/js/loading_helper.js` | Feedback reutilizável de carregamento |
| [ ] Pendente | Ajuda contextual | `public/assets/js/page_help.js` | Renderização de conteúdo de ajuda |
| [ ] Pendente | Select pesquisável | `public/assets/js/searchable_select.js` | Componente de seleção e busca |
| [ ] Pendente | Paginação de tabelas | `public/assets/js/table_pager.js` | Paginação e renderização de tabelas |

## Observações para manutenção

- Ao adicionar, remover ou alterar uma rota em `public/index.php`, atualizar este arquivo no mesmo change set.
- Ao concluir uma auditoria individual, trocar somente o status do item correspondente para `[x] Concluído`, registrar a seção detalhada no volume temático indicado por `docs/security/relatorio-auditoria.md` e atualizar o progresso desse índice consolidado.
- A existência e o comportamento de regras externas ao repositório (vhost, proxy, WAF, CDN ou balanceador) são **não verificáveis apenas pelo código**. O inventário considera o `.htaccess` versionado e o front controller atual.
