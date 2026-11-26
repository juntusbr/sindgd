<?php
$reportData = $reportData ?? null;
$groups     = $reportData['grp'] ?? [];
$sum        = $reportData['sum'] ?? [];
$gen        = $reportData['gen'] ?? '';
$totalAll   = (int) ($sum['total_groups'] ?? 0);
$totalRev   = count($groups);
$autoArq    = (int) ($sum['action_archive'] ?? 0);
$rfbAtiva   = (int) ($sum['rfb_ativa'] ?? 0);
$rfbBaixa   = (int) ($sum['rfb_baixada'] ?? 0) + (int) ($sum['rfb_inapta'] ?? 0);
$genFmt     = $gen ? date('d/m/Y H:i', strtotime($gen)) : '—';
?>
<style>
*, *::before, *::after { box-sizing: border-box; }

body {
    margin: 0;
    font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
    font-size: 14px;
    line-height: 1.5;
    background: #f4f6fb;
    color: #1e293b;
}

a { color: #2563eb; }

.wrap { max-width: 900px; margin: 0 auto; padding: 28px 16px 60px; }

/* Header */
.page-head { margin-bottom: 24px; }
.page-head h1 { margin: 0 0 4px; font-size: 1.4rem; font-weight: 700; color: #0f172a; }
.page-head .sub { font-size: .8rem; color: #64748b; }
.page-head .top-row { display: flex; align-items: flex-start; justify-content: space-between; gap: 12px; flex-wrap: wrap; }
.breadcrumb { font-size: .8rem; color: #94a3b8; margin-bottom: 6px; }

/* Stats */
.stats { display: grid; grid-template-columns: repeat(auto-fit, minmax(170px, 1fr)); gap: 10px; margin-bottom: 24px; }
.stat-card { background: #fff; border: 1px solid #e2e8f0; border-radius: 8px; padding: 14px 16px; }
.stat-card .val { font-size: 1.6rem; font-weight: 700; color: #0f172a; line-height: 1; }
.stat-card .lbl { font-size: .75rem; color: #64748b; margin-top: 4px; }
.stat-card.warn .val { color: #d97706; }
.stat-card.ok   .val { color: #16a34a; }

/* Filter bar */
.filter-bar { display: flex; gap: 8px; flex-wrap: wrap; align-items: center; margin-bottom: 20px; }
.filter-bar input, .filter-bar select {
    border: 1px solid #d1d5db; border-radius: 6px; padding: 6px 10px;
    font-size: .82rem; background: #fff; color: #1e293b; outline: none;
}
.filter-bar input { flex: 1; min-width: 200px; }
.filter-bar input:focus, .filter-bar select:focus { border-color: #6366f1; }
.filter-count { font-size: .8rem; color: #94a3b8; margin-left: auto; white-space: nowrap; }

/* Group card */
.group-card {
    background: #fff;
    border: 1px solid #e2e8f0;
    border-radius: 10px;
    margin-bottom: 14px;
    overflow: hidden;
}
.group-card-head {
    padding: 10px 16px;
    display: flex; align-items: center; gap: 8px; flex-wrap: wrap;
    background: #fafafa;
    border-bottom: 1px solid #f0f0f0;
}
.cnpj { font-family: ui-monospace, 'Cascadia Code', monospace; font-size: .92rem; font-weight: 600; color: #0f172a; }
.group-card-body { padding: 12px 16px 14px; }

/* Badges */
.badge {
    display: inline-block; font-size: .65rem; font-weight: 700;
    padding: 2px 7px; border-radius: 4px; letter-spacing: .04em; text-transform: uppercase;
}
.badge-rev  { background: #fef3c7; color: #92400e; border: 1px solid #fcd34d; }
.badge-A    { background: #dbeafe; color: #1d4ed8; }
.badge-B    { background: #f1f5f9; color: #475569; }
.badge-C    { background: #ede9fe; color: #6d28d9; }
.badge-D    { background: #fee2e2; color: #dc2626; }

/* Company rows */
.company-row { border-radius: 6px; padding: 10px 12px; margin-bottom: 6px; }
.company-row:last-child { margin-bottom: 0; }
.company-row.canonical   { background: #f0fdf4; border: 1px solid #bbf7d0; }
.company-row.placeholder { background: #f8fafc; border: 1px solid #e2e8f0; }
.company-name { font-weight: 600; color: #0f172a; font-size: .9rem; }
.company-meta { font-size: .76rem; color: #64748b; margin-top: 2px; }
.company-role {
    float: right; font-size: .62rem; font-weight: 600; text-transform: uppercase;
    letter-spacing: .06em; color: #94a3b8; padding: 2px 6px;
    background: #f1f5f9; border-radius: 4px;
}
.company-role.is-can { color: #16a34a; background: #f0fdf4; }
.bol-info { font-size: .75rem; color: #6b7280; margin-top: 4px; }
.status-dot {
    display: inline-block; width: 6px; height: 6px; border-radius: 50%;
    margin-right: 4px; vertical-align: middle;
}
.dot-active   { background: #22c55e; }
.dot-inactive { background: #94a3b8; }

/* RFB block */
.rfb-row { margin-top: 6px; font-size: .78rem; }
.rfb-ATIVA    { color: #16a34a; font-weight: 600; }
.rfb-BAIXADA  { color: #dc2626; font-weight: 600; }
.rfb-INAPTA   { color: #d97706; font-weight: 600; }
.rfb-SUSPENSA { color: #9333ea; font-weight: 600; }
.rfb-NULA     { color: #6b7280; font-weight: 600; }
.rfb-label    { color: #94a3b8; }

/* Review flags */
.rev-flags { margin-bottom: 10px; }
.rev-flag {
    display: block; padding: 6px 10px; background: #fffbeb;
    border: 1px solid #fcd34d; border-left: 3px solid #f59e0b;
    border-radius: 0 6px 6px 0; font-size: .8rem; color: #78350f;
    margin-bottom: 4px;
}

/* Reasons */
.reasons { margin-top: 10px; }
.reason-item { font-size: .76rem; color: #64748b; padding: 1px 0; }
.reason-item::before { content: "\2022"; margin-right: 5px; color: #cbd5e1; }

/* No results */
.no-results { text-align: center; padding: 60px 20px; color: #94a3b8; }
.no-results svg { display: block; margin: 0 auto 10px; }

/* Button */
.btn {
    display: inline-flex; align-items: center; gap: 6px;
    padding: 7px 14px; border-radius: 6px; font-size: .82rem; font-weight: 500;
    cursor: pointer; border: 1px solid #d1d5db; background: #fff;
    color: #374151; text-decoration: none; white-space: nowrap;
    transition: background .15s, border-color .15s;
}
.btn:hover { background: #f9fafb; border-color: #9ca3af; }
.btn-ok { background: #16a34a; border-color: #15803d; color: #fff; }
.btn-ok:hover { background: #15803d; }
.btn svg { flex-shrink: 0; }
</style>

<div class="wrap">

    <div class="page-head">
        <div class="breadcrumb">SindG &rsaquo; Contribuintes &rsaquo; Revisao de Duplicatas</div>
        <div class="top-row">
            <div>
                <h1>Revisao de Duplicatas</h1>
                <div class="sub">
                    <?= htmlspecialchars((string) $totalRev) ?> grupos aguardando revisao &bull;
                    Gerado em <?= htmlspecialchars($genFmt) ?> via BrasilAPI
                </div>
            </div>
            <button class="btn" id="btnExport" onclick="exportCnpjs()">
                <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" fill="none" stroke-linecap="round" stroke-linejoin="round"><path stroke="none" d="M0 0h24v24H0z" fill="none"/><rect x="8" y="8" width="12" height="12" rx="2"/><path d="M16 8v-2a2 2 0 0 0 -2 -2h-8a2 2 0 0 0 -2 2v8a2 2 0 0 0 2 2h2"/></svg>
                Copiar CNPJs
            </button>
        </div>
    </div>

    <div class="stats">
        <div class="stat-card warn">
            <div class="val"><?= htmlspecialchars((string) $totalRev) ?></div>
            <div class="lbl">grupos para revisao</div>
        </div>
        <div class="stat-card">
            <div class="val"><?= htmlspecialchars((string) $totalAll) ?></div>
            <div class="lbl">duplicatas totais</div>
        </div>
        <div class="stat-card ok">
            <div class="val"><?= htmlspecialchars((string) $autoArq) ?></div>
            <div class="lbl">arquivamento automatico</div>
        </div>
        <div class="stat-card">
            <div class="val"><?= htmlspecialchars((string) $rfbAtiva) ?></div>
            <div class="lbl">ativos na RFB</div>
        </div>
        <div class="stat-card">
            <div class="val"><?= htmlspecialchars((string) $rfbBaixa) ?></div>
            <div class="lbl">baixados / inaptos</div>
        </div>
    </div>

    <?php if ($reportData === null): ?>
    <div style="padding:20px;background:#fef3c7;border:1px solid #fcd34d;border-radius:8px;color:#78350f;">
        Arquivo de relatorio nao encontrado. Execute <code>php tasks/analyze_duplicates.php</code>.
    </div>
    <?php else: ?>

    <div class="filter-bar">
        <input type="text" id="searchInput" placeholder="Buscar CNPJ ou razao social..." oninput="applyFilters()">
        <select id="filterCat" onchange="applyFilters()">
            <option value="">Todas as categorias</option>
            <option value="A">Categoria A</option>
            <option value="B">Categoria B</option>
            <option value="C">Categoria C</option>
            <option value="D">Categoria D</option>
        </select>
        <select id="filterRfb" onchange="applyFilters()">
            <option value="">Qualquer status RFB</option>
            <option value="ATIVA">ATIVA</option>
            <option value="INAPTA">INAPTA</option>
            <option value="BAIXADA">BAIXADA</option>
            <option value="SUSPENSA">SUSPENSA</option>
        </select>
        <span class="filter-count" id="filterCount"></span>
    </div>

    <div id="groupsList"></div>
    <div class="no-results" id="noResults" style="display:none;">
        <svg xmlns="http://www.w3.org/2000/svg" width="36" height="36" viewBox="0 0 24 24" stroke-width="1.5" stroke="#cbd5e1" fill="none" stroke-linecap="round" stroke-linejoin="round"><path stroke="none" d="M0 0h24v24H0z" fill="none"/><circle cx="10" cy="10" r="7"/><line x1="21" y1="21" x2="15" y2="15"/></svg>
        Nenhum grupo encontrado.
    </div>

    <?php endif; ?>
</div>

<script>
const GROUPS = <?= json_encode($groups, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;

function esc(s) {
    const d = document.createElement('div');
    d.textContent = s == null ? '' : String(s);
    return d.innerHTML;
}

function renderBolInfo(c) {
    if (!c.bol) return '<div class="bol-info">Sem boletos</div>';
    const parts = [c.bol + ' boleto' + (c.bol !== 1 ? 's' : '')];
    if (c.pag) parts.push(c.pag + ' pago' + (c.pag !== 1 ? 's' : ''));
    if (c.up)  parts.push('ult. pgto: ' + c.up);
    else if (c.p1) parts.push('1o boleto: ' + c.p1);
    return '<div class="bol-info">' + parts.join(' &bull; ') + '</div>';
}

function renderRfb(rfb) {
    if (!rfb) return '';
    const cls = 'rfb-' + (rfb.situacao || 'ERRO');
    const date = rfb.data_situacao ? ' <span style="color:#94a3b8;">(' + esc(rfb.data_situacao) + ')</span>' : '';
    let rfbNome = '';
    if (rfb.razao_social) {
        rfbNome = ' &mdash; <span style="color:#374151;">' + esc(rfb.razao_social) + '</span>';
    }
    return '<div class="rfb-row"><span class="rfb-label">RFB: </span><span class="' + esc(cls) + '">' + esc(rfb.situacao) + '</span>' + date + rfbNome + '</div>';
}

function renderCompany(c, isCanonical) {
    const dotCls = c.st ? 'dot-active' : 'dot-inactive';
    const roleCls = isCanonical ? 'is-can' : '';
    const roleLabel = isCanonical ? 'Canonico' : 'Placeholder';
    const rfbHtml = isCanonical ? renderRfb(c.rfb) : '';
    const cityPrt = [c.cid, c.prt].filter(Boolean).join(' &bull; ');

    return '<div class="company-row ' + (isCanonical ? 'canonical' : 'placeholder') + '">'
        + '<span class="company-role ' + roleCls + '">' + roleLabel + '</span>'
        + '<div class="company-name"><span class="status-dot ' + dotCls + '"></span>' + esc(c.rs) + '</div>'
        + '<div class="company-meta">' + esc(c.cnpj) + ' &bull; ext: ' + esc(c.ext || '—') + ' &bull; ' + esc(cityPrt) + '</div>'
        + renderBolInfo(c)
        + rfbHtml
        + '</div>';
}

function renderGroup(g) {
    const rfbSit = (g.can && g.can.rfb) ? (g.can.rfb.situacao || '') : '';
    const revHtml = (g.rev || []).map(r => '<div class="rev-flag">' + esc(r) + '</div>').join('');
    const canHtml = g.can ? renderCompany(g.can, true) : '';
    const phsHtml = (g.phs || []).map(p => renderCompany(p, false)).join('');
    const rsnHtml = (g.rsn || []).map(r => '<div class="reason-item">' + esc(r) + '</div>').join('');
    const allNames = [g.can ? g.can.rs : ''].concat((g.phs || []).map(p => p.rs)).join(' ');

    return '<div class="group-card" data-cnpj="' + esc(g.cnpj) + '" data-cat="' + esc(g.cat) + '" data-rfb="' + esc(rfbSit) + '" data-names="' + esc(allNames) + '">'
        + '<div class="group-card-head">'
        + '<span class="cnpj">' + esc(g.cnpj) + '</span>'
        + '<span class="badge badge-' + esc(g.cat) + '">Cat. ' + esc(g.cat) + '</span>'
        + '<span class="badge badge-rev">Para Revisao</span>'
        + '</div>'
        + '<div class="group-card-body">'
        + (revHtml ? '<div class="rev-flags">' + revHtml + '</div>' : '')
        + canHtml + phsHtml
        + (rsnHtml ? '<div class="reasons">' + rsnHtml + '</div>' : '')
        + '</div>'
        + '</div>';
}

function applyFilters() {
    const q   = (document.getElementById('searchInput').value || '').toLowerCase();
    const cat = document.getElementById('filterCat').value;
    const rfb = document.getElementById('filterRfb').value;
    let count = 0;
    document.querySelectorAll('.group-card').forEach(el => {
        const ok = (!q   || el.dataset.cnpj.toLowerCase().includes(q) || el.dataset.names.toLowerCase().includes(q))
                && (!cat || el.dataset.cat === cat)
                && (!rfb || el.dataset.rfb === rfb);
        el.style.display = ok ? '' : 'none';
        if (ok) count++;
    });
    document.getElementById('filterCount').textContent = count + ' grupo' + (count !== 1 ? 's' : '');
    document.getElementById('noResults').style.display = count === 0 ? '' : 'none';
}

function exportCnpjs() {
    const visible = Array.from(document.querySelectorAll('.group-card'))
        .filter(el => el.style.display !== 'none')
        .map(el => el.dataset.cnpj);
    if (!visible.length) { alert('Nenhum grupo visivel.'); return; }
    const text = visible.join('\n');
    navigator.clipboard.writeText(text).then(() => {
        const btn = document.getElementById('btnExport');
        const orig = btn.innerHTML;
        btn.textContent = 'Copiado!';
        btn.classList.add('btn-ok');
        setTimeout(() => { btn.innerHTML = orig; btn.classList.remove('btn-ok'); }, 2000);
    }).catch(() => {
        prompt('Copie os CNPJs:', text);
    });
}

(function () {
    const list = document.getElementById('groupsList');
    if (list && GROUPS.length) {
        list.innerHTML = GROUPS.map(renderGroup).join('');
        applyFilters();
    }
})();
</script>
