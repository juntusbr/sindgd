# Fase 9: Arrecadação Operacional

## Objetivo
Transformar `/app/arrecadacao/` em painel financeiro real sobre boletos, lotes, tipos de contribuição e pagamentos.

## Entrega
- Cards consolidados com boletos emitidos, pagos, parciais, abertos, vencidos e cancelados.
- Valores previsto, recebido, em aberto, vencido e taxa de inadimplência.
- Abas por tipo de contribuição, inadimplência por contribuinte, lotes e pagamentos recentes.
- Impressão operacional em `/app/arrecadacao/imprimir/`, com filtros aplicados, cards, valores por tipo, inadimplência, lotes e pagamentos recentes.
- Exportação CSV filtrada com log técnico.
- Sidebar habilitada quando `tenant.feature.arrecadacao` e `tenant.arrecadacao.view` existem.

## Endpoints
- `GET /api/arrecadacao/stats/`
- `GET /api/arrecadacao/by-type/`
- `GET /api/arrecadacao/overdue/`
- `GET /api/arrecadacao/batches/`
- `GET /api/arrecadacao/payments/`
- `GET /api/arrecadacao/export/`
- `GET /app/arrecadacao/imprimir/`

## Decisões
- Arrecadação é leitura, consolidação e exportação.
- Geração, baixa e cancelamento de títulos continuam em `/app/boletos/`.
- Baixa manual aparece como origem `manual`.
- CNAB, remessa, retorno e conciliação automática ficam para roadmap futuro.
