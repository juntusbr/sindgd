# UI/UX — Header, Toggle de Tema e Dark Mode

**Data:** 2026-05-22

## Objetivo

Melhorar a experiência visual do header (topbar) em ambos os painéis e corrigir o suporte a dark mode no painel tenant e no painel SHZ em light mode.

## Arquivos alterados

- `views/layouts/main.php` — header HTML, cálculo de iniciais, JS do toggle de tema
- `public/assets/css/style.css` — estilos do header, dark mode tenant, sticky topbar, CCT group row
- `views/pages/cct.php` — substituição de `table-light` por `.cct-group-row`

## O que foi feito

### Header — dropdown de usuário
- Substituiu os dois `<span class="nav-link">` soltos (nome do tenant e papel) por um dropdown Tabler com avatar de iniciais geradas de `$user['name']`.
- Dropdown exibe: nome completo, nome do tenant (quando aplicável), papel e link Sair com ícone.
- Avatar: laranja (`--sind-primary`) no painel tenant; tom sutil no painel SHZ.
- Classe PHP `$userInitials` calculada em `main.php` via `mb_substr` nas primeiras duas palavras do nome.

### Toggle de tema — ícone sol/lua
- Substituiu o botão de texto `Light/Dark` por botão ícone 2×2rem com SVGs Tabler de sol e lua.
- **Sol** é exibido em dark mode (clica para voltar ao claro); **lua** em light mode (clica para ir ao escuro).
- Tooltip Bootstrap padrão (`data-bs-toggle="tooltip"` + `bootstrap.Tooltip.getOrCreateInstance`), com texto dinâmico atualizado a cada troca de tema via dispose + re-init.

### Correção dark mode — painel tenant (`panel-tenant`)
- **Problema:** os estilos de fundo branco (topbar, sidebar, body) não estavam escopados ao modo claro, então persistiam quando `data-bs-theme="dark"` era ativado.
- **Correção:** estilos claros movidos para `html:not([data-bs-theme="dark"]) body.panel-tenant`; bloco `html[data-bs-theme="dark"] body.panel-tenant` adicionado com body `#111827`, sidebar `#1f2937` e topbar `rgba(31,41,55,.96)`.
- Sidebar accordion (grupos e sub-itens) ganhou variantes dark: cinza médio para grupos inativos, branco para expandidos, laranja para ativos.

### Correção dark mode — painel SHZ (`panel-shz`) em light mode
- **Problema:** `position: sticky` e `z-index` do topbar estavam dentro de `html[data-bs-theme="dark"]`; quando `localStorage` tinha `"light"`, o topbar perdia posicionamento e ficava sem background.
- **Correção:** sticky e z-index movidos para `body.panel-shz .panel-topbar` (universal); fallback de light mode adicionado em `html:not([data-bs-theme="dark"]) body.panel-shz`.

### Dropdown z-index
- `.panel-topbar .dropdown-menu` recebeu `z-index: 1035` nos dois painéis para evitar sobreposição por componentes de página.

### CCT — linha de grupo (`cct-group-row`)
- **Problema:** `<tr class="table-light">` forçava fundo branco em dark mode porque `table-light` é hardcoded no Bootstrap e ignora `data-bs-theme`.
- **Correção:** substituído por `<tr class="cct-group-row">` com estilos próprios:
  - Light: `#f1f5f9` com borda superior de separação.
  - Dark: `rgba(255,255,255,.04)` com borda sutil.
- **Regra geral:** nunca usar `table-light` para linhas de grupo/separação; usar classe custom escopada por `data-bs-theme`.

## Decisões técnicas

- `sindg_theme` é a chave única de localStorage para ambos os painéis. O script inline no `<head>` resolve o tema antes do render para evitar flash.
- O painel SHZ é dark por padrão mas aceita light via toggle; o fallback de light foi adicionado para evitar topbar sem background.
- O painel tenant é light por padrão mas aceita dark via toggle; todo CSS light do tenant passou a ser `html:not([data-bs-theme="dark"])`.

## Pendências conhecidas

- Não há chave `sindg_theme` separada por painel; a preferência é compartilhada. Se desejável no futuro, usar `sindg_theme_shz` e `sindg_theme_tenant`.
- Páginas com cards customizados (`.master-card`, tabelas internas com cores hardcoded) podem precisar de revisão individual para dark mode no tenant.
