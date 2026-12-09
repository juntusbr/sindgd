<?php

declare(strict_types=1);

namespace App\Services;

final class MailingLabelHtmlRenderer
{
    /**
     * @param array<int, array<string, mixed>> $rows
     * @param array<string, mixed> $cards
     * @param array<string, mixed> $template
     * @param array<string, mixed> $sender
     */
    /**
     * @param array{start_row?:int, start_col?:int} $printOptions
     */
    public function render(array $rows, array $cards, array $template, array $sender, string $contributionInfoLine = '', string $destination = 'contribuinte', array $printOptions = []): string
    {
        $isEscritorio = $destination === 'escritorio';
        $isSheet = ($template['template_type'] ?? 'adhesive') === 'adhesive';
        $columns = max(1, (int) ($template['columns_count'] ?? 2));
        $rowsCount = max(1, (int) ($template['rows_count'] ?? 5));
        $perPage = $isSheet ? $columns * $rowsCount : 1;
        $rowsForLayout = $rows;
        if ($isSheet) {
            $startRow = max(1, (int) ($printOptions['start_row'] ?? 1));
            $startCol = max(1, (int) ($printOptions['start_col'] ?? 1));
            $startRow = min($startRow, $rowsCount);
            $startCol = min($startCol, $columns);
            $leading = ($startRow - 1) * $columns + ($startCol - 1);
            if ($leading > 0) {
                $rowsForLayout = array_merge(
                    array_fill(0, $leading, ['__blank' => true]),
                    $rows
                );
            }
        }
        $orientation = (string) ($template['orientation'] ?? 'portrait');
        $paper = strtoupper((string) ($template['paper_size'] ?? 'A4'));
        // size:auto — browser uses the paper selected in the print dialog without scaling.
        // Specifying a fixed size (e.g. A4) causes the browser to scale content when the
        // physical paper differs, producing progressive label drift across rows.
        $pageSize = $orientation === 'landscape' ? 'auto landscape' : 'auto';
        $margin = $this->mm($template['margin_top_mm'] ?? 12)
            . ' ' . $this->mm($template['margin_right_mm'] ?? 10)
            . ' ' . $this->mm($template['margin_bottom_mm'] ?? 12)
            . ' ' . $this->mm($template['margin_left_mm'] ?? 10);
        // Clip height: computed from template dimensions so overflow:hidden trims cleanly
        // regardless of which physical paper the user selects in the dialog.
        $templateRows = max(1, (int) ($template['rows_count'] ?? 5));
        $printPageMm  = (float) ($template['margin_top_mm'] ?? 12)
            + (float) ($template['margin_bottom_mm'] ?? 12)
            + $templateRows * (float) ($template['label_height_mm'] ?? 52)
            + max(0, $templateRows - 1) * (float) ($template['gap_y_mm'] ?? 2);
        $extraText = trim((string) ($template['extra_text'] ?? ''));
        $showSender = (int) ($template['show_sender'] ?? 0) === 1;
        $showDocument = (int) ($template['show_document'] ?? 0) === 1;
        $showContact = (int) ($template['show_contact'] ?? 0) === 1;
        $showContribution = (int) ($template['show_contribution_info'] ?? 0) === 1;
        $uppercaseName = (int) ($template['uppercase_name'] ?? 1) === 1;

        ob_start();
        ?>
<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <title></title>
    <style>
        @page { size: <?= $this->e($pageSize) ?>; margin: 0; }
        * { box-sizing: border-box; }
        body { font-family: Arial, sans-serif; color: #111827; margin: 0; }
        .toolbar { padding: 12px; border-bottom: 1px solid #e5e7eb; display: flex; justify-content: space-between; align-items: center; gap: 12px; }
        .toolbar button { background: #F97316; color: #fff; border: 0; padding: 8px 14px; border-radius: 4px; cursor: pointer; white-space: nowrap; font-size: 14px; }
        .overlay { position: fixed; inset: 0; background: rgba(0,0,0,.55); display: flex; align-items: center; justify-content: center; z-index: 9999; }
        .overlay.hidden { display: none; }
        .modal { background: #fff; border-radius: 8px; padding: 28px 32px; max-width: 520px; width: 90%; box-shadow: 0 20px 60px rgba(0,0,0,.3); font-family: Arial, sans-serif; }
        .modal h2 { margin: 0 0 6px; font-size: 17px; color: #111827; }
        .modal .subtitle { color: #6b7280; font-size: 13px; margin: 0 0 20px; }
        .modal .browser-block { background: #f9fafb; border: 1px solid #e5e7eb; border-radius: 6px; padding: 14px 16px; margin-bottom: 10px; }
        .modal .browser-block strong { display: block; margin-bottom: 8px; font-size: 13px; color: #374151; }
        .modal .step { display: flex; gap: 10px; align-items: flex-start; margin-bottom: 6px; font-size: 13px; color: #374151; line-height: 1.4; }
        .modal .step-num { background: #F97316; color: #fff; border-radius: 50%; width: 18px; height: 18px; font-size: 11px; font-weight: 700; display: flex; align-items: center; justify-content: center; flex-shrink: 0; margin-top: 1px; }
        .modal .step em { color: #111827; font-style: normal; font-weight: 600; }
        .modal .actions { display: flex; gap: 10px; margin-top: 22px; justify-content: flex-end; }
        .modal .btn-cancel { background: none; border: 1px solid #d1d5db; color: #374151; padding: 8px 16px; border-radius: 4px; cursor: pointer; font-size: 13px; }
        .modal .btn-print { background: #F97316; color: #fff; border: 0; padding: 8px 20px; border-radius: 4px; cursor: pointer; font-size: 14px; font-weight: 600; }
        .sheet { display: grid; grid-template-columns: repeat(<?= $columns ?>, <?= $this->e($this->mm($template['label_width_mm'] ?? 92)) ?>); grid-auto-rows: <?= $this->e($this->mm($template['label_height_mm'] ?? 52)) ?>; gap: <?= $this->e($this->mm($template['gap_y_mm'] ?? 2)) ?> <?= $this->e($this->mm($template['gap_x_mm'] ?? 4)) ?>; justify-content: start; min-height: 100vh; page-break-after: always; padding: <?= $this->e($margin) ?>; }
        .envelope-sheet { min-height: 100vh; page-break-after: always; padding: <?= $this->e($margin) ?>; position: relative; }
        .label { border: 1px dashed #d1d5db; padding: <?= $this->e($this->mm($template['padding_inside_y_mm'] ?? 7)) ?> <?= $this->e($this->mm($template['padding_inside_x_mm'] ?? 6)) ?>; overflow: hidden; font-size: <?= $this->e($this->pt($template['font_size_pt'] ?? 9)) ?>; line-height: 1.25; }
        .envelope-label { border: 0; height: 100%; padding: 0; font-size: <?= $this->e($this->pt($template['font_size_pt'] ?? 11)) ?>; }
        .sender { position: absolute; top: <?= $this->e($this->mm($template['margin_top_mm'] ?? 12)) ?>; left: <?= $this->e($this->mm($template['margin_left_mm'] ?? 10)) ?>; max-width: 82mm; font-size: .85em; line-height: 1.25; }
        .recipient { <?= $isSheet ? '' : 'position:absolute; left:45%; top:44%; transform:translate(-15%, -15%); min-width:95mm;' ?> }
        .name { font-weight: 700; font-size: 1.1em; margin-bottom: 4px; <?= $uppercaseName ? 'text-transform: uppercase;' : '' ?> }
        .pending { color: #b45309; font-weight: 700; margin-top: 4px; }
        .muted { color: #6b7280; font-size: 10px; }
        .extra { margin-top: 4px; font-size: .9em; }
        @media print {
            .toolbar { display: none; }
            .label { border-color: transparent; }
            .sheet, .envelope-sheet { min-height: 0; height: <?= $this->e($this->mm($printPageMm)) ?>; overflow: hidden; }
        }
    </style>
</head>
<body>
    <div class="overlay hidden" id="printOverlay">
        <div class="modal">
            <h2>Antes de imprimir</h2>
            <p class="subtitle">O browser adiciona cabe&ccedil;alho e margem extra por padr&atilde;o. Siga os passos abaixo antes de confirmar a impress&atilde;o.</p>
            <div class="browser-block">
                <strong>Chrome / Edge</strong>
                <div class="step"><span class="step-num">1</span><span>Confirme que o <em>Papel</em> est&aacute; selecionado como <em><?= $this->e($paper) ?></em></span></div>
                <div class="step"><span class="step-num">2</span><span>Clique em <em>Mais configura&ccedil;&otilde;es</em> &rarr; <em>Margens</em>: selecione <em>Nenhuma</em></span></div>
                <div class="step"><span class="step-num">3</span><span>Desmarque <em>Cabe&ccedil;alhos e rodap&eacute;s</em></span></div>
            </div>
            <div class="browser-block">
                <strong>Firefox</strong>
                <div class="step"><span class="step-num">1</span><span>Confirme que o <em>Papel</em> est&aacute; selecionado como <em><?= $this->e($paper) ?></em></span></div>
                <div class="step"><span class="step-num">2</span><span>V&aacute; em <em>Mais configura&ccedil;&otilde;es</em> e desmarque <em>Imprimir cabe&ccedil;alhos e rodap&eacute;s</em></span></div>
            </div>
            <div class="actions">
                <button class="btn-cancel" onclick="document.getElementById('printOverlay').classList.add('hidden')">Voltar</button>
                <button class="btn-print" onclick="document.getElementById('printOverlay').classList.add('hidden'); window.print()">Entendido &mdash; Imprimir agora</button>
            </div>
        </div>
    </div>
    <div class="toolbar">
        <div>
            <strong><?= $isEscritorio ? 'Etiquetas de Escrit&oacute;rios' : 'Etiquetas de Mala Direta' ?></strong>
            <span class="muted"><?= $this->e((string) ($template['name'] ?? 'Modelo')) ?> &middot; <?= count($rows) ?> destinat&aacute;rios &middot; <?= (int) ($cards['address_incomplete'] ?? 0) ?> pend&ecirc;ncias</span>
        </div>
        <button type="button" onclick="document.getElementById('printOverlay').classList.remove('hidden')">Imprimir</button>
    </div>
    <?php foreach (array_chunk($rowsForLayout, $perPage) as $pageRows): ?>
        <section class="<?= $isSheet ? 'sheet' : 'envelope-sheet' ?>">
            <?php foreach ($pageRows as $row): ?>
                <article class="label <?= $isSheet ? '' : 'envelope-label' ?>">
                    <?php if (empty($row['__blank'])): ?>
                    <?php if ($showSender): ?>
                        <div class="sender">
                            <strong>Remetente</strong><br>
                            <?= $this->e((string) ($sender['name'] ?? '')) ?><br>
                            <?= $this->e((string) ($sender['address_line'] ?? '')) ?><br>
                            <?= $this->e((string) ($sender['city_line'] ?? '')) ?><?= ($sender['zip_code'] ?? '') !== '' ? ' · CEP ' . $this->e((string) $sender['zip_code']) : '' ?>
                            <?php if ($showContact && ($sender['contact_line'] ?? '') !== ''): ?><br><?= $this->e((string) $sender['contact_line']) ?><?php endif; ?>
                        </div>
                    <?php endif; ?>
                    <div class="recipient">
                        <?php
                            $recipientName    = $isEscritorio ? (string) ($row['accountant_name'] ?? '') : (string) ($row['razao_social'] ?? '');
                            $recipientDoc     = $isEscritorio ? (string) ($row['accountant_document'] ?? '') : (string) ($row['cnpj'] ?? '');
                            $recipientAddr    = $isEscritorio ? (string) ($row['accountant_address_line'] ?? '') : (string) ($row['address_line'] ?? '');
                            $recipientComplem = $isEscritorio ? (string) ($row['accountant_complement'] ?? '') : (string) ($row['complement'] ?? '');
                            $recipientDistr   = $isEscritorio ? (string) ($row['accountant_district'] ?? '') : (string) ($row['district'] ?? '');
                            $recipientCity    = $isEscritorio ? (string) ($row['accountant_city_line'] ?? '') : (string) ($row['city_line'] ?? '');
                            $recipientZip     = $isEscritorio ? (string) ($row['accountant_zip_code'] ?? '') : (string) ($row['zip_code'] ?? '');
                            $recipientOk      = $isEscritorio ? !empty($row['accountant_address_complete']) : !empty($row['address_complete']);
                        ?>
                        <div class="name"><?= $this->e($recipientName) ?></div>
                        <?php if ($showDocument && $recipientDoc !== ''): ?><div><?= $this->e($recipientDoc) ?></div><?php endif; ?>
                        <div><?= $this->e($recipientAddr) ?></div>
                        <?php if ($recipientComplem !== ''): ?>
                            <div><?= $this->e($recipientComplem) ?></div>
                        <?php endif; ?>
                        <div><?= $this->e($recipientDistr) ?></div>
                        <div><?= $this->e($recipientCity) ?> · CEP <?= $this->e($recipientZip) ?></div>
                        <?php if (!$isEscritorio && $showContact && ((string) ($row['phone'] ?? '') !== '' || (string) ($row['email_1'] ?? '') !== '')): ?>
                            <div class="muted"><?= $this->e(trim((string) ($row['phone'] ?? '') . ' ' . (string) ($row['email_1'] ?? ''))) ?></div>
                        <?php endif; ?>
                        <?php if ($showContribution && $contributionInfoLine !== ''): ?>
                            <div class="extra"><?= $this->e($contributionInfoLine) ?></div>
                        <?php endif; ?>
                        <?php if ($extraText !== ''): ?><div class="extra"><?= $this->e($extraText) ?></div><?php endif; ?>
                        <?php if (!$recipientOk): ?>
                            <div class="pending">Endereço incompleto</div>
                        <?php endif; ?>
                    </div>
                    <?php endif; ?>
                </article>
            <?php endforeach; ?>
            <?php for ($i = count($pageRows); $isSheet && $i < $perPage; $i++): ?>
                <article class="label"></article>
            <?php endfor; ?>
        </section>
    <?php endforeach; ?>
</body>
</html>
        <?php

        return (string) ob_get_clean();
    }

    private function mm(mixed $value): string
    {
        return rtrim(rtrim(number_format((float) $value, 2, '.', ''), '0'), '.') . 'mm';
    }

    private function pt(mixed $value): string
    {
        return rtrim(rtrim(number_format((float) $value, 2, '.', ''), '0'), '.') . 'pt';
    }

    private function e(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
