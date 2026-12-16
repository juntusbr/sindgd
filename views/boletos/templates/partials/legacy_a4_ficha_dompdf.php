<?php
/**
 * Ficha bancária em tabelas (Dompdf não renderiza CSS Grid do template padrão).
 *
 * @var array<string, mixed> $boleto
 * @var array<string, mixed> $data
 * @var array<string, mixed> $charges
 */
$tbl = 'border-collapse:collapse;width:100%;font-size:8.5px;border:1px solid #111';
$cell = 'border:1px solid #111;padding:2px 3px;vertical-align:top';
$label = 'display:block;font-size:7.5px;line-height:1';
$val = 'display:block;font-size:9px;line-height:1.05;text-align:center';
$valL = 'display:block;font-size:9px;line-height:1.05;text-align:left';
?>
<div class="cut"></div>

<table style="<?= $tbl ?>;margin-bottom:2px">
    <tr>
        <td style="<?= $cell ?>;width:36%;text-align:center;font-weight:800;font-size:14px">
            <?php if ($bankLogo !== ''): ?>
                <img alt="" src="<?= $this->e($bankLogo) ?>" style="max-height:18px;max-width:120px">
            <?php else: ?>
                <?= $this->e(mb_strtoupper($bankBrand)) ?>
            <?php endif; ?>
        </td>
        <td style="<?= $cell ?>;width:12%;text-align:center;font-weight:800;font-size:14px"><?= $this->e($bankLabel) ?></td>
        <td style="<?= $cell ?>;text-align:right;font-size:11px">Comprovante de Entrega</td>
    </tr>
</table>

<table style="<?= $tbl ?>">
    <tr>
        <td style="<?= $cell ?>;width:52%" colspan="4">
            <span style="<?= $label ?>">Cedente</span>
            <span style="<?= $valL ?>;font-weight:800"><?= $this->e(mb_strtoupper($tenantName)) ?></span>
        </td>
        <td style="<?= $cell ?>;width:18%">
            <span style="<?= $label ?>">Agência/Código Cedente</span>
            <span style="<?= $val ?>"><?= $this->e($beneficiaryCode) ?></span>
        </td>
        <td style="<?= $cell ?>;width:30%" rowspan="3">
            <span style="<?= $label ?>;font-weight:800;text-align:center">Motivos de não entrega</span>
            <span style="font-size:7.5px;line-height:1.1">( ) Mudou-se · ( ) Ausente · ( ) Recusado · ( ) Desconhecido · ( ) Outros</span>
        </td>
    </tr>
    <tr>
        <td style="<?= $cell ?>" colspan="4">
            <span style="<?= $label ?>">Sacado</span>
            <span style="<?= $valL ?>"><?= $this->e((string) $boleto['razao_social']) ?></span>
        </td>
        <td style="<?= $cell ?>">
            <span style="<?= $label ?>">Nosso Número</span>
            <span style="<?= $val ?>"><?= $this->e($nossoNumero) ?></span>
        </td>
    </tr>
    <tr>
        <td style="<?= $cell ?>"><span style="<?= $label ?>">Vencimento</span><span style="<?= $val ?>"><?= $this->datePt((string) $boleto['due_date']) ?><?= $installmentLabel !== '' ? ' · ' . $this->e($installmentLabel) : '' ?></span></td>
        <td style="<?= $cell ?>"><span style="<?= $label ?>">Número do Documento</span><span style="<?= $val ?>"><?= $this->e($documentNumber) ?></span></td>
        <td style="<?= $cell ?>"><span style="<?= $label ?>">Espécie</span><span style="<?= $val ?>">RC</span></td>
        <td style="<?= $cell ?>"><span style="<?= $label ?>">Valor</span><span style="<?= $val ?>"><?= $this->e($amountPlain) ?></span></td>
        <td style="<?= $cell ?>"><span style="<?= $label ?>">Recebi(emos) o bloqueto</span></td>
    </tr>
</table>

<table style="<?= $tbl ?>;margin-top:2px">
    <tr>
        <td style="<?= $cell ?>;width:72%"><span style="<?= $label ?>">Local de Pagamento</span><span style="<?= $val ?>;text-align:left">PAGÁVEL EM QUALQUER BANCO ATÉ O VENCIMENTO</span></td>
        <td style="<?= $cell ?>"><span style="<?= $label ?>">Data do Processamento</span><span style="<?= $val ?>"><?= $this->e($processingDate) ?></span></td>
    </tr>
