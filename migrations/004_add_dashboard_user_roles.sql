ALTER TABLE dashboard_users
    ADD COLUMN IF NOT EXISTS role VARCHAR(20) NOT NULL DEFAULT 'admin';

UPDATE dashboard_users
SET role = 'admin'
WHERE role IS NULL OR role NOT IN ('admin', 'member');
