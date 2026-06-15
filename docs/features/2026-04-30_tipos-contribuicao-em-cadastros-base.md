# Tipos de Contribuição em Cadastros Base

## Objetivo
Reposicionar Tipos de Contribuição como cadastro base financeiro, alinhado ao sistema legado e à organização de Master Data do SindG.

## Entrega
- Nova aba “Tipos de Contribuição” em `/app/master-data/`.
- CRUD da aba usando as APIs existentes `/api/contribution-types/*`.
- Busca por código, descrição, conta, regime e porte.
- Modal com conta corrente, periodicidade, obrigatoriedade para certificado, regimes e portes aplicáveis.
- Remoção da rota visual duplicada `/app/contribution-types/`.

## Decisão
`contribution_types` continua sendo a fonte dos tipos de arrecadação/contribuição. A tela de CCT permanece separada em `/app/cct/`, porque representa tabelas de valores por exercício e versão.
