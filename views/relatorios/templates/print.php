<?php
/**
 * @var array<string, mixed> $data
 */
$tenant = $data['tenant'] ?? [];
$headers = $data['headers'] ?? [];
$rows = $data['rows'] ?? [];
$filters = $data['filters'] ?? [];
$summaryMatrix = $data['summary_matrix'] ?? [];
?>
<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= $this->e((string) $data['title']) ?></title>
    <style>
        @page { size: A4 landscape; margin: 0; }
        * { box-sizing: border-box; }
        body { background: #e5e7eb; color: #111827; font-family: Arial, Helvetica, sans-serif; margin: 0; }
        .toolbar { align-items: center; background: #fff; border-bottom: 1px solid #d1d5db; display: flex; gap: 8px; justify-content: flex-end; padding: 12px 16px; }
        .toolbar button { background: #F97316; border: 0; border-radius: 5px; color: #fff; cursor: pointer; font-weight: 700; padding: 8px 12px; }
        .print-hint { color: #6b7280; font-size: 11px; margin-right: auto; }
        .sheet { background: #fff; margin: 16px auto; min-height: 190mm; padding: 14mm; width: 277mm; }
        .header { align-items: center; border-bottom: 2px solid #111827; display: grid; gap: 14px; grid-template-columns: 95px 1fr auto; padding-bottom: 10px; }
        .logo { max-height: 54px; max-width: 92px; object-fit: contain; }
        .tenant-name { font-size: 15px; font-weight: 800; text-transform: uppercase; }
        .tenant-meta, .print-meta { color: #4b5563; font-size: 10px; line-height: 1.35; }
        h1 { font-size: 18px; margin: 14px 0 8px; text-transform: uppercase; }
        .filters { display: flex; flex-wrap: wrap; gap: 5px; margin: 8px 0 12px; }
        .chip { background: #fff7ed; border: 1px solid #fed7aa; border-radius: 999px; color: #9a3412; font-size: 10px; padding: 4px 8px; }
        .summary { color: #4b5563; font-size: 10px; margin-bottom: 8px; }
        table { border-collapse: collapse; font-size: 9px; width: 100%; }
        th { background: #f3f4f6; border: 1px solid #9ca3af; color: #111827; font-size: 8.7px; padding: 4px 5px; text-align: left; text-transform: uppercase; }
        td { border: 1px solid #d1d5db; padding: 4px 5px; vertical-align: top; }
        tbody tr:nth-child(even) { background: #fafafa; }
        .matrix-wrap { display: flex; justify-content: center; margin: 14px 0 4px; }
        .matrix { font-size: 9.5px; max-width: 215mm; min-width: 120mm; width: auto; }
        .matrix th, .matrix td { border: 1px solid #111827; padding: 4px 8px; }
        .matrix thead th { background: #fff; font-size: 9.5px; text-align: right; text-transform: none; }
        .matrix td:first-child { font-weight: 700; min-width: 66mm; text-align: left; }
        .matrix .num { min-width: 28mm; text-align: right; white-space: nowrap; }
        .empty { border: 1px dashed #d1d5db; color: #6b7280; font-size: 12px; padding: 28px; text-align: center; }
        .footer { color: #6b7280; display: flex; font-size: 9px; justify-content: space-between; margin-top: 10px; }
        @media print {
            body { background: #fff; }
            .toolbar { display: none; }
            .sheet { margin: 0; min-height: auto; padding: 10mm; width: auto; }
            thead { display: table-header-group; }
            tr { break-inside: avoid; }
        }
    </style>
</head>
<body>
    <div class="toolbar">
        <span class="print-hint">Para impressão limpa, desative "Cabeçalhos e rodapés" nas opções do navegador.</span>
        <button type="button" onclick="window.print()">Imprimir</button>
    </div>

    <main class="sheet">
        <header class="header">
            <div>
                <?php if (!empty($tenant['logo'])): ?>
                    <img class="logo" src="<?= $this->e((string) $tenant['logo']) ?>" alt="">
                <?php endif; ?>
            </div>
            <div>
                <div class="tenant-name"><?= $this->e((string) ($tenant['name'] ?? 'Sindicato')) ?></div>
                <div class="tenant-meta">
                    <?php if (!empty($tenant['cnpj'])): ?>CNPJ <?= $this->e((string) $tenant['cnpj']) ?><?php endif; ?>
                    <?php if (!empty($tenant['city'])): ?> · <?= $this->e((string) $tenant['city']) ?><?php endif; ?>
                </div>
            </div>
            <div class="print-meta">
                Gerado em<br><strong><?= $this->e((string) $data['generated_at']) ?></strong><br>
                Registros: <strong><?= (int) $data['row_count'] ?></strong>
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
                            <th></th>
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

        <?php if (empty($rows)): ?>
            <div class="empty">Nenhum registro encontrado para os filtros aplicados.</div>
        <?php else: ?>
            <table>
                <thead>
                    <tr>
                        <?php foreach ($headers as $header): ?>
                            <th><?= $this->e((string) $header) ?></th>
                        <?php endforeach; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($rows as $row): ?>
                        <tr>
                            <?php foreach ($headers as $index => $header): ?>
                                <td data-sort-value="<?= $this->e((string) ($row[$index] ?? '')) ?>"><?= $this->e($this->printValue((string) $header, $row[$index] ?? null)) ?></td>
                            <?php endforeach; ?>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>

        <footer class="footer">
            <span>SindG · Relatório imprimível</span>
            <span><?= $this->e((string) ($tenant['name'] ?? '')) ?></span>
        </footer>
    </main>
    <script>
        (function () {
            const params = new URLSearchParams(window.location.search);
            const colName = (params.get('sort_col_name') || '').toLowerCase().trim();
            const dir = params.get('sort_dir') === 'desc' ? 'desc' : 'asc';
            if (!colName) return;

            const table = document.querySelector('table:not(.matrix)');
            if (!table) return;

            const headers = Array.from(table.querySelectorAll('thead th'));
            const colIndex = headers.findIndex((th) => {
                const text = th.textContent.toLowerCase().trim();
                return text.includes(colName) || colName.includes(text);
            });
            if (colIndex < 0) return;

            const tbody = table.tBodies[0];
            const rows = Array.from(tbody.rows);
            rows.sort((a, b) => {
                const aRaw = a.cells[colIndex]?.dataset.sortValue ?? '';
                const bRaw = b.cells[colIndex]?.dataset.sortValue ?? '';
                const aNum = parseFloat(aRaw);
                const bNum = parseFloat(bRaw);
                const cmp = !isNaN(aNum) && !isNaN(bNum)
                    ? aNum - bNum
                    : aRaw.localeCompare(bRaw, 'pt-BR', {sensitivity: 'base'});
                return dir === 'desc' ? -cmp : cmp;
            });
            rows.forEach((row) => tbody.appendChild(row));
        })();
    </script>
</body>
</html>
