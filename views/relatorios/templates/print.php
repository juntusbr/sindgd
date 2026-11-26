<?php
/**
 * @var array<string, mixed> $data
 */
$tenant = $data['tenant'] ?? [];
$headers = $data['headers'] ?? [];
$rows = $data['rows'] ?? [];
$filters = $data['filters'] ?? [];
$summaryMatrix = $data['summary_matrix'] ?? [];
$summaryMetrics = $data['summary_metrics'] ?? [];
$totals = $data['totals'] ?? null;
$report = (string) ($data['report'] ?? '');
$printProfile = preg_replace('/[^a-z0-9_-]+/i', '', (string) ($data['print_profile'] ?? 'standard')) ?: 'standard';
$printOrientation = ($data['print_orientation'] ?? 'landscape') === 'portrait' ? 'portrait' : 'landscape';
$monthGroupKeys = is_array($data['month_group_keys'] ?? null) ? $data['month_group_keys'] : [];
$isPayments = $report === 'payments';
$isAccountants = $report === 'escritorios';
$accountantCityIndex = $isAccountants
    ? (array_search('Cidade / UF', $headers, true) !== false ? array_search('Cidade / UF', $headers, true) : array_search('Localização', $headers, true))
    : false;
$accountantUfIndex = $isAccountants ? array_search('UF', $headers, true) : false;
$isContribuintes = $report === 'contribuintes'
    && (array_search('Cidade / UF', $headers, true) !== false || array_search('Localização', $headers, true) !== false)
    && ($data['sort']['source'] ?? '') === 'default_contribuintes_city';
$contribuinteCityIndex = $isContribuintes
    ? (array_search('Cidade / UF', $headers, true) !== false ? array_search('Cidade / UF', $headers, true) : array_search('Localização', $headers, true))
    : false;
