<?php

declare(strict_types=1);

$tenant = is_array($tenant ?? null) ? $tenant : [];
$settings = is_array($settings ?? null) ? $settings : ['enabled' => 0, 'captcha_enabled' => 1, 'privacy_link_enabled' => 0];
$contactEmail = (string) ($contactEmail ?? '');
$privacyUrl = (string) ($privacyUrl ?? '');
$captcha = is_array($captcha ?? null) ? $captcha : ['question' => ''];
$antiBot = is_array($antiBot ?? null) ? $antiBot : ['provider' => 'simple', 'site_key' => ''];
$exerciseYears = is_array($exerciseYears ?? null) ? $exerciseYears : [];
$exerciseYearLocked = (bool) ($exerciseYearLocked ?? false);

$tenantName = (string) ($tenant['name'] ?? 'Sindicato');
$logo = (string) (($tenant['logo_boleto'] ?? '') ?: (($tenant['logo_report'] ?? '') ?: ($tenant['logo'] ?? '')));
$hasLogo = $logo !== '' && str_starts_with($logo, '/');
$isEnabled = (int) ($settings['enabled'] ?? 0) === 1;
$antiBotProvider = (string) (($antiBot['provider'] ?? '') ?: 'simple');
$antiBotSiteKey = (string) ($antiBot['site_key'] ?? '');
$tenantCityUf = trim((string) ($tenant['city'] ?? '') . (((string) ($tenant['state'] ?? '')) !== '' ? '/' . (string) ($tenant['state'] ?? '') : ''));
$tenantPhone = trim((string) ($tenant['phone'] ?? ''));
$tenantMobile = trim((string) ($tenant['fax'] ?? ''));
$tenantSite = trim((string) ($tenant['site'] ?? ''));
$tenantSiteUrl = $tenantSite !== '' && !preg_match('#^https?://#i', $tenantSite) ? 'https://' . $tenantSite : $tenantSite;
$tenantAddressParts = array_filter([
    trim((string) ($tenant['address'] ?? '') . (((string) ($tenant['address_number'] ?? '')) !== '' ? ', ' . (string) ($tenant['address_number'] ?? '') : '')),
    (string) ($tenant['address_complement'] ?? ''),
    (string) ($tenant['district'] ?? ''),
    $tenantCityUf,
    (string) ($tenant['zip_code'] ?? ''),
], static fn ($value): bool => trim((string) $value) !== '');
$tenantAddress = implode(' - ', $tenantAddressParts);
$contactEmailMode = (string) (($settings['contact_email_mode'] ?? '') ?: 'contribution');
$contactItems = [];
$institutionalEmail = trim((string) ($tenant['email'] ?? ''));
$contributionEmail = trim((string) ($tenant['contribution_email'] ?? ''));
if ($contactEmailMode === 'institutional' && $institutionalEmail !== '') {
    $contactItems[] = ['label' => 'E-mail institucional', 'value' => $institutionalEmail, 'href' => 'mailto:' . $institutionalEmail];
} elseif ($contactEmailMode === 'contribution' && $contributionEmail !== '') {
    $contactItems[] = ['label' => 'E-mail de contribuições', 'value' => $contributionEmail, 'href' => 'mailto:' . $contributionEmail];
} elseif ($contactEmailMode === 'both') {
    if ($institutionalEmail !== '') {
        $contactItems[] = ['label' => 'E-mail institucional', 'value' => $institutionalEmail, 'href' => 'mailto:' . $institutionalEmail];
    }
    if ($contributionEmail !== '' && $contributionEmail !== $institutionalEmail) {
        $contactItems[] = ['label' => 'E-mail de contribuições', 'value' => $contributionEmail, 'href' => 'mailto:' . $contributionEmail];
    }
}
if ((int) ($settings['show_phone'] ?? 0) === 1 && $tenantPhone !== '') {
    $contactItems[] = ['label' => 'Telefone', 'value' => $tenantPhone, 'href' => ''];
}
if ((int) ($settings['show_mobile'] ?? 0) === 1 && $tenantMobile !== '') {
    $contactItems[] = ['label' => 'Celular', 'value' => $tenantMobile, 'href' => ''];
}
if ($tenantSite !== '') {
    $contactItems[] = ['label' => 'Site', 'value' => $tenantSite, 'href' => $tenantSiteUrl];
}
if ((int) ($settings['show_address'] ?? 0) === 1 && $tenantAddress !== '') {
    $contactItems[] = ['label' => 'Endereço', 'value' => $tenantAddress, 'href' => ''];
}
?>
<?php if ($isEnabled && $antiBotProvider === 'recaptcha' && $antiBotSiteKey !== ''): ?>
    <script src="https://www.google.com/recaptcha/enterprise.js?render=<?= rawurlencode($antiBotSiteKey) ?>" async defer></script>
