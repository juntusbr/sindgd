<?php
/**
 * @var array<string, mixed> $data
 * @var array<string, mixed> $user
 */
$boleto = $data['boleto'];
$charges = $data['charges'];
$rates = $data['rates_table'] ?? [];
$tenantName = (string) ($boleto['tenant_name'] ?? $user['tenant_name'] ?? 'Sindicato');
$tenantDocument = (string) ($boleto['tenant_document'] ?? '');
$tenantLogo = (string) ($boleto['tenant_logo'] ?? '');
$tenantEmail = (string) (($boleto['tenant_contribution_email'] ?? '') ?: ($boleto['tenant_email'] ?? ''));
$showLogo = (int) ($boleto['boleto_show_logo'] ?? 1) === 1;
$showContributionEmail = (int) ($boleto['boleto_show_contribution_email'] ?? 1) === 1;
$headerNote = trim((string) ($boleto['boleto_header_note'] ?? ''));
$introText = trim((string) ($boleto['boleto_intro_text'] ?? ''));
$latePaymentText = trim((string) ($boleto['boleto_late_payment_text'] ?? ''));
$afterTableText = trim((string) ($boleto['boleto_after_table_text'] ?? ''));
$bankInstructionTableText = trim((string) ($boleto['boleto_bank_instruction_table_text'] ?? 'SEGUIR TABELA DE CONTRIBUIÇÃO PARA PAGAMENTO'));
$bankInstructionTableText = trim((string) preg_replace('/(?:^|\R)\s*Escrit[oó]rio\s*:.*$/iu', '', $bankInstructionTableText));
$footerText = trim((string) ($boleto['boleto_footer_text'] ?? ''));
$title = mb_strtoupper((string) ($boleto['contribution_type_description'] ?? 'Boleto'));
$bankCode = trim((string) ($boleto['bank_code_febraban'] ?? ''));
$bankLabel = $this->bankCodeLabel($bankCode);
$bankLogo = \App\Banking\BankProviderRegistry::defaultLogoPath($bankCode);
$bankBrand = (string) ($boleto['bank_name'] ?? 'BANCO');
$beneficiaryCode = $this->beneficiaryCode($boleto);
$documentNumber = $this->documentNumber($boleto);
$nossoNumero = trim((string) ($boleto['nosso_numero'] ?? ''));
$linhaDigitavel = trim((string) ($boleto['linha_digitavel'] ?? ''));
$codigoBarras = trim((string) ($boleto['codigo_barras'] ?? ''));
$barcode = $codigoBarras !== '' ? $this->barcodeHtml($codigoBarras) : '';
$tenantAddress = $this->tenantAddressLine($boleto);
$companyAddress = $this->companyAddressLine($boleto);
$companyCity = $this->companyCityLine($boleto);
$accountantCode = trim((string) ($boleto['accountant_id'] ?? ''));
$accountantDisplayCode = ctype_digit($accountantCode) ? str_pad($accountantCode, 5, '0', STR_PAD_LEFT) : $accountantCode;
$accountantName = trim((string) ($boleto['accountant_name'] ?? ''));
$walletCode = trim((string) ($boleto['wallet_code'] ?? ''));
$documentDate = $this->datePt(substr((string) ($boleto['created_at'] ?? ''), 0, 10));
$processingDate = $this->datePt(date('Y-m-d'));
$amount = $this->moneyPt((float) ($boleto['amount_original'] ?? 0));
$amountPlain = str_replace('R$ ', '', $amount);
$installmentCount = (int) ($boleto['installment_count'] ?? 1);
$installmentNumber = (int) ($boleto['installment_number'] ?? 1);
$installmentLabel = $installmentCount > 1 ? 'Parcela ' . $installmentNumber . '/' . $installmentCount : '';
$pixCopyPaste = $boleto['pix_copy_paste'] ?? '';
$pixQrCode = $boleto['pix_qr_code'] ?? '';
$pixText = trim(is_scalar($pixCopyPaste) ? (string) $pixCopyPaste : '');
if ($pixText === '') {
    $pixText = trim(is_scalar($pixQrCode) ? (string) $pixQrCode : '');
}
$hasPix = $pixText !== '';
$pixImageSrc = '';
$pixQrText = trim(is_scalar($pixQrCode) ? (string) $pixQrCode : '');
if (preg_match('/^data:image\//', $pixQrText) === 1 || preg_match('/^https?:\/\//', $pixQrText) === 1) {
    $pixImageSrc = $pixQrText;
} elseif (preg_match('/^[A-Za-z0-9+\/=]{120,}$/', $pixQrText) === 1) {
    $pixImageSrc = 'data:image/png;base64,' . $pixQrText;
}
$forDompdf = !empty($data['render']['dompdf']);
if ($pixImageSrc === '' && $pixText !== '' && class_exists(\BaconQrCode\Writer::class)) {
    try {
        $pixRenderer = new \BaconQrCode\Renderer\ImageRenderer(
            new \BaconQrCode\Renderer\RendererStyle\RendererStyle(160, 2),
            new \BaconQrCode\Renderer\Image\SvgImageBackEnd()
        );
        $pixSvg = (new \BaconQrCode\Writer($pixRenderer))->writeString(
            $pixText,
            'UTF-8',
            \BaconQrCode\Common\ErrorCorrectionLevel::M()
        );
        $pixImageSrc = 'data:image/svg+xml;base64,' . base64_encode($pixSvg);
    } catch (\Throwable $exception) {
        $pixImageSrc = '';
    }
}
?>
<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Boleto <?= $this->e($documentNumber) ?></title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; background: #e5e7eb; color: #000; font-family: Arial, Helvetica, sans-serif; }
        .toolbar { align-items: center; background: #fff; border-bottom: 1px solid #d1d5db; display: flex; gap: 8px; justify-content: flex-end; padding: 12px 16px; }
        .btn { background: #fff; border: 1px solid #cbd5e1; border-radius: 6px; cursor: pointer; font-size: 14px; padding: 8px 12px; }
        .btn-primary { background: #F97316; border-color: #F97316; color: #fff; }
        .sheet { background: #fff; margin: 18px auto; min-height: 1123px; padding: 22px 36px 18px; width: 794px; }
        .top { align-items: flex-start; display: grid; gap: 16px; grid-template-columns: 225px 1fr; }
        .tenant-logo { max-height: 90px; max-width: 215px; object-fit: contain; }
        .tenant-head { font-size: 10.5px; line-height: 1.08; text-align: center; }
        .tenant-head strong { display: block; font-size: 13px; line-height: 1.08; margin-bottom: 2px; }
        .title { font-size: 16px; font-weight: 800; margin: 10px 0 12px; text-align: center; }
        .intro { font-size: 10.7px; line-height: 1.08; margin-bottom: 10px; text-align: left; }
        .rates { border-collapse: collapse; font-size: 12px; line-height: 1.05; margin: 0; width: 100%; }
        .rates th, .rates td { border: 1px solid #111; padding: 3px 8px; vertical-align: middle; }
        .rates th { font-size: 12.5px; text-align: center; }
        .rates .money-head { font-size: 14px; width: 24%; }
        .rates .label { font-weight: 800; text-transform: uppercase; }
        .rates .range { font-size: 10.8px; }
        .rates .amount { font-size: 13.5px; font-weight: 800; text-align: right; }
        .after-text { font-size: 10.6px; line-height: 1.06; margin: 2px 2px 4px; }
        .cut { border-top: 1px dashed #333; margin: 4px 0 3px; }
        .bank-block { font-size: 8.8px; }
        .bank-row { align-items: stretch; display: grid; grid-template-columns: 145px 58px 1fr; min-height: 24px; }
        .bank-brand { align-items: center; border-right: 1px solid #111; display: flex; font-size: 18px; font-weight: 800; justify-content: center; line-height: 1; overflow: hidden; padding: 2px 6px; }
        .bank-brand img { max-height: 22px; max-width: 124px; object-fit: contain; }
        .bank-code { align-items: center; border-right: 1px solid #111; display: flex; font-size: 17px; font-weight: 800; justify-content: center; }
        .digitable { align-items: center; display: flex; font-size: 14.5px; padding-left: 10px; white-space: nowrap; }
        .receipt-title { font-size: 14.5px; text-align: right; padding: 2px 10px 0 0; }
        .receipt-grid { border-top: 1px solid #111; display: grid; grid-template-columns: 17% 14% 7% 11% 16% 35%; }
        .receipt-cedente { grid-column: 1 / span 4; }
        .receipt-agency { grid-column: 5; }
        .receipt-reasons { border-left: 1px solid #111; grid-column: 6; grid-row: 1 / span 3; padding: 1px 4px; }
        .receipt-sacado { grid-column: 1 / span 4; }
        .receipt-nosso { grid-column: 5; overflow: hidden; }
        .receipt-nosso .value { font-size: 9px; letter-spacing: -0.2px; overflow: hidden; text-overflow: clip; white-space: nowrap; }
        .receipt-vencimento { grid-column: 1; }
        .receipt-documento { grid-column: 2; }
        .receipt-especie { grid-column: 3; }
        .receipt-valor { grid-column: 4 / span 2; }
        .receipt-recebi { grid-column: 1; }
        .receipt-data { grid-column: 2; }
        .receipt-assinatura { grid-column: 3 / span 2; }
        .receipt-data-entrega { grid-column: 5; }
        .receipt-entregador { grid-column: 6; }
        .comp-grid { border-top: 1px solid #111; display: grid; grid-template-columns: 20% 20% 10% 10% 18% 22%; }
        .comp-local { grid-column: 1 / 6; grid-row: 1; }
        .comp-vencimento { grid-column: 6; grid-row: 1; }
        .comp-cedente { grid-column: 1 / 5; grid-row: 2; }
        .comp-cnpj { grid-column: 5; grid-row: 2; }
        .comp-agency { grid-column: 6; grid-row: 2; }
        .comp-data { grid-column: 1; grid-row: 3; }
        .comp-documento { grid-column: 2; grid-row: 3; }
        .comp-especie-doc { grid-column: 3; grid-row: 3; }
        .comp-aceite { grid-column: 4; grid-row: 3; }
        .comp-processamento { grid-column: 5; grid-row: 3; }
        .comp-nosso { grid-column: 6; grid-row: 3; }
        .comp-uso { grid-column: 1; grid-row: 4; }
        .comp-carteira { grid-column: 2; grid-row: 4; }
        .comp-especie { grid-column: 3; grid-row: 4; }
        .comp-quantidade { grid-column: 4; grid-row: 4; }
        .comp-valor { grid-column: 5; grid-row: 4; }
        .comp-valor-doc { grid-column: 6; grid-row: 4; }
        .comp-instructions { grid-column: 1 / 6; grid-row: 5 / span 5; }
        .comp-discount { grid-column: 6; grid-row: 5; }
        .comp-deductions { grid-column: 6; grid-row: 6; }
        .comp-mora { grid-column: 6; grid-row: 7; }
        .comp-additions { grid-column: 6; grid-row: 8; }
        .comp-charged { grid-column: 6; grid-row: 9; }
        .cell { border-bottom: 1px solid #111; border-right: 1px solid #111; min-height: 15px; padding: 1px 3px; }
        .right-none { border-right: 0; }
        .label { display: block; font-size: 8.4px; line-height: 1; }
        .value { display: block; font-size: 10.5px; line-height: 1.04; text-align: center; }
        .value-left { text-align: left; }
        .strong { font-weight: 800; }
        .delivery-reasons strong { display: block; font-size: 8.7px; line-height: 1; text-align: center; white-space: nowrap; }
        .reasons { display: grid; grid-template-columns: repeat(3, 1fr); gap: 0 7px; margin-top: 2px; }
        .reasons span { display: block; font-size: 8.6px; line-height: 1; white-space: nowrap; }
        .payment-place { display: grid; grid-template-columns: 72% 28%; }
        .payment-place .cell { min-height: 23px; }
        .payment-place .value { padding-top: 3px; }
        .instructions { min-height: 84px; padding: 3px 6px; }
        .instructions .body { font-size: 10.3px; line-height: 1.17; margin-top: 4px; }
        .exercise { float: right; font-size: 11px; font-weight: 800; margin-right: 6px; }
        .sacado { display: grid; grid-template-columns: 69% 31%; }
        .barcode { height: 43px; margin: 3px 0 0 6px; white-space: nowrap; }
        .barcode-bar, .barcode-space { display: inline-block; height: 43px; vertical-align: top; }
        .barcode-bar { background: transparent; width: 0; }
        .barcode-space { background: transparent; }
        .barcode-bar.n { border-left: 1px solid #000; }
        .barcode-bar.w { border-left: 2px solid #000; }
        .barcode-space.n { width: 1px; }
        .barcode-space.w { width: 2px; }
        .pix { border: 1px solid #111; font-size: 8.5px; margin: 3px 0; padding: 3px; }
        .pix-layout { align-items: flex-start; display: grid; gap: 6px; grid-template-columns: 96px 1fr; }
        .pix-qr { border: 1px solid #111; height: 96px; object-fit: contain; width: 96px; }
        .pix-code { font-family: monospace; font-size: 9px; overflow-wrap: anywhere; }
        @page { size: A4; margin: 0; }
        @media print {
            body { background: #fff; }
            .toolbar { display: none; }
            .sheet { margin: 0; min-height: 0; padding: 16px 30px 10px; width: 100%; }
        }
        @media dompdf {
            body { background: #fff; }
            .toolbar { display: none !important; }
            .sheet {
                margin: 0 !important;
                min-height: 0 !important;
                padding: 12mm 10mm 8mm !important;
                width: 100% !important;
                max-width: 100% !important;
            }
            .top { display: table !important; width: 100% !important; table-layout: fixed !important; }
            .top > div { display: table-cell !important; vertical-align: top !important; }
            .top > div:first-child { width: 30% !important; }
            .bank-block { display: none !important; }
        }
    </style>
</head>
<body>
    <div class="toolbar">
        <button class="btn" type="button" onclick="history.back()">Voltar</button>
        <button class="btn btn-primary" type="button" onclick="window.print()">Imprimir</button>
    </div>

    <main class="sheet">
        <section class="top">
            <div><?php if ($showLogo && $tenantLogo !== ''): ?><img class="tenant-logo" alt="Logo do sindicato" src="<?= $this->e($tenantLogo) ?>"><?php endif; ?></div>
            <div class="tenant-head">
                <strong><?= $this->e(mb_strtoupper($tenantName)) ?></strong>
                <?php if ($headerNote !== ''): ?><div><?= nl2br($this->e($this->interpolateBoletoText($headerNote, $boleto, $data))) ?></div><?php endif; ?>
                <?php if ($tenantAddress !== ''): ?><div><?= $this->e($tenantAddress) ?></div><?php endif; ?>
                <div>
                    <?php if (trim((string) ($boleto['tenant_phone'] ?? '')) !== ''): ?>Fone: <?= $this->e((string) $boleto['tenant_phone']) ?><?php endif; ?>
                    <?php if (trim((string) ($boleto['tenant_fax'] ?? '')) !== ''): ?> - Cel.: <?= $this->e((string) $boleto['tenant_fax']) ?><?php endif; ?>
                </div>
                <?php if (trim((string) ($boleto['tenant_site'] ?? '')) !== ''): ?><div>Home page: <?= $this->e((string) $boleto['tenant_site']) ?></div><?php endif; ?>
                <?php if ($showContributionEmail && $tenantEmail !== ''): ?><div>Email: <?= $this->e($tenantEmail) ?></div><?php endif; ?>
            </div>
        </section>

        <h1 class="title"><?= $this->e($title) ?></h1>
        <?php if ($introText !== ''): ?>
            <div class="intro"><?= nl2br($this->e($this->interpolateBoletoText($introText, $boleto, $data))) ?></div>
        <?php endif; ?>

        <?php if ((int) ($boleto['boleto_show_rates_table'] ?? 1) === 1 && $rates !== []): ?>
            <table class="rates">
                <thead>
                    <tr>
                        <th>Valores a serem recolhidos até o vencimento de <?= $this->datePt((string) $boleto['due_date']) ?></th>
                        <th class="money-head">R$</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($rates as $rate): ?>
                    <?php
                    $label = trim((string) ($rate['company_size_name'] ?: $rate['company_size_acronym'] ?: $rate['row_description'] ?: 'Faixa'));
                    $description = trim((string) ($rate['row_description'] ?? ''));
                    $range = 'Capital social de ' . $this->moneyPt((float) $rate['range_start']) . ' até ' . ($rate['range_end'] === null ? 'sem limite' : $this->moneyPt((float) $rate['range_end']));
                    $amountOptions = [
                        (float) ($rate['add_amount'] ?? 0),
                        (float) ($rate['max_amount'] ?? 0),
                        (float) ($rate['min_amount'] ?? 0),
                    ];
                    $rateAmount = 0.0;
                    foreach ($amountOptions as $amountOption) {
                        if ($amountOption > 0) {
                            $rateAmount = $amountOption;
                            break;
                        }
                    }
                    ?>
                    <tr>
                        <td>
                            <div class="label"><?= $this->e(mb_strtoupper($label)) ?></div>
                            <div class="range"><?= $this->e($description !== '' && $description !== $label ? $description : $range) ?></div>
                        </td>
                        <td class="amount"><?= $this->e(str_replace('R$ ', '', $this->moneyPt($rateAmount))) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>

        <?php if ($latePaymentText !== ''): ?><div class="after-text"><?= nl2br($this->e($this->interpolateBoletoText($latePaymentText, $boleto, $data))) ?></div><?php endif; ?>
        <?php if ($afterTableText !== ''): ?><div class="after-text"><?= nl2br($this->e($this->interpolateBoletoText($afterTableText, $boleto, $data))) ?></div><?php endif; ?>

        <?php if ($forDompdf): ?>
            <?php require __DIR__ . '/partials/legacy_a4_ficha_dompdf.php'; ?>
        <?php else: ?>
        <div class="cut"></div>

        <section class="bank-block">
            <div class="bank-row">
                <div class="bank-brand">
                    <?php if ($bankLogo !== ''): ?>
                        <img alt="<?= $this->e($bankBrand) ?>" src="<?= $this->e($bankLogo) ?>">
                    <?php else: ?>
                        <?= $this->e(mb_strtoupper($bankBrand)) ?>
                    <?php endif; ?>
                </div>
                <div class="bank-code"><?= $this->e($bankLabel) ?></div>
                <div class="receipt-title">Comprovante de Entrega</div>
            </div>
            <div class="receipt-grid">
                <div class="cell receipt-cedente"><span class="label">Cedente</span><span class="value value-left"><?= $this->e(mb_strtoupper($tenantName)) ?></span></div>
                <div class="cell receipt-agency"><span class="label">Agência/Código Cedente</span><span class="value"><?= $this->e($beneficiaryCode) ?></span></div>
                <div class="receipt-reasons delivery-reasons">
                    <strong>Motivos de não entrega (para uso da empresa entregadora)</strong>
                    <div class="reasons">
                        <span>( &nbsp;) Mudou-se</span><span>( &nbsp;) Ausente</span><span>( &nbsp;) Não existe n. indicado</span>
                        <span>( &nbsp;) Recusado</span><span>( &nbsp;) Falecido</span><span>( &nbsp;) Endereço Insuficiente</span>
                        <span>( &nbsp;) Desconhecido</span><span>( &nbsp;) Não Procurado</span><span>( &nbsp;) Outros (Anotar no verso)</span>
                    </div>
                </div>
                <div class="cell receipt-sacado"><span class="label">Sacado</span><span class="value value-left"><?= $this->e((string) $boleto['razao_social']) ?></span></div>
                <div class="cell receipt-nosso"><span class="label">Nosso Número</span><span class="value"><?= $this->e($nossoNumero) ?></span></div>
                <div class="cell receipt-vencimento"><span class="label">Vencimento</span><span class="value"><?= $this->datePt((string) $boleto['due_date']) ?><?= $installmentLabel !== '' ? ' · ' . $this->e($installmentLabel) : '' ?></span></div>
                <div class="cell receipt-documento"><span class="label">Número do Documento</span><span class="value"><?= $this->e($documentNumber) ?></span></div>
                <div class="cell receipt-especie"><span class="label">Espécie</span><span class="value">RC</span></div>
                <div class="cell receipt-valor"><span class="label">(=) Valor do Documento</span><span class="value"><?= $this->e($amountPlain) ?></span></div>
                <div class="cell receipt-recebi"><span class="label">Recebi(emos) o bloqueto</span></div>
                <div class="cell receipt-data"><span class="label">Data</span></div>
                <div class="cell receipt-assinatura"><span class="label">Assinatura</span></div>
                <div class="cell receipt-data-entrega"><span class="label">Data entrega</span></div>
                <div class="cell receipt-entregador right-none"><span class="label">Entregador</span></div>
            </div>
            <div class="payment-place">
                <div class="cell"><span class="label">Local de Pagamento</span><span class="value">PAGÁVEL EM QUALQUER BANCO ATÉ O VENCIMENTO</span></div>
                <div class="cell right-none"><span class="label">Data do Processamento</span><span class="value"><?= $this->e($processingDate) ?></span></div>
            </div>
        </section>

        <div class="cut"></div>

        <section class="bank-block">
            <div class="bank-row">
                <div class="bank-brand">
                    <?php if ($bankLogo !== ''): ?>
                        <img alt="<?= $this->e($bankBrand) ?>" src="<?= $this->e($bankLogo) ?>">
                    <?php else: ?>
                        <?= $this->e(mb_strtoupper($bankBrand)) ?>
                    <?php endif; ?>
                </div>
                <div class="bank-code"><?= $this->e($bankLabel) ?></div>
                <div class="digitable"><?= $linhaDigitavel !== '' ? $this->e($linhaDigitavel) : 'Linha digitável indisponível' ?></div>
            </div>
            <div class="comp-grid">
                <div class="cell comp-local"><span class="label">Local de Pagamento</span><span class="value">PAGÁVEL EM QUALQUER BANCO ATÉ O VENCIMENTO</span></div>
                <div class="cell comp-vencimento right-none"><span class="label">Vencimento</span><span class="value strong"><?= $this->datePt((string) $boleto['due_date']) ?><?= $installmentLabel !== '' ? ' · ' . $this->e($installmentLabel) : '' ?></span></div>
                <div class="cell comp-cedente"><span class="label">Cedente</span><span class="value value-left"><?= $this->e(mb_strtoupper($tenantName)) ?></span></div>
                <div class="cell comp-cnpj"><span class="label">C.N.P.J.</span><span class="value"><?= $this->e($tenantDocument) ?></span></div>
                <div class="cell comp-agency right-none"><span class="label">Agência/Código Cedente</span><span class="value"><?= $this->e($beneficiaryCode) ?></span></div>
                <div class="cell comp-data"><span class="label">Data do Documento</span><span class="value"><?= $this->e($documentDate) ?></span></div>
                <div class="cell comp-documento"><span class="label">Número do Documento</span><span class="value"><?= $this->e($documentNumber) ?></span></div>
                <div class="cell comp-especie-doc"><span class="label">Espécie Doc.</span><span class="value">RC</span></div>
                <div class="cell comp-aceite"><span class="label">Aceite</span><span class="value">N</span></div>
                <div class="cell comp-processamento"><span class="label">Data do Processamento</span><span class="value"><?= $this->e($processingDate) ?></span></div>
                <div class="cell comp-nosso right-none"><span class="label">Nosso Número</span><span class="value"><?= $this->e($nossoNumero) ?></span></div>
                <div class="cell comp-uso"><span class="label">Uso do Banco</span></div>
                <div class="cell comp-carteira"><span class="label">Carteira</span><span class="value"><?= $this->e($walletCode) ?></span></div>
                <div class="cell comp-especie"><span class="label">Espécie</span><span class="value">R$</span></div>
                <div class="cell comp-quantidade"><span class="label">Quantidade</span><span class="value">X</span></div>
                <div class="cell comp-valor"><span class="label">Valor</span></div>
                <div class="cell comp-valor-doc right-none"><span class="label">(=) Valor do Documento</span><span class="value strong"><?= $this->e($amountPlain) ?></span></div>
                <div class="cell comp-instructions instructions">
                    <span class="label strong">Instruções(Texto de Responsabilidade do Cedente)</span>
                    <span class="exercise">Exercício de <?= $this->e((string) $boleto['exercise_year']) ?></span>
                    <div class="body">
                        <div><?= $this->e($title) ?></div>
                        <?php if ($installmentLabel !== ''): ?><div class="strong"><?= $this->e($installmentLabel) ?></div><?php endif; ?>
                        <?php foreach (['instruction_1', 'instruction_2', 'instruction_3', 'instruction_4'] as $field): ?>
                            <?php if (trim((string) ($boleto[$field] ?? '')) !== ''): ?><div><?= $this->e((string) $boleto[$field]) ?></div><?php endif; ?>
                        <?php endforeach; ?>
                        <br>
                        <?php if ($bankInstructionTableText !== ''): ?><div class="strong"><?= $this->e($bankInstructionTableText) ?></div><?php endif; ?>
                        <?php if ($accountantCode !== '' || $accountantName !== ''): ?>
                            <div>Escritório: <?= $this->e(trim($accountantDisplayCode . ' - ' . $accountantName, ' -')) ?></div>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="cell comp-discount right-none"><span class="label">(-) Desconto/Abatimento</span></div>
                <div class="cell comp-deductions right-none"><span class="label">(-) Outras Deduções</span></div>
                <div class="cell comp-mora right-none"><span class="label">(+) Mora/Multa</span><?= (float) $charges['fine_amount'] > 0 || (float) $charges['interest_amount'] > 0 ? '<span class="value">' . $this->e(str_replace('R$ ', '', $this->moneyPt((float) $charges['fine_amount'] + (float) $charges['interest_amount']))) . '</span>' : '' ?></div>
                <div class="cell comp-additions right-none"><span class="label">(+) Outros Acréscimos</span></div>
                <div class="cell comp-charged right-none"><span class="label">(=) Valor Cobrado</span><?= (float) $data['balance_due'] !== (float) $boleto['amount_original'] ? '<span class="value strong">' . $this->e(str_replace('R$ ', '', $this->moneyPt((float) $data['balance_due']))) . '</span>' : '' ?></div>
            </div>
            <?php if ($hasPix): ?>
                <div class="pix">
                    <div class="<?= $pixImageSrc !== '' ? 'pix-layout' : '' ?>">
                        <?php if ($pixImageSrc !== ''): ?><img class="pix-qr" alt="QR Code Pix" src="<?= $this->e($pixImageSrc) ?>"><?php endif; ?>
                        <div>
                            <strong>Bolepix disponível:</strong>
                            <span class="pix-code"><?= $this->e($pixText) ?></span>
                        </div>
                    </div>
                </div>
            <?php endif; ?>
            <div class="sacado">
                <div class="cell">
                    <span class="label">Sacado</span>
                    <span class="value value-left"><?= $this->e((string) $boleto['razao_social']) ?></span>
                    <span class="value value-left"><?= $this->e($companyAddress) ?></span>
                    <span class="value value-left"><?= $this->e($companyCity) ?></span>
                    <?php if ($barcode !== ''): ?><div class="barcode"><?= $barcode ?></div><?php endif; ?>
                </div>
                <div class="cell right-none">
                    <span class="label">CPF/CNPJ do Sacado</span>
                    <span class="value">CNPJ: <?= $this->e((string) $boleto['cnpj']) ?></span>
                    <br>
                    <span class="label">Código de Baixa</span>
                    <span class="value"><?= $this->e($nossoNumero !== '' ? $nossoNumero : $documentNumber) ?></span>
                    <br>
                    <span class="label">Autenticação mecânica - Ficha de Compensação</span>
                </div>
            </div>
        </section>
        <?php endif; ?>

        <?php if ($footerText !== ''): ?><p class="after-text"><?= nl2br($this->e($this->interpolateBoletoText($footerText, $boleto, $data))) ?></p><?php endif; ?>
    </main>
</body>
</html>
