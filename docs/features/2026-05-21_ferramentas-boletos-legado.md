# 2026-05-21 - Ferramentas de Boletos do Legado

## Objetivo
Trazer para `/app/boletos/` os fluxos úteis da aba Ferramentas do legado, sem reproduzir exclusões físicas perigosas.

## Entrega
- Card "Ferramentas" na página de Boletos.
- Impressão em lote filtrada, com ordenação por:
  - Cidade + Escritório + Contribuinte;
  - Cidade + Contribuinte;
  - Escritório + Contribuinte;
  - Contribuinte.
- View `GET /app/boletos/impressao-lote/` que imprime todos os boletos filtrados em um único HTML, um boleto por página.
- Endpoint `GET /api/boletos/tools/print-list/` mantido como apoio técnico/compatibilidade para listar boletos imprimíveis.
- Cancelamento auditado por lote via `POST /api/boletos/tools/cancel-batch/`.
- Relação de boletos enviados em remessa CNAB:
  - `GET /api/boletos/remittances/items/?remittance_id={id}`;
  - `GET /api/boletos/remittances/export/?id={id}`.

## Regras
- Impressão em lote usa a segunda via existente e não altera estado de negócio.
- A relação de remessa exibe o que foi enviado ao banco e permite exportação CSV operacional, substituindo o Excel do legado.
- Cancelamento em lote exige exercício, tipo de contribuição e justificativa.
- Cancelamento em lote só cancela boletos locais em aberto, sem valor pago, sem registro API e sem remessa bancária.
- Boletos pagos, parciais, registrados ou remetidos são ignorados e exigem fluxo financeiro/bancário próprio.

## Decisão de Produto
O item legado "Exclusão de Exercício/Tipo de Contribuição" foi substituído por cancelamento auditado. A exclusão física não será reintroduzida porque apaga histórico financeiro-jurídico.
