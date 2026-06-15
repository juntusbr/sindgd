# Segunda Via de Boletos Atualizados

## Objetivo
Adicionar segunda via consultiva para boletos em aberto ou parciais, recalculando multa e juros em tempo real sem alterar o histórico financeiro persistido.

## Entrega
- Endpoint JSON `GET /api/boletos/second-copy/?id={id}&reference_date=YYYY-MM-DD`.
- Página imprimível `GET /app/boletos/segunda-via/?id={id}&reference_date=YYYY-MM-DD`.
- Modal na tela `/app/boletos/` para escolher data de referência e visualizar o total atualizado.
- Botão "2a via" disponível apenas para boletos `open` e `partial`.
- Auditoria consultiva e log técnico para preview/impressão.

## Regras
- Preview e impressão não atualizam `fine_amount`, `interest_amount`, `total_due_amount` nem `charges_calculated_at`.
- Boletos `paid` e `cancelled` retornam `409 Conflict`.
- O cálculo usa `CalculationService`, vencimento efetivo, data de referência e percentuais de mora do tipo de contribuição.
- A saída é HTML imprimível; PDF nativo, linha digitável e código de barras real ficam para evolução bancária/CNAB.

## Arquivos Principais
- `app/Controllers/BoletoController.php`
- `views/pages/boletos.php`
- `public/index.php`
- `public/api/boletos/second-copy/index.php`
- `public/app/boletos/segunda-via/index.php`
- `docs/api_endpoints.md`
- `docs/architecture/cadastros_master_data.md`
- `docs/roadmap/segunda-via-boletos-atualizados.md`
