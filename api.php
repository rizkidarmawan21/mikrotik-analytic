<?php

require_once __DIR__ . '/database.php';
require_once __DIR__ . '/services/MikrotikService.php';
require_once __DIR__ . '/auth.php';

header('Content-Type: application/json');

function jsonResponse($payload, $status = 200) {
    http_response_code($status);
    echo json_encode($payload);
    exit;
}

function requestJson() {
    $raw = file_get_contents('php://input');
    $data = json_decode($raw, true);
    return is_array($data) ? $data : [];
}

function boolValue($value) {
    return filter_var($value, FILTER_VALIDATE_BOOLEAN);
}

function tableExists($pdo, $table) {
    $stmt = $pdo->prepare("SELECT to_regclass('public.' || :table) IS NOT NULL");
    $stmt->execute([':table' => $table]);
    return (bool) $stmt->fetchColumn();
}

function columnExists($pdo, $table, $column) {
    $stmt = $pdo->prepare(
        'SELECT EXISTS (
            SELECT 1
            FROM information_schema.columns
            WHERE table_schema = current_schema()
              AND table_name = :table
              AND column_name = :column
        )'
    );
    $stmt->execute([
        ':table' => $table,
        ':column' => $column,
    ]);
    return (bool) $stmt->fetchColumn();
}

function instancePayload($data) {
    $tenantId = isset($data['tenant_id']) ? (int) $data['tenant_id'] : null;
    if ($tenantId === 0) {
        $tenantId = null;
    }

    return [
        'tenant_id' => $tenantId,
        'name' => trim($data['name'] ?? ''),
        'host' => trim($data['host'] ?? ''),
        'port' => (int) ($data['port'] ?? 8728),
        'username' => trim($data['username'] ?? ''),
        'password' => (string) ($data['password'] ?? ''),
        'use_ssl' => boolValue($data['use_ssl'] ?? false),
        'is_active' => boolValue($data['is_active'] ?? true),
        'is_default' => boolValue($data['is_default'] ?? false),
    ];
}

function validateInstance($instance, $isUpdate = false) {
    $errors = [];

    foreach (['name', 'host', 'username'] as $field) {
        if ($instance[$field] === '') {
            $errors[$field] = 'Required';
        }
    }

    if (!$isUpdate && $instance['password'] === '') {
        $errors['password'] = 'Required';
    }

    if ($instance['port'] < 1 || $instance['port'] > 65535) {
        $errors['port'] = 'Port tidak valid';
    }

    if (empty($instance['tenant_id'])) {
        $errors['tenant_id'] = 'Tenant wajib dipilih';
    }

    return $errors;
}

function publicInstance($row) {
    return [
        'id' => (int) $row['id'],
        'tenant_id' => isset($row['tenant_id']) ? (int) $row['tenant_id'] : null,
        'name' => $row['name'],
        'host' => $row['host'],
        'port' => (int) $row['port'],
        'username' => $row['username'],
        'use_ssl' => (bool) $row['use_ssl'],
        'is_active' => (bool) $row['is_active'],
        'is_default' => (bool) $row['is_default'],
        'last_status' => $row['last_status'],
        'last_message' => $row['last_message'],
        'last_checked_at' => $row['last_checked_at'],
    ];
}

function publicAccessLog($row) {
    return [
        'id' => (int) $row['id'],
        'username' => $row['username'],
        'event' => $row['event'],
        'method' => $row['method'],
        'path' => $row['path'],
        'ip_address' => $row['ip_address'],
        'created_at' => $row['created_at'],
    ];
}

