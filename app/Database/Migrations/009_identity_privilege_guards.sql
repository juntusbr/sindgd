ALTER TABLE permissions
    ADD COLUMN scope ENUM('shz', 'tenant', 'shared') NOT NULL DEFAULT 'tenant' AFTER name,
    ADD COLUMN is_assignable TINYINT(1) NOT NULL DEFAULT 0 AFTER scope;

UPDATE permissions
SET scope = CASE
        WHEN slug LIKE 'shz.%'
          OR slug = 'panel.shz.access'
          OR slug = 'users.view.all_tenants'
          OR slug = 'users.create.super_admin'
          OR slug = 'users.limit.bypass'
            THEN 'shz'
        WHEN slug LIKE 'users.%'
            THEN 'shared'
        ELSE 'tenant'
    END,
    is_assignable = CASE
        WHEN slug IN (
            'users.view',
            'users.create',
            'users.update',
            'users.status.toggle',
            'users.reset_password',
            'users.block',
            'tenant.dashboard.view',
            'tenant.arrecadacao.view',
            'tenant.cct.view',
            'tenant.cct.create',
            'tenant.settings.view',
            'tenant.feature.empresas',
            'tenant.feature.arrecadacao',
            'tenant.feature.cct',
            'tenant.feature.repis',
            'tenant.feature.escritorios',
            'tenant.feature.regions',
            'tenant.feature.cnaes',
            'tenant.feature.boletos',
            'tenant.feature.contribution_types',
            'tenant.feature.calculator',
            'tenant.feature.documents',
            'tenant.feature.audit'
        ) THEN 1
        ELSE 0
    END;

ALTER TABLE users
    ADD CONSTRAINT chk_users_identity_tenant_scope
    CHECK (
        (role = 'super_admin' AND tenant_id IS NULL)
        OR (role <> 'super_admin' AND tenant_id IS NOT NULL)
    );
