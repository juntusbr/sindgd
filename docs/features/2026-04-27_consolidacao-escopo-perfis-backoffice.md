# 2026-04-27 - Consolidação de Escopo e Perfis (Backoffice)

## Decisão de produto
- O SindG-SHZ Core fica restrito a backoffice administrativo e motor de arrecadação.
- Não há login para contribuintes e contadores no Core.
- Contribuintes e escritórios são entidades cadastrais para integração com portal externo de certificados.

## Perfis oficiais
- `super_admin`
- `admin_sindicato`
- `operador_sindicato`

## Ajustes técnicos
- Sidebar reorganizada para sessões operacionais:
  - Cadastros: Contribuintes, Escritórios de Contabilidade, Regiões, CNAEs
  - Financeiro: Tipos de Contribuição, Tabelas CCT (Regras), Arrecadação, Boletos
  - Utilitários: Usuários do Sistema, Logs de Auditoria, Configurações de API
- Removida lógica ativa de "visão de contador" no módulo de contribuintes.
- Criada migration `006_consolidate_backoffice_roles.sql` para consolidar roles legadas.
- Novas rotas stub para `regions`, `cnaes`, `contribution-types`.

## Documentação atualizada
- `docs/architecture/roles_and_scope.md`
- `docs/architecture.md`
- `docs/architecture/rbac-and-limits.md`
- `docs/api_endpoints.md`
- `docs/database_schema.md`
