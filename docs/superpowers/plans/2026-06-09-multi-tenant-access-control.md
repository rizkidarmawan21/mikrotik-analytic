# Multi-Tenant Access Control Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Add tenant isolation and per-MikroTik access rules so users only see and manage allowed routers, while superadmin can access all tenants.

**Architecture:** Keep current plain PHP structure. Add tenant and permission tables, then route every MikroTik/user query through shared ACL helpers in `auth.php`. Enforce permission in `api.php` before UI changes, so hidden buttons are convenience only, not security.

**Tech Stack:** Plain PHP, PDO, PostgreSQL migrations, Bootstrap UI, session auth.

---

## File Structure

- Create: `migrations/005_add_tenants_and_mikrotik_permissions.sql`
  - Adds `tenants`, `dashboard_users.tenant_id`, `mikrotik_instances.tenant_id`, `user_mikrotik_permissions`, role check constraints, and indexes.
- Modify: `auth.php`
  - Adds role helpers, tenant/admin checks, visible instance SQL helper, and guard functions.
- Modify: `api.php`
  - Uses ACL helpers for MikroTik CRUD, default selection, connection test, overview, PPPoE, users, and access logs.
- Modify: `index.php`
  - Shows tenant/permission fields for admins, hides manage buttons for read-only users, and sends assignment payloads.
- Create: `tests/acl_smoke.php`
  - Lightweight CLI regression test for role and permission helper behavior without needing browser automation.
- Modify: `docs/mikrotik-analytics-plan.md`
  - Records access-control model in current project plan.

## Access Model

Roles:

- `superadmin`: all tenants, all MikroTik instances, all users, all logs.
- `tenant_admin`: own tenant only, can CRUD tenant users, tenant MikroTik instances, and assignments.
- `member`: own assigned MikroTik only. Can view monitoring data. Can manage MikroTik only when permission has `can_manage = true`.

Permission rules:

- Any `mikrotik_instances` row belongs to one `tenant_id`.
- Any normal user belongs to one `tenant_id`.
- `user_mikrotik_permissions` links user to instance with `can_view` and `can_manage`.
- `can_manage = true` implies edit/test/set-default/delete allowed for that instance.
- Superadmin bypasses tenant and instance assignment filters.

---

### Task 1: Add Database Migration

**Files:**
- Create: `migrations/005_add_tenants_and_mikrotik_permissions.sql`

- [ ] **Step 1: Create migration file**

Create `migrations/005_add_tenants_and_mikrotik_permissions.sql`:

```sql
CREATE TABLE IF NOT EXISTS tenants (
    id BIGSERIAL PRIMARY KEY,
    name VARCHAR(120) NOT NULL UNIQUE,
    slug VARCHAR(120) NOT NULL UNIQUE,
    is_active BOOLEAN NOT NULL DEFAULT true,
    created_at TIMESTAMP NOT NULL DEFAULT NOW(),
    updated_at TIMESTAMP NOT NULL DEFAULT NOW()
);

INSERT INTO tenants (name, slug)
VALUES ('Default Tenant', 'default')
ON CONFLICT (slug) DO NOTHING;

ALTER TABLE dashboard_users
    ADD COLUMN IF NOT EXISTS tenant_id BIGINT REFERENCES tenants(id) ON DELETE RESTRICT;

ALTER TABLE mikrotik_instances
    ADD COLUMN IF NOT EXISTS tenant_id BIGINT REFERENCES tenants(id) ON DELETE RESTRICT;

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
    DROP CONSTRAINT IF EXISTS dashboard_users_role_check;

ALTER TABLE dashboard_users
    ADD CONSTRAINT dashboard_users_role_check
    CHECK (role IN ('superadmin', 'tenant_admin', 'member'));

UPDATE dashboard_users
SET role = 'superadmin'
WHERE role = 'admin';

UPDATE dashboard_users
SET role = 'member'
WHERE role NOT IN ('superadmin', 'tenant_admin', 'member');

CREATE TABLE IF NOT EXISTS user_mikrotik_permissions (
    id BIGSERIAL PRIMARY KEY,
    user_id BIGINT NOT NULL REFERENCES dashboard_users(id) ON DELETE CASCADE,
    mikrotik_instance_id BIGINT NOT NULL REFERENCES mikrotik_instances(id) ON DELETE CASCADE,
    can_view BOOLEAN NOT NULL DEFAULT true,
    can_manage BOOLEAN NOT NULL DEFAULT false,
    created_at TIMESTAMP NOT NULL DEFAULT NOW(),
    updated_at TIMESTAMP NOT NULL DEFAULT NOW(),
    UNIQUE (user_id, mikrotik_instance_id)
);

INSERT INTO user_mikrotik_permissions (user_id, mikrotik_instance_id, can_view, can_manage)
SELECT u.id, m.id, true, true
FROM dashboard_users u
JOIN mikrotik_instances m ON m.tenant_id = u.tenant_id
WHERE u.role IN ('superadmin', 'tenant_admin')
ON CONFLICT (user_id, mikrotik_instance_id) DO NOTHING;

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
```