</table>

<div class="cut"></div>

<table style="<?= $tbl ?>;margin-bottom:2px">
    <tr>
        <td style="<?= $cell ?>;width:36%;text-align:center">
            <?php if ($bankLogo !== ''): ?>
                <img alt="" src="<?= $this->e($bankLogo) ?>" style="max-height:18px;max-width:120px">
            <?php else: ?>
                <?= $this->e(mb_strtoupper($bankBrand)) ?>
            <?php endif; ?>
        </td>
        <td style="<?= $cell ?>;width:12%;text-align:center;font-weight:800;font-size:14px"><?= $this->e($bankLabel) ?></td>
        <td style="<?= $cell ?>;font-size:11px;white-space:nowrap"><?= $linhaDigitavel !== '' ? $this->e($linhaDigitavel) : 'Linha digitável indisponível' ?></td>
    </tr>
</table>

<table style="<?= $tbl ?>">
    <tr>
        <td style="<?= $cell ?>" colspan="5"><span style="<?= $label ?>">Local de Pagamento</span><span style="<?= $val ?>;text-align:left">PAGÁVEL EM QUALQUER BANCO ATÉ O VENCIMENTO</span></td>
        <td style="<?= $cell ?>;width:22%"><span style="<?= $label ?>">Vencimento</span><span style="<?= $val ?>;font-weight:800"><?= $this->datePt((string) $boleto['due_date']) ?><?= $installmentLabel !== '' ? ' · ' . $this->e($installmentLabel) : '' ?></span></td>
    </tr>
    <tr>
        <td style="<?= $cell ?>" colspan="4"><span style="<?= $label ?>">Cedente</span><span style="<?= $valL ?>"><?= $this->e(mb_strtoupper($tenantName)) ?></span></td>
        <td style="<?= $cell ?>"><span style="<?= $label ?>">C.N.P.J.</span><span style="<?= $val ?>"><?= $this->e($tenantDocument) ?></span></td>
        <td style="<?= $cell ?>"><span style="<?= $label ?>">Agência/Código Cedente</span><span style="<?= $val ?>"><?= $this->e($beneficiaryCode) ?></span></td>
    </tr>
    <tr>
        <td style="<?= $cell ?>"><span style="<?= $label ?>">Data do Documento</span><span style="<?= $val ?>"><?= $this->e($documentDate) ?></span></td>
        <td style="<?= $cell ?>"><span style="<?= $label ?>">Número do Documento</span><span style="<?= $val ?>"><?= $this->e($documentNumber) ?></span></td>
        <td style="<?= $cell ?>"><span style="<?= $label ?>">Espécie Doc.</span><span style="<?= $val ?>">RC</span></td>
        <td style="<?= $cell ?>"><span style="<?= $label ?>">Aceite</span><span style="<?= $val ?>">N</span></td>
        <td style="<?= $cell ?>"><span style="<?= $label ?>">Data do Processamento</span><span style="<?= $val ?>"><?= $this->e($processingDate) ?></span></td>
        <td style="<?= $cell ?>"><span style="<?= $label ?>">Nosso Número</span><span style="<?= $val ?>"><?= $this->e($nossoNumero) ?></span></td>
    </tr>
    <tr>
        <td style="<?= $cell ?>"><span style="<?= $label ?>">Uso do Banco</span></td>
        <td style="<?= $cell ?>"><span style="<?= $label ?>">Carteira</span><span style="<?= $val ?>"><?= $this->e($walletCode) ?></span></td>
        <td style="<?= $cell ?>"><span style="<?= $label ?>">Espécie</span><span style="<?= $val ?>">R$</span></td>
        <td style="<?= $cell ?>"><span style="<?= $label ?>">Quantidade</span><span style="<?= $val ?>">X</span></td>
        <td style="<?= $cell ?>"><span style="<?= $label ?>">Valor</span></td>
        <td style="<?= $cell ?>"><span style="<?= $label ?>">(=) Valor do Documento</span><span style="<?= $val ?>;font-weight:800"><?= $this->e($amountPlain) ?></span></td>
    </tr>
    <tr>
        <td style="<?= $cell ?>;min-height:70px" colspan="5" rowspan="5">
            <span style="<?= $label ?>;font-weight:800">Instruções (Texto de Responsabilidade do Cedente)</span>
            <span style="float:right;font-weight:800;font-size:9px">Exercício de <?= $this->e((string) $boleto['exercise_year']) ?></span>
            <div style="font-size:9px;line-height:1.15;margin-top:4px">
                <div><?= $this->e($title) ?></div>
                <?php if ($installmentLabel !== ''): ?><div style="font-weight:800"><?= $this->e($installmentLabel) ?></div><?php endif; ?>
                <?php foreach (['instruction_1', 'instruction_2', 'instruction_3', 'instruction_4'] as $field): ?>
                    <?php if (trim((string) ($boleto[$field] ?? '')) !== ''): ?><div><?= $this->e((string) $boleto[$field]) ?></div><?php endif; ?>
                <?php endforeach; ?>
                <?php if ($bankInstructionTableText !== ''): ?><div style="font-weight:800"><?= $this->e($bankInstructionTableText) ?></div><?php endif; ?>
                <?php if ($accountantCode !== '' || $accountantName !== ''): ?>
                    <div>Escritório: <?= $this->e(trim($accountantDisplayCode . ' - ' . $accountantName, ' -')) ?></div>
                <?php endif; ?>
            </div>
        </td>
        <td style="<?= $cell ?>"><span style="<?= $label ?>">(-) Desconto/Abatimento</span></td>
    </tr>
    <tr><td style="<?= $cell ?>"><span style="<?= $label ?>">(-) Outras Deduções</span></td></tr>
    <tr>
        <td style="<?= $cell ?>">
            <span style="<?= $label ?>">(+) Mora/Multa</span>
            <?php if ((float) $charges['fine_amount'] > 0 || (float) $charges['interest_amount'] > 0): ?>
                <span style="<?= $val ?>"><?= $this->e(str_replace('R$ ', '', $this->moneyPt((float) $charges['fine_amount'] + (float) $charges['interest_amount']))) ?></span>
            <?php endif; ?>
        </td>
    </tr>
    <tr><td style="<?= $cell ?>"><span style="<?= $label ?>">(+) Outros Acréscimos</span></td></tr>
    <tr>
        <td style="<?= $cell ?>">
            <span style="<?= $label ?>">(=) Valor Cobrado</span>
            <?php if ((float) $data['balance_due'] !== (float) $boleto['amount_original']): ?>
                <span style="<?= $val ?>;font-weight:800"><?= $this->e(str_replace('R$ ', '', $this->moneyPt((float) $data['balance_due']))) ?></span>
            <?php endif; ?>
        </td>
    </tr>
