# Mapeamento dos Cadastros Fundamentais

## Objetivo
Registrar a leitura funcional da auditoria legada e transformar os cadastros do sistema antigo em uma base documental para implementação incremental no SindG.

Fonte textual principal: `docs/ref/Auditoria 0.1 sind Admin.md`.

## Entidades mapeadas
- `companies`: Contribuintes. Nome físico atual preservado como detalhe interno do schema.
- `accountants`: Escritórios de Contabilidade.
- `cities`: Cidades/Municípios.
- `activities`: Atividades/CNAE.
- `regimes`: Regimes de Apuração.
- `company_sizes`: Portes do contribuinte.
- `banks`: Bancos.
- `bank_branches`: Agências.
- `bank_accounts`: Contas Correntes.
- `contribution_types`: Tipos de Contribuição.
- `contribution_rates`: Tabelas de Valores.
- `repis_protocols`: Protocolos REPIS.

## Decisões registradas
- Todos os cadastros operacionais pertencem ao tenant.
- Usuários do sindicato gerenciam esses cadastros conforme permissões RBAC.
- SHZ atua por governança de plataforma e suporte auditado, não como dona operacional dos dados do tenant.
- `Regiões` é tratado como stub/legado. A entidade correta da Fase 1 é `Cidades/Municípios`.
- Cadastros com valor histórico, financeiro ou jurídico devem usar soft delete/status inativo.

## Milestones documentados
- Fase 1: Cidades, Atividades/CNAE, Regimes e Portes.
- Fase 2: Bancos, Agências e Contas Correntes.
- Fase 3: Tipos de Contribuição e Tabelas de Valores.
- Fase 4: Evolução do Cadastro de Contribuintes para consumir os utilitários.
- Fase 5: Escritórios como entidades operacionais de suporte, sem criação automática de usuários ou acesso.
- Fase 6: Protocolos REPIS, adimplência e certificados.

## Arquivos de documentação
- `docs/architecture/cadastros_master_data.md`
- `docs/architecture.md`
- `docs/database_schema.md`
- `docs/api_endpoints.md`
