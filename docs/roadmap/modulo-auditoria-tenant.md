# Roadmap: Módulo de Auditoria do Tenant

## Objetivo

Entregar ao usuário do sindicato uma interface operacional completa para consulta dos eventos de auditoria registrados no sistema, com filtros, detalhes de alterações e exportação — tornando o log técnico acessível e útil no dia a dia.

## Estado Atual

**Entregue:**
- Tabela `audit_logs` com campos: `action`, `entity_type`, `entity_id`, `user_id`, `tenant_id`, `impersonated_by`, `old_values` (JSON), `new_values` (JSON), `created_at`.
- Método `auditLog()` no `Controller` base, chamado em todos os controllers que gravam dados.
- Todos os eventos sensíveis já são registrados: criação/edição/exclusão de contribuintes, escritórios, boletos, usuários, CCT, regras de contribuição, importação CSV, impressão de relatórios/etiquetas, baixa manual, operações bancárias, etc.
- Rota principal `/app/auditoria`, com alias legado `/app/audit`.
- API `/api/audit` tenant-scoped, com filtros por período, ação, entidade, usuário e busca textual.
- Exportação `/api/audit/export` em CSV, limitada a 10.000 registros por chamada e auditada por `AUDIT_EXPORT`.
- UI com paginação server-side, detalhes de snapshots e ajuda contextual.
- Sidebar exibe Auditoria como módulo ativo quando a feature `audit` está contratada.

## Próximos Incrementos Possíveis

### Milestone 1 — Diff Visual Campo a Campo

- Exibir `old_values` e `new_values` como comparação campo a campo, em vez de JSON lado a lado.
- Destacar inclusões, alterações e remoções.
- Resolver nome legível da entidade quando possível:
  - `companies` → razão social
  - `boletos` → protocolo
  - `users` → nome
  - `accountants` → nome do escritório
  - demais → `entity_type #entity_id`

### Milestone 2 — Impressão e Retenção

- Impressão via `window.print()` da listagem filtrada (sem necessidade de template separado).
- Política de retenção/expurgo conforme plano LGPD, quando definido com jurídico/negócio.

### Milestone 3 — Alertas de Atividade Sensível (Futuro)

- Marcar visualmente eventos de alta sensibilidade: exclusão em massa, baixa manual, reset de senha, importação CSV, acesso em modo suporte.
- Badge de destaque na cor vermelha/laranja para essas ações.
- Configuração por tenant de quais eventos geram notificação interna (toast ao logar).

## Não Inclui

- SIEM externo ou integração com ferramentas de monitoramento.
- Retenção/expurgo automático de logs (cobre o Milestone de LGPD de retenção).
- Logs de leitura pura (SELECT sem alteração de estado) — apenas ações que modificam dados.
- Painel global consolidado de auditoria SHZ. O painel SHZ já possui auditoria por sindicato em `shz_sindicato_details.php`.

## Dependências

- Nenhuma dependência externa ou nova biblioteca.
- Para o diff visual: implementar helper JS de comparação de objetos JSON simples.
- Para resolução de nome da entidade: queries auxiliares por `entity_type`, pode ser feito lazily via API ou eager no `auditList`.

## Critério de Aceite

- Usuário com `tenant.feature.audit` e `tenant.audit.view` consegue filtrar eventos por data, usuário e tipo.
- Paginação funcional além de 100 registros.
- Clicar em um evento com snapshots exibe valores antes/depois.
- Exportação CSV respeita os filtros aplicados.
- Mensagem "em breve" removida da interface.