- [ ] **Step 2: Apply migrations locally**

Run:

```bash
php scripts/init_db.php
```

Expected:

```text
Database initialized
```

- [ ] **Step 3: Verify schema**

Run:

```bash
psql "$DATABASE_URL" -c "\d tenants" -c "\d user_mikrotik_permissions" -c "\d dashboard_users" -c "\d mikrotik_instances"
```

Expected:

```text
Table "public.tenants"
Table "public.user_mikrotik_permissions"
tenant_id
```

- [ ] **Step 4: Commit**

```bash
git add migrations/005_add_tenants_and_mikrotik_permissions.sql
git commit -m "feat: add tenant access schema"
```

---

### Task 2: Add Auth And ACL Helpers

**Files:**
- Modify: `auth.php`
- Create: `tests/acl_smoke.php`

- [ ] **Step 1: Write failing CLI smoke test**

Create `tests/acl_smoke.php`:

```php
<?php

require_once __DIR__ . '/../auth.php';

function assertSameValue($expected, $actual, $label) {
    if ($expected !== $actual) {
        fwrite(STDERR, $label . ' failed. Expected ' . var_export($expected, true) . ', got ' . var_export($actual, true) . PHP_EOL);
        exit(1);
    }
}

$superadmin = ['id' => 1, 'role' => 'superadmin', 'tenant_id' => null];
$tenantAdmin = ['id' => 2, 'role' => 'tenant_admin', 'tenant_id' => 10];
$member = ['id' => 3, 'role' => 'member', 'tenant_id' => 10];

assertSameValue(true, isSuperadmin($superadmin), 'superadmin check');
assertSameValue(false, isSuperadmin($tenantAdmin), 'tenant admin is not superadmin');
assertSameValue(true, canManageTenant($superadmin, 99), 'superadmin manages any tenant');
assertSameValue(true, canManageTenant($tenantAdmin, 10), 'tenant admin manages own tenant');
assertSameValue(false, canManageTenant($tenantAdmin, 11), 'tenant admin blocked from other tenant');
assertSameValue(false, canManageTenant($member, 10), 'member cannot manage tenant');

$sql = visibleInstancesWhereSql($member, 'mi');
assertSameValue(true, str_contains($sql, 'user_mikrotik_permissions'), 'member SQL uses permission table');

echo "ACL smoke passed\n";
```

- [ ] **Step 2: Run test to verify failure**

Run:

```bash
php tests/acl_smoke.php
```

Expected:

```text
PHP Fatal error:  Uncaught Error: Call to undefined function isSuperadmin()
```

- [ ] **Step 3: Extend current user session payload**

Modify `currentUser()` and `loginUser()` in `auth.php`:

