# 2026-05-08 — Busca de Cidade e Replicação de Feriados Municipais

## Entrega
- Select de cidade na aba **Feriados** (modal e filtro de listagem) convertido para `SindGSearchableSelect` com busca por nome/UF.
- Banner contextual que aparece automaticamente quando o ano selecionado (atual ou futuro) não possui feriados municipais cadastrados.
- Botão **Replicar ano anterior** que copia todos os feriados municipais do ano anterior para o ano selecionado, incrementando apenas o ano na data.

## Arquivo alterado
- `views/pages/master_data.php` — aba Feriados

## Regras
- O `SindGSearchableSelect` é re-aplicado a cada chamada de `syncHolidayCitySelect()`, que reconstrói o innerHTML dos selects após carregar as cidades. O `enhance()` destrói o overlay anterior automaticamente.
- O filtro (`holidaysCityFilter`) usa `allowClear: true`; o campo de formulário (`holidayCityId`) é obrigatório, sem clear.
- O banner só aparece quando: ano ≥ ano atual, nenhum filtro de cidade ativo, escopo não travado em "Nacionais" e zero feriados municipais no resultado.
- A replicação busca os municipais do `ano - 1` e cria cópias com o ano incrementado (`String(toYear) + date.slice(4)`).
- Duplicatas são detectadas no frontend por `city_id + MM-DD` antes de qualquer POST; feriados já existentes para o ano são ignorados silenciosamente.
- Feriados do ano anterior **não são deletados** — permanecem para auditoria histórica de cálculos de vencimento.
- Feriados nacionais (`tenant_id NULL`) nunca são tocados pelo fluxo de replicação.
- `window.replicateHolidays` exposto no escopo global para compatibilidade com `onclick` inline.

## Fora do escopo
- Sync automático de feriados municipais via API externa (mantido manual).
- Botão de replicação para anos históricos (banner não aparece para anos anteriores ao atual).
