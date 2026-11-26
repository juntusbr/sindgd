<?php
/**
 * @var array<string, mixed> $data
 */
$tenant       = $data['tenant'] ?? [];
$yearA        = (int) ($data['year_a'] ?? 0);
$yearB        = (int) ($data['year_b'] ?? 0);
$summary      = $data['summary'] ?? [];
$monthly      = $data['monthly'] ?? [];
$repisProtoc       = (int) ($data['repis_protoc'] ?? 0);
$repisExped        = (int) ($data['repis_exped'] ?? 0);
$repisIndefer      = (int) ($data['repis_indefer'] ?? 0);
$repisContribuintes = (int) ($data['repis_contribuintes'] ?? 0);
$generatedAt       = (string) ($data['generated_at'] ?? '');

$rowA = array_values(array_filter($summary, fn ($r) => (int) $r['exercise_year'] === $yearA))[0] ?? [];
$rowB = array_values(array_filter($summary, fn ($r) => (int) $r['exercise_year'] === $yearB))[0] ?? [];

$monthNames = ['Janeiro', 'Fevereiro', 'Março', 'Abril', 'Maio', 'Junho', 'Julho', 'Agosto', 'Setembro', 'Outubro', 'Novembro', 'Dezembro'];
$monthPt    = static function (string $ym) use ($monthNames): string {
    $parts = explode('-', $ym);
    $m     = (int) ($parts[1] ?? 1) - 1;
    return ($monthNames[$m] ?? $ym) . ' ' . ($parts[0] ?? '');
};

$deltaPct = static function (float $a, float $b): string {
    if ($a == 0.0) {
        return $b == 0.0 ? '–' : '+∞';
    }
    $v = round(($b - $a) / $a * 100, 1);
    return ($v >= 0 ? '+' : '') . str_replace('.', ',', (string) $v) . '%';
};

$empA_prazo  = (float) ($rowA['empresas_no_prazo'] ?? 0);
$valA_prazo  = (float) ($rowA['valor_no_prazo'] ?? 0);
$empA_rec    = (float) ($rowA['empresas_recuperados'] ?? 0);
$valA_rec    = (float) ($rowA['valor_recuperados'] ?? 0);
$empA_total  = $empA_prazo + $empA_rec;
$valA_total  = $valA_prazo + $valA_rec;

$empB_prazo  = (float) ($rowB['empresas_no_prazo'] ?? 0);
$valB_prazo  = (float) ($rowB['valor_no_prazo'] ?? 0);
$empB_rec    = (float) ($rowB['empresas_recuperados'] ?? 0);
$valB_rec    = (float) ($rowB['valor_recuperados'] ?? 0);
$empB_total  = $empB_prazo + $empB_rec;
$valB_total  = $valB_prazo + $valB_rec;