```php
function currentUser() {
    startSecureSession();
    if (empty($_SESSION['user_id'])) {
        return null;
    }

    return [
        'id' => (int) $_SESSION['user_id'],
        'username' => $_SESSION['username'] ?? '',
        'role' => $_SESSION['role'] ?? 'member',
        'tenant_id' => isset($_SESSION['tenant_id']) ? (int) $_SESSION['tenant_id'] : null,
    ];
}

function loginUser($user) {
    startSecureSession();
    session_regenerate_id(true);
    $_SESSION['user_id'] = (int) $user['id'];
    $_SESSION['username'] = $user['username'];
    $_SESSION['role'] = $user['role'] ?? 'member';
    $_SESSION['tenant_id'] = isset($user['tenant_id']) ? (int) $user['tenant_id'] : null;
}
```

- [ ] **Step 4: Add ACL helpers to `auth.php`**

Append before `logoutUser()`:

```php
function isSuperadmin($user) {
    return ($user['role'] ?? 'member') === 'superadmin';
}

function isTenantAdmin($user) {
    return ($user['role'] ?? 'member') === 'tenant_admin';
}

function canManageTenant($user, $tenantId) {
    if (isSuperadmin($user)) {
        return true;
    }

    return isTenantAdmin($user) && (int) ($user['tenant_id'] ?? 0) === (int) $tenantId;
}

function requireTenantManager($user, $tenantId, $json = true) {
    if (canManageTenant($user, $tenantId)) {
        return;
    }

    logAccess('forbidden', ['json' => $json, 'required' => 'tenant_manager', 'tenant_id' => $tenantId], $user);

    if ($json) {
        http_response_code(403);
        header('Content-Type: application/json');
        echo json_encode(['message' => 'Forbidden']);
        exit;
    }

    http_response_code(403);
    echo 'Forbidden';
    exit;
}

function visibleInstancesWhereSql($user, $alias = 'mikrotik_instances') {
    if (isSuperadmin($user)) {
        return '1 = 1';
    }

    if (isTenantAdmin($user)) {
        return $alias . '.tenant_id = :tenant_id';
    }

    return 'EXISTS (
        SELECT 1
        FROM user_mikrotik_permissions ump
        WHERE ump.mikrotik_instance_id = ' . $alias . '.id
          AND ump.user_id = :current_user_id
          AND ump.can_view = true
    )';
}

function visibleInstancesParams($user) {
    if (isSuperadmin($user)) {
        return [];
    }

    if (isTenantAdmin($user)) {
        return [':tenant_id' => (int) $user['tenant_id']];
    }

    return [':current_user_id' => (int) $user['id']];
}

function requireInstancePermission($pdo, $user, $instanceId, $manage = false) {
    if (isSuperadmin($user)) {
        $stmt = $pdo->prepare('SELECT * FROM mikrotik_instances WHERE id = :id');
        $stmt->execute([':id' => $instanceId]);
        return $stmt->fetch();
    }

    if (isTenantAdmin($user)) {
        $stmt = $pdo->prepare('SELECT * FROM mikrotik_instances WHERE id = :id AND tenant_id = :tenant_id');
        $stmt->execute([
            ':id' => $instanceId,
            ':tenant_id' => (int) $user['tenant_id'],
        ]);
        return $stmt->fetch();
    }

    $stmt = $pdo->prepare(
        'SELECT mi.*
         FROM mikrotik_instances mi
         JOIN user_mikrotik_permissions ump ON ump.mikrotik_instance_id = mi.id
         WHERE mi.id = :id
           AND ump.user_id = :user_id
           AND ump.can_view = true
           AND (:manage_required = false OR ump.can_manage = true)'
    );
    $stmt->execute([
        ':id' => $instanceId,
        ':user_id' => (int) $user['id'],
        ':manage_required' => $manage ? 'true' : 'false',
    ]);
    return $stmt->fetch();
}
```

- [ ] **Step 5: Replace old admin guard**

Keep `requireAdmin()` for compatibility, but change role check:

```php
function requireAdmin($user, $json = true) {
    if (in_array(($user['role'] ?? 'member'), ['superadmin', 'tenant_admin'], true)) {
        return;
    }

    logAccess('forbidden', ['json' => $json, 'required_role' => 'admin'], $user);

    if ($json) {
        http_response_code(403);
        header('Content-Type: application/json');
        echo json_encode(['message' => 'Forbidden']);
        exit;
    }

    http_response_code(403);
    echo 'Forbidden';
    exit;
}
```

