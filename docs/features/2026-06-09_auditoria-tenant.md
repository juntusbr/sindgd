# Auditoria do Tenant

## Objetivo
Ativar o módulo de auditoria do sindicato como tela operacional real, substituindo o estado anterior de roadmap/stub.

## Entrega
- Rota principal: `/app/auditoria/`.
- Alias legado mantido: `/app/audit/`.
- API tenant-scoped: `GET /api/audit/`.
- Exportação CSV: `GET /api/audit/export/`.
- Filtros por período, ação, entidade, usuário e busca textual.
- Paginação server-side com limite de até 100 registros por página.
- Modal de detalhes com snapshots `old_values` e `new_values`.
- Sidebar exibe Auditoria como módulo ativo quando `tenant.feature.audit` estiver contratado.
- Ajuda contextual global explica objetivo, filtros, exportação e cuidados de segurança.

## Permissões
- `tenant.feature.audit`: libera o módulo contratado.
- `tenant.audit.view`: consulta a trilha de auditoria.
- `tenant.audit.export`: exporta CSV da trilha filtrada.

`admin_sindicato` recebe visualização/exportação. `operador_sindicato` recebe visualização por padrão.

## Segurança
- Consulta sempre filtra por `tenant_id` da sessão.
- Exportação grava evento `AUDIT_EXPORT`.
- Senhas, tokens, client secrets e certificados devem continuar mascarados pelos pontos de gravação de auditoria.
- Modo Suporte aparece pela coluna/atributo `impersonated_by`.

## Fora do Escopo
- Painel global consolidado de auditoria SHZ.
- Retenção automática/expurgo por política LGPD.
- Diff visual campo a campo; a primeira entrega mostra snapshots JSON tratados.
