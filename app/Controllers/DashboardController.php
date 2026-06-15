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
        path: '/api/dashboard',
        operationId: 'dashboardStats',
        summary: 'Cards de resumo do dashboard do tenant (boletos, arrecadacao, contribuintes)',
        tags: ['Dashboard'],
        security: [['session' => []]],
        parameters: [
            new OA\Parameter(name: 'exercise_year', in: 'query', required: false, schema: new OA\Schema(type: 'integer')),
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
        $user = $this->requireUser(true);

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
        $isSuperAdmin = $this->hasPermission(Permissions::PANEL_SHZ_ACCESS, $user);
        $scopeId = $isSuperAdmin ? null : $tenantId;
        $period = $this->dashboardPeriod();

        $data = [
            'period' => $period['meta'],
            'cards' => [
                'total_arrecadado'  => $this->totalArrecadado($pdo, $scopeId, $period),
                'empresas_ativas'   => $this->countActiveCompanies($pdo, $scopeId),
                'contribuintes_pagantes' => $this->countPayingContributors($pdo, $scopeId, $period),
                'boletos_emitidos'  => $this->countBoletosEmitidos($pdo, $scopeId, $period),
            ],
            'arrecadacao' => $this->revenueSeriesReal($pdo, $scopeId, $period),
            'drilldowns' => [
                'contribuintes_ativos' => $this->activeContributorsDrilldown($pdo, $scopeId, $period),
                'contribuintes_pagantes' => $this->payingContributorsDrilldown($pdo, $scopeId, $period),
            ],
        ];

        if ($isSuperAdmin) {
            $data['tenant_growth'] = $this->tenantGrowthSeries($pdo);
        }

        Router::json([
            'success' => true,
            'data' => $data,
            'message' => 'Resumo carregado.',
        ]);
    }

    private function countActiveCompanies(PDO $pdo, ?int $tenantId = null): int
    {
        if ($tenantId === null) {
            $statement = $pdo->prepare('SELECT COUNT(*) FROM companies WHERE status = 1');
            $statement->execute();
        } else {
            $statement = $pdo->prepare('SELECT COUNT(*) FROM companies WHERE tenant_id = :tenant_id AND status = 1');
            $statement->execute(['tenant_id' => $tenantId]);
        }

        return (int) $statement->fetchColumn();
    }

    private function totalArrecadado(PDO $pdo, ?int $tenantId, array $period): float
    {
        [$where, $params] = $this->paidBoletoWhere($tenantId, $period);
        $statement = $pdo->prepare("SELECT COALESCE(SUM(amount_paid), 0) FROM boletos WHERE {$where}");
        $statement->execute($params);

        return round((float) $statement->fetchColumn(), 2);
    }

    private function countPayingContributors(PDO $pdo, ?int $tenantId, array $period): int
    {
        [$where, $params] = $this->paidBoletoWhere($tenantId, $period);
        $statement = $pdo->prepare("SELECT COUNT(DISTINCT company_id) FROM boletos WHERE {$where}");
        $statement->execute($params);

        return (int) $statement->fetchColumn();
    }

    private function countBoletosEmitidos(PDO $pdo, ?int $tenantId, array $period): int
    {
        $where = 'status <> "cancelled" AND created_at >= :start_date AND created_at < :end_exclusive';
        $params = [
            'start_date' => $period['start']->format('Y-m-d 00:00:00'),
            'end_exclusive' => $period['end']->modify('+1 day')->format('Y-m-d 00:00:00'),
        ];

        if ($tenantId !== null) {
            $where .= ' AND tenant_id = :tenant_id';
            $params['tenant_id'] = $tenantId;
        }

        $statement = $pdo->prepare("SELECT COUNT(*) FROM boletos WHERE {$where}");
        $statement->execute($params);

        return (int) $statement->fetchColumn();
    }

    private function revenueSeriesReal(PDO $pdo, ?int $tenantId, array $period): array
    {
        $buckets = $this->periodBuckets($period);
        [$where, $params] = $this->paidBoletoWhere($tenantId, $period);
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

    private function activeContributorsDrilldown(PDO $pdo, ?int $tenantId, array $period): array
    {
        $buckets = $this->periodBuckets($period);
        $bucketSql = $period['type'] === 'year'
            ? "DATE_FORMAT(COALESCE(registered_at, DATE(created_at)), '%Y-%m')"
            : 'COALESCE(registered_at, DATE(created_at))';
        $where = 'status = 1 AND COALESCE(registered_at, DATE(created_at)) >= :start_date AND COALESCE(registered_at, DATE(created_at)) <= :end_date';
        $params = [
            'start_date' => $period['start']->format('Y-m-d'),
            'end_date' => $period['end']->format('Y-m-d'),
        ];

        if ($tenantId !== null) {
            $where .= ' AND tenant_id = :tenant_id';
            $params['tenant_id'] = $tenantId;
        }

        $statement = $pdo->prepare(
            "SELECT {$bucketSql} AS bucket_key, COUNT(*) AS total
             FROM companies
             WHERE {$where}
             GROUP BY bucket_key"
        );
        $statement->execute($params);

        foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $row) {
            if (isset($buckets[$row['bucket_key']])) {
                $buckets[$row['bucket_key']]['value'] = (int) $row['total'];
            }
        }

        $territorySql = 'SELECT COALESCE(cities.name, "Sem cidade") AS city_name, COALESCE(cities.uf, "") AS uf, COUNT(*) AS total
                         FROM companies
                         LEFT JOIN cities ON cities.id = companies.city_id
                         WHERE companies.status = 1';
        $territoryParams = [];

        if ($tenantId !== null) {
            $territorySql .= ' AND companies.tenant_id = :tenant_id';
            $territoryParams['tenant_id'] = $tenantId;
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

    private function payingContributorsDrilldown(PDO $pdo, ?int $tenantId, array $period): array
    {
        $current = $this->payingContributorIds($pdo, $tenantId, $period);
        $previousPeriod = $this->previousPeriod($period);
        $previous = $this->payingContributorIds($pdo, $tenantId, $previousPeriod);

        $continued = array_intersect_key($current, $previous);
        $startedOrReturned = array_diff_key($current, $previous);
        $stopped = array_diff_key($previous, $current);

        return [
            'labels' => ['Continuaram pagando', 'Começaram/retornaram', 'Pararam de pagar'],
            'values' => [count($continued), count($startedOrReturned), count($stopped)],
            'comparison_label' => $previousPeriod['meta']['label'],
        ];
    }

    private function payingContributorIds(PDO $pdo, ?int $tenantId, array $period): array
    {
        [$where, $params] = $this->paidBoletoWhere($tenantId, $period);
        $statement = $pdo->prepare("SELECT DISTINCT company_id FROM boletos WHERE {$where}");
        $statement->execute($params);

        $ids = [];
        foreach ($statement->fetchAll(PDO::FETCH_COLUMN) as $id) {
            $ids[(int) $id] = true;
        }

        return $ids;
    }

    private function paidBoletoWhere(?int $tenantId, array $period): array
    {
        $where = "status IN ('paid', 'partial') AND COALESCE(amount_paid, 0) > 0
                  AND paid_at >= :start_date AND paid_at <= :end_date";
        $params = [
            'start_date' => $period['start']->format('Y-m-d'),
            'end_date' => $period['end']->format('Y-m-d'),
        ];

        if ($tenantId !== null) {
            $where .= ' AND tenant_id = :tenant_id';
            $params['tenant_id'] = $tenantId;
        }

        return [$where, $params];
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