<?php elseif ($isEnabled && $antiBotProvider === 'turnstile' && $antiBotSiteKey !== ''): ?>
    <script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>
<?php endif; ?>
<main class="container py-4 py-lg-5">
    <div class="sindg-public-shell">
        <div class="card sindg-public-card">
            <div class="card-body p-4 p-lg-5">
                <div class="d-flex flex-column flex-md-row gap-4 align-items-start justify-content-between mb-4">
                    <div>
                        <p class="text-uppercase text-muted small mb-2">Portal do Contribuinte</p>
                        <h1 class="h2 mb-2">Consulta de boletos e guias</h1>
                        <p class="text-muted mb-0">Informe o CNPJ para consultar cobranças disponibilizadas publicamente pelo sindicato.</p>
                    </div>
                    <?php if ($hasLogo): ?>
                        <img class="sindg-public-logo" src="<?= htmlspecialchars($logo) ?>" alt="<?= htmlspecialchars($tenantName) ?>">
                    <?php endif; ?>
                </div>

                <section class="sindg-public-section py-4">
                    <h2 class="h3 mb-1"><?= htmlspecialchars($tenantName) ?></h2>
                    <?php if ($tenantCityUf !== ''): ?>
                        <div class="text-muted"><?= htmlspecialchars($tenantCityUf) ?></div>
                    <?php endif; ?>
                </section>

                <?php if (!$isEnabled): ?>
                    <section class="sindg-public-section py-4">
                        <div class="alert alert-warning mb-0">
                            O portal público de boletos ainda não está habilitado para este sindicato.
                            <?php if ($contactEmail !== ''): ?>
                                Entre em contato pelo e-mail <a href="mailto:<?= htmlspecialchars($contactEmail) ?>"><?= htmlspecialchars($contactEmail) ?></a>.
                            <?php endif; ?>
                        </div>
                    </section>
                <?php else: ?>
                    <section class="sindg-public-section py-4">
                        <?php
                        $hasCaptchaColumn = $antiBotProvider === 'simple'
                            || (in_array($antiBotProvider, ['recaptcha', 'turnstile'], true) && $antiBotSiteKey !== '');
                        $cnpjColClass = $hasCaptchaColumn ? 'col-12 col-md-4' : 'col-12 col-md-7';
                        ?>
                        <form id="publicBoletoSearchForm" class="row g-3 align-items-stretch">
                            <input type="hidden" id="publicTenantSlug" value="<?= htmlspecialchars((string) ($tenant['subdominio'] ?? '')) ?>">
                            <div class="<?= $cnpjColClass ?> d-flex flex-column">
                                <label class="form-label" for="publicCnpj">CNPJ</label>
                                <input class="form-control mt-auto" id="publicCnpj" name="cnpj" inputmode="text" autocomplete="off" placeholder="00.000.000/0000-00" required>
                            </div>
                            <div class="col-12 col-md-3 d-flex flex-column">
                                <label class="form-label" for="publicExerciseYear">
                                    Exercício
                                    <?php if (!$exerciseYearLocked): ?>
                                        <span data-bs-toggle="tooltip" data-bs-placement="top"
                                              title="Mude o exercício (ano) caso queira ver outras pendências."
                                              style="cursor:help;font-size:.8em;opacity:.6;">&#9432;</span>
                                    <?php endif; ?>
                                </label>
                                <div class="mt-auto">
                                    <select class="form-select" id="publicExerciseYear" name="exercise_year"<?= $exerciseYearLocked ? ' data-searchable="0"' : '' ?>>
                                        <?php if ($exerciseYearLocked): ?>
                                            <?php $lockedYear = (int) ($exerciseYears[0] ?? 0); ?>
                                            <?php if ($lockedYear > 0): ?>
                                                <option value="<?= $lockedYear ?>" selected><?= $lockedYear ?></option>
                                            <?php endif; ?>
                                        <?php else: ?>
                                            <option value="">Todos</option>
                                            <?php foreach ($exerciseYears as $i => $year): ?>
                                                <option value="<?= (int) $year ?>"<?= $i === 0 ? ' selected' : '' ?>><?= (int) $year ?></option>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                    </select>
                                </div>
                            </div>
                            <?php if ($antiBotProvider === 'simple'): ?>
                                <div class="col-12 col-md-3 d-flex flex-column">
                                    <label class="form-label" for="publicCaptcha">Quanto é <?= htmlspecialchars((string) ($captcha['question'] ?? '')) ?>?</label>
                                    <input class="form-control mt-auto" id="publicCaptcha" name="captcha" inputmode="numeric" autocomplete="off" required>
                                </div>
                            <?php elseif ($antiBotProvider === 'recaptcha' && $antiBotSiteKey !== ''): ?>
                                <div class="col-12 col-md-3 d-flex flex-column">
                                    <label class="form-label">Segurança</label>
                                    <div class="form-control-plaintext text-secondary mt-auto mb-0">Proteção reCAPTCHA ativa.</div>
                                </div>
                            <?php elseif ($antiBotProvider === 'turnstile' && $antiBotSiteKey !== ''): ?>
                                <div class="col-12 col-md-3 d-flex flex-column">
                                    <label class="form-label">Segurança</label>
                                    <div class="cf-turnstile mt-auto" data-sitekey="<?= htmlspecialchars($antiBotSiteKey) ?>"></div>
                                </div>
                            <?php endif; ?>
                            <div class="col-12 col-md-2 d-flex flex-column">
                                <button class="btn btn-primary w-100 mt-auto" type="submit" id="publicSearchButton">Consultar</button>
                            </div>
                        </form>
                    </section>

                    <section class="sindg-public-section py-4 d-none" id="publicResultSection">
                        <div class="d-flex flex-column flex-md-row justify-content-between gap-3 mb-3">
                            <div>
                                <div class="subheader">Contribuinte</div>
                                <h2 class="h3 mb-1" id="publicCompanyName">-</h2>
                                <div class="text-secondary" id="publicCompanyMeta">-</div>
                            </div>
                        </div>

                        <ul class="nav nav-tabs mb-3 d-none" id="publicBoletoTabs" role="tablist">
                            <li class="nav-item" role="presentation">
                                <button class="nav-link active" id="publicBoletosTab" data-bs-toggle="tab" data-bs-target="#publicBoletosPane" type="button" role="tab">Boletos</button>
                            </li>
                            <li class="nav-item" role="presentation">
                                <button class="nav-link" id="publicGuiasTab" data-bs-toggle="tab" data-bs-target="#publicGuiasPane" type="button" role="tab">Guias Caixa</button>
                            </li>
                        </ul>

                        <div class="tab-content">
                            <div class="tab-pane active show" id="publicBoletosPane" role="tabpanel">
                                <div class="table-responsive">
                                    <table class="table table-vcenter" id="publicBoletosTable" data-sindg-paginated data-page-size="10">
                                        <thead>
                                        <tr>
                                            <th>Tipo</th>
                                            <th>Exercício</th>
                                            <th>Vencimento</th>
                                            <th>Status</th>
                                            <th>Valor</th>
                                            <th class="w-1">Ação</th>
                                        </tr>
                                        </thead>
                                        <tbody id="publicBoletosBody"></tbody>
                                    </table>
                                </div>
                            </div>
                            <div class="tab-pane" id="publicGuiasPane" role="tabpanel">
                                <div class="table-responsive">
                                    <table class="table table-vcenter" id="publicGuiasTable" data-sindg-paginated data-page-size="10">
                                        <thead>
                                        <tr>
                                            <th>Tipo</th>
                                            <th>Exercício</th>
                                            <th>Vencimento</th>
                                            <th>Status</th>
                                            <th>Valor</th>
                                            <th class="w-1">Ação</th>
                                        </tr>
                                        </thead>
                                        <tbody id="publicGuiasBody"></tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </section>
                <?php endif; ?>

                <section class="sindg-public-section py-4">
                    <div class="small text-secondary">
                        Boletos pagos aparecem apenas como histórico.
                    </div>
                </section>

                <footer class="pt-4 text-muted small">
                    <?php if ($contactItems !== []): ?>
                        <div class="d-flex flex-wrap gap-2 gap-md-3 mb-2">
                            <?php foreach ($contactItems as $item): ?>
                                <span>
                                    <strong><?= htmlspecialchars($item['label']) ?>:</strong>
                                    <?php if (($item['href'] ?? '') !== ''): ?>
                                        <a href="<?= htmlspecialchars((string) $item['href']) ?>" target="<?= str_starts_with((string) $item['href'], 'mailto:') ? '_self' : '_blank' ?>" rel="noopener"><?= htmlspecialchars((string) $item['value']) ?></a>
                                    <?php else: ?>
                                        <?= htmlspecialchars((string) $item['value']) ?>
                                    <?php endif; ?>
                                </span>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                    <div class="d-flex flex-column flex-md-row gap-2 justify-content-between">
                        <span>SindG-SHZ</span>
                        <?php if ($privacyUrl !== ''): ?>
                            <span><a href="<?= htmlspecialchars($privacyUrl) ?>">Privacidade e LGPD</a></span>
                        <?php endif; ?>
                    </div>
                </footer>
            </div>
        </div>
    </div>
