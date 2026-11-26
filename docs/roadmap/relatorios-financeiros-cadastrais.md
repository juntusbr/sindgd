# Relatórios Financeiros e Cadastrais

Status: Fase 16 entregue em 2026-05-06 como central HTML + CSV.

## Contexto
A auditoria legada descreve relatórios de contribuições pagas, em aberto, extratos financeiros, listagens cadastrais, resumos por cidade, CNAE, escritório, porte e tipo de arrecadação.

## Problema Atual
O módulo de Arrecadação já consolida dados reais, mas ainda não cobre todos os relatórios formais, exportações e wizards do legado.

## Proposta de Evolução
- Criar central de relatórios com filtros salvos por sessão.
- Relatórios financeiros:
  - extrato de contribuições;
  - pagas;
  - em aberto/inadimplência;
  - dia a dia;
  - por tipo de contribuição;
  - por município;
  - por CNAE;
  - por escritório.
- Relatórios cadastrais:
  - contribuintes;
  - escritórios;
  - CNAEs;
  - cidades;
  - cancelados/inativos;
  - data de cadastro.
- Exportar CSV inicialmente; PDF/Excel como evolução.
- Registrar em log/auditoria exportações com filtros usados.

## Entregue na Fase 16
- Central `/app/relatorios/`.
- Permissões `tenant.feature.relatorios`, `tenant.relatorios.view` e `tenant.relatorios.export`.
- Relatórios financeiros: extrato, pagamentos, inadimplência e consolidação por tipo, cidade, CNAE, escritório, porte ou regime.
- Relatórios cadastrais: contribuintes, escritórios e resumo de cadastros base.
- Exportação CSV com `;`, limite de 10.000 linhas e `REPORT_EXPORT` em `audit_logs`.

## Próximas Evoluções
- PDF e Excel.
- Relatórios salvos por usuário.
- Agendamento/envio automático por e-mail.
- Dashboards comparativos entre exercícios.

## Impacto Esperado
- Dá ao sindicato visão 360 graus de arrecadação e base cadastral.
- Reduz dependência de consultas diretas no banco.
- Apoia cobrança, fiscalização e prestação de contas.

## Critério de Aceite
- Filtros por período, status, tipo, cidade, CNAE, escritório e porte.
- Exportação respeita tenant e permissões.
- Relatórios com dados sensíveis exigem permissão administrativa.
- Exportações registram usuário, data, filtros e volume retornado.
