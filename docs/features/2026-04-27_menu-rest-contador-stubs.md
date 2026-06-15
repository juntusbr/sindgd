# 2026-04-27 - Menus por Sessão + REST + Stub Legado de Contador

## Entrega
- Sidebar reorganizada por sessões de negócio:
  - Dashboard
  - Cadastros
  - Financeiro
  - Serviços
  - Utilitários
- Padrão REST aplicado para módulos novos:
  - view em `/app/{modulo}/`
  - dados em `/api/{modulo}/`
  - espelhos `/app/api/{modulo}/` existiam como contorno operacional do Apache.
- Decisão posterior: em desenvolvimento, não manter aliases por compatibilidade histórica; ver `docs/architecture/dev_compatibility_policy.md`.
- Implementada uma visão inicial de contador baseada em vínculo cadastral.
- Decisão posterior da Fase 5: essa visão foi removida do Core. Escritórios de Contabilidade são entidades operacionais de suporte, não usuários.
- Wizard de contribuinte foi realinhado para tratar `id_contador` como vínculo interno com escritório, sem sessão de contador.
- Stubs operacionais criados com layout Tabler uniforme:
  - Escritórios, Guias/Boletos, Calculadora, Documentos, Configurações e Auditoria.

## Banco e sessão
- Migration nova: `005_add_accountant_mapping.sql`
  - `accountants.tenant_id`
  - FKs e índices.
- Decisão posterior: contador não autentica no Core; `users.accountant_id` foi removido e o vínculo fica apenas no cadastro operacional de escritórios.

## Documentação relacionada
- `docs/api_endpoints.md`
- `docs/architecture/rbac-and-limits.md`
- `docs/database_schema.md`
