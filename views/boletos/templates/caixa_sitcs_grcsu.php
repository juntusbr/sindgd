<?php
/**
 * @var array<string, mixed> $data
 * @var array<string, mixed> $user
 */
$boleto = $data['boleto'];
$charges = $data['charges'];
$homologationSample = !empty($data['homologation_sample']);
$homologationDvGeral = trim((string) ($data['homologation_dv_geral'] ?? ''));
$tenantName = (string) ($boleto['tenant_name'] ?? $user['tenant_name'] ?? 'Sindicato');
$tenantDocument = (string) ($boleto['tenant_document'] ?? '');
$tenantAddress = trim((string) ($boleto['tenant_address'] ?? ''));
$tenantNumber = trim((string) ($boleto['tenant_address_number'] ?? ''));
$tenantComplement = trim((string) ($boleto['tenant_address_complement'] ?? ''));
$tenantDistrict = trim((string) ($boleto['tenant_district'] ?? ''));
$tenantZip = trim((string) ($boleto['tenant_zip_code'] ?? ''));
$tenantCity = trim((string) ($boleto['tenant_city'] ?? ''));
$tenantState = trim((string) ($boleto['tenant_state'] ?? ''));
$unionCode = trim((string) ($boleto['tenant_union_code'] ?? ''));
$branchCode = trim((string) ($boleto['branch_code'] ?? ''));
$unionCodeDisplay = $this->formatUnionCode($unionCode);
$entityCodeWithBranch = trim($branchCode . '/' . $unionCodeDisplay, '/');
$companyName = (string) ($boleto['razao_social'] ?? '');
$companyDocument = (string) ($boleto['cnpj'] ?? '');
$companyAddress = trim((string) ($boleto['address'] ?? ''));
$companyNumber = trim((string) ($boleto['number'] ?? ''));
$companyComplement = trim((string) ($boleto['complement'] ?? ''));
$companyDistrict = trim((string) ($boleto['district'] ?? ''));
$companyZip = trim((string) ($boleto['zip_code'] ?? ''));
$companyCity = trim((string) ($boleto['city_name'] ?? ''));
$companyUf = trim((string) ($boleto['city_uf'] ?? ''));
$companyCode = trim((string) (($boleto['external_code'] ?? '') ?: ($boleto['company_id'] ?? '')));
$cnaeDigits = preg_replace('/\D+/', '', (string) ($boleto['company_cnae_code'] ?? '')) ?? '';
$activityCode = $cnaeDigits !== '' ? substr($cnaeDigits, 0, 3) : '';
$capitalSocial = $boleto['capital_social'] !== null && $boleto['capital_social'] !== '' ? number_format((float) $boleto['capital_social'], 2, ',', '.') : '';
$documentDate = $this->datePt(substr((string) ($boleto['created_at'] ?? ''), 0, 10));
$processingDate = $documentDate !== '-' ? $documentDate : $this->datePt(date('Y-m-d'));
$dueDate = $this->datePt((string) ($boleto['due_date'] ?? ''));
$competence = '01/' . str_pad((string) ($boleto['exercise_year'] ?? date('Y')), 4, '0', STR_PAD_LEFT);
$amountPlain = number_format((float) ($boleto['amount_original'] ?? 0), 2, ',', '.');
$chargedPlain = (float) ($data['balance_due'] ?? 0) > 0 ? number_format((float) $data['balance_due'], 2, ',', '.') : $amountPlain;
$chargesPlain = ((float) ($charges['fine_amount'] ?? 0) + (float) ($charges['interest_amount'] ?? 0)) > 0
    ? number_format((float) $charges['fine_amount'] + (float) $charges['interest_amount'], 2, ',', '.')
    : '';
