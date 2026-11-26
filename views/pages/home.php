<?php
$userName    = (string) ($user['name'] ?? '');
$tenantName  = (string) ($user['tenant_name'] ?? '');
$pendingItems = $pendingItems ?? [];
$shortName   = strstr($userName, ' ', true) ?: $userName;

$weekdays = ['domingo', 'segunda-feira', 'terça-feira', 'quarta-feira', 'quinta-feira', 'sexta-feira', 'sábado'];
$months   = ['janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho',
             'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'];
$now      = new DateTimeImmutable('now', new DateTimeZone('America/Sao_Paulo'));
$dateStr  = ucfirst($weekdays[(int) $now->format('w')])
    . ', ' . $now->format('j')
    . ' de ' . $months[(int) $now->format('n') - 1]
    . ' de ' . $now->format('Y');

$shortcuts = [];

$shortcuts[] = [
    'href'  => '/app/dashboard/',
    'icon'  => 'chart-bar',
    'label' => 'Dashboard',
    'desc'  => 'Painel de governança',
];

if ($hasPermission('tenant.feature.empresas') && $hasFeature('empresas')) {
    $shortcuts[] = [
        'href'  => '/app/contribuintes/',
        'icon'  => 'building',
        'label' => 'Contribuintes',
        'desc'  => 'Cadastro de empresas e MEIs',
    ];
}

if ($hasPermission('tenant.feature.boletos') && $hasPermission('tenant.boletos.view') && $hasFeature('boletos')) {
    $shortcuts[] = [
        'href'  => '/app/boletos/',
        'icon'  => 'receipt',
        'label' => 'Boletos e Guias',
        'desc'  => 'Emissão e remessa bancária',
    ];
}

if ($hasPermission('tenant.feature.relatorios') && $hasPermission('tenant.relatorios.view') && $hasFeature('relatorios')) {
    $shortcuts[] = [
        'href'  => '/app/relatorios/',
        'icon'  => 'report',
        'label' => 'Relatórios',
        'desc'  => 'Extratos, pagamentos e cadastrais',
    ];
}

if ($hasFeature('arrecadacao') && $hasPermission('tenant.arrecadacao.view')) {
    $shortcuts[] = [
        'href'  => '/app/arrecadacao/',
        'icon'  => 'currency-dollar',
        'label' => 'Arrecadação',
        'desc'  => 'Histórico de recebimentos',
    ];
}

if ($hasPermission('tenant.csv.import')) {
    $shortcuts[] = [
        'href'  => '/app/importacao-csv/',
        'icon'  => 'file',
        'label' => 'Importação CSV',
        'desc'  => 'Atualização em lote de contribuintes',
    ];
}

$shortcutIcons = [
    'chart-bar'       => '<svg xmlns="http://www.w3.org/2000/svg" class="home-shortcut-icon" width="32" height="32" viewBox="0 0 24 24" stroke-width="1.7" stroke="currentColor" fill="none" stroke-linecap="round" stroke-linejoin="round"><path stroke="none" d="M0 0h24v24H0z" fill="none"></path><path d="M3 12m0 1a1 1 0 0 1 1 -1h2a1 1 0 0 1 1 1v4a1 1 0 0 1 -1 1h-2a1 1 0 0 1 -1 -1z"></path><path d="M9 8m0 1a1 1 0 0 1 1 -1h2a1 1 0 0 1 1 1v8a1 1 0 0 1 -1 1h-2a1 1 0 0 1 -1 -1z"></path><path d="M15 4m0 1a1 1 0 0 1 1 -1h2a1 1 0 0 1 1 1v12a1 1 0 0 1 -1 1h-2a1 1 0 0 1 -1 -1z"></path><path d="M4 20l14 0"></path></svg>',
    'building'        => '<svg xmlns="http://www.w3.org/2000/svg" class="home-shortcut-icon" width="32" height="32" viewBox="0 0 24 24" stroke-width="1.7" stroke="currentColor" fill="none" stroke-linecap="round" stroke-linejoin="round"><path d="M3 21l18 0"></path><path d="M9 8l1 0"></path><path d="M9 12l1 0"></path><path d="M9 16l1 0"></path><path d="M14 8l1 0"></path><path d="M14 12l1 0"></path><path d="M14 16l1 0"></path><path d="M5 21l0 -14a2 2 0 0 1 2 -2l10 0a2 2 0 0 1 2 2l0 14"></path></svg>',
    'receipt'         => '<svg xmlns="http://www.w3.org/2000/svg" class="home-shortcut-icon" width="32" height="32" viewBox="0 0 24 24" stroke-width="1.7" stroke="currentColor" fill="none" stroke-linecap="round" stroke-linejoin="round"><path d="M5 3m0 2a2 2 0 0 1 2 -2h10a2 2 0 0 1 2 2v14l-3 -2l-3 2l-3 -2l-3 2z"></path><path d="M9 7l6 0"></path><path d="M9 11l6 0"></path></svg>',
    'report'          => '<svg xmlns="http://www.w3.org/2000/svg" class="home-shortcut-icon" width="32" height="32" viewBox="0 0 24 24" stroke-width="1.7" stroke="currentColor" fill="none" stroke-linecap="round" stroke-linejoin="round"><path d="M4 19l16 0"></path><path d="M4 15l4 -5l4 3l4 -6l4 4"></path><path d="M4 5l0 14"></path></svg>',
    'currency-dollar' => '<svg xmlns="http://www.w3.org/2000/svg" class="home-shortcut-icon" width="32" height="32" viewBox="0 0 24 24" stroke-width="1.7" stroke="currentColor" fill="none" stroke-linecap="round" stroke-linejoin="round"><path stroke="none" d="M0 0h24v24H0z" fill="none"></path><path d="M16.7 8a3 3 0 0 0 -2.7 -2h-4a3 3 0 0 0 0 6h4a3 3 0 0 1 0 6h-4a3 3 0 0 1 -2.7 -2"></path><path d="M12 3v3m0 12v3"></path></svg>',
    'file'            => '<svg xmlns="http://www.w3.org/2000/svg" class="home-shortcut-icon" width="32" height="32" viewBox="0 0 24 24" stroke-width="1.7" stroke="currentColor" fill="none" stroke-linecap="round" stroke-linejoin="round"><path d="M14 3v4a1 1 0 0 0 1 1h4"></path><path d="M17 21h-10a2 2 0 0 1 -2 -2v-14a2 2 0 0 1 2 -2h7l5 5v11a2 2 0 0 1 -2 2z"></path></svg>',
];
?>

