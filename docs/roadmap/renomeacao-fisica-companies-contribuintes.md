# Renomeacao fisica de `companies` para `contribuintes`

## Contexto
A nomenclatura de produto do cadastro central e **Contribuintes**. A interface, rotas e permissoes ja usam essa semantica:

- `/app/contribuintes/`;
- `/api/contribuintes/*`;
- `tenant.contribuintes.view`;
- `tenant.contribuintes.manage`.

Internamente, a tabela fisica ainda se chama `companies`, e alguns nomes tecnicos derivados permanecem no codigo: `CompanyController`, `views/pages/companies.php`, variaveis `companies`, `max_companies` e `tenant.feature.empresas`.

## Problema atual
Essa diferenca nao cria superficie duplicada nem compatibilidade funcional antiga. Porem, pode gerar confusao para novos desenvolvedores e exigir atencao em futuras migrations, logs, relatorios e integrações.

## Decisao atual
Manter `companies` como detalhe interno documentado enquanto o modulo ainda esta evoluindo.

Nao recriar aliases `/companies` nem permissoes `tenant.companies.*`.

## Proposta de evolucao
Em uma rodada dedicada, renomear fisicamente:

- tabela `companies` para `contribuintes`;
- tabelas de relacionamento `company_activities` e `company_contribution_types`;
- coluna `tenant_limits.max_companies`;
- constantes, controllers, views e variaveis internas com nome `Company/companies`;
- `audit_logs.entity_type` para novos eventos;
- documentacao tecnica e exemplos.

## Gatilhos para executar
Executar antes de uma producao estavel se:

- a nomenclatura `companies` estiver causando erro de implementacao;
- novas integrações externas precisarem expor schema;
- relatórios/exportações passarem a usar nomes fisicos do banco;
- o custo de renomear crescer por novas FKs e modulos dependentes.

## Criterio de aceite
- Nenhum uso ativo de `companies`, `CompanyController`, `max_companies` ou `tenant.feature.empresas` fora de migrations historicas.
- APIs e UI continuam usando apenas `contribuintes`.
- `audit_logs` novos usam entidade canonica `contribuintes`.
- Migrations novas partem do schema renomeado.
