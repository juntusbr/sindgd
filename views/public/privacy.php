<?php

declare(strict_types=1);

$tenant = is_array($tenant ?? null) ? $tenant : [];
$contactEmail = (string) ($contactEmail ?? '');
$privacyUrl = (string) ($privacyUrl ?? '');
$noticeTitle = (string) ($noticeTitle ?? 'Aviso público de tratamento de dados');
$noticeBodyHtml = (string) ($noticeBodyHtml ?? '');
$documentLabel = (string) ($documentLabel ?? ($tenant['cnpj'] ?? ''));

$tenantName = (string) ($tenant['name'] ?? 'Sindicato');
$tenantFantasy = (string) ($tenant['nome_fantasia'] ?? '');
$logo = (string) (($tenant['logo_report'] ?? '') ?: ($tenant['logo'] ?? ''));
$site = (string) ($tenant['site'] ?? '');
$siteHref = $site !== '' && preg_match('#^https?://#i', $site) ? $site : ($site !== '' ? 'https://' . $site : '');
$phone = (string) ($tenant['phone'] ?? '');
$cityLine = trim((string) ($tenant['city'] ?? '') . '/' . (string) ($tenant['state'] ?? ''), '/');
$addressLine = trim(implode(', ', array_filter([
    trim((string) ($tenant['address'] ?? '') . ' ' . (string) ($tenant['address_number'] ?? '')),
    (string) ($tenant['address_complement'] ?? ''),
    (string) ($tenant['district'] ?? ''),
])));
$zipCode = (string) ($tenant['zip_code'] ?? '');

$hasLogo = $logo !== '' && str_starts_with($logo, '/');
?>
<main class="container py-4 py-lg-5">
    <div class="sindg-public-shell">
        <div class="card sindg-public-card">
            <div class="card-body p-4 p-lg-5">
                <div class="d-flex flex-column flex-md-row gap-4 align-items-start justify-content-between mb-4">
                    <div>
                        <p class="text-uppercase text-muted small mb-2">Privacidade e LGPD</p>
                        <h1 class="h2 mb-2"><?= htmlspecialchars($noticeTitle) ?></h1>
                        <p class="text-muted mb-0">Documento informativo para contribuintes, escritórios, usuários e demais titulares de dados.</p>
                    </div>
                    <?php if ($hasLogo): ?>
                        <img class="sindg-public-logo" src="<?= htmlspecialchars($logo) ?>" alt="<?= htmlspecialchars($tenantName) ?>">
                    <?php endif; ?>
                </div>

                <section class="sindg-public-section py-4">
                    <h2 class="h3 mb-3"><?= htmlspecialchars($tenantName) ?></h2>
                    <div class="row g-3">
                        <?php if ($tenantFantasy !== ''): ?>
                            <div class="col-md-6"><span class="text-muted">Nome fantasia</span><br><strong><?= htmlspecialchars($tenantFantasy) ?></strong></div>
                        <?php endif; ?>
                        <?php if ($documentLabel !== ''): ?>
                            <div class="col-md-6"><span class="text-muted">CNPJ</span><br><strong><?= htmlspecialchars($documentLabel) ?></strong></div>
                        <?php endif; ?>
                        <?php if ($addressLine !== '' || $cityLine !== '' || $zipCode !== ''): ?>
                            <div class="col-md-6">
                                <span class="text-muted">Endereço institucional</span><br>
                                <strong><?= htmlspecialchars(trim($addressLine . ($cityLine !== '' ? ' - ' . $cityLine : '') . ($zipCode !== '' ? ' - CEP ' . $zipCode : ''), ' -')) ?></strong>
                            </div>
                        <?php endif; ?>
                        <?php if ($phone !== ''): ?>
                            <div class="col-md-6"><span class="text-muted">Telefone</span><br><strong><?= htmlspecialchars($phone) ?></strong></div>
                        <?php endif; ?>
                        <?php if ($site !== ''): ?>
                            <div class="col-md-6"><span class="text-muted">Site</span><br><a href="<?= htmlspecialchars($siteHref) ?>" target="_blank" rel="noopener"><?= htmlspecialchars($site) ?></a></div>
                        <?php endif; ?>
                        <?php if ($contactEmail !== ''): ?>
                            <div class="col-md-6"><span class="text-muted">Canal de atendimento sobre dados pessoais</span><br><a href="mailto:<?= htmlspecialchars($contactEmail) ?>"><?= htmlspecialchars($contactEmail) ?></a></div>
                        <?php endif; ?>
                    </div>
                </section>

                <section class="sindg-public-section sindg-public-content py-4">
                    <?= $noticeBodyHtml ?>
                </section>

                <section class="sindg-public-section py-4">
                    <div class="alert alert-warning mb-0">
                        Este aviso é informativo e operacional. A validação final de bases legais, prazos de retenção, contratos, encarregado e textos jurídicos deve ser feita pela assessoria jurídica do sindicato e/ou da SHZ.
                    </div>
                </section>

                <footer class="pt-4 text-muted small d-flex flex-column flex-md-row gap-2 justify-content-between">
                    <span>Atualizado automaticamente pelo SindG-SHZ em <?= date('d/m/Y') ?>.</span>
                    <?php if ($privacyUrl !== ''): ?>
                        <span>Link público: <a href="<?= htmlspecialchars($privacyUrl) ?>"><?= htmlspecialchars($privacyUrl) ?></a></span>
                    <?php endif; ?>
                </footer>
            </div>
        </div>
    </div>
</main>