</main>

<script src="/assets/js/searchable_select.js"></script>
<script>
(() => {
    const form = document.getElementById('publicBoletoSearchForm');
    if (!form) return;

    const resultSection = document.getElementById('publicResultSection');
    const tabs = document.getElementById('publicBoletoTabs');
    const antiBotProvider = <?= json_encode($antiBotProvider) ?>;
    const antiBotSiteKey = <?= json_encode($antiBotSiteKey) ?>;
    const exerciseYearLocked = <?= $exerciseYearLocked ? 'true' : 'false' ?>;
    let boletosPager = null;
    let guiasPager = null;

    document.addEventListener('DOMContentLoaded', () => {
        document.querySelectorAll('[data-bs-toggle="tooltip"]').forEach((el) => new bootstrap.Tooltip(el));
        if (window.SindGSearchableSelect && !exerciseYearLocked) {
            window.SindGSearchableSelect.enhance(
                document.getElementById('publicExerciseYear'),
                {placeholder: 'Todos os exercícios', allowClear: true, emptyText: 'Nenhum exercício encontrado.'}
            );
        }
    });

    function escapeHtml(value) {
        return String(value ?? '').replace(/[&<>"']/g, (char) => ({
            '&': '&amp;',
            '<': '&lt;',
            '>': '&gt;',
            '"': '&quot;',
            "'": '&#039;',
        }[char]));
    }

    function money(value) {
        return Number(value || 0).toLocaleString('pt-BR', {style: 'currency', currency: 'BRL'});
    }

    function dateLabel(value) {
        if (!value) return '-';
        const parts = String(value).split('-');
        return parts.length === 3 ? `${parts[2]}/${parts[1]}/${parts[0]}` : String(value);
    }

    function statusBadge(item) {
        const status = String(item.status || '');
        const klass = status === 'paid' ? 'bg-green-lt' : status === 'partial' ? 'bg-yellow-lt' : 'bg-blue-lt';
        return `<span class="badge ${klass}">${escapeHtml(item.status_label || status)}</span>`;
    }

    function actionCell(item) {
        if (!item.second_copy_url) {
            return '<span class="text-secondary">Histórico</span>';
        }

        return `<a class="btn btn-sm btn-outline-primary" href="${escapeHtml(item.second_copy_url)}" target="_blank" rel="noopener">Abrir 2ª via</a>`;
    }

    function renderRows(targetId, rows, emptyLabel) {
        const body = document.getElementById(targetId);
        body.innerHTML = rows.length > 0 ? rows.map((item) => `
            <tr>
                <td>${escapeHtml(item.type)}</td>
                <td>${escapeHtml(item.exercise_year)}</td>
                <td>${dateLabel(item.due_date)}</td>
                <td>${statusBadge(item)}</td>
                <td>${money(item.total_due_amount || item.amount_original)}</td>
                <td>${actionCell(item)}</td>
            </tr>
        `).join('') : `<tr><td colspan="6" class="text-secondary">${emptyLabel}</td></tr>`;
    }

    function activateVisibleTab(hasBoletos, hasGuias) {
        tabs.classList.toggle('d-none', !(hasBoletos && hasGuias));
        document.getElementById('publicBoletosTab').classList.toggle('d-none', !hasBoletos);
        document.getElementById('publicGuiasTab').classList.toggle('d-none', !hasGuias);
        document.getElementById('publicBoletosPane').classList.toggle('d-none', !hasBoletos);
        document.getElementById('publicGuiasPane').classList.toggle('d-none', !hasGuias);

        const firstTab = hasBoletos ? document.getElementById('publicBoletosTab') : document.getElementById('publicGuiasTab');
        const firstPane = hasBoletos ? document.getElementById('publicBoletosPane') : document.getElementById('publicGuiasPane');
        document.querySelectorAll('#publicBoletoTabs .nav-link').forEach((tab) => tab.classList.remove('active'));
        document.querySelectorAll('#publicResultSection .tab-pane').forEach((pane) => pane.classList.remove('active', 'show'));
        firstTab?.classList.add('active');
        firstPane?.classList.add('active', 'show');
    }

    function recaptchaEnterpriseToken() {
        if (antiBotProvider !== 'recaptcha' || !antiBotSiteKey || !window.grecaptcha?.enterprise) {
            return Promise.resolve('');
        }

        return new Promise((resolve) => {
            window.grecaptcha.enterprise.ready(() => {
                window.grecaptcha.enterprise.execute(antiBotSiteKey, {action: 'public_boleto_search'})
                    .then(resolve)
                    .catch(() => resolve(''));
            });
        });
    }

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        const button = document.getElementById('publicSearchButton');
        button.classList.add('btn-loading');
        button.disabled = true;
        const recaptchaToken = await recaptchaEnterpriseToken();

        const payload = {
            tenant: document.getElementById('publicTenantSlug').value,
            cnpj: document.getElementById('publicCnpj').value,
            exercise_year: document.getElementById('publicExerciseYear').value,
            captcha: document.getElementById('publicCaptcha')?.value || '',
            anti_bot_token: recaptchaToken
                || document.querySelector('[name="cf-turnstile-response"]')?.value
                || '',
        };

        fetch('/api/public/boletos/search/', {
            method: 'POST',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify(payload),
        })
            .then((response) => response.json())
            .then((payload) => {
                if (!payload.success) {
                    resultSection.classList.remove('d-none');
                    document.getElementById('publicCompanyName').textContent = 'Consulta não concluída';
                    document.getElementById('publicCompanyMeta').textContent = payload.message || 'Não foi possível consultar.';
                    renderRows('publicBoletosBody', [], payload.message || 'Nenhum boleto disponível.');
                    renderRows('publicGuiasBody', [], payload.message || 'Nenhuma guia disponível.');
                    activateVisibleTab(true, false);
                    return;
                }

                const data = payload.data || {};
                const company = data.company || {};
                const boletos = Array.isArray(data.boletos) ? data.boletos : [];
                const guias = Array.isArray(data.guias) ? data.guias : [];

                resultSection.classList.remove('d-none');
                document.getElementById('publicCompanyName').textContent = company.name || '-';
                document.getElementById('publicCompanyMeta').textContent = [
                    company.document || '',
                    company.city || '',
                    company.accountant ? `Escritório: ${company.accountant}` : '',
                ].filter(Boolean).join(' · ');

                renderRows('publicBoletosBody', boletos, 'Nenhum boleto público encontrado.');
                renderRows('publicGuiasBody', guias, 'Nenhuma guia pública encontrada.');
                activateVisibleTab(boletos.length > 0 || guias.length === 0, guias.length > 0);

                boletosPager = window.SindGTablePager?.init(document.getElementById('publicBoletosTable')) || boletosPager;
                guiasPager = window.SindGTablePager?.init(document.getElementById('publicGuiasTable')) || guiasPager;
                boletosPager?.refresh();
                guiasPager?.refresh();
            })
            .catch(() => {
                resultSection.classList.remove('d-none');
                document.getElementById('publicCompanyName').textContent = 'Consulta não concluída';
                document.getElementById('publicCompanyMeta').textContent = 'Não foi possível consultar agora. Tente novamente em instantes.';
            })
            .finally(() => {
                if (window.turnstile && typeof window.turnstile.reset === 'function') {
                    window.turnstile.reset();
                }
                button.classList.remove('btn-loading');
                button.disabled = false;
            });
    });
})();
</script>
