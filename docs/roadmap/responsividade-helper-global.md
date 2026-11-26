# Helper global de responsividade

## Contexto
Avaliação da responsividade do sistema encontrou: nenhuma media query no CSS global (`public/assets/css/style.css`). Toda a responsividade de grids/toolbars era resolvida individualmente, página por página, com resultado inconsistente.

## Problema atual (antes desta fase)
- **Bom** (já com 2-3 breakpoints bem feitos): `mala_direta.php` (`.mailing-toolbar`), `arrecadacao.php` (`.arrecadacao-toolbar`).
- **Bug real confirmado**: `escritorios.php` usava `col-md-6 col-lg-4` + 3× `col-md-3 col-lg-2` — em breakpoint `md` (768-991px) somava 15 de 12 colunas Bootstrap, estourando e quebrando linha de forma não intencional.
- **Sem fallback de tablet**: `cct.php` (grid Bootstrap de 8 campos, sem `col-lg`, sem breakpoint de 768px).
- **Só 1 breakpoint**: `boletos.php` (`.boletos-toolbar`).
- Sidebar (`navbar-expand-lg`) só colapsava abaixo de 992px — tablet (768-991px) ficava com sidebar sempre aberta.
- Gráficos do dashboard (ApexCharts) com altura fixa em pixel, sem reduzir em mobile.

## Proposta de evolução
1. Classe utilitária única `.sindg-filter-grid` em `public/assets/css/style.css`, usando `grid-template-columns: repeat(auto-fit, minmax(160px, 1fr))` — o próprio CSS Grid decide quantas colunas cabem em cada largura, sem precisar de `@media` por contagem de campos. Rede de segurança `@media (max-width: 576px)` força 1 coluna em celular.
2. Migração das páginas (escritorios → cct → mala_direta/arrecadacao → boletos → companies/relatorios/repis parcial) trocando classes próprias pela utilitária — sem alterar nenhum campo/funcionalidade, só a camada de layout. Páginas com JS dependente da classe antiga (`mala_direta.php`) mantêm as duas classes juntas no HTML.
3. Sidebar: `navbar-expand-lg` → `navbar-expand-md` em `views/layouts/main.php`, cobrindo a faixa de tablet retrato.
4. Gráficos: config nativa `responsive` do ApexCharts (`breakpoint: 768, options: {chart: {height: 240}}`) nos 5 charts de `tenant_dashboard.php`, com `.dashboard-chart { min-height: 240px }` sincronizado em mobile.

## Impacto esperado
- Fonte única de verdade para responsividade de grids — próximas telas não precisam reinventar breakpoints.
- Corrige o bug real de overflow em `escritorios.php`.
- Sidebar livre em tablet, mais espaço útil de conteúdo.
- Gráficos do dashboard legíveis em mobile sem espaço vazio.

## Critério de aceite
- Nenhuma tela migrada perde funcionalidade de filtro/JS.
- Checklist manual em 375px/800px/1400px por página migrada: sem campo cortado, sem overflow horizontal, botões visíveis/clicáveis.
- Sidebar testada em 768/800/991/992/1024px.
- `php -l` + `node --check` sem erros em todos os arquivos tocados.

## Entregue (2026-06-25)
- `.sindg-filter-grid` criada em `public/assets/css/style.css` (auto-fit + minmax(160px,1fr), safety breakpoint 576px) + `.dashboard-chart` com `min-height: 240px` em `@media (max-width: 768px)`.
- Migradas para a classe nova: `escritorios.php` (corrigiu o overflow real de 15/12 colunas em `md`), `cct.php`, `mala_direta.php` (`.mailing-toolbar`/`.mailing-advanced-toolbar` mantidas no HTML por dependência de seletor JS, perderam só o CSS de layout), `arrecadacao.php` (mesmo tratamento, sem dependência JS confirmada), `boletos.php` (só `.boletos-toolbar` — os outros 4 toolbars da página, remittance/return/instruction/tools, ficaram fora desta rodada por terem layout assimétrico de propósito), `companies.php` (grid principal de filtros — tinha o mesmo tipo de overflow de `escritorios.php`, só que pior: 22 de 12 colunas em `md`), `relatorios.php` (`.reports-toolbar`/`.reports-advanced-toolbar`, mesmo cuidado de manter classe antiga por dependência JS).
- **Não migrado de propósito**: `repis.php` (`.repis-toolbar`/`.repis-filter-grid`/`.repis-summary-grid`) — são grids assimetricamente dimensionados (larguras de coluna diferentes por campo), não o padrão "N campos uniformes" que a classe genérica resolve; já tinham fallback de tablet funcional, ficaram como estão.
- Sidebar: `navbar-expand-lg` → `navbar-expand-md` em `views/layouts/main.php` — alinhou com o breakpoint que o `<header>`/topbar já usava (`navbar-expand-md`), que estava inconsistente com a sidebar antes desta mudança.
- Gráficos: chave `responsive: [{breakpoint: 768, options: {chart: {height: 240}}}]` adicionada nos 5 `new ApexCharts(...)` de `tenant_dashboard.php`.
- Validado: `php -l` e `node --check` (script inline extraído) sem erros em todos os 9 arquivos tocados. Sem teste de browser automatizado neste ambiente — checklist visual em 375/800/1400px e nos breakpoints exatos da sidebar fica para validação manual do usuário.