- [ ] **Step 6: Run smoke test**

Run:

```bash
php tests/acl_smoke.php
```

Expected:

```text
ACL smoke passed
```

- [ ] **Step 7: Commit**

```bash
git add auth.php tests/acl_smoke.php
git commit -m "feat: add tenant ACL helpers"
```

---

### Task 3: Enforce ACL In API

**Files:**
- Modify: `api.php`

- [ ] **Step 1: Update role validation and public payloads**

Change `userPayload()`, `validateUserPayload()`, `publicDashboardUser()`, and `publicInstance()` to include tenant and roles:

```php
function userPayload($data) {
    return [
        'username' => trim($data['username'] ?? ''),
        'password' => (string) ($data['password'] ?? ''),
        'role' => trim($data['role'] ?? 'member'),
        'tenant_id' => isset($data['tenant_id']) ? (int) $data['tenant_id'] : null,
        'is_active' => boolValue($data['is_active'] ?? true),
        'permissions' => is_array($data['permissions'] ?? null) ? $data['permissions'] : [],
    ];
}

function validateUserPayload($user, $isUpdate = false) {
    $errors = [];

    if ($user['username'] === '') {
        $errors['username'] = 'Required';
    }

    if (!$isUpdate && $user['password'] === '') {
        $errors['password'] = 'Required';
    }

    if ($user['password'] !== '' && strlen($user['password']) < 8) {
        $errors['password'] = 'Minimal 8 karakter';
    }

    if (!in_array($user['role'], ['superadmin', 'tenant_admin', 'member'], true)) {
        $errors['role'] = 'Role tidak valid';
    }

    if ($user['role'] !== 'superadmin' && empty($user['tenant_id'])) {
        $errors['tenant_id'] = 'Tenant wajib dipilih';
    }

    return $errors;
}

function publicDashboardUser($row) {
    return [
        'id' => (int) $row['id'],
        'username' => $row['username'],
        'role' => $row['role'],
        'tenant_id' => isset($row['tenant_id']) ? (int) $row['tenant_id'] : null,
        'tenant_name' => $row['tenant_name'] ?? null,
        'is_active' => (bool) $row['is_active'],
        'last_login_at' => $row['last_login_at'],
        'created_at' => $row['created_at'],
        'updated_at' => $row['updated_at'],
    ];
}

function publicInstance($row) {
    return [
        'id' => (int) $row['id'],
        'tenant_id' => (int) $row['tenant_id'],
        'tenant_name' => $row['tenant_name'] ?? null,
        'name' => $row['name'],
        'host' => $row['host'],
        'port' => (int) $row['port'],
        'username' => $row['username'],
        'use_ssl' => (bool) $row['use_ssl'],
        'is_active' => (bool) $row['is_active'],
        'is_default' => (bool) $row['is_default'],
        'can_manage' => isset($row['can_manage']) ? (bool) $row['can_manage'] : true,
        'last_status' => $row['last_status'],
        'last_message' => $row['last_message'],
        'last_checked_at' => $row['last_checked_at'],
    ];
}
```

- [ ] **Step 2: Replace `getInstance()` and `setDefault()`**

Use authenticated user in both helpers:

