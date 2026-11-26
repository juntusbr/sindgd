# 2026-05-07 - Polimento de Escritórios: Localização e Contribuintes Vinculados

## Objetivo
Melhorar a clareza do detalhe de Escritórios, evitando o termo ambíguo “Carteira” na interface cadastral.

## Entrega
- Coluna “Carteira” renomeada para “Contribuintes”.
- Aba “Carteira” renomeada para “Contribuintes vinculados”.
- Nova aba “Localização” no detalhe do escritório.

## Regras
- A mudança é apenas semântica/UX.
- O vínculo técnico continua em `companies.id_contador -> accountants.id`.
- “Carteira” permanece válido apenas no contexto bancário, como carteira de cobrança/remessa.
