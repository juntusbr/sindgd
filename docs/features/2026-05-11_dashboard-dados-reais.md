# 2026-05-11 - Dashboard com Dados Reais

## Objetivo
Substituir os valores hardcoded do dashboard do tenant por queries reais na tabela `boletos`, eliminando estimativas fictícias que foram usadas como placeholder durante o desenvolvimento inicial.

## Problema anterior

`DashboardController::stats()` calculava todos os indicadores financeiros multiplicando o número de empresas por constantes arbitrárias:

```php
// Código removido — não usar
$totalRevenue          = $activeCompanies * 1840.75;   // fictício
$certificates          = max(0, $activeCompanies * 2); // fictício
// Série de arrecadação com pesos fixos [0.52, 0.66, 0.74, 0.88, 0.94, 1.00]
```

`TenantDashboardController` tinha métodos `stats()` e `arrecadacaoStats()` com a mesma lógica fictícia e sem rota registrada (dead code).

## Entrega

### `DashboardController` — queries reais

| Card | Query |
|---|---|
| `total_arrecadado` | `SUM(amount_paid) WHERE status IN ('paid','partial')` — escopo tenant ou global |
| `empresas_ativas` | `COUNT(*) WHERE status = 1` — contagem filtrada por ativas |
| `ccts_ativas` | `COUNT(*) FROM contribution_rates` — já era real, mantido |
| `boletos_emitidos` | `COUNT(*) WHERE status <> 'cancelled' AND created_at` no intervalo do período selecionado — usa **ano calendário de emissão** (`created_at`), não `exercise_year`. *(Correção 2026-06-24: esta linha estava desatualizada — descrevia `exercise_year`, mas a implementação real sempre usou `created_at`. Um boleto do exercício 2026 emitido em 2025 conta no card de 2025, não 2026.)* |

Série de arrecadação (`arrecadacao.labels / values`): últimos 6 meses dinâmicos, `SUM(amount_paid)` agrupado por mês via `DATE_FORMAT(paid_at, '%Y-%m')`. Meses sem registros retornam `0.0`.

Todas as queries aceitam escopo `?int $tenantId = null` — `null` = todos os tenants (super_admin), inteiro = tenant específico.

### `TenantDashboardController` — dead code removido
- Métodos `stats()`, `arrecadacaoStats()` removidos (nunca foram roteados).
- Métodos privados `countCompanies()`, `countRules()`, `revenueSeries()` removidos.
- Imports `Database`, `Router`, `PDO` removidos (não mais usados).

### `views/pages/tenant_dashboard.php`
- Card `certificados_emitidos` renomeado para `boletos_emitidos` (label + `data-stat`).
- Label dinâmico inclui o ano corrente: "Boletos Emitidos 2026".

## Observações
- `ArrecadacaoController::stats()` já usava queries reais antes desta entrega — não foi alterado.
- `ShzAdminController::stats()` já usava queries reais — não foi alterado.
- Certificados de regularidade (certidões negativas) não têm tabela própria no sistema; o card foi substituído por `boletos_emitidos`, que é o indicador operacional mais relevante no contexto atual.
- **Todos os cards e a série de arrecadação deste controller usam ano calendário** (datas de evento: `created_at`/`paid_at`/`registered_at`), nunca `boletos.exercise_year`. Isso é intencional para a leitura de sazonalidade (picos/quedas de caixa). A visão complementar por exercício financeiro foi adicionada separadamente — ver `docs/features/2026-06-24_dashboard-visao-exercicio.md`.

## Arquivos Modificados
- `app/Controllers/DashboardController.php`
- `app/Controllers/TenantDashboardController.php`
- `views/pages/tenant_dashboard.php`
