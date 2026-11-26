# Diretrizes de UI/UX

## 1. Identidade Visual
- **Cor Primária:** #F97316 (Laranja Sincomercio).
- **Variavel CSS:** `--sind-primary`.
- **Tipografia:** Inter ou Geist (padrão Tabler).
- **SHZ Master:** dark mode, visual admin tech, cards escuros e atmosfera operacional.
- **SindG Tenant:** light mode, visual administrativo e laranja Sincomercio como destaque.

## 2. Componentes Críticos
- **Modais:** Devem ter o cabeçalho com a cor de status (ex: azul para edição, vermelho para exclusão).
- **Wizards:** Formulários de cadastro de Contribuintes devem ser divididos em:
    1. Dados Fiscais
    2. Enquadramento
    3. Contatos/Endereço
- **Tabelas:** Listagens principais devem usar o helper global `SindGTablePager` (`public/assets/js/table_pager.js`) via `data-sindg-paginated`. DataTables foi removido; não usar. O helper injeta automaticamente o rodapé de paginação (Mostrar X registros / Mostrando… / navegação por páginas) e ordenaçãos por coluna. Tabelas não devem depender de rolagem horizontal como fluxo normal; listagens exibem dados essenciais e o excesso vai para ação/modal de Detalhes.
- **Ordenação de colunas:** Qualquer `<th>` com texto recebe ordenação automática (clique para asc, clique novamente para desc, indicador ⇅/↑/↓). Para desabilitar uma coluna específica: `<th data-sort="false">`. Colunas `w-1` (Ações) e `<th>` sem texto são excluídas automaticamente. Para células com HTML (multi-linha, badges, imagens), declarar o valor de comparação no `<td>`: `<td data-sort-value="valor-puro">`. Datas devem usar formato ISO (`data-sort-value="YYYY-MM-DD"`) para ordenação cronológica correta. Textos puros usam `localeCompare('pt-BR')`; valores numéricos usam comparação numérica.
- **Ações em tabelas:** Quando houver muitas ações por linha, usar botões compactos com ícones e tooltips. Texto fica reservado para CTAs principais da página.
- **Ações dependentes de filtros:** Quando uma ação usa a segmentação atual da tela (ex.: imprimir, exportar, enviar campanha, envio em lote, cancelamento em lote), o botão deve ficar dentro do card de filtros ou em uma faixa imediatamente abaixo dele chamada “Ações com os filtros atuais”. Evitar colocar essas ações no cabeçalho da página, pois isso parece ação global e pode induzir o operador a ignorar os filtros aplicados.
- **Linhas de grupo em tabelas:** Usar a classe `.cct-group-row` (ou equivalente custom) — nunca `table-light` do Bootstrap. `table-light` ignora `data-bs-theme` e força fundo branco em dark mode.
- **CPF/CNPJ:** Sempre que CPF ou CNPJ aparecer em tabela, detalhe ou painel de leitura, exibir um botão compacto de cópia com tooltip. A cópia deve usar o valor limpo alfanumérico, preservando suporte ao CNPJ alfanumérico.
- **Selects grandes:** Campos com listas potencialmente longas devem usar `SindGSearchableSelect`. Isso inclui Cidade, CNAE, Escritório, Contribuinte, Tipo quando aplicável e **Exercício** em telas financeiras/cadastrais, pois a série histórica tende a crescer.
- **Ajuda contextual:** Páginas operacionais devem oferecer um botão discreto de ajuda (`?` ou `!`) explicando objetivo da tela, automações relevantes e significado das ações.
- **Header — dropdown de usuário:** O topbar exibe um botão ícone de tema (sol/lua) e um dropdown de usuário com avatar de iniciais, nome completo, nome do tenant (quando aplicável), papel e link Sair. Estrutura: `<div class="nav-item dropdown">` com `data-bs-toggle="dropdown"`. O avatar usa `.header-user-avatar`; cores por painel (laranja no tenant, tom sutil no SHZ).
- **Tooltips:** Usar sempre `data-bs-toggle="tooltip"` + atributo `title` + `bootstrap.Tooltip.getOrCreateInstance(el)`. Não usar `title` HTML nativo isolado.
- **Mensagens e confirmações:** Sucessos de operações devem usar `showToast()`. Exclusões e remoções destrutivas devem usar modal Bootstrap de confirmação. É proibido usar `alert()`, `window.alert()`, `confirm()` ou `window.confirm()` nativos. Erros persistentes de processo podem usar alertas inline quando precisam permanecer visíveis junto ao contexto, mas ações concluídas não devem ocupar espaço fixo na tela.
- **Campos bloqueados:** Inputs `readonly` e campos `disabled` devem ter aparência visual diferente dos campos editáveis, com fundo mais frio/opaco, sem glow de foco e contraste adequado nos temas claro e escuro. O usuário não deve ter falsa sensação de que um dado controlado pela SHZ ou pelo sistema pode ser editado.
- **Páginas de configuração densas:** Quando uma aba concentrar muitas seções, usar cards recolhíveis com ação principal pequena no topo da aba. O botão de salvar deve indicar o escopo real da operação; quando houver endpoints independentes, manter o botão de cada ação próximo da seção correspondente.
- **Relatórios imprimíveis:** Tabelas formais usam fonte mínima de 9 pt. Em datasets densos, combinar campos relacionados em células de duas linhas (ex.: contribuinte/CNPJ, cidade/UF e telefone/e-mail) antes de reduzir tipografia. O CSV preserva uma coluna por campo. Analíticos podem usar A4 paisagem; consolidações de até seis colunas preferem retrato.
- **Resultados dependentes de filtros:** Se o usuário alterar um filtro após gerar a consulta, não manter uma tabela antiga com aparência de atual. Limpar o resultado, atualizar os chips imediatamente e orientar a gerar novamente; impressão e exportação continuam usando a seleção corrente.

## 3. Comportamento
- Botões de "Salvar" devem mostrar um estado de `loading` durante o envio do AJAX para evitar cliques duplos.
- Login e demais acoes AJAX devem evitar reload completo da pagina.
- Graficos do dashboard usam ApexCharts com o laranja Sincomercio como cor principal.
- O tema deve vir no HTML inicial: `data-bs-theme="dark"` para SHZ e `data-bs-theme="light"` para Tenant. Um script inline no `<head>` lê `localStorage.getItem('sindg_theme')` e aplica imediatamente para evitar flash.
- A classe de corpo identifica o painel: `.panel-shz` ou `.panel-tenant`. Todo CSS de tema é escopado por essas classes combinadas com `html[data-bs-theme]`.
- **Toggle de tema:** Botão ícone no topbar — exibe ☀️ (sol) quando em dark mode (clica para ir a light) e 🌙 (lua) quando em light mode (clica para ir a dark). Persistido em `localStorage` com chave `sindg_theme`. Tooltip Bootstrap padrão com texto dinâmico.
- **Estilos de tema por painel:** Ambos os painéis suportam alternância claro/escuro. Estilos de fundo claro do painel tenant **devem** ser escopados com `html:not([data-bs-theme="dark"]) body.panel-tenant` para não vazarem no dark mode. Estilos exclusivos de dark do painel SHZ ficam em `html[data-bs-theme="dark"] body.panel-shz`. O painel SHZ também tem fallback de light mode em `html:not([data-bs-theme="dark"]) body.panel-shz`.
