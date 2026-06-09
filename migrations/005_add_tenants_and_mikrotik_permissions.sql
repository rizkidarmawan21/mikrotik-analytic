CREATE TABLE IF NOT EXISTS tenants (
    id BIGSERIAL PRIMARY KEY,
    name VARCHAR(120) NOT NULL,
    slug VARCHAR(120) NOT NULL UNIQUE,
    is_active BOOLEAN NOT NULL DEFAULT true,
    created_at TIMESTAMP NOT NULL DEFAULT NOW(),
    updated_at TIMESTAMP NOT NULL DEFAULT NOW()
);

INSERT INTO tenants (name, slug)
VALUES ('Default Tenant', 'default')
ON CONFLICT (slug) DO NOTHING;

ALTER TABLE dashboard_users
    ADD COLUMN IF NOT EXISTS tenant_id BIGINT;

ALTER TABLE mikrotik_instances
    ADD COLUMN IF NOT EXISTS tenant_id BIGINT;

UPDATE dashboard_users
SET tenant_id = (SELECT id FROM tenants WHERE slug = 'default')
WHERE tenant_id IS NULL;

UPDATE mikrotik_instances
SET tenant_id = (SELECT id FROM tenants WHERE slug = 'default')
WHERE tenant_id IS NULL;

ALTER TABLE dashboard_users
    ALTER COLUMN tenant_id SET NOT NULL;

ALTER TABLE mikrotik_instances
    ALTER COLUMN tenant_id SET NOT NULL;

ALTER TABLE dashboard_users
    ADD CONSTRAINT dashboard_users_tenant_fk
    FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE RESTRICT;

ALTER TABLE mikrotik_instances
    ADD CONSTRAINT mikrotik_instances_tenant_fk
    FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE RESTRICT;

UPDATE dashboard_users
SET role = 'tenant_admin'
WHERE role = 'admin';

ALTER TABLE dashboard_users
    DROP CONSTRAINT IF EXISTS dashboard_users_role_check;

ALTER TABLE dashboard_users
    ADD CONSTRAINT dashboard_users_role_check
    CHECK (role IN ('superadmin', 'tenant_admin', 'member'));

CREATE TABLE IF NOT EXISTS user_mikrotik_permissions (
    user_id BIGINT NOT NULL REFERENCES dashboard_users(id) ON DELETE CASCADE,
    mikrotik_instance_id BIGINT NOT NULL REFERENCES mikrotik_instances(id) ON DELETE CASCADE,
    can_view BOOLEAN NOT NULL DEFAULT true,
    can_manage BOOLEAN NOT NULL DEFAULT false,
    created_at TIMESTAMP NOT NULL DEFAULT NOW(),
    updated_at TIMESTAMP NOT NULL DEFAULT NOW(),
    PRIMARY KEY (user_id, mikrotik_instance_id)
);

INSERT INTO user_mikrotik_permissions (user_id, mikrotik_instance_id, can_view, can_manage)
SELECT u.id, m.id, true, true
FROM dashboard_users u
JOIN mikrotik_instances m ON m.tenant_id = u.tenant_id
WHERE u.role = 'superadmin'
ON CONFLICT DO NOTHING;

CREATE INDEX IF NOT EXISTS tenants_active_idx
    ON tenants (is_active);

CREATE INDEX IF NOT EXISTS dashboard_users_tenant_idx
    ON dashboard_users (tenant_id);

CREATE INDEX IF NOT EXISTS mikrotik_instances_tenant_idx
    ON mikrotik_instances (tenant_id);

CREATE INDEX IF NOT EXISTS user_mikrotik_permissions_user_idx
    ON user_mikrotik_permissions (user_id);

CREATE INDEX IF NOT EXISTS user_mikrotik_permissions_instance_idx
    ON user_mikrotik_permissions (mikrotik_instance_id);