</table>

<?php if ($hasPix): ?>
<table style="<?= $tbl ?>;margin-top:3px">
    <tr>
        <?php if ($pixImageSrc !== ''): ?>
            <td style="<?= $cell ?>;width:100px"><img alt="Pix" src="<?= $this->e($pixImageSrc) ?>" style="width:90px;height:90px"></td>
        <?php endif; ?>
        <td style="<?= $cell ?>">
            <strong>Bolepix disponível:</strong>
            <span style="font-family:DejaVu Sans Mono,monospace;font-size:7px;word-break:break-all"><?= $this->e($pixText) ?></span>
        </td>
    </tr>
</table>
<?php endif; ?>

<table style="<?= $tbl ?>;margin-top:3px">
    <tr>
        <td style="<?= $cell ?>;width:68%">
            <span style="<?= $label ?>">Sacado</span>
            <span style="<?= $valL ?>"><?= $this->e((string) $boleto['razao_social']) ?></span>
            <span style="<?= $valL ?>"><?= $this->e($companyAddress) ?></span>
            <span style="<?= $valL ?>"><?= $this->e($companyCity) ?></span>
            <?php if ($barcode !== ''): ?><div style="margin-top:4px;height:40px"><?= $barcode ?></div><?php endif; ?>
        </td>
        <td style="<?= $cell ?>">
            <span style="<?= $label ?>">CPF/CNPJ do Sacado</span>
            <span style="<?= $val ?>;text-align:left">CNPJ: <?= $this->e((string) $boleto['cnpj']) ?></span>
            <span style="<?= $label ?>;margin-top:6px">Código de Baixa</span>
            <span style="<?= $val ?>;text-align:left"><?= $this->e($nossoNumero !== '' ? $nossoNumero : $documentNumber) ?></span>
            <span style="<?= $label ?>;margin-top:6px">Autenticação mecânica - Ficha de Compensação</span>
        </td>
    </tr>
</table>