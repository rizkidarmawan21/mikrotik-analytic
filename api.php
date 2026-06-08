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

function instancePayload($data) {
    return [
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

    return $errors;
}

function publicInstance($row) {
    return [
        'id' => (int) $row['id'],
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
        'role' => trim($data['role'] ?? 'member'),
        'is_active' => boolValue($data['is_active'] ?? true),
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

    if (!in_array($user['role'], ['admin', 'member'], true)) {
        $errors['role'] = 'Role tidak valid';
    }

    return $errors;
}

function publicDashboardUser($row) {
    return [
        'id' => (int) $row['id'],
        'username' => $row['username'],
        'role' => $row['role'],
        'is_active' => (bool) $row['is_active'],
        'last_login_at' => $row['last_login_at'],
        'created_at' => $row['created_at'],
        'updated_at' => $row['updated_at'],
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

function setDefault($pdo, $id) {
    $pdo->beginTransaction();
    $pdo->exec('UPDATE mikrotik_instances SET is_default = false');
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
    $authUser = requireLogin(true);
    $resource = $_GET['resource'] ?? 'pppoe';
    $method = $_SERVER['REQUEST_METHOD'];
    logAccess('api_access', [
        'resource' => $resource,
        'method' => $method,
        'instance_id' => $_GET['instance_id'] ?? null,
    ], $authUser);

    if ($resource === 'mikrotik_instances') {
        if ($method === 'GET') {
            $rows = $pdo->query('SELECT * FROM mikrotik_instances ORDER BY is_default DESC, id ASC')->fetchAll();
            jsonResponse(['data' => array_map('publicInstance', $rows)]);
        }

        if ($method === 'POST') {
            $payload = instancePayload(requestJson());
            $errors = validateInstance($payload);
            if ($errors) {
                jsonResponse(['message' => 'Validasi gagal', 'errors' => $errors], 422);
            }

            $pdo->beginTransaction();
            if ($payload['is_default']) {
                $pdo->exec('UPDATE mikrotik_instances SET is_default = false');
            }

            $stmt = $pdo->prepare(
                'INSERT INTO mikrotik_instances (name, host, port, username, password, use_ssl, is_active, is_default)
                 VALUES (:name, :host, :port, :username, :password, :use_ssl, :is_active, :is_default)
                 RETURNING *'
            );
            $stmt->execute([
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

            $data = requestJson();
            $payload = instancePayload($data);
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
                 SET name = :name, host = :host, port = :port, username = :username, password = :password,
                     use_ssl = :use_ssl, is_active = :is_active, is_default = :is_default, updated_at = NOW()
                 WHERE id = :id
                 RETURNING *'
            );
            $stmt->execute([
                ':id' => $id,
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

    if ($resource === 'dashboard_users') {
        requireAdmin($authUser, true);

        if ($method === 'GET') {
            $rows = $pdo->query(
                'SELECT id, username, role, is_active, last_login_at, created_at, updated_at
                 FROM dashboard_users
                 ORDER BY id ASC'
            )->fetchAll();
            jsonResponse(['data' => array_map('publicDashboardUser', $rows)]);
        }

        if ($method === 'POST') {
            $payload = userPayload(requestJson());
            $errors = validateUserPayload($payload);
            if ($errors) {
                jsonResponse(['message' => 'Validasi gagal', 'errors' => $errors], 422);
            }

            try {
                $stmt = $pdo->prepare(
                    'INSERT INTO dashboard_users (username, password_hash, role, is_active)
                     VALUES (:username, :password_hash, :role, :is_active)
                     RETURNING id, username, role, is_active, last_login_at, created_at, updated_at'
                );
                $stmt->execute([
                    ':username' => $payload['username'],
                    ':password_hash' => password_hash($payload['password'], PASSWORD_DEFAULT),
                    ':role' => $payload['role'],
                    ':is_active' => $payload['is_active'] ? 'true' : 'false',
                ]);
            } catch (PDOException $error) {
                if ($error->getCode() === '23505') {
                    jsonResponse(['message' => 'Username sudah dipakai'], 409);
                }
                throw $error;
            }

            $row = $stmt->fetch();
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

            $payload = userPayload(requestJson());
            if ($id === (int) $authUser['id'] && !$payload['is_active']) {
                jsonResponse(['message' => 'Tidak bisa nonaktifkan user yang sedang login'], 422);
            }
            if ($id === (int) $authUser['id'] && $payload['role'] !== 'admin') {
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
                    ':role' => $payload['role'],
                    ':is_active' => $payload['is_active'] ? 'true' : 'false',
                ]);
            } catch (PDOException $error) {
                if ($error->getCode() === '23505') {
                    jsonResponse(['message' => 'Username sudah dipakai'], 409);
                }
                throw $error;
            }

            $row = $stmt->fetch();
            if ($id === (int) $authUser['id']) {
                $_SESSION['username'] = $row['username'];
                $_SESSION['role'] = $row['role'];
            }
            logAccess('dashboard_user_updated', ['target_user_id' => $row['id'], 'target_username' => $row['username']], $authUser);
            jsonResponse(['data' => publicDashboardUser($row)]);
        }

        if ($method === 'DELETE') {
            $id = (int) ($_GET['id'] ?? 0);
            if ($id === (int) $authUser['id']) {
                jsonResponse(['message' => 'Tidak bisa hapus user yang sedang login'], 422);
            }

            $stmt = $pdo->prepare('DELETE FROM dashboard_users WHERE id = :id');
            $stmt->execute([':id' => $id]);
            logAccess('dashboard_user_deleted', ['target_user_id' => $id], $authUser);
            jsonResponse(['message' => 'User dihapus']);
        }
    }

    if ($resource === 'set_default') {
        $id = (int) ($_GET['id'] ?? 0);
        if (!getInstance($pdo, $id)) {
            jsonResponse(['message' => 'MikroTik config tidak ditemukan'], 404);
        }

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

    if ($resource === 'charts') {
        $id = isset($_GET['instance_id']) ? (int) $_GET['instance_id'] : null;
        $instance = getInstance($pdo, $id);
        if (!$instance) {
            jsonResponse([
                'connected' => false,
                'message' => 'Tambahkan config MikroTik dulu.',
                'sampled_at' => date('c'),
                'health' => [
                    'cpu_load' => 0,
                    'memory_used_percent' => 0,
                    'disk_used_percent' => 0,
                ],
                'pppoe_status' => [
                    'online' => 0,
                    'offline' => 0,
                    'total' => 0,
                ],
                'interfaces' => [],
            ]);
        }

        $force = boolValue($_GET['force'] ?? false);
        $cacheTtl = 5;
        $cacheKey = 'charts:' . $instance['id'];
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

        $result = MikrotikService::getCharts($instance);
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
    jsonResponse([
        'message' => 'Database/API error',
        'error' => $error->getMessage(),
    ], 500);
}