## Entregue (2026-06-25, parte 2) — colunas progressivas de tabela + modal de Detalhes em Boletos

Levantamento das 3 tabelas mais usadas: Contribuintes e Escritórios já tinham modal "Detalhes" completo (cobre tudo que se esconderia da tabela). Boletos não tinha — decisão: criar o modal antes de esconder qualquer coluna.

- **Modal `boletoDetailsModal`** novo em `boletos.php` — reaproveita o padrão `.details-grid`/`.detail-item` (movido de `companies.php` pra `style.css`, já que passou a ser usado em 2 telas — mesmo motivo do `.sindg-filter-grid`). `openBoletoDetails(item)` monta tudo com dados já carregados em memória (array `boletos`), sem chamada de API nova: protocolo, nosso número, banco/agência/conta, tipo de contribuição + versão CCT, datas, valores/encargos, fonte do pagamento, PIX completo, e-mail do escritório. Botão "Detalhes" passa a ser sempre visível na coluna Ações (antes a coluna inteira só existia se o usuário tivesse alguma permissão de gestão).
- **Colunas progressivas** — revisado a pedido do usuário: em vez de 2 blocos (768px + 1100px), uma régua de classes `.d-none-until-{800,900,1000,1100,1200,1300}` em `style.css`, escondendo **1 coluna a cada 100px** a partir de 1300px (a mais dispensável desaparece primeiro, a mais importante por último, antes do piso de colunas sempre visíveis):
  - **Boletos** (sempre visíveis: Contribuinte/Vencimento/Valor/Status/Ações): Pix→1300, Protocolo→1200, Fonte→1100, Pagamento→1000, Exercício→900, Tipo→800.
  - **Contribuintes** (sempre visíveis: Contribuinte/CNPJ/Status/Ações): Enquadramento→1300, CNAE principal→1200, Cidade/UF→1100.
  - **Escritórios** (sempre visíveis: Escritório/Status/Ações): Carteira→1300, Responsável técnico→1200, Contato→1100, Documento→1000.
  - **Contas** (`master_data.php`, sempre visíveis: Banco/Conta/Status/Ações): Tipo→1300, Convênio→1200, Agência→1100, Finalidade interna→1000. Não tinha modal de detalhe nenhum (nem pros usuários sem permissão de gestão) — criado `accountDetailsModal`/`openAccountDetails()`, mesmo padrão `detailBlock()` já usado no modal de Tipos de Contribuição da mesma tela.
  - **Tipos de Contribuição** (`master_data.php`, sempre visíveis: Descrição/Status/Ações): Certificado→1300, Portes→1200, Regimes→1100, Periodicidade→1000, Conta→900. Já tinha modal de detalhe completo (`openContributionTypeDetails`), nenhuma mudança de segurança necessária.
