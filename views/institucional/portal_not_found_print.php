<?php
/**
 * @var array<string, mixed> $data
 */
$e = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$report = is_array($data['report'] ?? null) ? $data['report'] : [];
$summary = is_array($report['summary'] ?? null) ? $report['summary'] : [];
$rows = is_array($report['rows'] ?? null) ? $report['rows'] : [];
$periodDays = (int) ($report['period_days'] ?? 30);
$migrationApplied = (bool) ($report['migration_applied'] ?? false);

$formatDateTime = static function (string $raw): string {
    if ($raw === '') {
        return '';
    }
    try {
        return (new DateTimeImmutable($raw))->format('d/m/Y H:i');
    } catch (Throwable) {
        return $raw;
    }
};
?>
<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>CNPJs não cadastrados — portal de boletos</title>
    <style>
        @page { size: A4 portrait; margin: 12mm; }
        * { box-sizing: border-box; }
        body { background: #e5e7eb; color: #111827; font-family: Arial, Helvetica, sans-serif; font-size: 10pt; margin: 0; }
        .toolbar { background: #fff; border-bottom: 1px solid #d1d5db; display: flex; gap: 8px; justify-content: flex-end; padding: 12px 16px; }
        .toolbar button { background: #f97316; border: 0; border-radius: 5px; color: #fff; cursor: pointer; font-weight: 700; padding: 8px 14px; }
        .toolbar button.secondary { background: #374151; }
        .sheet { background: #fff; margin: 16px auto; max-width: 190mm; padding: 10mm 12mm 14mm; }
        h1 { font-size: 14pt; margin: 0 0 4px; }
        .meta { color: #4b5563; font-size: 9pt; margin-bottom: 12px; }
        .summary-grid { border: 1px solid #d1d5db; border-radius: 6px; display: grid; gap: 0; grid-template-columns: repeat(2, 1fr); margin-bottom: 16px; overflow: hidden; }
        .summary-item { border-bottom: 1px solid #e5e7eb; border-right: 1px solid #e5e7eb; padding: 10px 12px; }
        .summary-item:nth-child(2n) { border-right: 0; }
        .summary-item strong { display: block; font-size: 16pt; line-height: 1.1; }
        .summary-item span { color: #6b7280; font-size: 8.5pt; }
        .warn { background: #fffbeb; border: 1px solid #fcd34d; border-radius: 4px; color: #92400e; font-size: 9pt; margin-bottom: 12px; padding: 8px 10px; }
        .info { background: #eff6ff; border: 1px solid #93c5fd; border-radius: 4px; color: #1e40af; font-size: 9pt; margin-bottom: 12px; padding: 8px 10px; }
        table { border-collapse: collapse; width: 100%; }
        th, td { border: 1px solid #e5e7eb; padding: 5px 6px; text-align: left; vertical-align: top; }
        th { background: #f3f4f6; font-size: 8.5pt; font-weight: 700; }
        td { font-size: 8.5pt; }
        td.cnpj { font-family: ui-monospace, monospace; white-space: nowrap; }
        .muted { color: #6b7280; font-size: 8pt; }
        @media print {
            body { background: #fff; }
            .toolbar { display: none; }
            .sheet { margin: 0; max-width: none; padding: 0; }
        }
    </style>
</head>
<body>
<div class="toolbar">
    <button type="button" class="secondary" onclick="window.close()">Fechar</button>
    <button type="button" onclick="window.print()">Imprimir</button>
</div>
<div class="sheet">
    <h1><?= $e((string) ($data['tenant_label'] ?? 'Sindicato')) ?></h1>
    <div class="meta">
        CNPJs não cadastrados no portal de boletos — últimos <?= $periodDays ?> dias (desde <?= $e($formatDateTime((string) ($report['since'] ?? ''))) ?>).
        Gerado em <?= $e((string) ($data['generated_at'] ?? '')) ?>.
    </div>

    <div class="info">
        Uso interno para verificação de cadastro. Consultas novas gravam o CNPJ criptografado; consultas anteriores são
        recuperadas pelo código interno quando possível (matriz e filiais numéricas).
        <?php if (!$migrationApplied): ?>
            <strong> A migration 144 ainda não foi aplicada neste ambiente.</strong>
        <?php elseif ((int) ($summary['without_full_document'] ?? 0) > 0): ?>
            Alguns CNPJs não puderam ser recuperados (ex.: filial acima de 200 ou CNPJ alfanumérico).
        <?php endif; ?>
    </div>

    <?php if (!empty($report['truncated'])): ?>
        <div class="warn">
            Exibindo até <?= (int) ($report['print_max'] ?? 2000) ?> CNPJs distintos de
            <?= (int) ($report['total_matching'] ?? 0) ?> no período. Reduza o período ou exporte em partes se necessário.
        </div>
    <?php endif; ?>

    <div class="summary-grid">
        <div class="summary-item">
            <strong><?= (int) ($summary['distinct_documents'] ?? 0) ?></strong>
            <span>CNPJs distintos (não cadastrado)</span>
        </div>
        <div class="summary-item">
            <strong><?= (int) ($summary['total_attempts'] ?? 0) ?></strong>
            <span>Total de consultas 404</span>
        </div>
        <div class="summary-item">
            <strong><?= (int) ($summary['with_full_document'] ?? 0) ?></strong>
            <span>Com CNPJ completo no relatório</span>
        </div>
        <div class="summary-item">
            <strong><?= (int) ($summary['without_full_document'] ?? 0) ?></strong>
            <span>Apenas mascarado (consultas antigas)</span>
        </div>
    </div>

    <?php if ($rows === []): ?>
        <p class="muted">Nenhuma consulta &quot;não cadastrado&quot; no período selecionado.</p>
    <?php else: ?>
        <table>
            <thead>
            <tr>
                <th>CNPJ</th>
                <th>Consultas</th>
                <th>Primeira</th>
                <th>Última</th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($rows as $row): ?>
                <?php
                $isFull = (bool) ($row['cnpj_full'] ?? false);
                $label = (string) ($row['cnpj'] ?? '');
                if (!$isFull && $label === '') {
                    $label = (string) ($row['masked'] ?? '—');
                }
                ?>
                <tr>
                    <td class="cnpj">
                        <?= $e($label) ?>
                        <?php if (!$isFull): ?>
                            <div class="muted">Número completo indisponível</div>
                        <?php endif; ?>
                    </td>
                    <td><?= (int) ($row['attempts'] ?? 0) ?></td>
                    <td><?= $e($formatDateTime((string) ($row['first_seen'] ?? ''))) ?></td>
                    <td><?= $e($formatDateTime((string) ($row['last_seen'] ?? ''))) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</div>
</body>
</html>