```php
function getInstance($pdo, $user, $id = null, $manage = false) {
    if ($id) {
        return requireInstancePermission($pdo, $user, $id, $manage);
    }

    $where = visibleInstancesWhereSql($user, 'mi');
    $params = visibleInstancesParams($user);
    $sql = 'SELECT mi.*
            FROM mikrotik_instances mi
            WHERE mi.is_active = true AND ' . $where . '
            ORDER BY mi.is_default DESC, mi.id ASC
            LIMIT 1';
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return $stmt->fetch();
}

function setDefault($pdo, $user, $id) {
    $instance = requireInstancePermission($pdo, $user, $id, true);
    if (!$instance) {
        jsonResponse(['message' => 'MikroTik config tidak ditemukan'], 404);
    }

    $pdo->beginTransaction();
    if (isSuperadmin($user)) {
        $pdo->exec('UPDATE mikrotik_instances SET is_default = false');
    } else {
        $stmt = $pdo->prepare('UPDATE mikrotik_instances SET is_default = false WHERE tenant_id = :tenant_id');
        $stmt->execute([':tenant_id' => (int) $instance['tenant_id']]);
    }
    $stmt = $pdo->prepare('UPDATE mikrotik_instances SET is_default = true, updated_at = NOW() WHERE id = :id');
    $stmt->execute([':id' => $id]);
    $pdo->commit();
}
```

- [ ] **Step 3: Filter `mikrotik_instances` GET**

Replace current `SELECT * FROM mikrotik_instances` with permission-aware SQL:

```php
$where = visibleInstancesWhereSql($authUser, 'mi');
$params = visibleInstancesParams($authUser);
$sql = 'SELECT mi.*, t.name AS tenant_name,
               CASE
                   WHEN :is_superadmin = true THEN true
                   WHEN :is_tenant_admin = true THEN true
                   ELSE COALESCE(ump.can_manage, false)
               END AS can_manage
        FROM mikrotik_instances mi
        JOIN tenants t ON t.id = mi.tenant_id
        LEFT JOIN user_mikrotik_permissions ump
          ON ump.mikrotik_instance_id = mi.id
         AND ump.user_id = :permission_user_id
        WHERE ' . $where . '
        ORDER BY mi.is_default DESC, mi.id ASC';
$stmt = $pdo->prepare($sql);
$stmt->execute(array_merge($params, [
    ':is_superadmin' => isSuperadmin($authUser) ? 'true' : 'false',
    ':is_tenant_admin' => isTenantAdmin($authUser) ? 'true' : 'false',
    ':permission_user_id' => (int) $authUser['id'],
]));
$rows = $stmt->fetchAll();
jsonResponse(['data' => array_map('publicInstance', $rows)]);
```

- [ ] **Step 4: Enforce manage permission on instance POST/PUT/DELETE**

Rules:

- POST: allowed for `superadmin` or `tenant_admin`; tenant admin forced to own `tenant_id`.
- PUT/DELETE: require `requireInstancePermission($pdo, $authUser, $id, true)`.

Use this tenant resolver near instance POST:

```php
$tenantId = isSuperadmin($authUser)
    ? (int) ($payload['tenant_id'] ?? $authUser['tenant_id'])
    : (int) $authUser['tenant_id'];

if (!$tenantId || !canManageTenant($authUser, $tenantId)) {
    jsonResponse(['message' => 'Forbidden'], 403);
}
```

Update INSERT columns to include `tenant_id`:

```sql
INSERT INTO mikrotik_instances (tenant_id, name, host, port, username, password, use_ssl, is_active, is_default)
VALUES (:tenant_id, :name, :host, :port, :username, :password, :use_ssl, :is_active, :is_default)
RETURNING *
```

- [ ] **Step 5: Enforce read permission on monitoring endpoints**

Update calls:

```php
$instance = getInstance($pdo, $authUser, $id);
```

For manage endpoints:

```php
$instance = getInstance($pdo, $authUser, $id, true);
```

Apply to:

- `set_default`
- `test_connection`
- `overview`
- `pppoe`

- [ ] **Step 6: Restrict users and access logs**

Rules:

- `superadmin`: sees all users/logs.
- `tenant_admin`: sees own tenant users/logs.
- `member`: forbidden.

User list SQL:

```sql
SELECT u.id, u.username, u.role, u.tenant_id, t.name AS tenant_name,
       u.is_active, u.last_login_at, u.created_at, u.updated_at
FROM dashboard_users u
LEFT JOIN tenants t ON t.id = u.tenant_id
WHERE (:is_superadmin = true OR u.tenant_id = :tenant_id)
ORDER BY u.id ASC
```

