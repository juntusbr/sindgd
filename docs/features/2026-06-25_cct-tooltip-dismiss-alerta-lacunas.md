# CCT/Tabelas de Valores — tooltip padrão nas badges + dispensar alerta de lacunas

## Contexto

Revisão da tela CCT (`views/pages/cct.php`) — a tabela em si está no padrão correto (client-side, só 135 linhas no tenant 13, sem risco de performance, nada alterado). Dois problemas pontuais corrigidos:

1. As badges `Em uso` (`useBadge()`), `Gaps`/`Incompleta` (`gapBadge()`) usavam só o atributo `title`, sem `data-bs-toggle="tooltip"`/`aria-label`, e a tela nunca inicializava tooltips Bootstrap — o `title` não aparecia como tooltip estilizado.
2. O alerta `#rateGapsAlert` (lista de tabelas CCT progressivas com lacunas/sem faixa final aberta) aparecia permanentemente a cada carregamento, sem opção de dispensar — para o tenant 13 isso já é uma lista de 12 grupos, redundante com a flag "Incompleta"/"Gaps" que já existe em cada linha da tabela.

## Mudanças

### Tooltip padrão
- `useBadge()` e `gapBadge()` agora incluem `data-bs-toggle="tooltip" aria-label="..."`, mesmo padrão já usado em `views/pages/companies.php` (`cnpjQualityBadges()`/`emailQualityBadge()`).
- Nova função `initTooltips()`, chamada ao final de `renderRates()` — inicializa (`bootstrap.Tooltip.getOrCreateInstance`) todos os elementos com `data-bs-toggle="tooltip"` renderizados na tabela.

### Dispensar alerta de lacunas
- Botão "Dispensar" dentro do próprio alerta — esconde a seção inteira (decisão do usuário: um único botão para todo o alerta, não por grupo individual).
- Persistência em `localStorage`, chave `sindg_cct_gap_dismissed_${tenantId}` (escopada por tenant, usando a nova constante `cctTenantId`) — guarda as chaves (`gapGroupKey()`, já existente) dos grupos presentes no momento do dismiss.
- **Resurgimento automático**: a cada `renderGapAlert()`, compara as chaves dos grupos atuais com as dispensadas — se **todas** já foram dispensadas, mantém oculto; se aparecer **qualquer grupo novo** (outro tipo/exercício/versão com lacuna que não existia no momento do dismiss), o alerta volta a aparecer normalmente (com todos os grupos atuais). Isso evita que o dismiss esconda permanentemente um problema novo e diferente do que foi visto/dispensado.
- Sem alteração de backend — estado puramente de UI no navegador, mesmo nível de persistência já usado para tema (`sindg_theme`, `views/layouts/main.php`).

## Arquivos modificados
- `views/pages/cct.php` (único arquivo tocado).

## Validação
- `php -l views/pages/cct.php` e `node --check` do `<script>` inline extraído — sem erros.
- Revisão lógica: `gapGroupsWithIssues()` agora inclui `key` (= `gapGroupKey(item)`) em cada grupo retornado, usado tanto pela lista renderizada quanto pelo dismiss.
- Não há teste de browser automatizado neste ambiente — validação visual (tooltip estilizado ao passar o mouse, botão "Dispensar" escondendo e voltando a aparecer com grupo novo) depende de teste manual do usuário na tela real.
