# 2026-05-06 - Relatórios Financeiros e Cadastrais

## Objetivo
Criar uma central gerencial em `/app/relatorios/` para consultas financeiras e cadastrais, separando relatórios formais do painel operacional de Arrecadação.

## Entrega
- Migration `035_reports_center.sql` com permissões de feature, visualização e exportação.
- View `/app/relatorios/` com filtros, cards, tabelas HTML e exportação CSV.
- APIs `/api/relatorios/*` para extrato financeiro, contribuições pagas, inadimplência, consolidações, contribuintes, escritórios e cadastros base.
- Impressão formal em `/app/relatorios/imprimir/`, abrindo HTML A4 imprimível com cabeçalho institucional, filtros aplicados e tabela formatada a partir do mesmo dataset do CSV.
- O relatório imprimível de Extrato inclui quadro-resumo por tipo de contribuição, inspirado no legado, com total de contribuições, contribuições pagas, valor total e contribuições em aberto.
- Ajuda contextual com abas para visão geral, uso de filtros e modelos equivalentes ao legado.
- O modelo “Tipo de contribuição” em “Resumos / Consolidação” corresponde ao resumo por tipo de arrecadação do legado.
- O resumo por tipo de contribuição agrupa por descrição e exercício, exibindo número de empresas, líquido/previsto e recebido.
- Compatibilidade com atalhos do legado:
  - Listagens de contribuintes por código, alfabética, atividade, escritório, município, município/atividade, município/escritório, cancelados e data de cadastro.
  - Resumos por atividade, escritório, município, município/atividade, município/escritório e tipo de arrecadação.
  - Contribuições pagas em modo analítico, geral, dia a dia e por município.
  - Contribuições em aberto em modo analítico, geral e dia a dia.
  - Listagem de protocolos/hash REPIS.
- Sidebar com item Relatórios quando a feature e a permissão estão ativas.

## Regras
- Relatórios são somente leitura.
- Exportações CSV exigem `tenant.relatorios.export`.
- Impressão formal também exige `tenant.relatorios.export` e registra `REPORT_PRINT`.
- Exportações registram `REPORT_EXPORT` em `audit_logs` e log técnico semanal.
- Todo filtro é tenant-scoped pela sessão.

## Fora de Escopo
- PDF nativo.
- Excel.
- Relatórios salvos/agendados.