Access log SQL:

```sql
SELECT l.id, l.username, l.event, l.method, l.path, l.ip_address, l.created_at
FROM user_access_logs l
LEFT JOIN dashboard_users u ON u.id = l.user_id
WHERE (:is_superadmin = true OR u.tenant_id = :tenant_id)
ORDER BY l.id DESC
LIMIT 100
```

- [ ] **Step 7: Run syntax checks**

Run:

```bash
php -l api.php
php -l auth.php
php tests/acl_smoke.php
```

Expected:

```text
No syntax errors detected in api.php
No syntax errors detected in auth.php
ACL smoke passed
```

- [ ] **Step 8: Commit**

```bash
git add api.php auth.php tests/acl_smoke.php
git commit -m "feat: enforce tenant router permissions"
```

---

### Task 4: Update Login Query

**Files:**
- Modify: `login.php`

- [ ] **Step 1: Include tenant fields on login**

Ensure login query selects `tenant_id` and blocks inactive tenant for non-superadmin users:

```sql
SELECT u.*
FROM dashboard_users u
LEFT JOIN tenants t ON t.id = u.tenant_id
WHERE u.username = :username
  AND u.is_active = true
  AND (u.role = 'superadmin' OR t.is_active = true)
LIMIT 1
```

- [ ] **Step 2: Run syntax check**

Run:

```bash
php -l login.php
```

Expected:

```text
No syntax errors detected in login.php
```

- [ ] **Step 3: Commit**

```bash
git add login.php
git commit -m "feat: persist tenant in login session"
```

---

### Task 5: Update UI For Roles, Tenants, And Permissions

**Files:**
- Modify: `index.php`

- [ ] **Step 1: Replace admin booleans**

At top:

```php
$role = $authUser['role'] ?? 'member';
$isSuperadmin = $role === 'superadmin';
$isTenantAdmin = $role === 'tenant_admin';
$canManageSettings = in_array($role, ['superadmin', 'tenant_admin'], true);
```

Use `$canManageSettings` instead of old `$isAdmin` for Users/Logs/Settings admin surfaces.

- [ ] **Step 2: Add JS role constants**

Replace current `currentUserRole` block:

```js
const currentUserRole = <?= json_encode($role) ?>;
const canManageUsers = ['superadmin', 'tenant_admin'].includes(currentUserRole);
const canManageSettings = canManageUsers;
```

- [ ] **Step 3: Update role dropdown**

Use roles:

```html
<select id="userRole" class="form-select">
    <?php if ($isSuperadmin): ?>
        <option value="superadmin">Superadmin</option>
    <?php endif; ?>
    <option value="tenant_admin">Tenant Admin</option>
    <option value="member">Member</option>
</select>
```

- [ ] **Step 4: Add tenant selector fields**

Add `tenant_id` selector to MikroTik form and User form. Superadmin sees selector. Tenant admin gets hidden field with own tenant.

```html
<div class="col-md-4 tenant-field">
    <label for="instanceTenant" class="form-label">Tenant</label>
    <select id="instanceTenant" class="form-select"></select>
</div>
```

```html
<div class="col-md-4 tenant-field">
    <label for="userTenant" class="form-label">Tenant</label>
    <select id="userTenant" class="form-select"></select>
</div>
```

- [ ] **Step 5: Hide row actions when `can_manage` false**

In `renderInstances()`:

```js
const actions = item.can_manage ? `
    <button type="button" class="btn btn-sm btn-outline-primary" data-action="edit" data-id="${item.id}">Edit</button>
    <button type="button" class="btn btn-sm btn-outline-secondary" data-action="test" data-id="${item.id}">Test</button>
    <button type="button" class="btn btn-sm btn-outline-dark" data-action="default" data-id="${item.id}">Default</button>
    <button type="button" class="btn btn-sm btn-outline-danger" data-action="delete" data-id="${item.id}">Delete</button>
` : '<span class="text-muted small">View only</span>';
```

- [ ] **Step 6: Include tenant and permissions in payload**

Instance payload:

