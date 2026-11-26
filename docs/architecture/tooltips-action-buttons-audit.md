# Auditoria de Tooltips e Botões de Ação

Data: 2026-06-10

## Regra de UX

- CTAs textuais principais não precisam tooltip: `Salvar`, `Filtrar`, `Gerar boletos`, `Novo`, `Exportar CSV`.
- Botões compactos, ícones, ações em tabela e atalhos com impacto operacional devem ter:
  - `title`;
  - `aria-label`;
  - `data-bs-toggle="tooltip"`;
  - inicialização via `SindGAction.refresh()` ou `bootstrap.Tooltip.getOrCreateInstance()`.
- Preferir `window.SindGAction.button()` e `window.SindGAction.link()` para ações em tabela.

## Pontos Fora do Padrão

| Página | Arquivo | Ponto | Problema | Correção sugerida |
|---|---|---|---|---|
| CNAEs | `views/pages/cnaes.php` | Botão editar da tabela | Usa `btn-icon` e `title`, mas não tem `data-bs-toggle="tooltip"` e não chama refresh | Migrar para `SindGAction.button('edit', ...)` ou adicionar tooltip/refresh |
| Boletos | `views/pages/boletos.php` | Botão sincronizar status `⟳` | Botão manual com ícone, `title`, mas sem `data-bs-toggle="tooltip"`/`aria-label`; não usa helper | Migrar para `SindGAction.button('sync-bank-status', ...)` e tratar via delegation |
| Dashboard | `views/pages/tenant_dashboard.php` | Cards clicáveis de drilldown | Usam `title` nativo, mas não tooltip Bootstrap; são interativos e deveriam comunicar ação | Adicionar `data-bs-toggle="tooltip"` e inicialização |
| Boletos | `views/pages/boletos.php` | Botões `Histórico de e-mails` e `Enviar filtrados` | Têm `title` nativo; são textuais, mas explicam regra operacional importante | Se mantidos como botões textuais, usar `data-bs-toggle="tooltip"` para exibir regra completa |
| Boletos | `views/pages/boletos.php` | Link do arquivo de retorno | Botão textual/link em tabela sem tooltip | Opcional: manter textual; se virar ícone, usar helper |
| Boletos | `views/pages/boletos.php` | Ações para configurar e-mail de contribuinte/escritório em ignorados | Botões textuais em tabela; não seguem helper | Opcional: manter textual pela clareza, ou trocar por ícones com tooltip |
| Configurações Bancárias | `views/pages/configuracoes.php` | Ações Configurar/Editar, Testar conexão, Remover | Botões manuais com `onclick`; não usam helper e não têm tooltip | Migrar para event delegation e tooltip nos botões operacionais |
| Configurações Bancárias | `views/pages/configuracoes.php` | Botão `Ver` em logs | Botão curto sem tooltip | Adicionar `title="Ver detalhes do log"` e `data-bs-toggle="tooltip"` |

## Pontos Já Dentro do Padrão

| Página | Observação |
|---|---|
| Contribuintes | Ações principais usam helper ou função local equivalente com tooltip. |
| Escritórios | Ações da tabela usam `SindGAction` e refresh. |
| CCT e Tabelas de Valores | Ações da tabela usam `SindGAction`; badges têm `title` explicativo. |
| Cadastros Base | Ações principais têm `data-bs-toggle="tooltip"` e refresh local. |
| REPIS Gatekeeper | Botões de ação e validação em lote têm tooltip. |
| Auditoria | Botão de detalhes tem tooltip; paginação segue padrão próprio. |
| SHZ Master - Sindicatos | Ações principais têm tooltip. |
| SHZ Master - Usuários | Ações principais têm tooltip. |
| SHZ Master - Providers/Logos/Templates | Ações principais têm tooltip. |
| Institucional e Equipe | Ações de usuários têm tooltip; botões de seção são textuais e não precisam tooltip. |
| Arrecadação | Ações em tabelas de extrato/conciliação têm tooltip. |

## Observações

- Vários botões textuais aparecem na varredura, mas não são problema por si só. A regra é priorizar tooltip quando o botão é compacto, só ícone, ou quando a ação tem consequência pouco óbvia.
- O maior desvio técnico atual é o uso de `onclick` inline em algumas telas, especialmente Configurações Bancárias e Cadastros Base. Mesmo quando há tooltip, isso foge do padrão de delegação e helper.
- O helper `SindGAction` cobre bem os casos de tabela. Para botões textuais com regra operacional, basta `title` + `data-bs-toggle="tooltip"` e inicialização no carregamento da página.