$contribuinteUfIndex   = $isContribuintes ? array_search('UF', $headers, true) : false;
$isPaymentsMonth = $isPayments && (($_GET['payment_mode'] ?? '') === 'month');
$monthIndex = $isPaymentsMonth ? 0 : false; // column 0 = paid_at ('Dt. Pagto')
$tenantIe = trim((string) ($tenant['inscricao_estadual'] ?? ''));
$tenantIe = $tenantIe !== '' ? $tenantIe : 'ISENTO';
$tenantSite = trim((string) ($tenant['site'] ?? ''));
$tenantPhone = trim((string) ($tenant['phone'] ?? ''));
$tenantAddress = trim((string) ($tenant['address'] ?? ''));
$tenantCity = trim((string) ($tenant['city'] ?? ''));
$tenantZip = trim((string) ($tenant['zip_code'] ?? ''));
$hasTenantLogo = trim((string) ($tenant['logo'] ?? '')) !== '';
$page = (int) ($data['page'] ?? 1);
$pageSize = (int) ($data['page_size'] ?? 2000);
$pageSizeUi = (int) ($data['page_size_ui'] ?? 2000);
$hasNext = (bool) ($data['has_next'] ?? false);
$totalRows = $data['total_rows'] ?? null;
$totalBlocks = $data['total_blocks'] ?? null;
$allowTotalMode = (bool) ($data['allow_total_mode'] ?? false);
$totalModeAdjusted = (bool) ($data['total_mode_adjusted'] ?? false);
$rowStart = (int) ($data['row_start'] ?? 0);
$rowEnd = (int) ($data['row_end'] ?? count($rows));
$hasPagination = $page > 1 || $hasNext || ($totalBlocks !== null && $totalBlocks > 1);
$prevPageUrl = $page > 1 ? '?' . http_build_query(array_merge($_GET, ['page' => $page - 1])) : null;
$nextPageUrl = $hasNext ? '?' . http_build_query(array_merge($_GET, ['page' => $page + 1])) : null;
?>
<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= $this->e((string) $data['title']) ?></title>
    <style>
        @page { size: A4 <?= $printOrientation ?>; margin: 0; }
        * { box-sizing: border-box; }
        :root { --print-zoom: 1; }
        body { background: #e5e7eb; color: #111827; font-family: Arial, Helvetica, sans-serif; margin: 0; }
        .toolbar { align-items: center; background: #fff; border-bottom: 1px solid #d1d5db; display: flex; gap: 8px; justify-content: flex-end; padding: 12px 16px; }
        .toolbar button { background: #F97316; border: 0; border-radius: 5px; color: #fff; cursor: pointer; font-weight: 700; padding: 8px 12px; }
        .toolbar button.secondary { background: #111827; min-width: 38px; padding-left: 10px; padding-right: 10px; }
        .block-nav { align-items: center; display: flex; gap: 6px; }
        .block-nav a { background: #374151; border-radius: 5px; color: #fff; font-size: 12px; font-weight: 700; padding: 7px 10px; text-decoration: none; }
        .block-nav a[aria-disabled] { background: #9ca3af; cursor: default; pointer-events: none; }
        .block-nav span { color: #374151; font-size: 12px; font-weight: 700; white-space: nowrap; }
        .block-nav label { color: #6b7280; font-size: 11px; white-space: nowrap; }
        .block-nav select { border: 1px solid #d1d5db; border-radius: 4px; font-size: 12px; padding: 5px 6px; }
        .zoom-label { color: #374151; font-size: 12px; font-weight: 700; min-width: 44px; text-align: center; }
        .print-hint { color: #6b7280; font-size: 11px; margin-right: auto; }
        .sheet { background: #fff; margin: 16px auto; min-height: 190mm; padding: 14mm; width: <?= $printOrientation === 'portrait' ? '190mm' : '277mm' ?>; }
        .header { align-items: center; border-bottom: 2px solid #111827; display: grid; gap: 18px; grid-template-columns: 225px 1fr auto; padding-bottom: 10px; }
        .logo { max-height: 138px; max-width: 220px; object-fit: contain; }
        .tenant-name { font-size: 15px; font-weight: 800; text-transform: uppercase; }
        .tenant-meta, .print-meta { color: #4b5563; font-size: 9pt; line-height: 1.35; }
        .tenant-meta-line { margin-top: 1px; }
        h1 { font-size: 18px; margin: 14px 0 8px; text-transform: uppercase; }
        .filters { display: flex; flex-wrap: wrap; gap: 5px; margin: 8px 0 12px; }
        .chip { background: #fff7ed; border: 1px solid #fed7aa; border-radius: 999px; color: #9a3412; font-size: 9pt; padding: 4px 8px; }
        .summary { color: #4b5563; font-size: 9pt; margin-bottom: 8px; }
        table { border-collapse: collapse; font-size: 9pt; width: 100%; }
        th { background: #f3f4f6; border: 1px solid #9ca3af; color: #111827; font-size: 9pt; padding: 4px 5px; text-align: left; text-transform: uppercase; }
        td { border: 1px solid #d1d5db; overflow-wrap: anywhere; padding: 4px 5px; vertical-align: top; white-space: pre-line; }
        tbody tr:nth-child(even) { background: #fafafa; }
        .group-row td { background: #e5e7eb; border-color: #9ca3af; color: #111827; font-weight: 700; text-transform: uppercase; }
        .num { text-align: right; white-space: pre-line; }
        .matrix-wrap { display: flex; justify-content: center; margin: 14px 0 4px; }
        .matrix { font-size: 10pt; max-width: 215mm; min-width: 120mm; width: auto; }
        .matrix th, .matrix td { border: 1px solid #111827; padding: 4px 8px; }
        .matrix thead th { background: #fff; font-size: 10pt; text-align: right; text-transform: none; }
        .matrix td:first-child { font-weight: 700; min-width: 66mm; text-align: left; }
        .matrix .num { min-width: 28mm; }
        .summary-metrics-wrap { display: flex; justify-content: center; margin: 10px 0 14px; }
        .summary-metrics { font-size: 10pt; max-width: 170mm; min-width: 100mm; width: auto; }
        .summary-metrics th, .summary-metrics td { border: 1px solid #111827; padding: 4px 8px; }
        .summary-metrics th { background: #fff; font-size: 10pt; text-align: left; text-transform: uppercase; }
        .summary-metrics td:first-child { font-weight: 700; min-width: 72mm; }
        .summary-metrics td:not(:first-child) { text-align: right; white-space: nowrap; }
        .summary-metrics .strong { color: #15803d; font-weight: 700; }
        .totals-wrap { display: flex; justify-content: center; margin: 8px 0 14px; }
        .totals { font-size: 10pt; max-width: 215mm; width: auto; }
        .totals th, .totals td { border: 1px solid #111827; padding: 5px 10px; text-align: center; }
        .totals thead th { background: #f3f4f6; font-size: 10pt; text-transform: uppercase; }
        .totals td.strong { color: #15803d; font-weight: 700; }
        .empty { border: 1px dashed #d1d5db; color: #6b7280; font-size: 12px; padding: 28px; text-align: center; }
        .footer { color: #6b7280; display: flex; font-size: 9px; justify-content: space-between; margin-top: 10px; }

        .profile-payments-analytic .sheet { min-height: 210mm; padding: 8mm 9mm; width: 297mm; }
        .payments-table { font-size: 9pt; table-layout: fixed; }
        .payments-table th { background: #fff; border-color: #111827; color: #111827; font-size: 9pt; font-weight: 700; padding: 3px 4px; text-transform: none; }
        .payments-table td { border-color: #9ca3af; padding: 3px 4px; }
        .profile-payments-analytic .payments-table th:nth-child(1), .profile-payments-analytic .payments-table td:nth-child(1) { width: 13%; }
        .profile-payments-analytic .payments-table th:nth-child(2), .profile-payments-analytic .payments-table td:nth-child(2) { width: 25%; }
        .profile-payments-analytic .payments-table th:nth-child(3), .profile-payments-analytic .payments-table td:nth-child(3) { width: 18%; }
        .profile-payments-analytic .payments-table th:nth-child(4), .profile-payments-analytic .payments-table td:nth-child(4) { width: 18%; }
        .profile-payments-analytic .payments-table th:nth-child(5), .profile-payments-analytic .payments-table td:nth-child(5),
        .profile-payments-analytic .payments-table th:nth-child(6), .profile-payments-analytic .payments-table td:nth-child(6) { text-align: right; width: 13%; }
        .payments-footer { color: #4b5563; display: flex; font-size: 8.5px; justify-content: space-between; margin-top: 8mm; }

        .profile-contributors table { table-layout: fixed; }
        .profile-contributors th:nth-child(1), .profile-contributors td:nth-child(1) { width: 23%; }
        .profile-contributors th:nth-child(2), .profile-contributors td:nth-child(2) { width: 18%; }
        .profile-contributors th:nth-child(3), .profile-contributors td:nth-child(3) { width: 12%; }
        .profile-contributors th:nth-child(4), .profile-contributors td:nth-child(4) { width: 11%; }
        .profile-contributors th:nth-child(5), .profile-contributors td:nth-child(5) { width: 11%; }
        .profile-contributors th:nth-child(6), .profile-contributors td:nth-child(6) { width: 17%; }
        .profile-contributors th:nth-child(7), .profile-contributors td:nth-child(7) { width: 8%; }
        .profile-payments-analytic table, .profile-financial-analytic table, .profile-accountants table { table-layout: fixed; }
        .profile-financial-analytic th:nth-child(1), .profile-financial-analytic td:nth-child(1) { width: 12%; }
        .profile-financial-analytic th:nth-child(2), .profile-financial-analytic td:nth-child(2) { width: 23%; }
        .profile-financial-analytic th:nth-child(3), .profile-financial-analytic td:nth-child(3) { width: 14%; }
        .profile-financial-analytic th:nth-child(4), .profile-financial-analytic td:nth-child(4) { width: 13%; }
        .profile-financial-analytic th:nth-child(5), .profile-financial-analytic td:nth-child(5),
        .profile-financial-analytic th:nth-child(6), .profile-financial-analytic td:nth-child(6) { width: 14%; }
        .profile-financial-analytic th:nth-child(7), .profile-financial-analytic td:nth-child(7) { width: 10%; }
        .profile-accountants th:nth-child(1), .profile-accountants td:nth-child(1) { width: 25%; }
        .profile-accountants th:nth-child(2), .profile-accountants td:nth-child(2) { width: 18%; }
        .profile-accountants th:nth-child(3), .profile-accountants td:nth-child(3) { width: 14%; }
        .profile-accountants th:nth-child(4), .profile-accountants td:nth-child(4) { width: 25%; }
        .profile-accountants th:nth-child(5), .profile-accountants td:nth-child(5),
        .profile-accountants th:nth-child(6), .profile-accountants td:nth-child(6) { width: 9%; text-align: right; }
        .orientation-portrait .header { gap: 10px; grid-template-columns: 125px 1fr auto; }
        .orientation-portrait .logo { max-height: 85px; max-width: 120px; }
        .no-tenant-logo .header { grid-template-columns: 1fr auto; }
        .no-tenant-logo .logo-slot { display: none; }

        .print-page-spacer th, .print-page-spacer td { border: 0 !important; padding: 0 !important; }
        @media screen {
            .sheet { zoom: var(--print-zoom); }
            .print-page-spacer { display: none; }
        }

        @media print {
            .print-top-spacer th { background: #fff !important; height: 8mm; }
            .print-bottom-spacer td { background: #fff !important; height: 6mm; }
            :root { --print-zoom: 1 !important; }
            body { background: #fff; }
            .toolbar { display: none; }
            .sheet { margin: 0; min-height: auto; padding: 10mm 10mm 10mm; width: auto; }
            .profile-payments-analytic .sheet { padding: 10mm 9mm 7mm; width: auto; }
            thead { display: table-header-group; }
            tr { break-inside: avoid; }
            .header, h1, .filters, .summary { break-inside: avoid; }
            .summary-metrics-wrap, .payments-footer { break-inside: avoid; }
            .matrix-wrap { display: block; }
            .matrix { max-width: none; width: 100%; }
        }
    </style>
</head>
<body class="<?= $isPayments ? 'is-payments ' : '' ?>profile-<?= $this->e($printProfile) ?> orientation-<?= $this->e($printOrientation) ?><?= $hasTenantLogo ? '' : ' no-tenant-logo' ?>">
    <div class="toolbar">
        <span class="print-hint">Para impressão limpa, desative "Cabeçalhos e rodapés" nas opções do navegador.</span>
        <?php if ($hasPagination): ?>
            <div class="block-nav">
                <label for="pageSizeSelect">Registros:</label>
                <select id="pageSizeSelect">
                    <?php foreach ([500, 1000, 2000, 5000, 10000] as $sizeOpt): ?>
                        <option value="<?= $sizeOpt ?>"<?= $pageSizeUi === $sizeOpt ? ' selected' : '' ?>><?= $sizeOpt ?></option>
                    <?php endforeach; ?>
                    <?php if ($allowTotalMode): ?>
                        <option value="0"<?= $pageSizeUi === 0 ? ' selected' : '' ?>>Todos</option>
                    <?php endif; ?>
                </select>
                <?php if ($totalBlocks !== null && $totalBlocks > 1): ?>
                    <label for="blockSelect">Bloco:</label>
                    <select id="blockSelect">
                        <?php for ($b = 1; $b <= $totalBlocks; $b++): ?>
                            <option value="<?= $b ?>"<?= $page === $b ? ' selected' : '' ?>><?= $b ?></option>
                        <?php endfor; ?>
                    </select>
                    <span>de <?= $totalBlocks ?></span>
                <?php else: ?>
                    <span>Bloco <?= $page ?><?= $totalBlocks !== null && $totalBlocks === 1 ? ' de 1' : '' ?></span>
                <?php endif; ?>
                <a href="<?= $this->e((string) ($prevPageUrl ?? '#')) ?>"<?= $prevPageUrl === null ? ' aria-disabled="true"' : '' ?>>&#8592; Anterior</a>
                <a href="<?= $this->e((string) ($nextPageUrl ?? '#')) ?>"<?= $nextPageUrl === null ? ' aria-disabled="true"' : '' ?>>Próximo &#8594;</a>
            </div>
        <?php endif; ?>
        <button class="secondary" type="button" id="zoomOutButton" aria-label="Diminuir zoom da visualização">−</button>
        <span class="zoom-label" id="zoomLabel">100%</span>
        <button class="secondary" type="button" id="zoomInButton" aria-label="Aumentar zoom da visualização">+</button>
        <button class="secondary" type="button" id="zoomResetButton" aria-label="Restaurar zoom da visualização">100%</button>
        <button type="button" id="printDocumentButton">Imprimir</button>
    </div>

    <main class="sheet">
        <?php if ($totalModeAdjusted): ?>
            <div class="empty" style="margin-bottom:10px;padding:10px">O resultado excede 10.000 registros e foi dividido em blocos para evitar truncamento.</div>
        <?php endif; ?>
        <header class="header">
            <div class="logo-slot">
                <?php if (!empty($tenant['logo'])): ?>
                    <img class="logo" src="<?= $this->e((string) $tenant['logo']) ?>" alt="">
                <?php endif; ?>
            </div>
            <div>
                <div class="tenant-name"><?= $this->e((string) ($tenant['name'] ?? 'Sindicato')) ?></div>
                <div class="tenant-meta">
                    <div class="tenant-meta-line">
                        <?php if (!empty($tenant['cnpj'])): ?>CNPJ <?= $this->e((string) $tenant['cnpj']) ?><?php endif; ?>
                        <?php if ($tenantIe !== ''): ?> · IE <?= $this->e($tenantIe) ?><?php endif; ?>
                    </div>
                    <?php if ($tenantSite !== '' || $tenantPhone !== ''): ?>
                        <div class="tenant-meta-line">
                            <?php if ($tenantSite !== ''): ?>Site <?= $this->e($tenantSite) ?><?php endif; ?>
                            <?php if ($tenantSite !== '' && $tenantPhone !== ''): ?> · <?php endif; ?>
                            <?php if ($tenantPhone !== ''): ?>Contato <?= $this->e($tenantPhone) ?><?php endif; ?>
                        </div>
                    <?php endif; ?>
                    <?php if ($tenantAddress !== '' || $tenantCity !== '' || $tenantZip !== ''): ?>
                        <div class="tenant-meta-line">
                            <?php
                                $addressLine = $tenantAddress;
                                if ($tenantCity !== '') { $addressLine .= ($addressLine !== '' ? ' · ' : '') . $tenantCity; }
                                if ($tenantZip !== '') { $addressLine .= ($addressLine !== '' ? ' · ' : '') . 'CEP ' . $tenantZip; }
                                echo $this->e(trim($addressLine));
                            ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
            <div class="print-meta">
                Gerado em<br><strong><?= $this->e((string) $data['generated_at']) ?></strong><br>
                Registros: <strong><?= $rowStart ?>–<?= $rowEnd ?><?= $totalRows !== null ? ' de ' . number_format((int) $totalRows, 0, ',', '.') : '' ?></strong>
                <?php if ($hasPagination): ?>
                    <br>Bloco: <strong><?= $page ?></strong>
                <?php endif; ?>
            </div>
        </header>

        <h1><?= $this->e((string) $data['title']) ?></h1>

        <?php if (!empty($filters)): ?>
            <section class="filters">
                <?php foreach ($filters as $filter): ?>
                    <span class="chip"><?= $this->e((string) $filter[0]) ?>: <?= $this->e((string) $filter[1]) ?></span>
                <?php endforeach; ?>
            </section>
        <?php endif; ?>

        <div class="summary">Relatório gerado a partir dos filtros aplicados no SindG. Dados financeiros têm como fonte oficial os boletos do tenant.</div>

        <?php if (!empty($summaryMatrix['columns']) && !empty($summaryMatrix['rows'])): ?>
            <section class="matrix-wrap" aria-label="Resumo por tipo de contribuição">
                <table class="matrix">
                    <thead>
                        <tr>
                            <th><?= $this->e((string) ($summaryMatrix['first_header'] ?? '')) ?></th>
                            <?php foreach ($summaryMatrix['columns'] as $column): ?>
                                <th><?= $this->e((string) $column) ?></th>
                            <?php endforeach; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($summaryMatrix['rows'] as $summaryRow): ?>
                            <tr>
                                <td><?= $this->e((string) ($summaryRow['label'] ?? '')) ?></td>
                                <?php foreach (($summaryRow['values'] ?? []) as $value): ?>
                                    <td class="num"><?= $this->e((string) $value) ?></td>
                                <?php endforeach; ?>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </section>
        <?php endif; ?>

        <?php if (!empty($summaryMetrics)): ?>
            <section class="summary-metrics-wrap" aria-label="Resumo do relatório">
                <table class="summary-metrics">
                    <thead>
                        <tr><th colspan="2">Resumo do relatório</th><?= $isPaymentsMonth ? '<th>Emp.</th>' : '' ?></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($summaryMetrics as $metric): ?>
                            <tr<?= in_array($metric['label'] ?? '', ['Total Líquido', 'Total Geral'], true) ? ' class="strong"' : '' ?>>
                                <td><?= $this->e((string) ($metric['label'] ?? '')) ?></td>
                                <td><?= $this->e((string) ($metric['value'] ?? '')) ?></td>
                                <?= $isPaymentsMonth ? '<td>' . $this->e((string) ($metric['count'] ?? '')) . '</td>' : '' ?>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </section>
        <?php endif; ?>

        <?php if ($totals && !$isPayments): ?>
            <section class="totals-wrap" aria-label="Totais do relatório">
                <table class="totals">
                    <thead>
                        <tr>
                            <th>Pagantes</th>
                            <th>Valor Total</th>
                            <th>(-) Desconto</th>
                            <th>(+) Juros/Mora</th>
                            <th>Total Líquido</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td><?= (int) ($totals['contribuintes_total'] ?? 0) ?></td>
                            <td>R$ <?= number_format((float) ($totals['valor_original'] ?? 0), 2, ',', '.') ?></td>
                            <td>R$ <?= number_format((float) ($totals['discount_total'] ?? 0), 2, ',', '.') ?></td>
                            <td>R$ <?= number_format((float) ($totals['juros_mora_total'] ?? 0), 2, ',', '.') ?></td>
                            <td class="strong">R$ <?= number_format((float) ($totals['valor_liquido'] ?? 0), 2, ',', '.') ?></td>
                        </tr>
                    </tbody>
                </table>
            </section>
        <?php endif; ?>

        <?php if (empty($rows)): ?>
            <div class="empty">Nenhum registro encontrado para os filtros aplicados.</div>
        <?php else: ?>
            <table class="<?= $isPayments ? 'payments-table' : ($report === 'contribuintes' ? 'contribuintes-table' : '') ?>">
                <thead>
                    <tr class="print-page-spacer print-top-spacer" aria-hidden="true">
                        <?php foreach ($headers as $_): ?><th></th><?php endforeach; ?>
                    </tr>
                    <tr>
                        <?php foreach ($headers as $header): ?>
                            <th><?= $this->e((string) $header) ?></th>
                        <?php endforeach; ?>
                    </tr>
                </thead>
                <tfoot>
                    <tr class="print-page-spacer print-bottom-spacer" aria-hidden="true">
                        <?php foreach ($headers as $_): ?><td></td><?php endforeach; ?>
                    </tr>
                </tfoot>
                <tbody>
                    <?php
                        $previousGroup       = null;
                        $previousMonthDisplay = '';
                        $monthSubtotal       = 0.0;
                        $netPaidColIndex     = $isPaymentsMonth ? array_search('Valor Líquido', $headers, true) : false;
                        static $monthNamesPt = ['01'=>'Janeiro','02'=>'Fevereiro','03'=>'Março','04'=>'Abril','05'=>'Maio','06'=>'Junho','07'=>'Julho','08'=>'Agosto','09'=>'Setembro','10'=>'Outubro','11'=>'Novembro','12'=>'Dezembro'];
                    ?>
                    <?php foreach ($rows as $rowIndex => $row): ?>
                        <?php if ($isPaymentsMonth && $monthIndex !== false): ?>
                            <?php $monthGroup = (string) ($monthGroupKeys[$rowIndex] ?? substr((string) ($row[$monthIndex] ?? ''), 0, 7)); ?>
                            <?php if ($monthGroup !== $previousGroup): ?>
                                <?php if ($previousGroup !== null): ?>
                                    <tr class="fw-bold table-active">
                                        <td colspan="<?= count($headers) - 1 ?>" class="text-end">Total <?= $this->e($previousMonthDisplay) ?></td>
                                        <td class="num"><?= $this->e($this->printValue('Valor Líquido', $monthSubtotal)) ?></td>
                                    </tr>
                                    <?php $monthSubtotal = 0.0; ?>
                                <?php endif; ?>
                                <?php
                                    $monthParts = explode('-', $monthGroup);
                                    $monthDisplay = ($monthNamesPt[$monthParts[1] ?? ''] ?? ($monthParts[1] ?? '')) . '/' . ($monthParts[0] ?? '');
                                    $previousMonthDisplay = $monthDisplay;
                                ?>
                                <tr class="group-row">
                                    <td colspan="<?= count($headers) ?>"><?= $this->e($monthDisplay) ?></td>
                                </tr>
                                <?php $previousGroup = $monthGroup; ?>
                            <?php endif; ?>
                            <?php
                                if ($netPaidColIndex !== false) {
                                    $monthSubtotal += max(0.0, (float) ($row[$netPaidColIndex] ?? 0));
                                }
                            ?>
                        <?php endif; ?>
                        <?php if ($isAccountants && $accountantCityIndex !== false): ?>
                            <?php
                                $cityGroup = trim((string) ($row[$accountantCityIndex] ?? ''));
                                if (str_contains($cityGroup, "\n")) {
                                    $cityGroup = trim(substr($cityGroup, strrpos($cityGroup, "\n") + 1));
                                }
                                $ufGroup = $accountantUfIndex !== false ? trim((string) ($row[$accountantUfIndex] ?? '')) : '';
                                $cityGroup = $cityGroup !== '' ? ($ufGroup !== '' ? "{$cityGroup}/{$ufGroup}" : $cityGroup) : 'Sem cidade';
                            ?>
                            <?php if ($cityGroup !== $previousGroup): ?>
                                <tr class="group-row">
                                    <td colspan="<?= count($headers) ?>"><?= $this->e($cityGroup) ?></td>
                                </tr>
                                <?php $previousGroup = $cityGroup; ?>
                            <?php endif; ?>
                        <?php endif; ?>
                        <?php if ($isContribuintes && $contribuinteCityIndex !== false): ?>
                            <?php
                                $cityGroup = trim((string) ($row[$contribuinteCityIndex] ?? ''));
                                if (str_contains($cityGroup, "\n")) {
                                    $cityGroup = trim(substr($cityGroup, strrpos($cityGroup, "\n") + 1));
                                }
                                $ufGroup   = $contribuinteUfIndex !== false ? trim((string) ($row[$contribuinteUfIndex] ?? '')) : '';
                                $cityGroup = $cityGroup !== '' ? ($ufGroup !== '' ? "{$cityGroup}/{$ufGroup}" : $cityGroup) : 'Sem cidade';
                            ?>
                            <?php if ($cityGroup !== $previousGroup): ?>
                                <tr class="group-row">
                                    <td colspan="<?= count($headers) ?>"><?= $this->e($cityGroup) ?></td>
                                </tr>
                                <?php $previousGroup = $cityGroup; ?>
                            <?php endif; ?>
                        <?php endif; ?>
                        <tr>
                            <?php foreach ($headers as $index => $header): ?>
                                <?php
                                    $headerText = (string) $header;
                                    $cellClass = preg_match('/valor|previsto|recebido|aberto|vencido|saldo|pago|devido|desc|juros|tarifa|vlr/i', $headerText) === 1 ? ' class="num"' : '';
                                ?>
                                <td<?= $cellClass ?> data-sort-value="<?= $this->e((string) ($row[$index] ?? '')) ?>"><?= $this->e($this->printValue($headerText, $row[$index] ?? null)) ?></td>
                            <?php endforeach; ?>
                        </tr>
                    <?php endforeach; ?>
                    <?php if ($isPaymentsMonth && $previousGroup !== null): ?>
                        <tr class="fw-bold table-active">
                            <td colspan="<?= count($headers) - 1 ?>" class="text-end">Total <?= $this->e($previousMonthDisplay) ?></td>
                            <td class="num"><?= $this->e($this->printValue('Valor Líquido', $monthSubtotal)) ?></td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        <?php endif; ?>

        <?php if ($isPayments && $totals): ?>
            <footer class="payments-footer">
                <span>Registros <?= $rowStart ?>–<?= $rowEnd ?><?= $totalRows !== null ? ' de ' . number_format((int) $totalRows, 0, ',', '.') : '' ?> · Gerado em <?= $this->e((string) $data['generated_at']) ?></span>
                <span><?= $this->e((string) ($tenant['name'] ?? '')) ?></span>
            </footer>
        <?php else: ?>
            <footer class="footer">
                <span>SindG · Relatório imprimível</span>
                <span><?= $this->e((string) ($tenant['name'] ?? '')) ?></span>
            </footer>
        <?php endif; ?>
    </main>
    <script>
        (function () {
            function navigate(overrides) {
                const params = new URLSearchParams(window.location.search);
                Object.entries(overrides).forEach(([k, v]) => params.set(k, v));
                window.location.href = '?' + params.toString();
            }
            document.getElementById('pageSizeSelect')?.addEventListener('change', function () {
                navigate({ page: '1', page_size: this.value });
            });
            document.getElementById('blockSelect')?.addEventListener('change', function () {
                navigate({ page: this.value });
            });
        })();

        (function () {
            let zoom = 1;
            const label = document.getElementById('zoomLabel');
            const applyZoom = () => {
                document.documentElement.style.setProperty('--print-zoom', String(zoom));
                if (label) {
                    label.textContent = `${Math.round(zoom * 100)}%`;
                }
            };
            document.getElementById('zoomInButton')?.addEventListener('click', () => {
                zoom = Math.min(1.6, Math.round((zoom + 0.1) * 10) / 10);
                applyZoom();
            });
            document.getElementById('zoomOutButton')?.addEventListener('click', () => {
                zoom = Math.max(0.7, Math.round((zoom - 0.1) * 10) / 10);
                applyZoom();
            });
            document.getElementById('zoomResetButton')?.addEventListener('click', () => {
                zoom = 1;
                applyZoom();
            });
            document.getElementById('printDocumentButton')?.addEventListener('click', () => window.print());
            applyZoom();
        })();
    </script>
</body>
</html>