```js
return {
    tenant_id: Number(document.getElementById('instanceTenant')?.value || 0),
    name: document.getElementById('instanceName').value,
    host: document.getElementById('instanceHost').value,
    port: Number(document.getElementById('instancePort').value || 8728),
    username: document.getElementById('instanceUsername').value,
    password: document.getElementById('instancePassword').value,
    is_default: document.getElementById('instanceDefault').checked,
    is_active: document.getElementById('instanceActive').checked,
};
```

User payload:

```js
return {
    username: document.getElementById('userUsername').value,
    password: document.getElementById('userPassword').value,
    role: document.getElementById('userRole').value,
    tenant_id: Number(document.getElementById('userTenant')?.value || 0),
    is_active: document.getElementById('userActive').checked,
    permissions: collectUserPermissions(),
};
```

- [ ] **Step 7: Run syntax check**

Run:

```bash
php -l index.php
```

Expected:

```text
No syntax errors detected in index.php
```

- [ ] **Step 8: Commit**

```bash
git add index.php
git commit -m "feat: show tenant-aware access controls"
```

---

### Task 6: Add Tenant And Permission API Resources

**Files:**
- Modify: `api.php`

- [ ] **Step 1: Add `tenants` resource**

Behavior:

- GET: superadmin sees all active tenants. Tenant admin sees own tenant. Member forbidden.
- POST/PUT/DELETE: superadmin only.

GET SQL:

```sql
SELECT id, name, slug, is_active, created_at, updated_at
FROM tenants
WHERE (:is_superadmin = true OR id = :tenant_id)
ORDER BY name ASC
```

- [ ] **Step 2: Add permission write helper**

Add function:

```php
function saveUserPermissions($pdo, $authUser, $targetUserId, $permissions) {
    $pdo->prepare('DELETE FROM user_mikrotik_permissions WHERE user_id = :user_id')
        ->execute([':user_id' => $targetUserId]);

    $stmt = $pdo->prepare(
        'INSERT INTO user_mikrotik_permissions (user_id, mikrotik_instance_id, can_view, can_manage)
         VALUES (:user_id, :instance_id, :can_view, :can_manage)
         ON CONFLICT (user_id, mikrotik_instance_id) DO UPDATE
         SET can_view = EXCLUDED.can_view,
             can_manage = EXCLUDED.can_manage,
             updated_at = NOW()'
    );

    foreach ($permissions as $permission) {
        $instanceId = (int) ($permission['instance_id'] ?? 0);
        if (!$instanceId || !requireInstancePermission($pdo, $authUser, $instanceId, true)) {
            continue;
        }

        $canView = boolValue($permission['can_view'] ?? false);
        $canManage = boolValue($permission['can_manage'] ?? false);
        if (!$canView && !$canManage) {
            continue;
        }

        $stmt->execute([
            ':user_id' => $targetUserId,
            ':instance_id' => $instanceId,
            ':can_view' => ($canView || $canManage) ? 'true' : 'false',
            ':can_manage' => $canManage ? 'true' : 'false',
        ]);
    }
}
```

- [ ] **Step 3: Call `saveUserPermissions()` after user create/update**

After user insert/update succeeds:

```php
saveUserPermissions($pdo, $authUser, (int) $row['id'], $payload['permissions']);
```

- [ ] **Step 4: Add permissions to user GET response**

Add a second query to fetch permissions for listed users:

```sql
SELECT user_id, mikrotik_instance_id, can_view, can_manage
FROM user_mikrotik_permissions
WHERE user_id = ANY(:user_ids)
ORDER BY user_id, mikrotik_instance_id
```

Implementation note: for PDO/PostgreSQL, build placeholders like `:user_id_0, :user_id_1` instead of binding array directly.

- [ ] **Step 5: Run syntax checks**

Run:

```bash
php -l api.php
php tests/acl_smoke.php
```

Expected:

```text
No syntax errors detected in api.php
ACL smoke passed
```

- [ ] **Step 6: Commit**

```bash
git add api.php
git commit -m "feat: manage tenant router assignments"
```

