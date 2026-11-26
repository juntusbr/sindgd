# 2026-04-30 - Histórico de Contribuições em Contribuintes

## Objetivo
Aproximar o cadastro de Contribuintes do fluxo do legado, permitindo consultar o histórico financeiro do contribuinte sem mover ações transacionais de Boletos para essa tela.

## Entrega
- A grid de `/app/contribuintes/` ganhou ações contextuais para Contribuições e Certificados.
- Contribuições abre modal consultivo com dados de `GET /api/boletos/?company_id={id}`.
- O modal exibe resumo financeiro, filtros locais por exercício/status e tabela de boletos do contribuinte.
- `/app/boletos/` passou a aceitar query string inicial para `company_id`, `status`, `exercise_year` e `contribution_type_id`.

## Regras
- Contribuintes apenas consulta histórico financeiro.
- Geração, baixa, cancelamento e reabertura continuam em `/app/boletos/`.
- Certificados permanece como ação informativa, pois o sistema externo é responsável por emissão e histórico.
- IE e NIRE continuam manuais; evolução de consulta fiscal especializada está no roadmap.
