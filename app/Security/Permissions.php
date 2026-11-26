<?php

declare(strict_types=1);

namespace App\Security;

final class Permissions
{
    public const PANEL_SHZ_ACCESS = 'panel.shz.access';
    public const PANEL_TENANT_ACCESS = 'panel.tenant.access';
    public const SHZ_TENANTS_VIEW = 'shz.tenants.view';
    public const SHZ_TENANTS_CREATE = 'shz.tenants.create';
    public const SHZ_SERVER_VIEW = 'shz.server.view';
    public const SHZ_LICENSES_VIEW = 'shz.licenses.view';
    public const SHZ_TENANTS_IMPERSONATE = 'shz.tenants.impersonate';
    public const SHZ_USERS_RESET_PASSWORD = 'shz.users.reset_password';
    public const USERS_VIEW = 'users.view';
    public const USERS_VIEW_ALL_TENANTS = 'users.view.all_tenants';
    public const USERS_CREATE = 'users.create';
    public const USERS_CREATE_SUPER_ADMIN = 'users.create.super_admin';
    public const USERS_CREATE_ADMIN_SINDICATO = 'users.create.admin_sindicato';
    public const USERS_LIMIT_BYPASS = 'users.limit.bypass';
    public const USERS_UPDATE = 'users.update';
    public const USERS_STATUS_TOGGLE = 'users.status.toggle';
    public const USERS_RESET_PASSWORD = 'users.reset_password';
    public const USERS_BLOCK = 'users.block';
    public const SHZ_USER_PERMISSIONS_MANAGE = 'shz.user.permissions.manage';
    public const TENANT_ADMIN = 'tenant.admin';
    public const TENANT_DASHBOARD_VIEW = 'tenant.dashboard.view';
    public const TENANT_ARRECADACAO_VIEW = 'tenant.arrecadacao.view';
    public const TENANT_ARRECADACAO_BANK_STATEMENT = 'tenant.arrecadacao.bank_statement';
    public const TENANT_ARRECADACAO_RECONCILE = 'tenant.arrecadacao.reconcile';
    public const TENANT_CCT_VIEW = 'tenant.cct.view';
    public const TENANT_CCT_CREATE = 'tenant.cct.create';
    public const TENANT_FEATURE_EMPRESAS = 'tenant.feature.empresas';
    public const TENANT_FEATURE_ARRECADACAO = 'tenant.feature.arrecadacao';
    public const TENANT_FEATURE_CCT = 'tenant.feature.cct';
    public const TENANT_FEATURE_REPIS = 'tenant.feature.repis';
    public const TENANT_FEATURE_ESCRITORIOS = 'tenant.feature.escritorios';
    public const TENANT_FEATURE_REGIONS = 'tenant.feature.regions';
    public const TENANT_FEATURE_CNAES = 'tenant.feature.cnaes';
    public const TENANT_FEATURE_BOLETOS = 'tenant.feature.boletos';
    public const TENANT_FEATURE_CONTRIBUTION_TYPES = 'tenant.feature.contribution_types';
    public const TENANT_FEATURE_CALCULATOR = 'tenant.feature.calculator';
    public const TENANT_FEATURE_DOCUMENTS = 'tenant.feature.documents';
    public const TENANT_FEATURE_AUDIT = 'tenant.feature.audit';
    public const TENANT_FEATURE_RELATORIOS = 'tenant.feature.relatorios';
    public const TENANT_FEATURE_MAILING = 'tenant.feature.mailing';
    public const TENANT_SETTINGS_VIEW = 'tenant.settings.view';
    public const TENANT_SETTINGS_MANAGE = 'tenant.settings.manage';
    public const TENANT_MASTER_DATA_VIEW   = 'tenant.master_data.view';
    public const TENANT_MASTER_DATA_MANAGE = 'tenant.master_data.manage';
    public const TENANT_CONTRIBUINTES_VIEW = 'tenant.contribuintes.view';
    public const TENANT_CONTRIBUINTES_MANAGE = 'tenant.contribuintes.manage';
    public const TENANT_ESCRITORIOS_VIEW = 'tenant.escritorios.view';
    public const TENANT_ESCRITORIOS_MANAGE = 'tenant.escritorios.manage';
    public const TENANT_BOLETOS_VIEW = 'tenant.boletos.view';
    public const TENANT_BOLETOS_MANAGE = 'tenant.boletos.manage';
    public const TENANT_BOLETOS_PAYMENT = 'tenant.boletos.payment';
    public const TENANT_BOLETOS_REMITTANCE = 'tenant.boletos.remittance';
    public const TENANT_BOLETOS_RETURN = 'tenant.boletos.return';
    public const TENANT_BOLETOS_RECONCILE = 'tenant.boletos.reconcile';
    public const TENANT_BOLETOS_INSTRUCTIONS = 'tenant.boletos.instructions';
    public const TENANT_BOLETOS_EMAIL = 'tenant.boletos.email';
    public const TENANT_REPIS_VIEW = 'tenant.repis.view';
    public const TENANT_REPIS_VALIDATE = 'tenant.repis.validate';
    public const TENANT_REPIS_OVERRIDE = 'tenant.repis.override';
    public const TENANT_RELATORIOS_VIEW = 'tenant.relatorios.view';
    public const TENANT_RELATORIOS_EXPORT = 'tenant.relatorios.export';
    public const TENANT_MAILING_VIEW = 'tenant.mailing.view';
    public const TENANT_MAILING_EXPORT = 'tenant.mailing.export';
    public const TENANT_MAILING_EMAIL = 'tenant.mailing.email';
    public const TENANT_CONFIGURACOES_API_BANKING = 'tenant.configuracoes.api_banking';
    public const TENANT_CONFIGURACOES_API_SINDG_CERTIFICATES = 'tenant.configuracoes.api_sindg_certificates';
    public const TENANT_CSV_IMPORT = 'tenant.csv.import';
    public const TENANT_AUDIT_VIEW = 'tenant.audit.view';
    public const TENANT_AUDIT_EXPORT = 'tenant.audit.export';
    public const PLATFORM_AUDIT_VIEW = 'platform.audit.view';
    public const PLATFORM_AUDIT_EXPORT = 'platform.audit.export';