---

### Task 7: Manual Security Verification

**Files:**
- No source change unless test finds bug.

- [ ] **Step 1: Seed users and permissions**

Use DB shell or temporary SQL:

```sql
INSERT INTO tenants (name, slug) VALUES ('Tenant A', 'tenant-a') ON CONFLICT (slug) DO NOTHING;
INSERT INTO tenants (name, slug) VALUES ('Tenant B', 'tenant-b') ON CONFLICT (slug) DO NOTHING;
```

Create one `superadmin`, one `tenant_admin` for Tenant A, and one `member` for Tenant A.

- [ ] **Step 2: Login as member**

Run browser flow:

```text
/login.php -> member credentials -> dashboard
```

Expected:

```text
Instance dropdown only shows assigned MikroTik.
Settings actions show View only or no manage buttons for read-only assignment.
```

- [ ] **Step 3: Try direct API bypass**

Use session cookie from member login:

```bash
curl -i -b /tmp/member-cookie.txt "http://localhost:8080/api.php?resource=overview&instance_id=<other_tenant_instance_id>"
curl -i -b /tmp/member-cookie.txt -X DELETE "http://localhost:8080/api.php?resource=mikrotik_instances&id=<assigned_readonly_instance_id>"
```

Expected:

```text
HTTP/1.1 404
HTTP/1.1 404
```

- [ ] **Step 4: Verify tenant admin boundary**

Use tenant admin cookie:

```bash
curl -i -b /tmp/tenant-admin-cookie.txt "http://localhost:8080/api.php?resource=mikrotik_instances"
curl -i -b /tmp/tenant-admin-cookie.txt "http://localhost:8080/api.php?resource=dashboard_users"
```

Expected:

```text
Only own tenant MikroTik instances returned.
Only own tenant users returned.
```

- [ ] **Step 5: Verify superadmin boundary**

Use superadmin cookie:

```bash
curl -i -b /tmp/superadmin-cookie.txt "http://localhost:8080/api.php?resource=mikrotik_instances"
curl -i -b /tmp/superadmin-cookie.txt "http://localhost:8080/api.php?resource=dashboard_users"
```

Expected:

```text
All tenants visible.
All users visible.
```

- [ ] **Step 6: Commit verification fixes if needed**

Only if manual verification found bug:

```bash
git add api.php auth.php index.php tests/acl_smoke.php
git commit -m "fix: close tenant access gaps"
```

---

### Task 8: Update Project Docs

**Files:**
- Modify: `docs/mikrotik-analytics-plan.md`

- [ ] **Step 1: Add access-control section**

Add near `Current State`:

```markdown
## Access Control Model

- Dashboard is tenant-aware.
- `superadmin` can access every tenant, user, access log, and MikroTik instance.
- `tenant_admin` can manage users and MikroTik instances inside their tenant only.
- `member` can only view assigned MikroTik instances.
- Per-router permission lives in `user_mikrotik_permissions` with `can_view` and `can_manage`.
- API filters are source of truth. UI hiding is convenience only.
```

- [ ] **Step 2: Run docs diff**

Run:

```bash
git diff -- docs/mikrotik-analytics-plan.md
```

Expected:

```text
Access Control Model
```

- [ ] **Step 3: Commit**

```bash
git add docs/mikrotik-analytics-plan.md
git commit -m "docs: document tenant access model"
```

---

## Self-Review

- Spec coverage: tenant isolation, per-user MikroTik access, superadmin bypass, tenant admin scope, member read/manage split, API enforcement, UI controls, docs, and verification all mapped to tasks.
- Placeholder scan: no empty marker, no vague future-work item, no empty validation/error-handling steps.
- Type consistency: roles use `superadmin`, `tenant_admin`, `member`; tenant key uses `tenant_id`; permission keys use `can_view`, `can_manage`, `mikrotik_instance_id`.

## Execution Choice

Plan complete. Implementation should start with `superpowers:subagent-driven-development` or `superpowers:executing-plans`, then run tasks in order.
