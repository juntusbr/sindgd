# CSV Export: Bug Fixes + Tipo Receita Federal

**Data:** 2026-07-06

## Objetivo

Corrigir 6 bugs no exportador CSV e adicionar o novo tipo de importação `contribuintes_rf` para ingestão de planilhas da Receita Federal / Junta Comercial.

---

## Bugs corrigidos

| # | Prioridade | Descrição |
|---|-----------|-----------|
| 1 | Alta | Filtro `status` ignorado em `escritorios_completo`, `escritorios_legado`, `escritorios_certificados` — `accountantsComplete()` e `accountantsLegacy()` não recebiam `$filters` |
| 2 | Média | Truncamento silencioso em 10.000 linhas — export agora usa `fetch()` + blob; header `X-Csv-Truncated: 1` dispara toast de aviso |
| 3 | Média | `auditLog()` ausente no `export()` — ação `CSV_EXPORT` agora registrada no audit trail |
| 4 | Baixa | BOM UTF-8 ausente no export — assimetria com `template()` corrigida |
| 5 | Baixa | Sem botão de exclusão de preset na UI — adicionado botão "Excluir preset" com `DELETE /api/csv-import/export-presets/?id=N` |
| 6 | Baixa | `contributionLinks()` sem `LIMIT 10000` — único método que não tinha; adicionado |

## Novo tipo: `contribuintes_rf`

Tipo de importação para planilhas da Receita Federal / Junta Comercial recebidas periodicamente pelo sindicato com novas empresas registradas no município.

**Fluxo:** Usuário abre o XLSX, salva a Sheet 1 (Estabelecimentos) como CSV, faz upload no importador com tipo `contribuintes_rf`.

**Mapeamento de colunas RF → campos internos:**

| Coluna RF | Campo interno | Transformação |
|-----------|--------------|---------------|
| CNPJ (col 1) | `cnpj` | strip não-dígitos, validação padrão |
| Razão Social (col 2) | `razao_social` | direto |
| Porte (col 4) | `size_name_rf` | lookup em `company_sizes.name` do tenant |
| Capital Social (col 5) | `capital_social` | numérico direto |
| Data de Abertura (col 10) | `registered_at` | parse `d/m/Y`, `Y-m-d`, `d-m-Y`, serial Excel |
| Nome Fantasia (col 11) | `nome_fantasia` | direto |
| Situação Cadastral (col 13) | `situacao_cadastral` | "Ativa" → status=1, demais → status=0 |
| Telefone (col 20) | `phone` | direto |
| E-mail (col 22) | `email_1` | direto |
| Município IBGE (col 23) | `city_ibge` | lookup em `cities.code_ibge` do tenant |
| Tipo Logradouro (col 24) | `address_type` | prefixado ao logradouro |
| Logradouro (col 25) | `address` | direto (pós-prefixo) |
| Número (col 26) | `number` | direto |
| Complemento (col 27) | `complement` | direto |
| Bairro (col 28) | `district` | direto |
| CEP (col 29) | `zip_code` | pad zeros à esquerda até 8 dígitos |
| UF (col 30) | `city_uf` | direto |
| CNAE Principal (col 33) | `cnae_code` | lookup em `activities.cnae_code` do tenant |

**O que NÃO é importado:** Natureza Jurídica, Ente Federativo, Tipo (Matriz/Filial), Sócios (Sheet 3), atividades secundárias (Sheet 2). Empresa entra sem escritório e sem regime — operador completa depois.

**Sem exportação correspondente** — `contribuintes_rf` é só importação.

---

## Arquivos alterados

| Arquivo | Mudança |
|---------|---------|
| `app/Repositories/CsvExportRepository.php` | Bug 1 (filtros `accountantsComplete`/`accountantsLegacy`) + Bug 6 (`LIMIT` em `contributionLinks`) |
| `app/Controllers/CsvImportController.php` | Bug 1 (passa `$_GET`) + Bug 2 (header `X-Csv-Truncated`) + Bug 3 (`auditLog`) + Bug 4 (BOM) + `contribuintes_rf` nos match de `preview()` e `apply()` |
| `views/pages/importacao-csv.php` | Bug 2 (fetch+blob download + toast) + Bug 5 (botão excluir preset) + opção `contribuintes_rf` no select + `columnSets` |
| `app/Services/CsvImportCatalog.php` | `HEADER_MAP_CONTRIBUINTES_RF`, `contribuintes_rf` em `CSV_TYPES`, `template()`, `headerMap()` |
| `app/Services/CsvCompanyImportService.php` | Lookups RF (IBGE, porte por nome), pré-processamento RF (endereço, status, CEP), `fetchCitiesByIbgeMap()`, `csvDate()` com serial Excel e `d-m-Y` |

---

## Testes (tenant #9 — Homologação)

1. Exportar `escritorios_completo` com "Somente ativos" → inativos ausentes no CSV
2. Exportar tipo grande → spinner + toast "Exportação limitada" + arquivo baixado
3. Exportar qualquer tipo → `SELECT * FROM audit_logs WHERE action = 'CSV_EXPORT'` mostra entrada
4. Abrir CSV exportado no Excel Windows → acentos corretos
5. Criar preset → excluir preset → preset some do select
6. Salvar Sheet 1 do XLSX RF como CSV → upload com tipo `contribuintes_rf` → preview mostra linhas
7. Empresas com Situação Cadastral ≠ Ativa → status=0 no preview
8. CNAE sem match na base do tenant → `quality_flag: cnae_not_found` (linha aplica, campo NULL)
9. Apply → empresas aparecem no cadastro de contribuintes do tenant #9