    public const ALL = [
        self::PANEL_SHZ_ACCESS,
        self::PANEL_TENANT_ACCESS,
        self::SHZ_TENANTS_VIEW,
        self::SHZ_TENANTS_CREATE,
        self::SHZ_SERVER_VIEW,
        self::SHZ_LICENSES_VIEW,
        self::SHZ_TENANTS_IMPERSONATE,
        self::SHZ_USERS_RESET_PASSWORD,
        self::USERS_VIEW,
        self::USERS_VIEW_ALL_TENANTS,
        self::USERS_CREATE,
        self::USERS_CREATE_SUPER_ADMIN,
        self::USERS_CREATE_ADMIN_SINDICATO,
        self::USERS_LIMIT_BYPASS,
        self::USERS_UPDATE,
        self::USERS_STATUS_TOGGLE,
        self::USERS_RESET_PASSWORD,
        self::USERS_BLOCK,
        self::SHZ_USER_PERMISSIONS_MANAGE,
        self::TENANT_ADMIN,
        self::TENANT_DASHBOARD_VIEW,
        self::TENANT_ARRECADACAO_VIEW,
        self::TENANT_ARRECADACAO_BANK_STATEMENT,
        self::TENANT_ARRECADACAO_RECONCILE,
        self::TENANT_CCT_VIEW,
        self::TENANT_CCT_CREATE,
        self::TENANT_FEATURE_EMPRESAS,
        self::TENANT_FEATURE_ARRECADACAO,
        self::TENANT_FEATURE_CCT,
        self::TENANT_FEATURE_REPIS,
        self::TENANT_FEATURE_ESCRITORIOS,
        self::TENANT_FEATURE_REGIONS,
        self::TENANT_FEATURE_CNAES,
        self::TENANT_FEATURE_BOLETOS,
        self::TENANT_FEATURE_CONTRIBUTION_TYPES,
        self::TENANT_FEATURE_CALCULATOR,
        self::TENANT_FEATURE_DOCUMENTS,
        self::TENANT_FEATURE_AUDIT,
        self::TENANT_FEATURE_RELATORIOS,
        self::TENANT_FEATURE_MAILING,
        self::TENANT_SETTINGS_VIEW,
        self::TENANT_SETTINGS_MANAGE,
        self::TENANT_MASTER_DATA_VIEW,
        self::TENANT_MASTER_DATA_MANAGE,
        self::TENANT_CONTRIBUINTES_VIEW,
        self::TENANT_CONTRIBUINTES_MANAGE,
        self::TENANT_ESCRITORIOS_VIEW,
        self::TENANT_ESCRITORIOS_MANAGE,
        self::TENANT_BOLETOS_VIEW,
        self::TENANT_BOLETOS_MANAGE,
        self::TENANT_BOLETOS_PAYMENT,
        self::TENANT_BOLETOS_REMITTANCE,
        self::TENANT_BOLETOS_RETURN,
        self::TENANT_BOLETOS_RECONCILE,
        self::TENANT_BOLETOS_INSTRUCTIONS,
        self::TENANT_BOLETOS_EMAIL,
        self::TENANT_REPIS_VIEW,
        self::TENANT_REPIS_VALIDATE,
        self::TENANT_REPIS_OVERRIDE,
        self::TENANT_RELATORIOS_VIEW,
        self::TENANT_RELATORIOS_EXPORT,
        self::TENANT_MAILING_VIEW,
        self::TENANT_MAILING_EXPORT,
        self::TENANT_MAILING_EMAIL,
        self::TENANT_CONFIGURACOES_API_BANKING,
        self::TENANT_CONFIGURACOES_API_SINDG_CERTIFICATES,
        self::TENANT_CSV_IMPORT,
        self::TENANT_AUDIT_VIEW,
        self::TENANT_AUDIT_EXPORT,
        self::PLATFORM_AUDIT_VIEW,
        self::PLATFORM_AUDIT_EXPORT,
    ];
}
