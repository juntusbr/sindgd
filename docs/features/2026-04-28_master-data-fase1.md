# Master Data Fase 1 — Utilitários de Conformidade

**Data:** 2026-04-28
**Escopo:** Implementação dos 4 cadastros base da Fase 1 conforme `docs/architecture/cadastros_master_data.md`.

## Objetivo

Criar as entidades de catálogo que viabilizam validação territorial, econômica e fiscal do Cadastro de Contribuintes (`companies`). Sem esses utilitários, o sistema armazenava cidade e regime em JSON livre em `companies.address_data`, violando o princípio "não usar dados livres quando houver catálogo".

## Entidades implementadas

| Entidade | Tabela | Campos chave |
| --- | --- | --- |
| Cidades | `cities` | `code_ibge`, `name`, `uf` |
| Atividades (CNAE) | `activities` | `cnae_code` (formato `00.00-0-00`), `description` |
| Regimes de apuração | `regimes` | `name` |
| Portes do contribuinte | `company_sizes` | `acronym`, `name`, `display_order` |

Todas com: `id`, `tenant_id`, `status`, `created_at`, `updated_at`.

## Arquivos criados/modificados

| Arquivo | Tipo | Descrição |
| --- | --- | --- |
| `app/Database/Migrations/010_master_data_phase1.sql` | **Novo** | 4 tabelas + permissões + role_permissions |
| `app/Controllers/MasterDataController.php` | **Novo** | CRUD completo para os 4 utilitários |
| `views/pages/master_data.php` | **Novo** | UI unificada com nav-tabs Tabler |
| `app/Security/Permissions.php` | **Editado** | `TENANT_MASTER_DATA_VIEW`, `TENANT_MASTER_DATA_MANAGE` |
| `public/index.php` | **Editado** | 21 rotas registradas + controller instanciado |
| `views/layouts/main.php` | **Editado** | Item "Cadastros Base" na seção Utilitários do sidebar; ícone `database` adicionado ao map |

## Rotas

- Página: `GET /app/master-data/`
- API: `GET|POST|PUT|PATCH|DELETE /api/master-data/{cities|activities|regimes|company-sizes}/{id?}/{status?}`

## Permissões

| Slug | Roles | Descrição |
| --- | --- | --- |
| `tenant.master_data.view` | `admin_sindicato`, `operador_sindicato`, `super_admin` | Leitura dos utilitários |
| `tenant.master_data.manage` | `admin_sindicato`, `super_admin` | Escrita (criar, editar, excluir, toggle status) |

## Decisões técnicas

**Controller único:** Os 4 utilitários compartilham o mesmo padrão CRUD, mesma guarda de permissão e mesma view. Um controller único (`MasterDataController`) foi preferido sobre 4 controllers separados para evitar duplicação e manter consistência.

**FK violation como guard de exclusão:** O método `destroy()` tenta o `DELETE` fisicamente e captura `PDOException` com SQLSTATE `23xxx` (integridade referencial). Isso significa que quando a Fase 4 adicionar `companies.city_id` FK → `cities.id`, a proteção automática já está implementada — sem necessidade de alterar o controller.

**Validação de CNAE no backend:** O regex `^\d{2}\.\d{2}-\d-\d{2}$` valida o formato exato antes de persistir. A máscara no frontend é auxiliar (UX), não substitui a validação.

**Sem feature flag:** Esses utilitários são configuração de administração, não módulos opcionais. A guarda é pela permissão `TENANT_MASTER_DATA_VIEW` (atribuída a ambos os roles tenant), sem checar `tenants.features`.

## Pendências conhecidas

- `companies` ainda armazena `cidade` e `regime_apuracao` em `address_data` JSON. A migração para FKs (`city_id`, `regime_id`, `company_size_id`) está prevista na Fase 4.
- `activities` não tem índice único por `(tenant_id, cnae_code)` — duplicatas são possíveis. Adicionar em evolução futura junto com a validação no cadastro de contribuintes.