- **Achado adicional**: dentro do modal de detalhes de Tipos de Contribuição, a sub-tabela "Valores CCT cadastrados" renderizava **todas** as linhas de uma vez, sem paginação — confirmado com dados reais que isso já é um problema hoje, não só teórico: "Contribuição Patronal" tem 65 linhas, "Contribuição Sindical" tem 70 (tenant 13), crescendo a cada exercício novo. Corrigido: `SindGTablePager` (client-side, `data-page-size="10"`) aplicado na tabela (`#ctDetailsCctTable`). O filtro de Exercício/Status, que antes só escondia linhas via `d-none` (e ficaria incompatível com a paginação, já que as duas brigariam pela mesma classe), foi reescrito pra reconstruir o `tbody` a partir do dataset completo guardado em memória (`state.contributionTypes.detailsRows`) — o `MutationObserver` interno do `table_pager.js` detecta a troca de linhas e repagina automaticamente.
  - **CCT/Tabelas de Valores** (`cct.php`, 11 colunas de dado + Ações, sempre visíveis: Exercício/Faixa-Porte/Valor-Parcela/Status/Ações): Tipo→1400 (redundante com o cabeçalho de grupo da tabela, que já mostra tipo/exercício/versão), Vencimento CCT→1300, Dt. Decisão→1200, Máximo→1100, Mínimo→1000, Alíquota→900, Versão→800. Régua estendida com um 7º degrau (`.d-none-until-1400`) por ter mais colunas que as tabelas anteriores. Não tinha modal de detalhe nem botão "Detalhes" pra usuários sem permissão de gestão (só o modal de edição, restrito) — criado `rateDetailsModal`/`openRateDetails()`. Corrigido de propósito: o listener de clique da tabela (`ratesTableBody.addEventListener`) estava inteiro dentro do bloco `if (canManageRates)`, então usuários só-leitura não tinham nenhum clique funcionando na tabela — movido para fora do bloco condicional (assim como o `data-action="details"`), mantendo edição/status/exclusão como cases internos que só existem como botão quando `canManageRates`.
- **Breakpoint customizado `.d-none-until-1100`** criado em `style.css` — Bootstrap não tem breakpoint nativo entre `lg` (992px) e `xl` (1200px); decisão do usuário foi usar 1100px pra essa camada (telas largas mas não totalmente, como laptop em split-view, já se beneficiam de menos colunas).
- **Não tocadas** (fora do escopo combinado): CCT e REPIS — sem modal de apoio em nenhuma das duas, uso mais esporádico.
- Colspan das linhas "nenhum resultado"/"carregando" não precisou mudar — conta o total de colunas do DOM (visíveis ou não via CSS), e ficou até mais simples em `boletos.php` (a coluna Ações deixou de ser condicional, então o colspan deixou de ser `${condição ? 11 : 10}` e passou a ser sempre `11`).
- Validado: `php -l` + `node --check` sem erros em `boletos.php`, `companies.php`, `escritorios.php`; chamada real a `BoletoController::list()` confirmou que todos os campos usados no modal (`rate_version`, `accountant_email`, `bank_code_febraban`, `pix_status`, `pix_end_to_end_id`, `payment_notes` etc.) já vêm no payload de listagem.

## Entregue (2026-06-26) — 3 ajustes pontuais em Boletos e Adimplência

- **Botão "✉ Enviar filtrados" estourando o card em telas >1300px** (`boletos.php`): causa era o bug clássico de "grid item overflow" — item de CSS Grid com `min-width: auto` recusando encolher abaixo da largura mínima de um filho flex com `flex-nowrap`. Removida a classe `flex-nowrap` do `.btn-list` e adicionado `min-width:0` no próprio item do grid — corrige a causa estrutural, não uma faixa de largura específica.
- **Tabelas sem paginação no modal de envio em lote** ("Boletos que serão enviados"/"Boletos ignorados no lote", `#emailBatchDetailsModal`): mesmo padrão já usado nesta sessão pra "Valores CCT cadastrados" — `SindGTablePager` (client-side, `data-page-size="10"`) aplicado à tabela única reaproveitada pelos dois casos (`#emailBatchDetailsTable`), reinicializado (`init()` idempotente + `setPage(1)`) cada vez que `openEmailBatchDetails(kind)` reconstrói as linhas. De passagem, corrigido um colspan fixo em `3` que devia ser `4` quando `kind === 'ignored'` (cabeçalho com 4 colunas nesse caso).
- **Modal "Diagnóstico de geração"**: campo Exercício tinha um `form-hint` inline que deixava essa coluna mais alta que as outras, desalinhando a linha — substituído por um ícone `ⓘ` com tooltip Bootstrap (mesmo padrão de `cct.php`), cujo conteúdo continua dinâmico (`refreshDiagnosticExerciseOptions()` agora atualiza a tooltip via `getOrCreateInstance(...).setContent(...)` em vez de `textContent`). A linha de filtros migrou pra `.sindg-filter-grid`. Adicionado filtro de Situação (Com boleto/Sem boleto/Sem valor CCT) — frontend manda `status` como query param só quando preenchido; backend (`BoletoController::generationDiagnostics()`) filtra `$rows` por status **depois** de calcular o `$summary` sobre o total geral (os cards de resumo não mudam com o filtro, só a tabela). Validado com chamada real: filtro por `missing`/`generated`/`no_rate` retornando só linhas do status pedido, summary inalterado entre as chamadas.
