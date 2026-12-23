<?php
/**
 * @var array<string, mixed> $data
 */
$tenant = $data['tenant'] ?? [];
$cards = $data['cards'] ?? [];
$filters = $data['filters'] ?? [];
$byType = $data['by_type'] ?? [];
$byAccountant = $data['by_accountant'] ?? [];
$byCity = $data['by_city'] ?? [];
$overdue = $data['overdue'] ?? [];
$batches = $data['batches'] ?? [];
$payments = $data['payments'] ?? [];
$section = (string) ($data['section'] ?? 'full');
$showFull = $section === 'full';
$showComplementary = $showFull;
$showTipo = $showFull || $section === 'tipo';
$showEscritorio = $showFull || $section === 'escritorio';
$showCidade = $showFull || $section === 'cidade';
$showInadimplencia = $showFull || $section === 'inadimplencia';
$showPagamentos = $showFull || $section === 'pagamentos';
$showLotes = $showFull || $section === 'lotes';
$pairInadimplenciaPagamentos = $showFull;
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
        .toolbar { align-items: center; background: #fff; border-bottom: 1px solid #d1d5db; display: flex; justify-content: flex-end; padding: 12px 16px; }
        .toolbar button { background: #F97316; border: 0; border-radius: 5px; color: #fff; cursor: pointer; font-weight: 700; padding: 8px 12px; }
        .print-hint { color: #6b7280; font-size: 11px; margin-right: auto; }
        .sheet { background: #fff; margin: 16px auto; min-height: 190mm; padding: 12mm; width: 277mm; }
        .header { align-items: center; border-bottom: 2px solid #111827; display: grid; gap: 14px; grid-template-columns: 95px 1fr auto; padding-bottom: 9px; }
        .logo { max-height: 52px; max-width: 92px; object-fit: contain; }
        .tenant-name { font-size: 15px; font-weight: 800; text-transform: uppercase; }
        .tenant-meta, .print-meta { color: #4b5563; font-size: 10px; line-height: 1.35; }
        h1 { font-size: 17px; margin: 12px 0 8px; text-transform: uppercase; }
        h2 { border-bottom: 1px solid #9ca3af; font-size: 12px; margin: 14px 0 6px; padding-bottom: 3px; text-transform: uppercase; }
        .filters { display: flex; flex-wrap: wrap; gap: 5px; margin: 8px 0 10px; }
        .chip { background: #fff7ed; border: 1px solid #fed7aa; border-radius: 999px; color: #9a3412; font-size: 10px; padding: 4px 8px; }
        .cards { display: grid; gap: 6px; grid-template-columns: repeat(8, minmax(0, 1fr)); margin: 8px 0 10px; }
        .cards-4 { grid-template-columns: repeat(4, minmax(0, 1fr)); }
        .table-dense { font-size: 7.4px; }
        .table-dense th { font-size: 7.2px; }
        .card { border: 1px solid #d1d5db; padding: 6px; }
        .card-label { color: #4b5563; font-size: 8.5px; text-transform: uppercase; }
        .card-value { color: #F97316; font-size: 12px; font-weight: 800; margin-top: 2px; }
        table { border-collapse: collapse; font-size: 8.6px; width: 100%; }
        th { background: #f3f4f6; border: 1px solid #9ca3af; color: #111827; font-size: 8.4px; padding: 3px 4px; text-align: left; text-transform: uppercase; }
        td { border: 1px solid #d1d5db; padding: 3px 4px; vertical-align: top; }
        tbody tr:nth-child(even) { background: #fafafa; }
        .num { text-align: right; white-space: nowrap; }
        .muted { color: #6b7280; }
        .grid-2 { display: grid; gap: 10px; grid-template-columns: 1fr 1fr; }
        .empty { color: #6b7280; padding: 8px; }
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
                Gerado em<br><strong><?= $this->e((string) $data['generated_at']) ?></strong>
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

        <section class="cards">
            <div class="card"><div class="card-label">Emitidos</div><div class="card-value"><?= (int) ($cards['boletos_emitidos'] ?? 0) ?></div></div>
            <div class="card"><div class="card-label">Pagos</div><div class="card-value"><?= (int) ($cards['boletos_pagos'] ?? 0) ?></div></div>
            <div class="card"><div class="card-label">Contrib. pagantes</div><div class="card-value"><?= (int) ($cards['contribuintes_pagantes'] ?? 0) ?></div></div>
            <div class="card"><div class="card-label">Vencidos</div><div class="card-value"><?= (int) ($cards['boletos_vencidos'] ?? 0) ?></div></div>
            <div class="card"><div class="card-label">Previsto</div><div class="card-value"><?= $this->printMoney($cards['valor_previsto'] ?? 0) ?></div></div>
            <div class="card"><div class="card-label">Recebido</div><div class="card-value"><?= $this->printMoney($cards['valor_recebido'] ?? 0) ?></div></div>
            <div class="card"><div class="card-label">Em aberto</div><div class="card-value"><?= $this->printMoney($cards['valor_em_aberto'] ?? 0) ?></div></div>
            <div class="card"><div class="card-label">Inadimplência</div><div class="card-value"><?= number_format((float) ($cards['taxa_inadimplencia'] ?? 0), 2, ',', '.') ?>%</div></div>
        </section>

        <?php if ($showComplementary): ?>
        <h2>Indicadores complementares</h2>
        <section class="cards cards-4">
            <div class="card"><div class="card-label">Abertos / Parciais</div><div class="card-value"><?= (int) ($cards['boletos_abertos'] ?? 0) ?> / <?= (int) ($cards['boletos_parciais'] ?? 0) ?></div></div>
            <div class="card"><div class="card-label">Contrib. inadimplentes</div><div class="card-value"><?= (int) ($cards['contribuintes_inadimplentes'] ?? 0) ?></div></div>
            <div class="card"><div class="card-label">Cancelados</div><div class="card-value"><?= (int) ($cards['boletos_cancelados'] ?? 0) ?></div></div>
            <div class="card"><div class="card-label">Taxa de recebimento</div><div class="card-value"><?= number_format((float) ($cards['taxa_recebimento'] ?? 0), 2, ',', '.') ?>%</div></div>
        </section>
        <?php endif; ?>

        <?php if ($showTipo): ?>
        <h2>Por tipo de contribuição</h2>
        <?php if (empty($byType)): ?>
            <div class="empty">Nenhum registro por tipo para os filtros aplicados.</div>
        <?php else: ?>
            <table>
                <thead><tr><th>Tipo</th><th>Emitidos</th><th>Pagos</th><th>Vencidos</th><th>Previsto</th><th>Recebido</th><th>Em aberto</th></tr></thead>
                <tbody>
                    <?php foreach ($byType as $row): ?>
                        <tr>
                            <td><?= $this->e((string) ($row['description'] ?? '-')) ?></td>
                            <td class="num"><?= (int) ($row['boletos_emitidos'] ?? 0) ?></td>
                            <td class="num"><?= (int) ($row['boletos_pagos'] ?? 0) ?></td>
                            <td class="num"><?= (int) ($row['boletos_vencidos'] ?? 0) ?></td>
                            <td class="num"><?= $this->printMoney($row['valor_previsto'] ?? 0) ?></td>
                            <td class="num"><?= $this->printMoney($row['valor_recebido'] ?? 0) ?></td>
                            <td class="num"><?= $this->printMoney($row['valor_em_aberto'] ?? 0) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
        <?php endif; ?>

        <?php if ($showEscritorio): ?>
        <h2>Por escritório</h2>
        <?php if (empty($byAccountant)): ?>
            <div class="empty">Nenhuma arrecadação por escritório para os filtros aplicados.</div>
        <?php else: ?>
            <table class="table-dense">
                <thead><tr><th>Escritório</th><th>Contrib.</th><th>Pagantes</th><th>Inadimpl.</th><th>Emitidos</th><th>Pagos</th><th>Vencidos</th><th>Previsto</th><th>Recebido</th><th>Em aberto</th></tr></thead>
                <tbody>
                    <?php foreach ($byAccountant as $row): ?>
                        <tr>
                            <td><?= $this->e((string) ($row['label'] ?? '-')) ?></td>
                            <td class="num"><?= (int) ($row['contribuintes'] ?? 0) ?></td>
                            <td class="num"><?= (int) ($row['contribuintes_pagantes'] ?? 0) ?></td>
                            <td class="num"><?= (int) ($row['contribuintes_inadimplentes'] ?? 0) ?></td>
                            <td class="num"><?= (int) ($row['boletos_emitidos'] ?? 0) ?></td>
                            <td class="num"><?= (int) ($row['boletos_pagos'] ?? 0) ?></td>
                            <td class="num"><?= (int) ($row['boletos_vencidos'] ?? 0) ?></td>
                            <td class="num"><?= $this->printMoney($row['valor_previsto'] ?? 0) ?></td>
                            <td class="num"><?= $this->printMoney($row['valor_recebido'] ?? 0) ?></td>
                            <td class="num"><?= $this->printMoney($row['valor_em_aberto'] ?? 0) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
        <?php endif; ?>

        <?php if ($showCidade): ?>
        <h2>Por cidade/base</h2>
        <?php if (empty($byCity)): ?>
            <div class="empty">Nenhuma arrecadação por cidade/base para os filtros aplicados.</div>
        <?php else: ?>
            <table class="table-dense">
                <thead><tr><th>Cidade/Base</th><th>Contrib.</th><th>Pagantes</th><th>Inadimpl.</th><th>Emitidos</th><th>Pagos</th><th>Vencidos</th><th>Previsto</th><th>Recebido</th><th>Em aberto</th></tr></thead>
                <tbody>
                    <?php foreach ($byCity as $row): ?>
                        <?php
                        $cityLabel = (string) ($row['label'] ?? '-');
                        $uf = (string) ($row['uf'] ?? '');
                        if ($uf !== '') {
                            $cityLabel .= '/' . $uf;
                        }
                        ?>
                        <tr>
                            <td><?= $this->e($cityLabel) ?></td>
                            <td class="num"><?= (int) ($row['contribuintes'] ?? 0) ?></td>
                            <td class="num"><?= (int) ($row['contribuintes_pagantes'] ?? 0) ?></td>
                            <td class="num"><?= (int) ($row['contribuintes_inadimplentes'] ?? 0) ?></td>
                            <td class="num"><?= (int) ($row['boletos_emitidos'] ?? 0) ?></td>
                            <td class="num"><?= (int) ($row['boletos_pagos'] ?? 0) ?></td>
                            <td class="num"><?= (int) ($row['boletos_vencidos'] ?? 0) ?></td>
                            <td class="num"><?= $this->printMoney($row['valor_previsto'] ?? 0) ?></td>
                            <td class="num"><?= $this->printMoney($row['valor_recebido'] ?? 0) ?></td>
                            <td class="num"><?= $this->printMoney($row['valor_em_aberto'] ?? 0) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
        <?php endif; ?>

        <?php if ($showInadimplencia || $showPagamentos): ?>
        <div class="<?= $pairInadimplenciaPagamentos ? 'grid-2' : '' ?>">
            <?php if ($showInadimplencia): ?>
            <section>
                <h2>Inadimplência</h2>
                <?php if (empty($overdue)): ?>
                    <div class="empty">Nenhum vencido encontrado.</div>
                <?php else: ?>
                    <table>
                        <thead><tr><th>Contribuinte</th><th>Boletos</th><th>Vencimento</th><th>Valor</th></tr></thead>
                        <tbody>
                            <?php foreach ($overdue as $row): ?>
                                <tr>
                                    <td><?= $this->e((string) ($row['razao_social'] ?? '-')) ?><div class="muted"><?= $this->e((string) ($row['cnpj'] ?? '')) ?></div></td>
                                    <td class="num"><?= (int) ($row['boletos_vencidos'] ?? 0) ?></td>
                                    <td><?= $this->datePt((string) ($row['vencimento_mais_antigo'] ?? '')) ?></td>
                                    <td class="num"><?= $this->printMoney($row['valor_vencido'] ?? 0) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </section>
            <?php endif; ?>
            <?php if ($showPagamentos): ?>
            <section>
                <h2><?= $showFull ? 'Pagamentos recentes' : 'Contribuições pagas' ?></h2>
                <?php if (empty($payments)): ?>
                    <div class="empty">Nenhum pagamento encontrado.</div>
                <?php else: ?>
                    <table>
                        <thead><tr><th>Contribuinte</th><th>Tipo</th><th>Pagamento</th><th>Valor</th></tr></thead>
                        <tbody>
                            <?php foreach ($payments as $row): ?>
                                <tr>
                                    <td><?= $this->e((string) ($row['razao_social'] ?? '-')) ?></td>
                                    <td><?= $this->e((string) ($row['contribution_type_description'] ?? '-')) ?></td>
                                    <td><?= $this->datePt((string) ($row['paid_at'] ?? '')) ?></td>
                                    <td class="num"><?= $this->printMoney($row['amount_paid'] ?? 0) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </section>
            <?php endif; ?>
        </div>
        <?php endif; ?>

        <?php if ($showLotes): ?>
        <h2>Lotes recentes</h2>
        <?php if (empty($batches)): ?>
            <div class="empty">Nenhum lote encontrado.</div>
        <?php else: ?>
            <table>
                <thead><tr><th>Lote</th><th>Tipo</th><th>Exercício</th><th>Vencimento</th><th>Status</th><th>Boletos</th><th>Total</th></tr></thead>
                <tbody>
                    <?php foreach ($batches as $row): ?>
                        <tr>
                            <td>#<?= (int) ($row['id'] ?? 0) ?></td>
                            <td><?= $this->e((string) ($row['contribution_type_description'] ?? '-')) ?></td>
                            <td><?= (int) ($row['exercise_year'] ?? 0) ?></td>
                            <td><?= $this->datePt((string) ($row['due_date'] ?? '')) ?></td>
                            <td><?= $this->e($this->statusText((string) ($row['status'] ?? '-'))) ?></td>
                            <td class="num"><?= (int) ($row['total_boletos'] ?? 0) ?></td>
                            <td class="num"><?= $this->printMoney($row['total_amount'] ?? 0) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
        <?php endif; ?>

        <footer class="footer">
            <span>SindG · Arrecadação operacional</span>
            <span><?= $this->e((string) ($tenant['name'] ?? '')) ?></span>
        </footer>
    </main>
</body>
</html>
