# 2026-05-07 - Polimento de selects no wizard de Contribuintes

## Objetivo
Melhorar a operação do cadastro de Contribuintes quando os cadastros base crescem, evitando selects longos e difíceis de navegar.

## Entrega
- Cidade da base com busca por nome, UF e IBGE.
- CNAE principal com busca por código e descrição.
- CNAEs secundários com busca, múltipla seleção e chips removíveis.
- Escritório com busca por nome, documento e nome fantasia quando disponíveis.
- Tipos de contribuição aplicáveis trocados de multi-select para checkboxes dinâmicos.
- Helper reutilizável `SindGSearchableSelect` criado para replicar o padrão em outras telas.
- Boletos recebeu busca em filtro de contribuinte, geração em lote e candidatos de conciliação.
- Tipos de Contribuição recebeu busca nos vínculos múltiplos de regimes e portes.
- Relatórios e Mala Direta receberam busca nos filtros de Cidade, CNAE e Escritório.

## Regras
- Sem migration e sem dependência externa como Select2 ou TomSelect.
- Os selects originais continuam sincronizados por baixo para preservar o payload atual.
- `company_contribution_types` continua sendo a fonte das contribuições aplicáveis.
- Contribuintes foi o piloto aprovado; a primeira replicação foi aplicada em Boletos, Tipos de Contribuição, Relatórios e Mala Direta.
