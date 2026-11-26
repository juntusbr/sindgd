# 2026-04-27 - SHZ Master Hub (Sindicatos Patronal)

## Entrega
- Terminologia SHZ atualizada de `Tenants` para `Sindicatos (Patronal)` nas telas master.
- Dashboard SHZ refinado com:
  - 4 cards globais;
  - gráfico de linha com crescimento de novos sindicatos nos últimos 6 meses.
- Lista de sindicatos (`/admin/shz/sindicatos/`) com:
  - status;
  - botão de detalhes;
  - botão de suporte (impersonate).

## Sindicato Hub (detalhes)
- Nova página de detalhes por sindicato:
  - `/admin/shz/sindicato/detalhes/?id={id}` (compatível com Apache sem rewrite).
- Abas com componente Tabler:
  1. Geral
  2. Usuários
  3. Limites & Módulos
  4. Auditoria
- Ações rápidas:
  - Impersonate
  - Resetar senha de admin do sindicato
  - Suspender sindicato

## APIs novas
- `/admin/shz/api/sindicatos/`
- `/admin/shz/api/sindicato/geral/?id={id}`
- `/admin/shz/api/sindicato/usuarios/?id={id}`
- `GET/POST /admin/shz/api/sindicato/limites-modulos/?id={id}`
- `/admin/shz/api/sindicato/auditoria/?id={id}`
- `/admin/shz/api/sindicato/quick-action/?id={id}`

## Observação de compatibilidade
- Rotas dinâmicas `/admin/shz/sindicato/detalhes/{id}` e APIs com `{id}` foram registradas no roteador.
- Para ambiente com `AllowOverride None`, os links ativos usam o formato com query string para manter funcionamento sem rewrite.
