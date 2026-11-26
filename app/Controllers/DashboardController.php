<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Core\Router;
use App\Security\Permissions;
use DateInterval;
use DateTimeImmutable;
use OpenApi\Attributes as OA;
use PDO;

final class DashboardController extends Controller
{
    #[OA\Get(
        path: '/api/dashboard/stats',
        operationId: 'dashboardStats',
        summary: 'Cards de resumo do dashboard do tenant (boletos, arrecadacao, contribuintes)',
        tags: ['Dashboard'],
        security: [['session' => []]],
        parameters: [
            new OA\Parameter(name: 'period', in: 'query', required: false, schema: new OA\Schema(type: 'string', enum: ['year', 'month', 'week'])),
            new OA\Parameter(name: 'year', in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'month', in: 'query', required: false, schema: new OA\Schema(type: 'integer', minimum: 1, maximum: 12)),
            new OA\Parameter(name: 'date', in: 'query', required: false, schema: new OA\Schema(type: 'string', format: 'date')),
            new OA\Parameter(name: 'exercise_year', in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'contribution_type_id', in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Dados do dashboard retornados.',
                content: new OA\JsonContent(ref: '#/components/schemas/ApiResponse')),
            new OA\Response(response: 401, description: 'Nao autenticado.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
            new OA\Response(response: 403, description: 'Sem permissao.',
                content: new OA\JsonContent(ref: '#/components/schemas/ErrorResponse')),
        ]
    )]
    public function stats(): void
    {
        $user = $this->requireTenantPanelContext(true);

        if ($user === null) {
            return;
        }

        if (!$this->hasPermission(Permissions::TENANT_DASHBOARD_VIEW, $user)) {
            Router::json([
                'success' => false,
                'data' => [],
                'message' => 'Use a API do painel SHZ.',
            ], 403);
            return;
        }

        $pdo = Database::getInstance()->getConnection();
        $tenantId = (int) ($user['tenant_id'] ?? 0);

        if ($tenantId <= 0) {
            Router::json([
                'success' => false,
                'data' => [],
                'message' => 'Tenant não identificado para carregar o painel.',
            ], 403);
            return;
        }

        $period = $this->dashboardPeriod();
        $contributionTypeId = $this->dashboardContributionTypeId();

        $data = [
            'period' => $period['meta'],
            'cards' => [
                'total_arrecadado'       => $this->totalArrecadado($pdo, $tenantId, $period, $contributionTypeId),
                'empresas_ativas'        => $this->countActiveCompanies($pdo, $tenantId, $period, $contributionTypeId),
                'contribuintes_pagantes' => $this->countPayingContributors($pdo, $tenantId, $period, $contributionTypeId),
                'boletos_emitidos'       => $this->countBoletosEmitidos($pdo, $tenantId, $period, $contributionTypeId),
            ],
            'arrecadacao' => $this->revenueSeriesReal($pdo, $tenantId, $period, $contributionTypeId),
            'drilldowns' => [
                'contribuintes_ativos'   => $this->activeContributorsDrilldown($pdo, $tenantId, $period, $contributionTypeId),
                'contribuintes_pagantes' => $this->payingContributorsDrilldown($pdo, $tenantId, $period, $contributionTypeId),
                'total_arrecadado'       => $this->revenueByExerciseDrilldown($pdo, $tenantId, $period, $contributionTypeId),
            ],
            'contribution_types' => $this->dashboardContributionTypes($pdo, $tenantId),
        ];

        // Visão por exercício financeiro: independente do filtro de ano calendário acima
        // (um boleto do exercício 2026 pode ser pago em 2025, 2026 ou depois).
        $exerciseYear = $this->dashboardExerciseYear();
        $data['exercise'] = $this->exerciseStats($pdo, $tenantId, $exerciseYear, $contributionTypeId);

        Router::json([
            'success' => true,
            'data' => $data,
            'message' => 'Resumo carregado.',
        ]);
    }

    private function countActiveCompanies(PDO $pdo, ?int $tenantId, array $period, ?int $contributionTypeId): int
    {
        // Ponto-no-tempo no fim do período selecionado — mesma regra de activeContributorsDrilldown(),
        // para o card bater com o último ponto do gráfico de crescimento de base.
        $periodEnd = $period['end']->format('Y-m-d');
        $where = 'COALESCE(registered_at, DATE(created_at)) <= :period_end
                  AND (cancelled_at IS NULL OR cancelled_at > :period_end_2)
                  AND deleted_at IS NULL';
        $params = ['period_end' => $periodEnd, 'period_end_2' => $periodEnd];

        if ($tenantId !== null) {
            $where .= ' AND tenant_id = :tenant_id';
            $params['tenant_id'] = $tenantId;
        }

        if ($contributionTypeId !== null) {
            $where .= ' AND id IN (SELECT company_id FROM company_contribution_types WHERE contribution_type_id = :contribution_type_id AND status = 1)';
            $params['contribution_type_id'] = $contributionTypeId;
        }

        $statement = $pdo->prepare("SELECT COUNT(*) FROM companies WHERE {$where}");
        $statement->execute($params);

        return (int) $statement->fetchColumn();
    }

    private function totalArrecadado(PDO $pdo, ?int $tenantId, array $period, ?int $contributionTypeId): float
    {
        [$where, $params] = $this->paidBoletoWhere($tenantId, $period, $contributionTypeId);
        $statement = $pdo->prepare("SELECT COALESCE(SUM(amount_paid), 0) FROM boletos WHERE {$where}");
        $statement->execute($params);

        return round((float) $statement->fetchColumn(), 2);
    }

    private function countPayingContributors(PDO $pdo, ?int $tenantId, array $period, ?int $contributionTypeId): int
    {
        [$where, $params] = $this->paidBoletoWhere($tenantId, $period, $contributionTypeId);
        $statement = $pdo->prepare("SELECT COUNT(DISTINCT company_id) FROM boletos WHERE {$where}");
        $statement->execute($params);

        return (int) $statement->fetchColumn();
    }

    private function countBoletosEmitidos(PDO $pdo, ?int $tenantId, array $period, ?int $contributionTypeId): int
    {
        $where = 'deleted_at IS NULL AND status NOT IN ("cancelled", "voided") AND created_at >= :start_date AND created_at < :end_exclusive';
        $params = [
            'start_date'    => $period['start']->format('Y-m-d 00:00:00'),
            'end_exclusive' => $period['end']->modify('+1 day')->format('Y-m-d 00:00:00'),
        ];

        if ($tenantId !== null) {
            $where .= ' AND tenant_id = :tenant_id';
            $params['tenant_id'] = $tenantId;
        }

        if ($contributionTypeId !== null) {
            $where .= ' AND contribution_type_id = :contribution_type_id';
            $params['contribution_type_id'] = $contributionTypeId;
        }

        $statement = $pdo->prepare("SELECT COUNT(*) FROM boletos WHERE {$where}");
        $statement->execute($params);

        return (int) $statement->fetchColumn();
    }

    private function revenueSeriesReal(PDO $pdo, ?int $tenantId, array $period, ?int $contributionTypeId): array
    {
        $buckets = $this->periodBuckets($period);
        [$where, $params] = $this->paidBoletoWhere($tenantId, $period, $contributionTypeId);
        $bucketSql = $period['type'] === 'year' ? "DATE_FORMAT(paid_at, '%Y-%m')" : 'DATE(paid_at)';
        $statement = $pdo->prepare(
            "SELECT {$bucketSql} AS bucket_key, COALESCE(SUM(amount_paid), 0) AS total
             FROM boletos
             WHERE {$where}
             GROUP BY bucket_key"
        );
        $statement->execute($params);

        foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $row) {
            if (isset($buckets[$row['bucket_key']])) {
                $buckets[$row['bucket_key']]['value'] = round((float) $row['total'], 2);
            }
        }

        return [
            'labels' => array_column(array_values($buckets), 'label'),
            'values' => array_column(array_values($buckets), 'value'),
        ];
    }

    private function tenantGrowthSeries(PDO $pdo): array
    {
        $labels = [];
        $values = [];

        for ($i = 5; $i >= 0; $i--) {
            $month    = date('Y-m', strtotime("-{$i} months"));
            $label    = strftime('%b/%Y', strtotime("-{$i} months")) ?: date('M/Y', strtotime("-{$i} months"));
            $labels[] = $label;

            $statement = $pdo->prepare(
                "SELECT COUNT(*) FROM tenants WHERE DATE_FORMAT(created_at, '%Y-%m') = :month"
            );
            $statement->execute(['month' => $month]);
            $values[] = (int) $statement->fetchColumn();
        }

        return ['labels' => $labels, 'values' => $values];
    }

    private function activeContributorsDrilldown(PDO $pdo, ?int $tenantId, array $period, ?int $contributionTypeId): array
    {
        $buckets = $this->periodBuckets($period);

        // Contagem ponto-no-tempo: quantos contribuintes estavam de fato ativos ao FINAL
        // de cada bucket (cadastrados até a data e ainda não cancelados nessa data) — não
        // "quantos foram cadastrados nesse bucket e continuam ativos hoje". Isso evita excluir
        // retroativamente quem já foi cancelado desde então, e evita contar no passado quem
        // só veio a se cadastrar depois.
        $where = 'COALESCE(registered_at, DATE(created_at)) <= :bucket_end
                  AND (cancelled_at IS NULL OR cancelled_at > :bucket_end_2)
                  AND deleted_at IS NULL';
        $params = [];
        if ($tenantId !== null) {
            $where .= ' AND tenant_id = :tenant_id';
            $params['tenant_id'] = $tenantId;
        }
        if ($contributionTypeId !== null) {
            $where .= ' AND id IN (SELECT company_id FROM company_contribution_types WHERE contribution_type_id = :contribution_type_id AND status = 1)';
            $params['contribution_type_id'] = $contributionTypeId;
        }
        $statement = $pdo->prepare("SELECT COUNT(*) FROM companies WHERE {$where}");

        foreach (array_keys($buckets) as $bucketKey) {
            $bucketEnd = $period['type'] === 'year'
                ? (new DateTimeImmutable($bucketKey . '-01'))->modify('last day of this month')->format('Y-m-d')
                : $bucketKey;

            $statement->execute($params + ['bucket_end' => $bucketEnd, 'bucket_end_2' => $bucketEnd]);
            $buckets[$bucketKey]['value'] = (int) $statement->fetchColumn();
        }

        $territorySql = 'SELECT COALESCE(cities.name, "Sem cidade") AS city_name, COALESCE(cities.uf, "") AS uf, COUNT(*) AS total
                         FROM companies
                         LEFT JOIN cities ON cities.id = companies.city_id
                         WHERE companies.status = 1
                            AND companies.deleted_at IS NULL';
        $territoryParams = [];

        if ($tenantId !== null) {
            $territorySql .= ' AND companies.tenant_id = :tenant_id';
            $territoryParams['tenant_id'] = $tenantId;
        }

        if ($contributionTypeId !== null) {
            $territorySql .= ' AND companies.id IN (SELECT company_id FROM company_contribution_types WHERE contribution_type_id = :contribution_type_id AND status = 1)';
            $territoryParams['contribution_type_id'] = $contributionTypeId;
        }

        $territorySql .= ' GROUP BY city_name, uf ORDER BY total DESC, city_name ASC LIMIT 10';
        $territoryStatement = $pdo->prepare($territorySql);
        $territoryStatement->execute($territoryParams);

        $territoryLabels = [];
        $territoryValues = [];
        foreach ($territoryStatement->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $uf = trim((string) ($row['uf'] ?? ''));
            $territoryLabels[] = trim((string) $row['city_name'] . ($uf !== '' ? '/' . $uf : ''));
            $territoryValues[] = (int) $row['total'];
        }

        return [
            'growth' => [
                'labels' => array_column(array_values($buckets), 'label'),
                'values' => array_column(array_values($buckets), 'value'),
            ],
            'territory' => [
                'labels' => $territoryLabels,
                'values' => $territoryValues,
            ],
        ];
    }

    // Quanto do total arrecadado no período (ano calendário, por paid_at) vem de boletos de
    // cada exercício financeiro — um boleto do exercício 2025 pode ser pago em 2026, por exemplo.
    private function revenueByExerciseDrilldown(PDO $pdo, ?int $tenantId, array $period, ?int $contributionTypeId): array
    {
        [$where, $params] = $this->paidBoletoWhere($tenantId, $period, $contributionTypeId);
        $statement = $pdo->prepare(
            "SELECT exercise_year, SUM(amount_paid) AS total
             FROM boletos
             WHERE {$where}
             GROUP BY exercise_year
             ORDER BY total DESC"
        );
        $statement->execute($params);
        $rows = $statement->fetchAll(PDO::FETCH_ASSOC);

        $maxSlices = 6;
        $top = array_slice($rows, 0, $maxSlices);
        $rest = array_slice($rows, $maxSlices);

        $labels = array_map(static fn (array $row): string => 'Exercício ' . $row['exercise_year'], $top);
        $values = array_map(static fn (array $row): float => round((float) $row['total'], 2), $top);

        if ($rest !== []) {
            $labels[] = 'Outros exercícios';
            $values[] = round(array_sum(array_map(static fn (array $row): float => (float) $row['total'], $rest)), 2);
        }

        return [
            'labels' => $labels,
            'values' => $values,
        ];
    }

    private function payingContributorsDrilldown(PDO $pdo, ?int $tenantId, array $period, ?int $contributionTypeId): array
    {
        $current = $this->payingContributorIds($pdo, $tenantId, $period, $contributionTypeId);
        $previousPeriod = $this->previousPeriod($period);
        $previous = $this->payingContributorIds($pdo, $tenantId, $previousPeriod, $contributionTypeId);

        $continued = array_intersect_key($current, $previous);
        $startedOrReturned = array_diff_key($current, $previous);
        $stopped = array_diff_key($previous, $current);

        return [
            'labels' => ['Continuaram pagando', 'Começaram/retornaram', 'Pararam de pagar'],
            'values' => [count($continued), count($startedOrReturned), count($stopped)],
            'comparison_label' => $previousPeriod['meta']['label'],
        ];
    }

    private function payingContributorIds(PDO $pdo, ?int $tenantId, array $period, ?int $contributionTypeId): array
    {
        [$where, $params] = $this->paidBoletoWhere($tenantId, $period, $contributionTypeId);
        $statement = $pdo->prepare("SELECT DISTINCT company_id FROM boletos WHERE {$where}");
        $statement->execute($params);

        $ids = [];
        foreach ($statement->fetchAll(PDO::FETCH_COLUMN) as $id) {
            $ids[(int) $id] = true;
        }

        return $ids;
    }

    private function paidBoletoWhere(?int $tenantId, array $period, ?int $contributionTypeId = null): array
    {
        $where = "deleted_at IS NULL AND status IN ('paid', 'partial') AND COALESCE(amount_paid, 0) > 0
                  AND paid_at >= :start_date AND paid_at <= :end_date";
        $params = [
            'start_date' => $period['start']->format('Y-m-d'),
            'end_date'   => $period['end']->format('Y-m-d'),
        ];

        if ($tenantId !== null) {
            $where .= ' AND tenant_id = :tenant_id';
            $params['tenant_id'] = $tenantId;
        }

        if ($contributionTypeId !== null) {
            $where .= ' AND contribution_type_id = :contribution_type_id';
            $params['contribution_type_id'] = $contributionTypeId;
        }

        return [$where, $params];
    }

    private function dashboardExerciseYear(): int
    {
        $year = (int) ($_GET['exercise_year'] ?? date('Y'));
        if ($year < 2000 || $year > 2100) {
            $year = (int) date('Y');
        }

        return $year;
    }

    private function dashboardContributionTypeId(): ?int
    {
        $id = (int) ($_GET['contribution_type_id'] ?? 0);
        return $id > 0 ? $id : null;
    }

    private function dashboardContributionTypes(PDO $pdo, int $tenantId): array
    {
        $statement = $pdo->prepare(
            'SELECT id, description FROM contribution_types
             WHERE tenant_id = :tenant_id AND status = 1
             ORDER BY description ASC'
        );
        $statement->execute(['tenant_id' => $tenantId]);
        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    // Mesma regra de pago/pendente/vencido já usada em ArrecadacaoController::stats() —
    // aqui escopada por exercise_year, não por período de pagamento/criação.
    private function exerciseStats(PDO $pdo, int $tenantId, int $exerciseYear, ?int $contributionTypeId = null): array
    {
        $extraWhere = $contributionTypeId !== null ? ' AND contribution_type_id = :contribution_type_id' : '';
        $params = ['tenant_id' => $tenantId, 'exercise_year' => $exerciseYear];
        if ($contributionTypeId !== null) {
            $params['contribution_type_id'] = $contributionTypeId;
        }

        $statement = $pdo->prepare(
            "SELECT
                SUM(CASE WHEN status NOT IN ('cancelled', 'voided') THEN 1 ELSE 0 END) AS boletos_emitidos,
                SUM(CASE WHEN status = 'paid' THEN 1 ELSE 0 END) AS boletos_pagos,
                SUM(CASE WHEN status = 'partial' THEN 1 ELSE 0 END) AS boletos_parciais,
                SUM(CASE WHEN status = 'open' AND due_date >= CURDATE() THEN 1 ELSE 0 END) AS boletos_pendentes,
                SUM(CASE WHEN status IN ('open', 'partial') AND due_date < CURDATE() THEN 1 ELSE 0 END) AS boletos_vencidos,
                SUM(CASE WHEN status NOT IN ('cancelled', 'voided') THEN amount_original ELSE 0 END) AS valor_previsto,
                SUM(CASE WHEN status IN ('paid', 'partial') THEN COALESCE(amount_paid, 0) ELSE 0 END) AS valor_arrecadado,
                SUM(CASE WHEN status = 'open' AND due_date >= CURDATE()
                    THEN GREATEST(amount_original - COALESCE(amount_paid, 0), 0) ELSE 0 END) AS valor_pendente,
                SUM(CASE WHEN status IN ('open', 'partial') AND due_date < CURDATE()
                    THEN GREATEST(amount_original - COALESCE(amount_paid, 0), 0) ELSE 0 END) AS valor_vencido
             FROM boletos
             WHERE tenant_id = :tenant_id AND exercise_year = :exercise_year AND deleted_at IS NULL{$extraWhere}"
        );
        $statement->execute($params);
        $row = $statement->fetch(PDO::FETCH_ASSOC) ?: [];

        $forecast = (float) ($row['valor_previsto'] ?? 0);
        $collected = (float) ($row['valor_arrecadado'] ?? 0);

        return [
            'exercise_year'       => $exerciseYear,
            'boletos_emitidos'    => (int) ($row['boletos_emitidos'] ?? 0),
            'boletos_pagos'       => (int) ($row['boletos_pagos'] ?? 0),
            'boletos_parciais'    => (int) ($row['boletos_parciais'] ?? 0),
            'boletos_pendentes'   => (int) ($row['boletos_pendentes'] ?? 0),
            'boletos_vencidos'    => (int) ($row['boletos_vencidos'] ?? 0),
            'valor_previsto'      => round($forecast, 2),
            'valor_arrecadado'    => round($collected, 2),
            'valor_pendente'      => round((float) ($row['valor_pendente'] ?? 0), 2),
            'valor_vencido'       => round((float) ($row['valor_vencido'] ?? 0), 2),
            'percentual_arrecadado' => $forecast > 0.0 ? round(($collected / $forecast) * 100, 2) : 0.0,
            'available_years'     => $this->availableExerciseYears($pdo, $tenantId, $contributionTypeId),
        ];
    }

    private function availableExerciseYears(PDO $pdo, int $tenantId, ?int $contributionTypeId = null): array
    {
        $extraWhere = $contributionTypeId !== null ? ' AND contribution_type_id = :contribution_type_id' : '';
        $params = ['tenant_id' => $tenantId];
        if ($contributionTypeId !== null) {
            $params['contribution_type_id'] = $contributionTypeId;
        }

        $statement = $pdo->prepare(
            "SELECT DISTINCT exercise_year FROM boletos WHERE tenant_id = :tenant_id AND deleted_at IS NULL{$extraWhere} ORDER BY exercise_year DESC"
        );
        $statement->execute($params);
        $years = array_map('intval', $statement->fetchAll(PDO::FETCH_COLUMN));

        return $years !== [] ? $years : [(int) date('Y')];
    }

    private function dashboardPeriod(): array
    {
        $type = strtolower((string) ($_GET['period'] ?? 'year'));
        if (!in_array($type, ['year', 'month', 'week'], true)) {
            $type = 'year';
        }

        $year = (int) ($_GET['year'] ?? date('Y'));
        if ($year < 2000 || $year > 2100) {
            $year = (int) date('Y');
        }

        if ($type === 'month') {
            $month = (int) ($_GET['month'] ?? date('n'));
            if ($month < 1 || $month > 12) {
                $month = (int) date('n');
            }

            $start = new DateTimeImmutable(sprintf('%04d-%02d-01', $year, $month));
            $end = $start->modify('last day of this month');
        } elseif ($type === 'week') {
            $dateInput = (string) ($_GET['date'] ?? date('Y-m-d'));
            $reference = $this->safeDate($dateInput) ?? new DateTimeImmutable('today');
            $start = $reference->modify('monday this week');
            $end = $start->modify('+6 days');
            $year = (int) $reference->format('Y');
        } else {
            $start = new DateTimeImmutable(sprintf('%04d-01-01', $year));
            $end = new DateTimeImmutable(sprintf('%04d-12-31', $year));
        }

        return [
            'type' => $type,
            'start' => $start,
            'end' => $end,
            'meta' => [
                'type' => $type,
                'label' => $this->periodLabel($type, $start, $end),
                'start_date' => $start->format('Y-m-d'),
                'end_date' => $end->format('Y-m-d'),
                'year' => $year,
                'month' => $type === 'month' ? (int) $start->format('n') : null,
                'date' => $type === 'week' ? $start->format('Y-m-d') : null,
            ],
        ];
    }

    private function previousPeriod(array $period): array
    {
        if ($period['type'] === 'year') {
            $start = $period['start']->modify('-1 year');
            $end = $period['end']->modify('-1 year');
        } elseif ($period['type'] === 'month') {
            $start = $period['start']->modify('-1 month');
            $end = $start->modify('last day of this month');
        } else {
            $start = $period['start']->modify('-7 days');
            $end = $period['end']->modify('-7 days');
        }

        return [
            'type' => $period['type'],
            'start' => $start,
            'end' => $end,
            'meta' => [
                'type' => $period['type'],
                'label' => $this->periodLabel($period['type'], $start, $end),
                'start_date' => $start->format('Y-m-d'),
                'end_date' => $end->format('Y-m-d'),
            ],
        ];
    }

    private function periodBuckets(array $period): array
    {
        $buckets = [];

        if ($period['type'] === 'year') {
            $monthNames = ['Jan', 'Fev', 'Mar', 'Abr', 'Mai', 'Jun', 'Jul', 'Ago', 'Set', 'Out', 'Nov', 'Dez'];
            for ($month = 1; $month <= 12; $month++) {
                $key = sprintf('%04d-%02d', (int) $period['start']->format('Y'), $month);
                $buckets[$key] = ['label' => $monthNames[$month - 1], 'value' => 0.0];
            }

            return $buckets;
        }

        $weekdays = ['Dom', 'Seg', 'Ter', 'Qua', 'Qui', 'Sex', 'Sab'];
        for ($date = $period['start']; $date <= $period['end']; $date = $date->add(new DateInterval('P1D'))) {
            $label = $period['type'] === 'week'
                ? $weekdays[(int) $date->format('w')]
                : $date->format('d/m');
            $buckets[$date->format('Y-m-d')] = ['label' => $label, 'value' => 0.0];
        }

        return $buckets;
    }

    private function periodLabel(string $type, DateTimeImmutable $start, DateTimeImmutable $end): string
    {
        if ($type === 'year') {
            return $start->format('Y');
        }

        if ($type === 'month') {
            $monthNames = ['janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'];
            return $monthNames[((int) $start->format('n')) - 1] . ' de ' . $start->format('Y');
        }

        return $start->format('d/m/Y') . ' a ' . $end->format('d/m/Y');
    }

    private function safeDate(string $date): ?DateTimeImmutable
    {
        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        return $parsed instanceof DateTimeImmutable ? $parsed : null;
    }
}
