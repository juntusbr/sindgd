# 2026-08-03 — Listagem de Contribuintes Agrupada por Município

**Data:** 2026-08-03  
**Status:** Entregue

## Contexto

A Listagem de Escritórios por Município já exibia linhas de cabeçalho de grupo a cada
mudança de cidade, ordenando os registros por cidade → nome. A Listagem de
Contribuintes usava `setRows()` com tabela plana e sortável por coluna — padrão
inconsistente com o relatório irmão.

## O que foi implementado

### Tela (`views/pages/relatorios.php`)

- Nova função auxiliar `contribuinteCityLabel(row)`: formata `city_name/city_uf`,
  retornando "Sem cidade" para contribuintes sem vínculo territorial.
- `renderContribuintes()` no modo normal (não cancelados):
  - Passa `{sortable: false}` para `setHead()` — clicar em coluna quebraria os grupos.
  - Ordena client-side: "Sem cidade" por último → cidade → razao_social.
  - Injeta `<tr class="reports-city-group-row">` a cada mudança de município,
    com `colspan="8"` cobrindo todas as colunas.
  - Chama `SindGCopy.refresh()` e `SindGTablePager.init().refresh()` explicitamente
    (padrão do `renderEscritorios`).
- Modo "cancelados" não é afetado — permanece tabela plana sortável por coluna.

### Impressão (`app/Controllers/RelatoriosController.php` e `views/relatorios/templates/print.php`)

- `printSortRequest()`: quando `report === 'contribuintes'` e `company_order !== 'cancelled'`,
  retorna `source: 'default_contribuintes_city'` com coluna/índice vazios
  (mesmo padrão de `'default_accountants_city'` para escritórios).
- `applyPrintSort()`: detecta o source `default_contribuintes_city` e executa sort
  multi-coluna: "Sem cidade" por último → Cidade → UF → Contribuinte (via `strcasecmp`).
- `print.php`: detecta `$isContribuintes` (report = contribuintes + coluna Cidade
  presente nos headers); durante o loop da tbody injeta `<tr class="group-row">`
  a cada mudança de `Cidade/UF`, usando os mesmos índices de coluna do dataset.

## Arquivos modificados

| Arquivo | Mudança |
|---|---|
| `views/pages/relatorios.php` | `contribuinteCityLabel()`; refatoração de `renderContribuintes()` modo normal |
| `app/Controllers/RelatoriosController.php` | `printSortRequest()` — branch contribuintes; `applyPrintSort()` — sort multi-coluna por source |
| `views/relatorios/templates/print.php` | `$isContribuintes`, `$contribuinteCityIndex`, `$contribuinteUfIndex`; injeção de `group-row` no loop |
