# 2026-05-06 - Relatórios Financeiros e Cadastrais

## Objetivo
Criar uma central gerencial em `/app/relatorios/` para consultas financeiras e cadastrais, separando relatórios formais do painel operacional de Arrecadação.

## Entrega
- Migration `035_reports_center.sql` com permissões de feature, visualização e exportação.
- View `/app/relatorios/` com filtros, cards, tabelas HTML e exportação CSV.
- APIs `/api/relatorios/*` para extrato financeiro, contribuições pagas, inadimplência, consolidações, contribuintes, escritórios e cadastros base.
- Impressão formal em `/app/relatorios/imprimir/`, abrindo HTML A4 imprimível com cabeçalho institucional, filtros aplicados e tabela formatada a partir do mesmo dataset do CSV.
- A impressão usa perfis fixos por relatório, fonte tabular mínima de 9 pt e células compostas para preservar todos os dados sem comprimir a leitura. Analíticos densos usam A4 paisagem; consolidações de até seis colunas usam retrato.
- O relatório imprimível de Extrato inclui quadro-resumo por tipo de contribuição, inspirado no legado, com total de contribuições, contribuições pagas, valor total e contribuições em aberto.
- Ajuda contextual com abas para visão geral, uso de filtros e modelos equivalentes ao legado.
- O modelo “Tipo de contribuição” em “Resumos / Consolidação” corresponde ao resumo por tipo de arrecadação do legado.
- O resumo por tipo de contribuição agrupa por descrição e exercício, exibindo número de empresas, líquido/previsto e recebido.
- Relatório cadastral **Escritórios**:
  - Mostra a listagem agrupada por cidade do escritório.
  - Na UI, quando **Escritórios** é selecionado, o filtro **Status cadastro** fica no topo, ao lado de **Relatório**, por ser o filtro mais usado desse relatório.
  - Mantém filtros contextuais de cidade do contribuinte, cidade do escritório, CNAE, regime, porte, REPIS e mala direta.
  - A tabela operacional é enxuta: Escritório, Responsável, Cidade, Contato, Contribuintes e REPIS.
  - Exportação e impressão removem Documento, CRC, Status CRC e Status, pois esses campos não são necessários para o relatório solicitado.
  - A coluna de e-mails exportada/impressa lista todos os e-mails conhecidos do escritório: e-mail geral do cadastro e e-mails dos contatos ativos, sem duplicar endereços.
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
- Em relatórios de pagamentos, `Valor Líquido = max(Valor pago pelo contribuinte - Tarifa bancária - Repasse SITCS, 0)`. Desconto e juros já compõem o valor efetivamente pago e não são reaplicados sobre baixas parciais ou manuais.
- Linha, subtotal mensal, resumo, CSV e impressão usam a mesma regra de valor líquido.
- A ordenação da impressão é aplicada no banco antes da paginação. Resumos são calculados sobre todo o conjunto filtrado, independentemente do bloco aberto.
- A impressão integral é permitida até 10.000 registros. Volumes maiores usam blocos numerados e nunca são truncados silenciosamente.
- Exportações registram `REPORT_EXPORT` em `audit_logs` e log técnico semanal.
- Todo filtro é tenant-scoped pela sessão.
- O filtro **REPIS** em relatórios cadastrais usa `companies.status_repis`:
  - Em **Contribuintes**, filtra diretamente os contribuintes marcados ou não marcados como REPIS.
  - Em **Escritórios**, filtra os contribuintes vinculados ao escritório. Quando REPIS está ativo, a listagem considera apenas escritórios com contribuintes que atendem ao filtro e as contagens passam a refletir esses vínculos filtrados.
  - O relatório **Protocolos REPIS** é independente: lista registros de `repis_authorizations` e não deve ser confundido com a flag cadastral `companies.status_repis`.

## Fora de Escopo
- PDF nativo.
- Excel.
- Relatórios salvos/agendados.