<style>
    .home-shortcuts {
        display: grid;
        grid-template-columns: repeat(3, 1fr);
        gap: 1rem;
    }

    @media (max-width: 767px) {
        .home-shortcuts {
            grid-template-columns: repeat(2, 1fr);
        }
    }

    @media (max-width: 479px) {
        .home-shortcuts {
            grid-template-columns: 1fr;
        }
    }

    .home-shortcut-card {
        display: flex;
        flex-direction: column;
        align-items: center;
        gap: .5rem;
        padding: 2rem 1.5rem;
        border-radius: var(--tblr-border-radius);
        border: 1px solid var(--tblr-border-color);
        background: var(--tblr-card-bg, var(--tblr-bg-surface));
        color: inherit;
        text-decoration: none;
        text-align: center;
        transition: border-color .15s, box-shadow .15s;
    }

    .home-shortcut-card:hover {
        border-color: var(--tblr-primary);
        box-shadow: 0 0 0 3px color-mix(in srgb, var(--tblr-primary) 12%, transparent);
        color: inherit;
        text-decoration: none;
    }

    .home-shortcut-icon {
        color: var(--tblr-primary);
        flex-shrink: 0;
    }

    .home-shortcut-label {
        font-size: .9375rem;
        font-weight: 600;
        line-height: 1.3;
        margin-top: .25rem;
    }

    .home-shortcut-desc {
        font-size: .8125rem;
        color: var(--tblr-muted);
        line-height: 1.4;
    }

    .home-pending-item {
        display: flex;
        align-items: center;
        gap: .75rem;
        padding: .625rem 0;
        border-bottom: 1px solid var(--tblr-border-color);
        text-decoration: none;
        color: inherit;
    }

    .home-pending-item:last-child {
        border-bottom: none;
        padding-bottom: 0;
    }

    .home-pending-item:first-child {
        padding-top: 0;
    }

    .home-pending-item:hover {
        text-decoration: none;
        color: inherit;
    }


    .home-pending-dot {
        width: .5rem;
        height: .5rem;
        border-radius: 50%;
        flex-shrink: 0;
    }

    .home-pending-dot-danger  { background: var(--tblr-danger); }
    .home-pending-dot-warning { background: var(--tblr-warning); }

    .home-pending-label {
        flex: 1;
        font-size: .875rem;
        line-height: 1.4;
    }

    .home-pending-arrow {
        color: var(--tblr-muted);
        flex-shrink: 0;
    }
</style>

<div class="page-header d-print-none">
    <div class="container-xl">
        <div class="row g-2 align-items-center">
            <div class="col">
                <div class="page-pretitle"><?= htmlspecialchars($tenantName) ?></div>
                <h2 class="page-title">Bem-vindo<?= $shortName !== '' ? ', ' . htmlspecialchars($shortName) : '' ?></h2>
            </div>
            <div class="col-auto text-muted small">
                <?= htmlspecialchars($dateStr) ?>
            </div>
        </div>
    </div>
</div>

<div class="page-body">
    <div class="container-xl">

        <?php if ($pendingItems !== []): ?>
            <div class="card mb-3">
                <div class="card-header">
                    <h3 class="card-title">Pendências</h3>
                </div>
                <div class="card-body py-2">
                    <?php foreach ($pendingItems as $item): ?>
                        <a href="<?= htmlspecialchars($item['href']) ?>" class="home-pending-item">
                            <span class="home-pending-dot home-pending-dot-<?= htmlspecialchars($item['severity']) ?>"></span>
                            <span class="home-pending-label"><?= htmlspecialchars($item['label']) ?></span>
                            <svg class="home-pending-arrow" xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" fill="none" stroke-linecap="round" stroke-linejoin="round"><path d="M9 6l6 6l-6 6"></path></svg>
                        </a>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>

        <div class="home-shortcuts">
            <?php foreach ($shortcuts as $s): ?>
                <a href="<?= htmlspecialchars($s['href']) ?>" class="home-shortcut-card">
                    <?= $shortcutIcons[$s['icon']] ?? '' ?>
                    <span class="home-shortcut-label"><?= htmlspecialchars($s['label']) ?></span>
                    <span class="home-shortcut-desc"><?= htmlspecialchars($s['desc']) ?></span>
                </a>
            <?php endforeach; ?>
        </div>

    </div>
</div>