function userPayload($data) {
    return [
        'username' => trim($data['username'] ?? ''),
        'password' => (string) ($data['password'] ?? ''),
        'role' => canonicalRole(trim($data['role'] ?? 'member')),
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

    if (($user['requires_tenant'] ?? true) && $user['role'] !== 'superadmin' && empty($user['tenant_id'])) {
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
        'permissions' => $row['permissions'] ?? [],
    ];
}

function getInstance($pdo, $id = null) {
    if ($id) {
        $stmt = $pdo->prepare('SELECT * FROM mikrotik_instances WHERE id = :id');
        $stmt->execute([':id' => $id]);
        return $stmt->fetch();
    }

    $stmt = $pdo->query(
        'SELECT * FROM mikrotik_instances
         WHERE is_active = true
         ORDER BY is_default DESC, id ASC
         LIMIT 1'
    );
    return $stmt->fetch();
}

function tenantQueryForUser($authUser) {
    if (isSuperadmin($authUser)) {
        return ['sql' => 'SELECT * FROM tenants ORDER BY is_active DESC, name ASC', 'params' => []];
    }

    return [
        'sql' => 'SELECT * FROM tenants WHERE id = :tenant_id',
        'params' => [':tenant_id' => (int) $authUser['tenant_id']],
    ];
}

function fetchTenant($pdo, $id) {
    $stmt = $pdo->prepare('SELECT * FROM tenants WHERE id = :id');
    $stmt->execute([':id' => (int) $id]);
    return $stmt->fetch();
}

function loadInstancePermissions($pdo, $userId) {
    if (!tableExists($pdo, 'user_mikrotik_permissions')) {
        return [];
    }
    $stmt = $pdo->prepare(
        'SELECT mikrotik_instance_id, can_view, can_manage
         FROM user_mikrotik_permissions
         WHERE user_id = :user_id
         ORDER BY mikrotik_instance_id'
    );
    $stmt->execute([':user_id' => (int) $userId]);
    return $stmt->fetchAll();
}

function saveUserPermissions($pdo, $authUser, $targetUserId, $permissions) {
    if (!tableExists($pdo, 'user_mikrotik_permissions')) {
        return;
    }
    if (!isSuperadmin($authUser) && !isTenantAdmin($authUser)) {
        return;
    }

    $pdo->prepare('DELETE FROM user_mikrotik_permissions WHERE user_id = :user_id')->execute([':user_id' => $targetUserId]);

    foreach ($permissions as $permission) {
        $instanceId = (int) ($permission['instance_id'] ?? 0);
        if ($instanceId <= 0) {
            continue;
        }

        if (!isSuperadmin($authUser)) {
            $stmt = $pdo->prepare('SELECT tenant_id FROM mikrotik_instances WHERE id = :id');
            $stmt->execute([':id' => $instanceId]);
            if ((int) $stmt->fetchColumn() !== (int) $authUser['tenant_id']) {
                continue;
            }
        }

        $canView = boolValue($permission['can_view'] ?? false);
        $canManage = boolValue($permission['can_manage'] ?? false);
        if (!$canView && !$canManage) {
            continue;
        }

        $stmt = $pdo->prepare(
            'INSERT INTO user_mikrotik_permissions (user_id, mikrotik_instance_id, can_view, can_manage)
             VALUES (:user_id, :instance_id, :can_view, :can_manage)
             ON CONFLICT (user_id, mikrotik_instance_id) DO UPDATE
             SET can_view = EXCLUDED.can_view,
                 can_manage = EXCLUDED.can_manage,
                 updated_at = NOW()'
        );
        $stmt->execute([
            ':user_id' => $targetUserId,
            ':instance_id' => $instanceId,
            ':can_view' => ($canView || $canManage) ? 'true' : 'false',
            ':can_manage' => $canManage ? 'true' : 'false',
        ]);
    }
}

function setDefault($pdo, $id) {
    $pdo->beginTransaction();
    $current = getInstance($pdo, $id);
    $stmt = $pdo->prepare('UPDATE mikrotik_instances SET is_default = false WHERE tenant_id = :tenant_id');
    $stmt->execute([':tenant_id' => (int) $current['tenant_id']]);
    $stmt = $pdo->prepare('UPDATE mikrotik_instances SET is_default = true, updated_at = NOW() WHERE id = :id');
    $stmt->execute([':id' => $id]);
    $pdo->commit();
}

function cacheGet($pdo, $key) {
    $stmt = $pdo->prepare(
        'SELECT payload
         FROM api_cache
         WHERE cache_key = :cache_key
           AND expires_at > NOW()'
    );
    $stmt->execute([':cache_key' => $key]);
    $payload = $stmt->fetchColumn();

    return $payload ? json_decode($payload, true) : null;
}

function cacheGetRecent($pdo, $key, $seconds) {
    $stmt = $pdo->prepare(
        'SELECT payload
         FROM api_cache
         WHERE cache_key = :cache_key
           AND created_at > NOW() - (:seconds * INTERVAL \'1 second\')'
    );
    $stmt->execute([
        ':cache_key' => $key,
        ':seconds' => $seconds,
    ]);
    $payload = $stmt->fetchColumn();

    return $payload ? json_decode($payload, true) : null;
}

function cacheSet($pdo, $key, $payload, $ttlSeconds) {
    $stmt = $pdo->prepare(
        'INSERT INTO api_cache (cache_key, payload, expires_at)
         VALUES (:cache_key, :payload, NOW() + (:ttl_seconds * INTERVAL \'1 second\'))
         ON CONFLICT (cache_key) DO UPDATE
         SET payload = EXCLUDED.payload,
             expires_at = EXCLUDED.expires_at,
             created_at = NOW()'
    );
    $stmt->execute([
        ':cache_key' => $key,
        ':payload' => json_encode($payload),
        ':ttl_seconds' => $ttlSeconds,
    ]);
}

try {
    $pdo = db();
    $authUser = hydrateAuthUser(requireLogin(true));
    $resource = $_GET['resource'] ?? 'pppoe';
    $method = $_SERVER['REQUEST_METHOD'];
    logAccess('api_access', [
        'resource' => $resource,
        'method' => $method,
        'instance_id' => $_GET['instance_id'] ?? null,
    ], $authUser);

    if ($resource === 'mikrotik_instances') {
        if ($method === 'GET') {
            $query = visibleInstanceSql($authUser);
            $stmt = $pdo->prepare($query['sql']);
            $stmt->execute($query['params']);
            $rows = $stmt->fetchAll();
            jsonResponse(['data' => array_map('publicInstance', $rows)]);
        }

        if ($method === 'POST') {
            if (!isSuperadmin($authUser) && !isTenantAdmin($authUser)) {
                jsonResponse(['message' => 'Forbidden'], 403);
            }
            $payload = instancePayload(requestJson());
            if (!isSuperadmin($authUser)) {
                $payload['tenant_id'] = (int) $authUser['tenant_id'];
            } elseif (empty($payload['tenant_id']) && !empty($authUser['tenant_id'])) {
                $payload['tenant_id'] = (int) $authUser['tenant_id'];
            }
            $errors = validateInstance($payload);
            if ($errors) {
                jsonResponse(['message' => 'Validasi gagal', 'errors' => $errors], 422);
            }

            if (empty($payload['tenant_id'])) {
                jsonResponse(['message' => 'Tenant wajib dipilih'], 422);
            }

            $pdo->beginTransaction();
            if ($payload['is_default']) {
                $pdo->exec('UPDATE mikrotik_instances SET is_default = false');
            }

            $stmt = $pdo->prepare(
                'INSERT INTO mikrotik_instances (tenant_id, name, host, port, username, password, use_ssl, is_active, is_default)
                 VALUES (:tenant_id, :name, :host, :port, :username, :password, :use_ssl, :is_active, :is_default)
                 RETURNING *'
            );
            $stmt->execute([
                ':tenant_id' => $payload['tenant_id'],
                ':name' => $payload['name'],
                ':host' => $payload['host'],
                ':port' => $payload['port'],
                ':username' => $payload['username'],
                ':password' => $payload['password'],
                ':use_ssl' => $payload['use_ssl'] ? 'true' : 'false',
                ':is_active' => $payload['is_active'] ? 'true' : 'false',
                ':is_default' => $payload['is_default'] ? 'true' : 'false',
            ]);
            $row = $stmt->fetch();
            $pdo->commit();

            logAccess('mikrotik_instance_created', ['instance_id' => $row['id'], 'name' => $row['name']], $authUser);
            jsonResponse(['data' => publicInstance($row)], 201);
        }

        if ($method === 'PUT') {
            $id = (int) ($_GET['id'] ?? 0);
            $existing = getInstance($pdo, $id);
            if (!$existing) {
                jsonResponse(['message' => 'MikroTik config tidak ditemukan'], 404);
            }
            requireManageInstance($authUser, $existing);

            $data = requestJson();
            $payload = instancePayload($data);
            $payload['tenant_id'] = isSuperadmin($authUser)
                ? (int) ($payload['tenant_id'] ?: $existing['tenant_id'])
                : (int) $existing['tenant_id'];
            if ($payload['password'] === '') {
                $payload['password'] = $existing['password'];
            }

            $errors = validateInstance($payload, true);
            if ($errors) {
                jsonResponse(['message' => 'Validasi gagal', 'errors' => $errors], 422);
            }

            $pdo->beginTransaction();
            if ($payload['is_default']) {
                $pdo->exec('UPDATE mikrotik_instances SET is_default = false');
            }

            $stmt = $pdo->prepare(
                'UPDATE mikrotik_instances
                 SET tenant_id = :tenant_id, name = :name, host = :host, port = :port, username = :username, password = :password,
                     use_ssl = :use_ssl, is_active = :is_active, is_default = :is_default, updated_at = NOW()
                 WHERE id = :id
                 RETURNING *'
            );
            $stmt->execute([
                ':id' => $id,
                ':tenant_id' => $payload['tenant_id'],
                ':name' => $payload['name'],
                ':host' => $payload['host'],
                ':port' => $payload['port'],
                ':username' => $payload['username'],
                ':password' => $payload['password'],
                ':use_ssl' => $payload['use_ssl'] ? 'true' : 'false',
                ':is_active' => $payload['is_active'] ? 'true' : 'false',
                ':is_default' => $payload['is_default'] ? 'true' : 'false',
            ]);
            $row = $stmt->fetch();
            $pdo->commit();

            logAccess('mikrotik_instance_updated', ['instance_id' => $row['id'], 'name' => $row['name']], $authUser);
            jsonResponse(['data' => publicInstance($row)]);
        }

        if ($method === 'DELETE') {
            $id = (int) ($_GET['id'] ?? 0);
            $existing = getInstance($pdo, $id);
            if (!$existing) {
                jsonResponse(['message' => 'MikroTik config tidak ditemukan'], 404);
            }
            requireManageInstance($authUser, $existing);
            $stmt = $pdo->prepare('DELETE FROM mikrotik_instances WHERE id = :id');
            $stmt->execute([':id' => $id]);
            logAccess('mikrotik_instance_deleted', ['instance_id' => $id], $authUser);
            jsonResponse(['message' => 'MikroTik config dihapus']);
        }
    }

    if ($resource === 'access_logs') {
        requireAdmin($authUser, true);

        if ($method !== 'GET') {
            jsonResponse(['message' => 'Method tidak didukung'], 405);
        }

        $stmt = $pdo->query(
            'SELECT id, username, event, method, path, ip_address, created_at
             FROM user_access_logs
             ORDER BY id DESC
             LIMIT 100'
        );
        jsonResponse(['data' => array_map('publicAccessLog', $stmt->fetchAll())]);
    }

    if ($resource === 'tenants') {
        if (!isSuperadmin($authUser)) {
            jsonResponse(['message' => 'Forbidden'], 403);
        }

        if (!tableExists($pdo, 'tenants')) {
            if ($method === 'GET') {
                jsonResponse(['data' => []]);
            }

            jsonResponse(['message' => 'Database belum siap'], 500);
        }

        if ($method === 'GET') {
            $stmt = $pdo->query('SELECT * FROM tenants ORDER BY is_active DESC, name ASC');
            jsonResponse(['data' => $stmt->fetchAll()]);
        }

        if ($method === 'POST') {
            $payload = requestJson();
            $name = trim($payload['name'] ?? '');
            $slug = trim($payload['slug'] ?? '');
            if ($name === '' || $slug === '') {
                jsonResponse(['message' => 'Validasi gagal', 'errors' => ['name' => 'Required', 'slug' => 'Required']], 422);
            }

            $stmt = $pdo->prepare(
                'INSERT INTO tenants (name, slug, is_active)
                 VALUES (:name, :slug, :is_active)
                 RETURNING *'
            );
            $stmt->execute([
                ':name' => $name,
                ':slug' => $slug,
                ':is_active' => boolValue($payload['is_active'] ?? true) ? 'true' : 'false',
            ]);
            $tenant = $stmt->fetch();

            $adminUsername = trim($payload['admin_username'] ?? '');
            $adminPassword = (string) ($payload['admin_password'] ?? '');
            if ($adminUsername !== '' && $adminPassword !== '') {
                $userStmt = $pdo->prepare(
                    'INSERT INTO dashboard_users (username, password_hash, role, tenant_id, is_active)
                     VALUES (:username, :password_hash, :role, :tenant_id, true)'
                );
                $userStmt->execute([
                    ':username' => $adminUsername,
                    ':password_hash' => password_hash($adminPassword, PASSWORD_DEFAULT),
                    ':role' => 'tenant_admin',
                    ':tenant_id' => $tenant['id'],
                ]);
            }

            jsonResponse(['data' => $tenant], 201);
        }

        if ($method === 'PUT') {
            $id = (int) ($_GET['id'] ?? 0);
            $payload = requestJson();
            $name = trim($payload['name'] ?? '');
            $slug = trim($payload['slug'] ?? '');
            if ($id <= 0 || $name === '' || $slug === '') {
                jsonResponse(['message' => 'Validasi gagal'], 422);
            }

            $stmt = $pdo->prepare(
                'UPDATE tenants
                 SET name = :name, slug = :slug, is_active = :is_active, updated_at = NOW()
                 WHERE id = :id
                 RETURNING *'
            );
            $stmt->execute([
                ':id' => $id,
                ':name' => $name,
                ':slug' => $slug,
                ':is_active' => boolValue($payload['is_active'] ?? true) ? 'true' : 'false',
            ]);
            jsonResponse(['data' => $stmt->fetch()]);
        }

        if ($method === 'DELETE') {
            $id = (int) ($_GET['id'] ?? 0);
            $stmt = $pdo->prepare('DELETE FROM tenants WHERE id = :id');
            $stmt->execute([':id' => $id]);
            jsonResponse(['message' => 'Tenant dihapus']);
        }

        jsonResponse(['message' => 'Method tidak didukung'], 405);
    }

    if ($resource === 'dashboard_users') {
        if (!in_array($authUser['role'] ?? 'member', ['superadmin', 'tenant_admin'], true)) {
            jsonResponse(['message' => 'Forbidden'], 403);
        }

        if ($method === 'GET') {
            $hasTenants = tableExists($pdo, 'tenants') && columnExists($pdo, 'dashboard_users', 'tenant_id');
            $sql = $hasTenants
                ? 'SELECT u.id, u.username, u.role, u.tenant_id, t.name AS tenant_name, u.is_active, u.last_login_at, u.created_at, u.updated_at
                   FROM dashboard_users u
                   LEFT JOIN tenants t ON t.id = u.tenant_id'
                : 'SELECT id, username, role, is_active, last_login_at, created_at, updated_at
                   FROM dashboard_users';
            $params = [];
            if (!isSuperadmin($authUser)) {
                $sql .= ' WHERE u.tenant_id = :tenant_id';
                $params[':tenant_id'] = (int) $authUser['tenant_id'];
            }
            $sql .= $hasTenants ? ' ORDER BY u.id ASC' : ' ORDER BY id ASC';
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            $rows = $stmt->fetchAll();
            foreach ($rows as &$row) {
                $row['permissions'] = loadInstancePermissions($pdo, (int) $row['id']);
            }
            unset($row);
            jsonResponse(['data' => array_map('publicDashboardUser', $rows)]);
        }

        if ($method === 'POST') {
            $payload = userPayload(requestJson());
            $hasTenants = tableExists($pdo, 'tenants') && columnExists($pdo, 'dashboard_users', 'tenant_id');
            if (!isSuperadmin($authUser)) {
                $payload['tenant_id'] = (int) $authUser['tenant_id'];
            }
            $payload['requires_tenant'] = $hasTenants;
            $errors = validateUserPayload($payload);
            if ($errors) {
                jsonResponse(['message' => 'Validasi gagal', 'errors' => $errors], 422);
            }

            try {
                if ($hasTenants) {
                    $stmt = $pdo->prepare(
                        'INSERT INTO dashboard_users (username, password_hash, role, tenant_id, is_active)
                         VALUES (:username, :password_hash, :role, :tenant_id, :is_active)
                         RETURNING id, username, role, tenant_id, is_active, last_login_at, created_at, updated_at'
                    );
                    $stmt->execute([
                        ':username' => $payload['username'],
                        ':password_hash' => password_hash($payload['password'], PASSWORD_DEFAULT),
                        ':role' => $payload['role'] === 'superadmin' ? 'tenant_admin' : $payload['role'],
                        ':tenant_id' => $payload['tenant_id'] ?? null,
                        ':is_active' => $payload['is_active'] ? 'true' : 'false',
                    ]);
                } else {
                    $stmt = $pdo->prepare(
                        'INSERT INTO dashboard_users (username, password_hash, role, is_active)
                         VALUES (:username, :password_hash, :role, :is_active)
                         RETURNING id, username, role, is_active, last_login_at, created_at, updated_at'
                    );
                    $stmt->execute([
                        ':username' => $payload['username'],
                        ':password_hash' => password_hash($payload['password'], PASSWORD_DEFAULT),
                        ':role' => $payload['role'] === 'superadmin' ? 'tenant_admin' : 'member',
                        ':is_active' => $payload['is_active'] ? 'true' : 'false',
                    ]);
                }
            } catch (PDOException $error) {
                if ($error->getCode() === '23505') {
                    jsonResponse(['message' => 'Username sudah dipakai'], 409);
                }
                throw $error;
            }

            $row = $stmt->fetch();
            saveUserPermissions($pdo, $authUser, (int) $row['id'], $payload['permissions']);
            logAccess('dashboard_user_created', ['target_user_id' => $row['id'], 'target_username' => $row['username']], $authUser);
            jsonResponse(['data' => publicDashboardUser($row)], 201);
        }

        if ($method === 'PUT') {
            $id = (int) ($_GET['id'] ?? 0);
            $stmt = $pdo->prepare('SELECT * FROM dashboard_users WHERE id = :id');
            $stmt->execute([':id' => $id]);
            $existing = $stmt->fetch();
            if (!$existing) {
                jsonResponse(['message' => 'User tidak ditemukan'], 404);
            }
            $hasTenantColumn = columnExists($pdo, 'dashboard_users', 'tenant_id');
            if ($hasTenantColumn && !isSuperadmin($authUser) && (int) $existing['tenant_id'] !== (int) $authUser['tenant_id']) {
                jsonResponse(['message' => 'Not found'], 404);
            }

            $payload = userPayload(requestJson());
            $payload['requires_tenant'] = $hasTenantColumn;
            if ($id === (int) $authUser['id'] && !$payload['is_active']) {
                jsonResponse(['message' => 'Tidak bisa nonaktifkan user yang sedang login'], 422);
            }
            if ($id === (int) $authUser['id'] && $payload['role'] !== 'superadmin') {
                jsonResponse(['message' => 'Tidak bisa turunkan role user yang sedang login'], 422);
            }

            $errors = validateUserPayload($payload, true);
            if ($errors) {
                jsonResponse(['message' => 'Validasi gagal', 'errors' => $errors], 422);
            }

            $passwordHash = $existing['password_hash'];
            if ($payload['password'] !== '') {
                $passwordHash = password_hash($payload['password'], PASSWORD_DEFAULT);
            }

            try {
                if ($hasTenantColumn) {
                    $stmt = $pdo->prepare(
                        'UPDATE dashboard_users
                         SET username = :username, password_hash = :password_hash, role = :role, tenant_id = :tenant_id, is_active = :is_active, updated_at = NOW()
                         WHERE id = :id
                         RETURNING id, username, role, tenant_id, is_active, last_login_at, created_at, updated_at'
                    );
                    $stmt->execute([
                        ':id' => $id,
                        ':username' => $payload['username'],
                        ':password_hash' => $passwordHash,
                        ':role' => $payload['role'],
                        ':tenant_id' => isSuperadmin($authUser) ? ($payload['tenant_id'] ?? (int) $existing['tenant_id']) : (int) $authUser['tenant_id'],
                        ':is_active' => $payload['is_active'] ? 'true' : 'false',
                    ]);
                } else {
                    $stmt = $pdo->prepare(
                        'UPDATE dashboard_users
                         SET username = :username, password_hash = :password_hash, role = :role, is_active = :is_active, updated_at = NOW()
                         WHERE id = :id
                         RETURNING id, username, role, is_active, last_login_at, created_at, updated_at'
                    );
                    $stmt->execute([
                        ':id' => $id,
                        ':username' => $payload['username'],
                        ':password_hash' => $passwordHash,
                        ':role' => $payload['role'] === 'superadmin' ? 'tenant_admin' : 'member',
                        ':is_active' => $payload['is_active'] ? 'true' : 'false',
                    ]);
                }
            } catch (PDOException $error) {
                if ($error->getCode() === '23505') {
                    jsonResponse(['message' => 'Username sudah dipakai'], 409);
                }
                throw $error;
            }

            $row = $stmt->fetch();
            saveUserPermissions($pdo, $authUser, $id, $payload['permissions']);
            if ($id === (int) $authUser['id']) {
                $_SESSION['username'] = $row['username'];
                $_SESSION['role'] = $row['role'];
                $_SESSION['tenant_id'] = $row['tenant_id'] ?? null;
            }
            logAccess('dashboard_user_updated', ['target_user_id' => $row['id'], 'target_username' => $row['username']], $authUser);
            jsonResponse(['data' => publicDashboardUser($row)]);
        }

        if ($method === 'DELETE') {
            $id = (int) ($_GET['id'] ?? 0);
            if ($id === (int) $authUser['id']) {
                jsonResponse(['message' => 'Tidak bisa hapus user yang sedang login'], 422);
            }

            if (columnExists($pdo, 'dashboard_users', 'tenant_id')) {
                $stmt = $pdo->prepare('SELECT tenant_id FROM dashboard_users WHERE id = :id');
                $stmt->execute([':id' => $id]);
                $tenantId = $stmt->fetchColumn();
                if (!$tenantId || (!isSuperadmin($authUser) && (int) $tenantId !== (int) $authUser['tenant_id'])) {
                    jsonResponse(['message' => 'Not found'], 404);
                }
            }

            $stmt = $pdo->prepare('DELETE FROM dashboard_users WHERE id = :id');
            $stmt->execute([':id' => $id]);
            logAccess('dashboard_user_deleted', ['target_user_id' => $id], $authUser);
            jsonResponse(['message' => 'User dihapus']);
        }
    }

    if ($resource === 'set_default') {
        $id = (int) ($_GET['id'] ?? 0);
        $instance = getInstance($pdo, $id);
        if (!$instance) {
            jsonResponse(['message' => 'MikroTik config tidak ditemukan'], 404);
        }

        requireManageInstance($authUser, $instance);

        setDefault($pdo, $id);
        logAccess('mikrotik_instance_set_default', ['instance_id' => $id], $authUser);
        jsonResponse(['message' => 'Default MikroTik diperbarui']);
    }

    if ($resource === 'test_connection') {
        $id = (int) ($_GET['id'] ?? 0);
        $instance = getInstance($pdo, $id);
        if (!$instance) {
            jsonResponse(['message' => 'MikroTik config tidak ditemukan'], 404);
        }

        requireViewInstance($authUser, $instance);

        $result = MikrotikService::testConnection($instance);
        $stmt = $pdo->prepare(
            'UPDATE mikrotik_instances
             SET last_status = :status, last_message = :message, last_checked_at = NOW(), updated_at = NOW()
             WHERE id = :id'
        );
        $stmt->execute([
            ':id' => $id,
            ':status' => $result['connected'] ? 'connected' : 'failed',
            ':message' => $result['message'],
        ]);

        logAccess('mikrotik_test_connection', [
            'instance_id' => $id,
            'connected' => $result['connected'],
        ], $authUser);
        jsonResponse($result);
    }

    if ($resource === 'overview') {
        $id = isset($_GET['instance_id']) ? (int) $_GET['instance_id'] : null;
        $instance = getInstance($pdo, $id);
        if (!$instance) {
            jsonResponse([
                'connected' => false,
                'message' => 'Tambahkan config MikroTik dulu.',
            ]);
        }

        requireViewInstance($authUser, $instance);

        $force = boolValue($_GET['force'] ?? false);
        $cacheTtl = 10;
        $cacheKey = 'overview:' . $instance['id'];
        $minRefreshSeconds = 5;

        if ($force) {
            $recent = cacheGetRecent($pdo, $cacheKey, $minRefreshSeconds);
            if ($recent) {
                $recent['cached'] = true;
                $recent['rate_limited'] = true;
                $recent['cache_ttl_seconds'] = $cacheTtl;
                jsonResponse($recent);
            }
        }

        if (!$force) {
            $cached = cacheGet($pdo, $cacheKey);
            if ($cached) {
                $cached['cached'] = true;
                $cached['cache_ttl_seconds'] = $cacheTtl;
                jsonResponse($cached);
            }
        }

        $result = MikrotikService::getOverview($instance);
        $result['instance'] = publicInstance($instance);
        $result['cached'] = false;
        $result['cache_ttl_seconds'] = $cacheTtl;
        cacheSet($pdo, $cacheKey, $result, $cacheTtl);
        jsonResponse($result);
    }

    if ($resource === 'pppoe') {
        $id = isset($_GET['instance_id']) ? (int) $_GET['instance_id'] : null;
        $instance = getInstance($pdo, $id);
        if (!$instance) {
            jsonResponse([
                'connected' => false,
                'message' => 'Tambahkan config MikroTik dulu.',
                'total_secrets' => 0,
                'total_active' => 0,
                'filtered_active' => 0,
                'page' => 1,
                'per_page' => 10,
                'total_pages' => 0,
                'pppoe_active' => [],
            ]);
        }

        requireViewInstance($authUser, $instance);

        $search = $_GET['search'] ?? '';
        $page = $_GET['page'] ?? 1;
        $force = boolValue($_GET['force'] ?? false);
        $cacheTtl = 10;
        $cacheKey = 'pppoe:' . $instance['id'] . ':' . sha1(strtolower(trim($search)) . ':page=' . (int) $page);
        $minRefreshSeconds = 10;

        if ($force) {
            $recent = cacheGetRecent($pdo, $cacheKey, $minRefreshSeconds);
            if ($recent) {
                $recent['cached'] = true;
                $recent['rate_limited'] = true;
                $recent['cache_ttl_seconds'] = $cacheTtl;
                jsonResponse($recent);
            }
        }

        if (!$force) {
            $cached = cacheGet($pdo, $cacheKey);
            if ($cached) {
                $cached['cached'] = true;
                $cached['cache_ttl_seconds'] = $cacheTtl;
                jsonResponse($cached);
            }
        }

        $result = MikrotikService::getPppoe($instance, [
            'search' => $search,
            'page' => $page,
            'per_page' => $_GET['per_page'] ?? 10,
        ]);
        $result['instance'] = publicInstance($instance);
        $result['cached'] = false;
        $result['cache_ttl_seconds'] = $cacheTtl;
        cacheSet($pdo, $cacheKey, $result, $cacheTtl);
        jsonResponse($result);
    }

    jsonResponse(['message' => 'Resource tidak dikenal'], 404);
} catch (Throwable $error) {
    error_log('api error: ' . $error->getMessage());
    jsonResponse([
        'message' => 'Database/API error',
        'error' => $error->getMessage(),
    ], 500);
}