$nossoNumero = trim((string) ($boleto['nosso_numero'] ?? ''));
$documentNumber = $nossoNumero !== '' ? $nossoNumero : $this->documentNumber($boleto);
$bankNossoNumero = $nossoNumero !== '' ? '14/' . $nossoNumero : $documentNumber;
$linhaDigitavel = trim((string) ($boleto['linha_digitavel'] ?? ''));
$codigoBarras = trim((string) ($boleto['codigo_barras'] ?? ''));
$barcode = $codigoBarras !== '' ? $this->barcodeHtml($codigoBarras) : '';
$bankCode = $this->bankCodeLabel((string) ($boleto['bank_code_febraban'] ?? '104'));
$caixaLogo = \App\Banking\BankProviderRegistry::defaultLogoPath('104');
$title = 'GRCSU - Guia de Recolhimento da Contribuição Sindical Urbana';
$contributionTitle = mb_strtoupper((string) ($boleto['contribution_type_description'] ?? 'Contribuição Sindical'));
$configuredCategory = (string) ($boleto['tenant_grcsu_category'] ?? '');
if ($configuredCategory === '') {
    $configuredCategory = preg_match('/patronal|empregador/i', $contributionTitle) === 1 ? 'patronal' : '';
}
$categoryMarks = [
    'patronal' => $configuredCategory === 'patronal',
    'empregados' => $configuredCategory === 'empregados',
    'prof_liberal' => $configuredCategory === 'prof_liberal',
    'autonomos' => $configuredCategory === 'autonomos',
];
$accountantName = trim((string) ($boleto['accountant_name'] ?? ''));
$message = trim(implode("\n", array_filter(array_map(
    static fn (string $text): string => trim($text),
    [
        $this->interpolateBoletoText((string) ($boleto['boleto_intro_text'] ?? ''), $boleto, $data),
        $this->interpolateBoletoText((string) ($boleto['boleto_after_table_text'] ?? ''), $boleto, $data),
        $this->interpolateBoletoText((string) ($boleto['boleto_bank_instruction_table_text'] ?? ''), $boleto, $data),
    ]
))));
if ($message === '') {
    $message = $contributionTitle;
}
$bankInstructions = trim($this->interpolateBoletoText((string) ($boleto['boleto_late_payment_text'] ?? ''), $boleto, $data));
if ($bankInstructions === '') {
    $bankInstructions = trim(implode("\n", array_filter([
        (string) ($boleto['instruction_1'] ?? ''),
        (string) ($boleto['instruction_2'] ?? ''),
        (string) ($boleto['instruction_3'] ?? ''),
        (string) ($boleto['instruction_4'] ?? ''),
    ])));
}
$formatDoc = static function (string $value): string {
    $digits = preg_replace('/\D+/', '', $value) ?? '';
    if (strlen($digits) === 14) {
        return substr($digits, 0, 2) . '.' . substr($digits, 2, 3) . '.' . substr($digits, 5, 3) . '/' . substr($digits, 8, 4) . '-' . substr($digits, 12, 2);
    }
    if (strlen($digits) === 11) {
        return substr($digits, 0, 3) . '.' . substr($digits, 3, 3) . '.' . substr($digits, 6, 3) . '-' . substr($digits, 9, 2);
    }

    return $value;
};
$formatZip = static function (string $value): string {
    $digits = preg_replace('/\D+/', '', $value) ?? '';
    return strlen($digits) === 8 ? substr($digits, 0, 5) . '-' . substr($digits, 5, 3) : $value;
};
?>
<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Guia Sindical <?= $this->e($documentNumber) ?></title>
    <style>
        * { box-sizing: border-box; }
        body { background: #e5e7eb; color: #000; font-family: Arial, Helvetica, sans-serif; margin: 0; }
        .toolbar { align-items: center; background: #fff; border-bottom: 1px solid #d1d5db; display: flex; gap: 8px; justify-content: flex-end; padding: 12px 16px; }
        .btn { background: #fff; border: 1px solid #cbd5e1; border-radius: 6px; cursor: pointer; font-size: 14px; padding: 8px 12px; }
        .btn-primary { background: #F97316; border-color: #F97316; color: #fff; }
        .sheet { background: #fff; margin: 18px auto; min-height: 1123px; padding: 18px 24px 14px; width: 794px; }
        .grcsu { font-size: 9px; line-height: 1.05; }
        .via { display: grid; grid-template-columns: 32px 1fr; }
        .via-label { align-items: center; color: #444; display: flex; font-size: 9px; justify-content: center; writing-mode: vertical-rl; transform: rotate(180deg); }
        .via-content { min-width: 0; }
        .consumer-header { align-items: end; display: grid; grid-template-columns: 180px 1fr 150px; gap: 8px; margin-bottom: 4px; }
        .caixa-logo { max-height: 44px; max-width: 160px; object-fit: contain; }
        .guide-title { font-size: 12px; font-weight: 700; text-align: center; }
        .guide-help { font-size: 9px; font-weight: 700; line-height: 1.12; margin-top: 1px; text-align: center; }
        .due-box { border: 1px solid #111; display: grid; grid-template-columns: 1fr 1fr; }
        .due-box .field { border-right: 1px solid #111; min-height: 38px; padding: 4px 5px; }
        .due-box .field:last-child { border-right: 0; }
        .section-name { font-size: 9px; font-weight: 700; margin: 6px 0 1px; }
        .grid { border-left: 1px solid #111; border-top: 1px solid #111; display: grid; }
        .cell { border-bottom: 1px solid #111; border-right: 1px solid #111; min-height: 22px; padding: 2px 5px; }
        .label { display: block; font-size: 8px; line-height: 1; }
        .value { display: block; font-size: 9.5px; line-height: 1.05; margin-top: 3px; min-height: 10px; }
        .center { text-align: center; }
        .right { text-align: right; }
        .strong { font-weight: 700; }
        .entity-grid { grid-template-columns: minmax(0, 1fr) 70px 118px 172px; }
        .entity-name { grid-column: 1 / 4; }
        .entity-code { grid-column: 4; }
        .entity-address { grid-column: 1; }
        .entity-number { grid-column: 2; }
        .entity-complement { grid-column: 3; }
        .entity-doc { grid-column: 4; }
        .entity-district { grid-column: 1; }
        .entity-zip { grid-column: 2; }
        .entity-city { grid-column: 3 / 5; display: grid; grid-template-columns: 1fr 42px; padding: 0; }
        .entity-city > span { padding: 2px 5px; }
        .entity-city > span:first-child { border-right: 1px solid #111; }
        .contrib-grid { grid-template-columns: 1fr 166px; }
        .contrib-name { grid-column: 1; }
        .contrib-doc { grid-column: 2; }
        .contrib-address { grid-column: 1 / 3; }
        .contrib-bottom { grid-column: 1 / 3; display: grid; grid-template-columns: 110px 1fr 210px 58px 92px; padding: 0; }
        .contrib-bottom > span { border-right: 1px solid #111; min-height: 34px; padding: 2px 5px; }
        .contrib-bottom > span:last-child { border-right: 0; }
        .contribution-grid { border-left: 1px solid #111; border-top: 1px solid #111; display: grid; grid-template-columns: 1fr 244px; }
        .reference { border-bottom: 1px solid #111; border-right: 1px solid #111; min-height: 172px; padding: 4px 5px 0; }
        .category-grid { display: grid; grid-template-columns: 1.3fr 1fr 1fr 1fr; gap: 6px; margin: 5px 0 3px; }
        .category-item { align-items: center; display: flex; gap: 5px; white-space: nowrap; }
        .mark { border: 1px solid #111; display: inline-block; height: 11px; width: 18px; }
        .mark.active::after { content: "X"; display: block; font-size: 9px; font-weight: 700; line-height: 10px; text-align: center; }
        .reference-values { border-left: 1px solid #111; border-top: 1px solid #111; display: grid; grid-template-columns: 1fr 1fr; margin: 3px -5px 0 0; }
        .reference-values .mini { border-bottom: 1px solid #111; border-right: 1px solid #111; min-height: 26px; padding: 2px 5px; }
        .message-label { display: block; font-size: 9px; font-style: italic; font-weight: 700; margin-top: 10px; }
        .message-body { font-size: 9px; line-height: 1.13; margin-top: 5px; white-space: pre-line; }
        .amounts { border-bottom: 1px solid #111; border-right: 1px solid #111; display: grid; grid-template-rows: repeat(6, minmax(28px, auto)); }
        .amount-row { border-bottom: 1px solid #111; padding: 3px 5px; }
        .amount-row:last-child { border-bottom: 0; }
        .receipt-bank { align-items: center; display: grid; grid-template-columns: 54px 1fr; margin-top: 6px; }
        .bank-code-only { border-right: 1px solid #111; font-size: 16px; font-weight: 700; padding: 3px 8px 2px 0; text-align: right; }
        .digitable { font-size: 14px; padding-left: 28px; white-space: nowrap; }
        .receipt-line { border-left: 1px solid #111; border-top: 1px solid #111; display: grid; grid-template-columns: 150px 1fr 160px 170px 110px; margin-left: 30px; }
        .auth { border-left: 1px solid #111; font-size: 8.5px; margin: 0 0 6px 438px; padding: 5px 0 0 6px; }
        .cut { border-top: 2px dotted #111; margin: 22px 0 20px; }
        .bank-header { align-items: center; display: grid; grid-template-columns: 150px 50px 1fr; }
        .bank-header .logo-wrap { border-right: 1px solid #111; padding-right: 6px; }
        .bank-header .caixa-logo { filter: grayscale(1); max-height: 34px; max-width: 135px; }
        .bank-header .bank-code { border-right: 1px solid #111; font-size: 17px; font-weight: 700; padding: 6px 0; text-align: center; }
        .bank-header .digitable { font-size: 13.5px; padding-left: 24px; }
        .comp-grid { border-left: 1px solid #111; border-top: 1px solid #111; display: grid; grid-template-columns: 15% 18% 10% 10% 18% 29%; }
        .comp-local { grid-column: 1 / 6; min-height: 42px; }
        .comp-vencimento { grid-column: 6; }
        .comp-benef { grid-column: 1 / 6; }
        .comp-agency { grid-column: 6; }
        .comp-data { grid-column: 1; }
        .comp-documento { grid-column: 2; }
        .comp-especie-doc { grid-column: 3; }
        .comp-aceite { grid-column: 4; }
        .comp-processamento { grid-column: 5; }
        .comp-nosso { grid-column: 6; }
        .comp-uso { grid-column: 1; }
        .comp-carteira { grid-column: 2; }
        .comp-especie { grid-column: 3; }
        .comp-quantidade { grid-column: 4; }
        .comp-valor { grid-column: 5; }
        .comp-valor-doc { grid-column: 6; }
        .comp-instructions { grid-column: 1 / 6; grid-row: 5 / span 5; min-height: 138px; }
        .comp-discount { grid-column: 6; grid-row: 5; }
        .comp-deductions { grid-column: 6; grid-row: 6; }
        .comp-mora { grid-column: 6; grid-row: 7; }
        .comp-additions { grid-column: 6; grid-row: 8; }
        .comp-charged { grid-column: 6; grid-row: 9; }
        .instructions-body { font-size: 8.8px; line-height: 1.14; margin-top: 4px; text-align: left; white-space: pre-line; }
        .payer { border-left: 1px solid #111; border-top: 1px solid #111; display: grid; grid-template-columns: 1fr 250px; }
        .barcode-caption { display: flex; justify-content: space-between; padding: 4px 8px 0; }
        .barcode { height: 43px; margin: 3px 0 0 0; white-space: nowrap; }
        .barcode-bar, .barcode-space { display: inline-block; height: 43px; vertical-align: top; }
        .barcode-bar { background: transparent; width: 0; }
        .barcode-space { background: transparent; }
        .barcode-bar.n { border-left: 1px solid #000; }
        .barcode-bar.w { border-left: 2px solid #000; }
        .barcode-space.n { width: 1px; }
        .barcode-space.w { width: 2px; }
        .homologation-banner {
            background: #fef3c7;
            border: 2px solid #d97706;
            color: #92400e;
            font-size: 11px;
            font-weight: 700;
            line-height: 1.35;
            margin-bottom: 10px;
            padding: 8px 10px;
            text-align: center;
        }
        @page { size: A4; margin: 0; }
        @media print {
            body { background: #fff; }
            .toolbar { display: none; }
            .sheet { margin: 0; min-height: 0; padding: 14px 22px 10px; width: 100%; }
            .cut { margin: 18px 0 16px; }
        }
    </style>
</head>
<body>
    <div class="toolbar">
        <button class="btn" type="button" onclick="history.back()">Voltar</button>
        <button class="btn btn-primary" type="button" onclick="window.print()">Imprimir</button>
    </div>

    <main class="sheet">
        <?php if ($homologationSample): ?>
        <div class="homologation-banner">
            AMOSTRA DE HOMOLOGAÇÃO — guia não registrada na Caixa. O código de barras é calculado localmente (SIGCB) só para validação de layout;
            leitura ou pagamento não confirma título no banco.<?php if ($homologationDvGeral !== ''): ?>
            <br>DV geral (4º campo da linha digitável): <strong><?= $this->e($homologationDvGeral) ?></strong><?php endif; ?>
        </div>
        <?php endif; ?>
        <div class="grcsu">
            <section class="via">
                <div class="via-label">1ª Via - Contribuinte</div>
                <div class="via-content">
                    <header class="consumer-header">
                        <div><?php if ($caixaLogo !== ''): ?><img class="caixa-logo" src="<?= $this->e($caixaLogo) ?>" alt="CAIXA"><?php endif; ?></div>
                        <div>
                            <div class="guide-title"><?= $this->e($title) ?></div>
                            <div class="guide-help">
                                SAC CAIXA 0800 726 0101&nbsp;&nbsp; Ouvidoria CAIXA 0800 725 7474<br>
                                Para pessoas com deficiência auditiva ou de fala 0800 726 2492<br>
                                www.caixa.gov.br
                            </div>
                        </div>
                        <div class="due-box">
                            <div class="field"><span class="label">Vencimento</span><span class="value"><?= $this->e($dueDate) ?></span></div>
                            <div class="field"><span class="label">Competência</span><span class="value"><?= $this->e($competence) ?></span></div>
                        </div>
                    </header>

                    <div class="section-name">Dados da Entidade Sindical</div>
                    <section class="grid entity-grid">
                        <div class="cell entity-name"><span class="label">Nome da Entidade</span><span class="value"><?= $this->e(mb_strtoupper($tenantName)) ?></span></div>
                        <div class="cell entity-code"><span class="label">Código da Entidade Sindical</span><span class="value"><?= $this->e($unionCodeDisplay) ?></span></div>
                        <div class="cell entity-address"><span class="label">Endereço</span><span class="value"><?= $this->e($tenantAddress) ?></span></div>
                        <div class="cell entity-number"><span class="label">Número</span><span class="value"><?= $this->e($tenantNumber) ?></span></div>
                        <div class="cell entity-complement"><span class="label">Complemento</span><span class="value"><?= $this->e($tenantComplement) ?></span></div>
                        <div class="cell entity-doc"><span class="label">CNPJ da Entidade</span><span class="value"><?= $this->e($formatDoc($tenantDocument)) ?></span></div>
                        <div class="cell entity-district"><span class="label">Bairro/Distrito</span><span class="value"><?= $this->e($tenantDistrict) ?></span></div>
                        <div class="cell entity-zip"><span class="label">CEP</span><span class="value"><?= $this->e($formatZip($tenantZip)) ?></span></div>
                        <div class="cell entity-city">
                            <span><span class="label">Cidade/Município</span><span class="value"><?= $this->e($tenantCity) ?></span></span>
                            <span><span class="label">UF</span><span class="value"><?= $this->e($tenantState) ?></span></span>
                        </div>
                    </section>

                    <div class="section-name">Dados do Contribuinte</div>
                    <section class="grid contrib-grid">
                        <div class="cell contrib-name"><span class="label">Nome/Razão Social/Denominação Social</span><span class="value"><?= $this->e($companyName) ?></span></div>
                        <div class="cell contrib-doc"><span class="label">CPF/CNPJ do Contribuinte</span><span class="value"><?= $this->e($formatDoc($companyDocument)) ?></span></div>
                        <div class="cell contrib-address"><span class="label">Endereço</span><span class="value"><?= $this->e(trim($companyAddress . ($companyNumber !== '' ? ', ' . $companyNumber : '') . ($companyComplement !== '' ? ' - ' . $companyComplement : ''))) ?></span></div>
                        <div class="cell contrib-bottom">
                            <span><span class="label">CEP</span><span class="value"><?= $this->e($formatZip($companyZip)) ?></span></span>
                            <span><span class="label">Bairro/Distrito</span><span class="value"><?= $this->e($companyDistrict) ?></span></span>
                            <span><span class="label">Cidade/Município</span><span class="value"><?= $this->e($companyCity) ?></span></span>
                            <span><span class="label">UF</span><span class="value"><?= $this->e($companyUf) ?></span></span>
                            <span><span class="label">Código Atividade</span><span class="value"><?= $this->e($activityCode) ?></span></span>
                        </div>
                    </section>

                    <section class="contribution-grid" style="margin-top: 8px;">
                        <div class="reference">
                            <span class="strong">Dados de Referência da Contribuição</span>
                            <span class="label" style="font-weight: 700; margin-top: 5px;">Categoria</span>
                            <div class="category-grid">
                                <span class="category-item"><span class="mark <?= $categoryMarks['patronal'] ? 'active' : '' ?>"></span> Patronal/Empregador</span>
                                <span class="category-item"><span class="mark <?= $categoryMarks['empregados'] ? 'active' : '' ?>"></span> Empregados</span>
                                <span class="category-item"><span class="mark <?= $categoryMarks['prof_liberal'] ? 'active' : '' ?>"></span> Prof. Liberal</span>
                                <span class="category-item"><span class="mark <?= $categoryMarks['autonomos'] ? 'active' : '' ?>"></span> Autônomos</span>
                            </div>
                            <div class="reference-values">
                                <div class="mini"><span class="label">Capital Social - Empresa</span><span class="value"><?= $this->e($capitalSocial) ?></span></div>
                                <div class="mini"><span class="label">Nº Empregados Contribuintes</span><span class="value">&nbsp;</span></div>
                                <div class="mini"><span class="label">Capital Social - Estabelecimento</span><span class="value">&nbsp;</span></div>
                                <div class="mini"><span class="label">Total Remuneração - Contribuintes</span><span class="value">&nbsp;</span></div>
                            </div>
                            <span class="message-label">MENSAGEM DESTINADA AO CONTRIBUINTE</span>
                            <div class="message-body"><?= $this->e($message) ?></div>
                            <?php if ($accountantName !== ''): ?>
                                <div class="message-body" style="margin-top: 4px;">Escritório: <?= $this->e($accountantName) ?> &nbsp;&nbsp; Cidade: <?= $this->e($companyCity) ?></div>
                            <?php endif; ?>
                        </div>
                        <div class="amounts">
                            <div class="amount-row"><span class="label">(=) Valor do Documento</span><span class="value right"><?= $this->e($amountPlain) ?></span></div>
                            <div class="amount-row"><span class="label">(-) Desconto/Abatimento</span></div>
                            <div class="amount-row"><span class="label">(-) Outras Deduções</span></div>
                            <div class="amount-row"><span class="label">(+) Mora/Multa</span><span class="value right"><?= $this->e($chargesPlain) ?></span></div>
                            <div class="amount-row"><span class="label">(+) Outros Acréscimos</span></div>
                            <div class="amount-row"><span class="label">(=) Valor Cobrado</span><span class="value right"><?= $this->e($chargedPlain) ?></span></div>
                        </div>
                    </section>

                    <section class="receipt-bank">
                        <div class="bank-code-only"><?= $this->e($bankCode) ?></div>
                        <div class="digitable"><?= $linhaDigitavel !== '' ? $this->e($linhaDigitavel) : 'Linha digitável indisponível' ?></div>
                    </section>
                    <section class="receipt-line">
                        <div class="cell"><span class="label">Código do Beneficiário</span><span class="value"><?= $this->e($unionCodeDisplay) ?></span></div>
                        <div class="cell"><span class="label">Nosso Número</span><span class="value"><?= $this->e($documentNumber) ?></span></div>
                        <div class="cell"><span class="label">Valor do Documento</span><span class="value"><?= $this->e($amountPlain) ?></span></div>
                        <div class="cell"><span class="label">Data Vencimento</span><span class="value"><?= $this->e($dueDate) ?></span></div>
                        <div class="cell"><span class="label">Competência</span><span class="value"><?= $this->e($competence) ?></span></div>
                    </section>
                    <div class="auth">Autenticação mecânica</div>
                </div>
            </section>

            <div class="cut"></div>

            <section class="via">
                <div class="via-label">2ª Via - Documento do Banco</div>
                <div class="via-content">
                    <header class="bank-header">
                        <div class="logo-wrap"><?php if ($caixaLogo !== ''): ?><img class="caixa-logo" src="<?= $this->e($caixaLogo) ?>" alt="CAIXA"><?php endif; ?></div>
                        <div class="bank-code"><?= $this->e($bankCode) ?></div>
                        <div class="digitable"><?= $linhaDigitavel !== '' ? $this->e($linhaDigitavel) : 'Linha digitável indisponível' ?></div>
                    </header>
                    <section class="comp-grid">
                        <div class="cell comp-local"><span class="label">Local de Pagamento</span><span class="value">EM TODA A REDE BANCÁRIA E SEUS CORRESPONDENTES ATÉ O VALOR LIMITE</span></div>
                        <div class="cell comp-vencimento"><span class="label">Vencimento</span><span class="value"><?= $this->e($dueDate) ?></span></div>
                        <div class="cell comp-benef"><span class="label">Beneficiário</span><span class="value"><?= $this->e(mb_strtoupper($tenantName)) ?></span></div>
                        <div class="cell comp-agency"><span class="label">Agência/Código Beneficiário</span><span class="value"><?= $this->e($entityCodeWithBranch) ?></span></div>
                        <div class="cell comp-data"><span class="label">Data do Documento</span><span class="value"><?= $this->e($documentDate) ?></span></div>
                        <div class="cell comp-documento"><span class="label">Número do Documento</span><span class="value"><?= $this->e($documentNumber) ?></span></div>
                        <div class="cell comp-especie-doc"><span class="label">Esp. Docum.</span><span class="value">GRCSU</span></div>
                        <div class="cell comp-aceite"><span class="label">Aceite</span></div>
                        <div class="cell comp-processamento"><span class="label">Data Processamento</span><span class="value"><?= $this->e($processingDate) ?></span></div>
                        <div class="cell comp-nosso"><span class="label">Nosso Número</span><span class="value"><?= $this->e($bankNossoNumero) ?></span></div>
                        <div class="cell comp-uso"><span class="label">Uso do Banco</span><span class="value">Competência (<?= $this->e($competence) ?>)</span></div>
                        <div class="cell comp-carteira"><span class="label">Carteira</span><span class="value">SIND</span></div>
                        <div class="cell comp-especie"><span class="label">Espécie</span><span class="value">R$</span></div>
                        <div class="cell comp-quantidade"><span class="label">Quantidade</span></div>
                        <div class="cell comp-valor"><span class="label">Valor</span></div>
                        <div class="cell comp-valor-doc"><span class="label">(=) Valor do Documento</span><span class="value right"><?= $this->e($amountPlain) ?></span></div>
                        <div class="cell comp-instructions">
                            <span class="label">Instruções</span>
                            <div class="instructions-body"><?= $this->e($bankInstructions) ?></div>
                        </div>
                        <div class="cell comp-discount"><span class="label">(-) Desconto/Abatimento</span></div>
                        <div class="cell comp-deductions"><span class="label">(-) Outras Deduções</span></div>
                        <div class="cell comp-mora"><span class="label">(+) Mora/Multa</span><span class="value right"><?= $this->e($chargesPlain) ?></span></div>
                        <div class="cell comp-additions"><span class="label">(+) Outros Acréscimos</span></div>
                        <div class="cell comp-charged"><span class="label">(=) Valor Cobrado</span><span class="value right"><?= $this->e($chargedPlain) ?></span></div>
                    </section>
                    <section class="payer">
                        <div class="cell">
                            <span class="label">Pagador</span>
                            <span class="value"><?= $this->e($companyName) ?></span>
                            <span class="value"><?= $this->e(trim($companyAddress . ($companyNumber !== '' ? ', ' . $companyNumber : ''))) ?></span>
                            <span class="value"><?= $this->e(trim($companyCity . ' ' . $companyUf . '    ' . $formatZip($companyZip))) ?></span>
                            <span class="value">Sacador/Avalista: _____</span>
                        </div>
                        <div class="cell">
                            <span class="label">CPF/CNPJ</span>
                            <span class="value"><?= $this->e($formatDoc($companyDocument)) ?></span>
                        </div>
                    </section>
                    <div class="barcode-caption">
                        <span>Código de Barras</span>
                        <span>Ficha de Compensação/Autenticação Mecânica</span>
                    </div>
                    <?php if ($barcode !== ''): ?><div class="barcode"><?= $barcode ?></div><?php endif; ?>
                </div>
            </section>
        </div>
    </main>
</body>
</html>
