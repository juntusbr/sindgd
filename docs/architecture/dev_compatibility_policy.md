# Politica de compatibilidade em desenvolvimento

## Decisao
Enquanto o SindG-SHZ estiver em desenvolvimento, nao devemos criar ou manter redundancias apenas para compatibilidade historica.

O sistema ainda nao tem contrato publico estavel com clientes externos. Por isso, quando uma nomenclatura, rota, permissao ou fluxo for substituido, a implementacao antiga deve ser removida na mesma entrega sempre que possivel.

## Regra pratica
- Nao criar alias de rota por compatibilidade de produto.
- Nao manter slugs de permissao antigos quando o dominio mudar.
- Nao duplicar labels, menus, controllers ou endpoints para atender nomes antigos.
- Nao documentar duas superficies equivalentes como se ambas fossem oficiais.
- Preferir uma unica rota canonica, uma unica permissao canonica e uma unica nomenclatura de produto.

## Excecoes permitidas
Excecoes precisam estar documentadas com motivo e plano de remocao.

Excecoes aceitas hoje:
- Diretórios físicos em `public/`: workaround de infraestrutura para o Apache atual sem `AllowOverride All`, nao compatibilidade de produto. Mesmo assim, devem refletir apenas rotas canonicas, sem criar espelhos por nome antigo.
- `companies`: nome fisico atual da tabela de contribuintes. Permanece como detalhe interno de schema ate uma migration dedicada de renomeacao fisica.
- `max_companies`: nome tecnico atual do limite de contribuintes. Permanece por acoplamento com `tenant_limits`.
- `companies.address_data`: campo complementar para dados de endereco e registros existentes ate saneamento completo.

A renomeacao fisica desses nomes esta registrada em `docs/roadmap/renomeacao-fisica-companies-contribuintes.md`.

## Exemplo aplicado
Na renomeacao de Empresas para Contribuintes, foram removidos:
- `/app/companies/`;
- `/api/companies/*`;
- `/app/api/companies/*`;
- permissoes `tenant.companies.view` e `tenant.companies.manage`.

Na limpeza seguinte, tambem foram removidos os espelhos `/app/api/*`, o redirecionador `/dashboard/`, o endpoint antigo `/api/cct/`, a tabela antiga `cct_rules` e a coluna historica `users.accountant_id`.

A superficie oficial passou a ser:
- `/app/contribuintes/`;
- `/api/contribuintes/*`;
- permissoes `tenant.contribuintes.view` e `tenant.contribuintes.manage`.
