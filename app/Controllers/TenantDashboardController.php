<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Repositories\TenantUiPreferencesRepository;
use App\Security\Permissions;

final class TenantDashboardController extends Controller
{
    public function index(): void
    {
        if ($this->requireTenantPanelContext() === null) {
            return;
        }

        $user = $this->requirePermission(Permissions::TENANT_DASHBOARD_VIEW);

        if ($user === null) {
            return;
        }

        $this->render('pages/tenant_dashboard.php', [
            'title' => 'Painel SindG',
            'user' => $user,
            'panel' => 'tenant',
            'theme' => 'light',
        ]);
    }

    public function repis(): void
    {
        if ($this->requireTenantPanelContext() === null) {
            return;
        }

        if ($this->requirePermission(Permissions::TENANT_FEATURE_REPIS) === null) {
            return;
        }

        $user = $this->requireFeature('repis');

        if ($user === null) {
            return;
        }

        $this->render('pages/repis.php', [
            'title' => 'REPIS',
            'user' => $user,
            'panel' => 'tenant',
            'theme' => 'light',
        ]);
    }

    public function companies(): void
    {
        if ($this->requireTenantPanelContext() === null) {
            return;
        }

        if ($this->requirePermission(Permissions::TENANT_FEATURE_EMPRESAS) === null) {
            return;
        }

        $user = $this->requireFeature('empresas');

        if ($user === null) {
            return;
        }

        $this->render('pages/companies.php', [
            'title' => 'Contribuintes',
            'user' => $user,
            'panel' => 'tenant',
            'theme' => 'light',
        ]);
    }

    public function arrecadacao(): void
    {
        if ($this->requireTenantPanelContext() === null) {
            return;
        }

        if ($this->requirePermission(Permissions::TENANT_FEATURE_ARRECADACAO) === null) {
            return;
        }

        if ($this->requireTenantFeature('arrecadacao') === null) {
            return;
        }

        $user = $this->requirePermission(Permissions::TENANT_ARRECADACAO_VIEW);

        if ($user === null) {
            return;
        }

        $this->render('pages/arrecadacao.php', [
            'title' => 'Arrecadação',
            'user' => $user,
            'panel' => 'tenant',
            'theme' => 'light',
        ]);
    }

    public function relatorios(): void
    {
        if ($this->requireTenantPanelContext() === null) {
            return;
        }

        if ($this->requirePermission(Permissions::TENANT_FEATURE_RELATORIOS) === null) {
            return;
        }

        if ($this->requireTenantFeature('relatorios') === null) {
            return;
        }

        $user = $this->requirePermission(Permissions::TENANT_RELATORIOS_VIEW);

        if ($user === null) {
            return;
        }

        $this->render('pages/relatorios.php', [
            'title' => 'Relatórios',
            'user' => $user,
            'panel' => 'tenant',
            'theme' => 'light',
            'uiPreferences' => (new TenantUiPreferencesRepository())->settings($this->tenantId($user)),
        ]);
    }

    public function cct(): void
    {
        if ($this->requireTenantPanelContext() === null) {
            return;
        }

        if ($this->requirePermission(Permissions::TENANT_FEATURE_CCT) === null) {
            return;
        }

        if ($this->requireTenantFeature('cct') === null) {
            return;
        }

        $user = $this->requirePermission(Permissions::TENANT_CCT_VIEW);

        if ($user === null) {
            return;
        }

        $this->render('pages/cct.php', [
            'title' => 'CCT',
            'user' => $user,
            'panel' => 'tenant',
            'theme' => 'light',
        ]);
    }

}