$monthlyA = array_values(array_filter($monthly, fn ($r) => (int) $r['exercise_year'] === $yearA));
$monthlyB = array_values(array_filter($monthly, fn ($r) => (int) $r['exercise_year'] === $yearB));
?>
<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= $this->e((string) ($data['title'] ?? 'Balanço de Arrecadação')) ?></title>
    <style>
        @page { size: A4 portrait; margin: 0; }
        * { box-sizing: border-box; }
        body { background: #e5e7eb; color: #111827; font-family: Arial, Helvetica, sans-serif; margin: 0; }
        .toolbar { align-items: center; background: #fff; border-bottom: 1px solid #d1d5db; display: flex; justify-content: flex-end; padding: 12px 16px; }
        .toolbar button { background: #F97316; border: 0; border-radius: 5px; color: #fff; cursor: pointer; font-weight: 700; padding: 8px 12px; }
        .print-hint { color: #6b7280; font-size: 11px; margin-right: auto; }
        .sheet { background: #fff; margin: 16px auto; padding: 12mm; width: 190mm; }
        .header { align-items: center; border-bottom: 2px solid #111827; display: grid; gap: 14px; grid-template-columns: 95px 1fr auto; padding-bottom: 9px; margin-bottom: 14px; }
        .logo { max-height: 52px; max-width: 92px; object-fit: contain; }
        .tenant-name { font-size: 15px; font-weight: 800; text-transform: uppercase; }
        .tenant-meta, .print-meta { color: #4b5563; font-size: 10px; line-height: 1.35; }
        h1 { font-size: 15px; margin: 0 0 14px; text-transform: uppercase; letter-spacing: .03em; }
        h2 { border-bottom: 1px solid #9ca3af; font-size: 9px; margin: 16px 0 6px; padding-bottom: 3px; text-transform: uppercase; color: #6b7280; letter-spacing: .07em; }
        table { border-collapse: collapse; font-size: 9px; width: 100%; }
        th { background: #f3f4f6; border: 1px solid #9ca3af; color: #111827; font-size: 8.5px; padding: 3px 5px; text-align: left; text-transform: uppercase; }
        td { border: 1px solid #d1d5db; padding: 3px 5px; }
        tfoot td { border-top: 1px solid #9ca3af; font-weight: 700; background: #f9fafb; }
        .num { text-align: right; white-space: nowrap; }
        .grid-2 { display: grid; gap: 10px; grid-template-columns: 1fr 1fr; }
        .stat-card { border: 1px solid #d1d5db; border-radius: 4px; padding: 7px 10px; }
        .stat-label { color: #6b7280; font-size: 8px; text-transform: uppercase; margin-bottom: 3px; letter-spacing: .05em; }
        .stat-value { font-size: 14px; font-weight: 800; color: #F97316; }
        .stat-sub { font-size: 9px; color: #374151; margin-top: 3px; }
        .repis-block { border: 1px solid #d1d5db; border-radius: 4px; padding: 8px 12px; margin-top: 14px; }
        .repis-title { font-size: 9px; font-weight: 700; text-transform: uppercase; color: #374151; margin-bottom: 8px; }
        .repis-grid { display: grid; grid-template-columns: repeat(4, 1fr); gap: 8px; }
        .repis-item { text-align: center; }
        .repis-num { font-size: 20px; font-weight: 800; }
        .repis-lbl { font-size: 8px; text-transform: uppercase; color: #6b7280; }
        .footer { color: #6b7280; display: flex; font-size: 9px; justify-content: space-between; margin-top: 14px; border-top: 1px solid #e5e7eb; padding-top: 6px; }
        .section-label { font-size: 8.5px; font-weight: 700; color: #374151; margin-bottom: 4px; }
        @media print {
            body { background: #fff; }
            .toolbar { display: none; }
            .sheet { margin: 0; padding: 10mm; width: auto; }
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
                    <?php if (!empty($tenant['city'])): ?> &middot; <?= $this->e((string) $tenant['city']) ?><?php endif; ?>
                </div>
            </div>
            <div class="print-meta">
                Gerado em<br><strong><?= $this->e($generatedAt) ?></strong>
            </div>
        </header>

        <h1>Balanço de Arrecadação &mdash; Exerc. <?= $yearA ?> vs <?= $yearB ?></h1>

        <h2>1. Até o Vencimento</h2>
        <table>
            <thead>
                <tr><th></th><th class="num">Ex. <?= $yearA ?></th><th class="num">Ex. <?= $yearB ?></th><th class="num">&Delta;%</th></tr>
            </thead>
            <tbody>
                <tr><td>Empresas</td><td class="num"><?= number_format($empA_prazo, 0, ',', '.') ?></td><td class="num"><?= number_format($empB_prazo, 0, ',', '.') ?></td><td class="num"><?= $deltaPct($empA_prazo, $empB_prazo) ?></td></tr>
                <tr><td>Arrecadação</td><td class="num"><?= $this->printMoney($valA_prazo) ?></td><td class="num"><?= $this->printMoney($valB_prazo) ?></td><td class="num"><?= $deltaPct($valA_prazo, $valB_prazo) ?></td></tr>
            </tbody>
        </table>

        <h2>2. Recuperados Após Vencimento</h2>
        <div class="grid-2">
            <div class="stat-card">
                <div class="stat-label">Ex. <?= $yearA ?></div>
                <div class="stat-value"><?= number_format($empA_rec, 0, ',', '.') ?> emp.</div>
                <div class="stat-sub"><?= $this->printMoney($valA_rec) ?></div>
            </div>
            <div class="stat-card">
                <div class="stat-label">Ex. <?= $yearB ?></div>
                <div class="stat-value"><?= number_format($empB_rec, 0, ',', '.') ?> emp.</div>
                <div class="stat-sub"><?= $this->printMoney($valB_rec) ?></div>
            </div>
        </div>

        <h2>3. Total Geral (No Prazo + Recuperados)</h2>
        <div class="grid-2">
            <div class="stat-card">
                <div class="stat-label">Ex. <?= $yearA ?></div>
                <div class="stat-value"><?= number_format($empA_total, 0, ',', '.') ?> emp.</div>
                <div class="stat-sub"><?= $this->printMoney($valA_total) ?></div>
            </div>
            <div class="stat-card">
                <div class="stat-label">Ex. <?= $yearB ?></div>
                <div class="stat-value"><?= number_format($empB_total, 0, ',', '.') ?> emp.</div>
                <div class="stat-sub"><?= $this->printMoney($valB_total) ?></div>
            </div>
        </div>

        <h2>4. Comparativo Total Ano a Ano</h2>
        <table>
            <thead>
                <tr><th></th><th class="num">Ex. <?= $yearA ?></th><th class="num">Ex. <?= $yearB ?></th><th class="num">&Delta;%</th></tr>
            </thead>
            <tbody>
                <tr><td>Empresas (total)</td><td class="num"><?= number_format($empA_total, 0, ',', '.') ?></td><td class="num"><?= number_format($empB_total, 0, ',', '.') ?></td><td class="num"><?= $deltaPct($empA_total, $empB_total) ?></td></tr>
                <tr><td>Arrecadação total</td><td class="num"><?= $this->printMoney($valA_total) ?></td><td class="num"><?= $this->printMoney($valB_total) ?></td><td class="num"><?= $deltaPct($valA_total, $valB_total) ?></td></tr>
            </tbody>
        </table>

        <h2>5. Recuperados Mês a Mês</h2>
        <div class="grid-2">
            <div>
                <div class="section-label">Ex. <?= $yearA ?></div>
                <?php if (empty($monthlyA)): ?>
                    <p style="font-size:8.5px;color:#6b7280;margin:0">Sem recuperados no período.</p>
                <?php else: ?>
                    <?php $totalEmpA = array_sum(array_column($monthlyA, 'empresas')); $totalValA = array_sum(array_column($monthlyA, 'valor')); ?>
                    <table>
                        <thead><tr><th>Mês</th><th class="num">Emp.</th><th class="num">Valor</th></tr></thead>
                        <tbody>
                            <?php foreach ($monthlyA as $r): ?>
                                <tr>
                                    <td><?= $this->e($monthPt((string) $r['month_label'])) ?></td>
                                    <td class="num"><?= number_format((float) $r['empresas'], 0, ',', '.') ?></td>
                                    <td class="num"><?= $this->printMoney($r['valor']) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                        <tfoot><tr><td>Total</td><td class="num"><?= number_format($totalEmpA, 0, ',', '.') ?></td><td class="num"><?= $this->printMoney($totalValA) ?></td></tr></tfoot>
                    </table>
                <?php endif; ?>
            </div>
            <div>
                <div class="section-label">Ex. <?= $yearB ?></div>
                <?php if (empty($monthlyB)): ?>
                    <p style="font-size:8.5px;color:#6b7280;margin:0">Sem recuperados no período.</p>
                <?php else: ?>
                    <?php $totalEmpB = array_sum(array_column($monthlyB, 'empresas')); $totalValB = array_sum(array_column($monthlyB, 'valor')); ?>
                    <table>
                        <thead><tr><th>Mês</th><th class="num">Emp.</th><th class="num">Valor</th></tr></thead>
                        <tbody>
                            <?php foreach ($monthlyB as $r): ?>
                                <tr>
                                    <td><?= $this->e($monthPt((string) $r['month_label'])) ?></td>
                                    <td class="num"><?= number_format((float) $r['empresas'], 0, ',', '.') ?></td>
                                    <td class="num"><?= $this->printMoney($r['valor']) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                        <tfoot><tr><td>Total</td><td class="num"><?= number_format($totalEmpB, 0, ',', '.') ?></td><td class="num"><?= $this->printMoney($totalValB) ?></td></tr></tfoot>
                    </table>
                <?php endif; ?>
            </div>
        </div>

        <?php if ($repisProtoc > 0 || $repisExped > 0 || $repisIndefer > 0 || $repisContribuintes > 0): ?>
            <div class="repis-block">
                <div class="repis-title">REPIS</div>
                <div class="repis-grid">
                    <div class="repis-item">
                        <div class="repis-num"><?= $repisProtoc ?></div>
                        <div class="repis-lbl">Protocoladas</div>
                    </div>
                    <div class="repis-item">
                        <div class="repis-num"><?= $repisExped ?></div>
                        <div class="repis-lbl">Cert. Expedidos</div>
                    </div>
                    <div class="repis-item">
                        <div class="repis-num"><?= $repisIndefer ?></div>
                        <div class="repis-lbl">Indeferidos</div>
                    </div>
                    <div class="repis-item">
                        <div class="repis-num"><?= $repisContribuintes ?></div>
                        <div class="repis-lbl">Contribuintes</div>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <div class="footer">
            <span><?= $this->e((string) ($tenant['name'] ?? '')) ?></span>
            <span>Gerado em <?= $this->e($generatedAt) ?></span>
        </div>
    </main>
</body>
</html>
