ALTER TABLE dashboard_users
    ADD COLUMN IF NOT EXISTS role VARCHAR(20) NOT NULL DEFAULT 'member';

UPDATE dashboard_users
SET role = 'member'
WHERE role IS NULL OR role NOT IN ('admin', 'member', 'superadmin', 'tenant_admin');
