# Dashboard — Visão por Exercício

## Motivação

O dashboard do tenant (`DashboardController` + `views/pages/tenant_dashboard.php`) sempre usou **ano calendário** (`created_at`/`paid_at`/`registered_at`) para agrupar/filtrar cards e a série de arrecadação. Isso é correto para a leitura de sazonalidade (quando o dinheiro entra/sai, picos e quedas) — não foi alterado.

Mas existe uma pergunta de gestão diferente, que o dashboard não respondia: **"quanto do que foi cobrado para o exercício financeiro X já foi arrecadado?"** Um boleto do exercício 2026 é gerado em 2025, vence majoritariamente em 2026, mas pode ser pago em 2025, 2026 ou depois (`boletos.exercise_year` é independente das datas de calendário). Agrupar essa pergunta por ano calendário misturaria pagamentos de períodos diferentes e perderia a leitura "por exercício".

De passagem, foi corrigida uma divergência em `docs/features/2026-05-11_dashboard-dados-reais.md`: a doc descrevia o card `boletos_emitidos` como usando `exercise_year`, mas o código sempre usou `created_at` (ano calendário de emissão). Mantido o comportamento real (`created_at`), só corrigida a documentação.

## O que foi adicionado

### Backend — `app/Controllers/DashboardController.php`

- Novo parâmetro de query `exercise_year` (opcional, default = ano calendário atual) no endpoint existente `/api/dashboard/stats` — não foi criada rota nova.
- Nova chave `exercise` na resposta JSON, computada de forma **independente** dos parâmetros `period`/`year`/`month`/`date` — não afeta `cards`/`arrecadacao`/`drilldowns`, que continuam idênticos.
- `dashboardExerciseYear()`: valida `$_GET['exercise_year']` (range 2000-2100, default ano atual).
- `exerciseStats($pdo, $tenantId, $exerciseYear)`: query agregada em `boletos` filtrando `tenant_id` + `exercise_year`, reaproveitando o mesmo padrão SQL pago/pendente/vencido já usado em `ArrecadacaoController::stats()`. Retorna:
  - `boletos_emitidos`, `boletos_pagos`, `boletos_parciais`, `boletos_pendentes`, `boletos_vencidos`
  - `valor_previsto`, `valor_arrecadado`, `valor_pendente`, `valor_vencido`
  - `percentual_arrecadado` (`valor_arrecadado / valor_previsto * 100`, `0.0` se `valor_previsto = 0`, sem divisão por zero)
  - `available_years`: lista de exercícios com boletos no tenant (`SELECT DISTINCT exercise_year`), fallback `[ano atual]` se vazio.

### Frontend — `views/pages/tenant_dashboard.php`

- Nova seção "Visão por Exercício", visualmente separada da grade de cards por ano calendário (header `bg-orange-lt`, subtítulo explicando que é independente do filtro de período acima).
- Seletor de exercício próprio (`#dashboard_exercise_year`) com botão "Aplicar" próprio (`#dashboard_exercise_apply`) — reforça que os dois filtros (ano calendário e exercício) são independentes, evitando o usuário pensar que um afeta o outro.
- 4 mini-cards: % arrecadado, valor arrecadado, valor pendente, valor vencido (`data-exercise-stat`).
- Os dois filtros (período/ano e exercício) são enviados juntos em uma única chamada a `/api/dashboard/stats` — sem round-trip extra.

## Drilldown — Total Arrecadado por exercício

Card "Total Arrecadado" (filtrado por ano calendário/`paid_at`) passou a ser clicável, igual aos cards "Contribuintes ativos"/"Contribuintes pagantes" — abre modal com gráfico **donut** (ApexCharts) mostrando de quais exercícios financeiros (`boletos.exercise_year`) veio a arrecadação daquele período. Reaproveita a mesma WHERE de `paidBoletoWhere()` (já usada por `totalArrecadado()`), agrupando por `exercise_year`. Top 6 exercícios por valor + "Outros exercícios" agregando o resto, evitando fatias ilegíveis se houver muitos exercícios residuais. Validado: soma do drilldown bate exatamente com o valor do card `total_arrecadado`.

## Validação

- `php -l app/Controllers/DashboardController.php` e `views/pages/tenant_dashboard.php` (+ `node --check` do JS inline extraído).
- Chamada direta via CLI ao `DashboardController::stats()` (tenant 13, exercício 2026): `percentual_arrecadado` confere com `valor_arrecadado/valor_previsto*100`; `boletos_pagos + boletos_vencidos = boletos_emitidos` quando `boletos_pendentes = 0`.
- Caso de borda: exercício futuro sem boletos (2030) → todos os valores zerados, sem erro de divisão por zero.
- Regressão: chamada ao endpoint sem `exercise_year` (comportamento anterior) confirma que `cards`/`arrecadacao`/`drilldowns` continuam retornando os mesmos valores de antes da mudança — a alteração é puramente aditiva.

## Arquivos modificados
- `app/Controllers/DashboardController.php`
- `views/pages/tenant_dashboard.php`
- `docs/features/2026-05-11_dashboard-dados-reais.md` (correção de divergência)
- `docs/api/openapi.yaml` / `.json` (regenerados via `php tasks/generate_openapi.php`)
