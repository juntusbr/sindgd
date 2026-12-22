<?php
/**
 * @var array<string, mixed> $data
 */
$e = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$summary = is_array($data['summary'] ?? null) ? $data['summary'] : [];
$groups = is_array($data['groups'] ?? null) ? $data['groups'] : [];
$filters = is_array($data['filters'] ?? null) ? $data['filters'] : [];
?>
<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Histórico de e-mails de boletos</title>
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
        .filters { margin-bottom: 14px; }
        .filters li { margin: 2px 0; }
        .summary-grid { border: 1px solid #d1d5db; border-radius: 6px; display: grid; gap: 0; grid-template-columns: repeat(2, 1fr); margin-bottom: 16px; overflow: hidden; }
        .summary-item { border-bottom: 1px solid #e5e7eb; border-right: 1px solid #e5e7eb; padding: 10px 12px; }
        .summary-item:nth-child(2n) { border-right: 0; }
        .summary-item strong { display: block; font-size: 16pt; line-height: 1.1; }
        .summary-item span { color: #6b7280; font-size: 8.5pt; }
        .warn { background: #fffbeb; border: 1px solid #fcd34d; border-radius: 4px; color: #92400e; font-size: 9pt; margin-bottom: 12px; padding: 8px 10px; }
        table { border-collapse: collapse; width: 100%; }
        th, td { border: 1px solid #e5e7eb; padding: 5px 6px; text-align: left; vertical-align: top; }
        th { background: #f3f4f6; font-size: 8.5pt; font-weight: 700; }
        td { font-size: 8.5pt; }
        .status-sent { color: #047857; font-weight: 700; }
        .status-failed { color: #b91c1c; font-weight: 700; }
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
    <div class="meta">Histórico de e-mails de boletos — gerado em <?= $e((string) ($data['generated_at'] ?? '')) ?></div>

    <ul class="filters">
        <?php foreach ($filters as $line): ?>
            <li><?= $e((string) $line) ?></li>
        <?php endforeach; ?>
    </ul>

    <?php if (!empty($data['truncated'])): ?>
        <div class="warn">
            Exibindo os primeiros <?= (int) ($data['print_max'] ?? 5000) ?> registros de
            <?= (int) ($data['total_matching'] ?? 0) ?> no período/filtros. Refine o período para o relatório completo.
        </div>
    <?php endif; ?>

    <div class="summary-grid">
        <div class="summary-item">
            <strong><?= (int) ($summary['emails_accountants'] ?? 0) ?></strong>
            <span>E-mails a escritórios (carteira contábil)</span>
        </div>
        <div class="summary-item">
            <strong><?= (int) ($summary['emails_own_writing'] ?? 0) ?></strong>
            <span>E-mails — escrita própria</span>
        </div>
        <div class="summary-item">
            <strong><?= (int) ($summary['emails_total'] ?? 0) ?></strong>
            <span>Total de e-mails (disparos)</span>
        </div>
        <div class="summary-item">
            <strong><?= (int) ($summary['boletos_in_emails'] ?? 0) ?></strong>
            <span>Linhas de boleto nos envios</span>
        </div>
        <div class="summary-item">
            <strong><?= (int) ($summary['emails_sent'] ?? 0) ?></strong>
            <span>E-mails enviados com sucesso</span>
        </div>
        <div class="summary-item">
            <strong><?= (int) ($summary['emails_failed'] ?? 0) ?></strong>
            <span>E-mails com falha</span>
        </div>
    </div>

    <?php if ((int) ($summary['emails_company'] ?? 0) > 0): ?>
        <p class="meta" style="margin-top:-8px;margin-bottom:12px">
            Inclui <?= (int) $summary['emails_company'] ?> e-mail(s) direto ao contribuinte (fora escritório / escrita própria).
        </p>
    <?php endif; ?>

    <table>
        <thead>
        <tr>
            <th>Data/hora</th>
            <th>Carteira</th>
            <th>Escritório</th>
            <th>Destinatário</th>
            <th>Boletos</th>
            <th>Status</th>
            <th>Assunto</th>
        </tr>
        </thead>
        <tbody>
        <?php if ($groups === []): ?>
            <tr><td colspan="7">Nenhum envio encontrado para os filtros.</td></tr>
        <?php else: ?>
            <?php foreach ($groups as $row): ?>
                <?php
                $status = (string) ($row['status'] ?? '');
                $statusClass = $status === 'sent' ? 'status-sent' : ($status === 'failed' ? 'status-failed' : '');
                $created = (string) ($row['created_at'] ?? '');
                if (preg_match('/^(\d{4})-(\d{2})-(\d{2}) (\d{2}:\d{2})/', $created, $m)) {
                    $created = $m[3] . '/' . $m[2] . '/' . $m[1] . ' ' . $m[4];
                }
                ?>
                <tr>
                    <td><?= $e($created) ?></td>
                    <td><?= $e((string) ($row['category_label'] ?? '')) ?></td>
                    <td><?= $e((string) ($row['accountant_label'] ?? '—')) ?></td>
                    <td>
                        <?= $e((string) ($row['recipient_email_masked'] ?? '')) ?>
                        <?php if (trim((string) ($row['recipient_name'] ?? '')) !== ''): ?>
                            <br><span class="meta"><?= $e((string) $row['recipient_name']) ?></span>
                        <?php endif; ?>
                    </td>
                    <td><?= (int) ($row['boleto_count'] ?? 0) ?><br><?= $e((string) ($row['protocols_label'] ?? '')) ?></td>
                    <td class="<?= $e($statusClass) ?>"><?= $status === 'sent' ? 'Enviado' : ($status === 'failed' ? 'Falhou' : $e($status)) ?></td>
                    <td><?= $e((string) ($row['subject'] ?? '')) ?></td>
                </tr>
            <?php endforeach; ?>
        <?php endif; ?>
        </tbody>
    </table>
</div>
</body>
</html>