<?php

declare(strict_types=1);

$_GET['payment_mode'] = 'month';

/** Fixture visual sem banco e sem auditoria para validar o CSS A4 dos relatórios. */
final class RelatoriosPrintFixtureRenderer
{
    public function e(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
    }

    public function printValue(string $header, mixed $value): string
    {
        if ($value === null || $value === '') return '-';
        if (is_numeric($value) && preg_match('/valor|pago|líquido|saldo|tarifa/i', $header)) {
            return 'R$ ' . number_format((float) $value, 2, ',', '.');
        }
        return (string) $value;
    }

    public function render(array $data): void
    {
        require dirname(__DIR__) . '/views/relatorios/templates/print.php';
    }
}

$rows = [];
for ($index = 1; $index <= 28; $index++) {
    $month = $index <= 14 ? '07' : '08';
    $rows[] = [
        sprintf('%02d/%s/2026', (($index - 1) % 14) + 1, $month) . "\nVenc. 10/{$month}/2026",
        "EMPRESA DE DEMONSTRAÇÃO {$index} LTDA\n00.000.000/" . str_pad((string) $index, 4, '0', STR_PAD_LEFT) . '-00',
        "R$ 100,00\nDesc. R$ 10,00 · Juros R$ 5,00",
        "Sindicato R$ 90,00\nTarifa R$ 2,00\nRepasse R$ 3,00",
        95.0,
        90.0,
    ];
}

$data = [
    'report' => 'payments', 'title' => 'Relatório de Contribuições Pagas - Mês a Mês',
    'tenant' => ['name' => 'Sindicato de Demonstração', 'cnpj' => '00.000.000/0001-00', 'inscricao_estadual' => 'ISENTO',
        'site' => 'www.exemplo.test', 'phone' => '(16) 3333-3333', 'address' => 'Rua de Demonstração, 100',
        'city' => 'Araraquara/SP', 'zip_code' => '14800-000', 'logo' => ''],
    'filters' => [['Exercício', '2026'], ['Modelo de pagas', 'Mês a Mês'], ['Cidade', 'Araraquara/SP']],
    'headers' => ['Pagamento / Vencimento', 'Contribuinte / CNPJ', 'Composição', 'Distribuição', 'Pago pelo Contribuinte', 'Valor Líquido'],
    'rows' => $rows, 'print_profile' => 'payments-analytic', 'print_orientation' => 'landscape',
    'month_group_keys' => array_map(static fn (int $i): string => $i <= 14 ? '2026-07' : '2026-08', range(1, 28)),
    'totals' => ['contribuintes_total' => 28, 'valor_original' => 2800, 'discount_total' => 280,
        'juros_mora_total' => 140, 'valor_liquido' => 2520],
    'summary_matrix' => [],
    'summary_metrics' => [
        ['label' => 'Julho/2026', 'value' => 'R$ 1.260,00', 'count' => '14'],
        ['label' => 'Agosto/2026', 'value' => 'R$ 1.260,00', 'count' => '14'],
        ['label' => 'Total Geral', 'value' => 'R$ 2.520,00', 'count' => '28'],
    ],
    'row_count' => 28, 'page' => 1, 'page_size' => 2000, 'page_size_ui' => 2000,
    'allow_total_mode' => true, 'total_mode_adjusted' => false, 'has_next' => false,
    'total_rows' => 28, 'total_blocks' => 1, 'row_start' => 1, 'row_end' => 28,
    'generated_at' => '07/08/2026 12:00',
];

(new RelatoriosPrintFixtureRenderer())->render($data);
