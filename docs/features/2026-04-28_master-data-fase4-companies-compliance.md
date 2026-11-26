# Master Data Fase 4: Cadastro de Contribuintes

## Objetivo
Evoluir o cadastro de contribuintes para consumir os utilitários do tenant: cidades, CNAEs, regimes, portes e tipos de contribuição. A nomenclatura de produto e APIs é "Contribuintes"; a tabela física atual permanece `companies` como detalhe interno do schema.

## Entrega
- Migration `013_companies_compliance_upgrade.sql`.
- `CompanyController` com CRUD completo.
- Tela principal `/app/contribuintes/` com AJAX, modais, toasts e sem reload.
- Permissões `tenant.contribuintes.view` e `tenant.contribuintes.manage`.
- Aliases legados `/app/companies/`, `/api/companies/*` e permissões `tenant.companies.*` removidos na limpeza semântica de desenvolvimento.

## Regras implementadas
- `tenant_id` vem sempre da sessão.
- Criação manual exige cidade, CNAE principal, regime e porte ativos do tenant.
- Capital social é obrigatório e não pode ser negativo.
- Contador e tipos de contribuição são validados por tenant.
- CNPJ é único por tenant.
- Criação respeita `tenant_limits.max_companies`.
- Contribuintes legados sem FKs estruturadas continuam listáveis com `quality_flags`.
- Escritas geram `audit_logs` e logs técnicos semanais.

## Dados complementares
`address_data` permanece para endereço e campos complementares enquanto novas criações usam FKs estruturadas.
