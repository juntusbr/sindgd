# Master Data Fase 3: Regras Financeiras

## Objetivo
Implementar o motor financeiro base do tenant com tipos de contribuição e tabelas de valores por exercício, substituindo a estrutura antiga `cct_rules`.

## Arquivos principais
- `app/Database/Migrations/012_contribution_rules.sql`
- `app/Controllers/ContributionRulesController.php`
- `views/pages/master_data.php` (aba Tipos de Contribuição)
- `views/pages/cct.php`
- `public/index.php`
- `public/api/contribution-types/*`
- `public/api/contribution-rates/*`

## Entidades
- `contribution_types`: moldes de contribuição com conta bancária, periodicidade, obrigatoriedade para certificado, status e vínculos por regime/porte.
- `contribution_type_regimes`: vínculo N:N com regimes.
- `contribution_type_company_sizes`: vínculo N:N com portes.
- `contribution_rates`: faixas por tipo, exercício, versão, capital social, alíquota, parcela e limites.

## Rotas
- `/app/master-data/` (aba Tipos de Contribuição)
- `/app/cct/`
- `GET/POST/PUT/DELETE /api/contribution-types/`
- `PATCH /api/contribution-types/status/`
- `GET /api/contribution-types/form-data/`
- `GET/POST/PUT/DELETE /api/contribution-rates/`
- `PATCH /api/contribution-rates/status/`
- `GET /api/contribution-rates/form-data/`

## Regras de segurança
- `tenant_id` vem sempre da sessão.
- Conta corrente, regime, porte e tipo de contribuição são validados contra o tenant.
- Operador sem `tenant.cct.create` não escreve.
- Tipos inativos não aceitam novas tabelas.
- Faixas do mesmo tipo, exercício e versão não podem se sobrepor.
- Escritas gravam `audit_logs` e espelho em `storage/logs`.

## Limpeza técnica
O endpoint antigo `/api/cct/` e a tabela antiga `cct_rules` foram removidos. A fonte correta para novos fluxos é `contribution_rates`.
