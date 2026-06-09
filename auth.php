<?php

require_once __DIR__ . '/database.php';

function sessionLifetimeSeconds() {
    $lifetime = (int) envValue('DASHBOARD_SESSION_LIFETIME_SECONDS', 259200);
    return max(0, $lifetime);
}

function startSecureSession() {
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    $lifetime = sessionLifetimeSeconds();
    ini_set('session.gc_maxlifetime', (string) $lifetime);

    session_set_cookie_params([
        'lifetime' => $lifetime,
        'path' => '/',
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

function currentUser() {
    startSecureSession();
    if (empty($_SESSION['user_id'])) {
        return null;
    }

    return [
        'id' => (int) $_SESSION['user_id'],
        'username' => $_SESSION['username'] ?? '',
        'role' => canonicalRole($_SESSION['role'] ?? 'member'),
        'tenant_id' => isset($_SESSION['tenant_id']) ? (int) $_SESSION['tenant_id'] : null,
    ];
}

function canonicalRole($role) {
    if ($role === 'admin') {
        return 'tenant_admin';
    }

    if (in_array($role, ['superadmin', 'tenant_admin', 'member'], true)) {
        return $role;
    }

    return 'member';
}

function isSuperadmin($user) {
    return canonicalRole($user['role'] ?? 'member') === 'superadmin';
}

function isTenantAdmin($user) {
    return canonicalRole($user['role'] ?? 'member') === 'tenant_admin';
}

function userTenantId($user) {
    return isset($user['tenant_id']) ? (int) $user['tenant_id'] : null;
}

function hydrateAuthUser($user) {
    if (empty($user['id'])) {
        return $user;
    }

    try {
        $pdo = db();
        $stmt = $pdo->prepare('SELECT id, username, role, tenant_id FROM dashboard_users WHERE id = :id');
        $stmt->execute([':id' => (int) $user['id']]);
        $row = $stmt->fetch();
        if (!$row) {
            return $user;
        }

        return [
            'id' => (int) $row['id'],
            'username' => $row['username'],
            'role' => canonicalRole($row['role'] ?? 'member'),
            'tenant_id' => isset($row['tenant_id']) ? (int) $row['tenant_id'] : null,
        ];
    } catch (Throwable $error) {
        return $user;
    }
}

function visibleInstanceSql($user) {
    if (isSuperadmin($user)) {
        return ['sql' => 'SELECT * FROM mikrotik_instances ORDER BY is_default DESC, id ASC', 'params' => []];
    }

    if (isTenantAdmin($user)) {
        return [
            'sql' => 'SELECT * FROM mikrotik_instances WHERE tenant_id = :tenant_id ORDER BY is_default DESC, id ASC',
            'params' => [':tenant_id' => userTenantId($user)],
        ];
    }

    return [
        'sql' => 'SELECT mi.*
                FROM mikrotik_instances mi
                JOIN user_mikrotik_permissions ump
                    ON ump.mikrotik_instance_id = mi.id AND ump.user_id = :user_id
                WHERE mi.tenant_id = :tenant_id
                  AND (ump.can_view = true OR ump.can_manage = true)
                ORDER BY mi.is_default DESC, mi.id ASC',
        'params' => [
            ':user_id' => (int) $user['id'],
            ':tenant_id' => userTenantId($user),
        ],
    ];
}

function requireTenantAccess($user, $tenantId, $json = true) {
    if (isSuperadmin($user) || (int) userTenantId($user) === (int) $tenantId) {
        return;
    }

    logAccess('forbidden', ['json' => $json, 'required_tenant_id' => $tenantId], $user);
    if ($json) {
        http_response_code(404);
        header('Content-Type: application/json');
        echo json_encode(['message' => 'Not found']);
        exit;
    }

    http_response_code(404);
    echo 'Not found';
    exit;
}

function requireManageInstance($user, $instance, $json = true) {
    if (isSuperadmin($user)) {
        return;
    }

    if ((int) userTenantId($user) !== (int) $instance['tenant_id']) {
        requireTenantAccess($user, $instance['tenant_id'], $json);
    }

    if (isTenantAdmin($user)) {
        return;
    }

    $pdo = db();
    $stmt = $pdo->prepare(
        'SELECT can_manage
         FROM user_mikrotik_permissions
         WHERE user_id = :user_id AND mikrotik_instance_id = :instance_id'
    );
    $stmt->execute([
        ':user_id' => (int) $user['id'],
        ':instance_id' => (int) $instance['id'],
    ]);

    if (filter_var($stmt->fetchColumn(), FILTER_VALIDATE_BOOLEAN)) {
        return;
    }

    logAccess('forbidden', ['json' => $json, 'instance_id' => $instance['id'], 'required_permission' => 'manage'], $user);
    if ($json) {
        http_response_code(404);
        header('Content-Type: application/json');
        echo json_encode(['message' => 'Not found']);
        exit;
    }

    http_response_code(404);
    echo 'Not found';
    exit;
}

function requireViewInstance($user, $instance, $json = true) {
    if (isSuperadmin($user) || (isTenantAdmin($user) && (int) userTenantId($user) === (int) $instance['tenant_id'])) {
        return;
    }

    $pdo = db();
    $stmt = $pdo->prepare(
        'SELECT can_view, can_manage
         FROM user_mikrotik_permissions
         WHERE user_id = :user_id AND mikrotik_instance_id = :instance_id'
    );
    $stmt->execute([
        ':user_id' => (int) $user['id'],
        ':instance_id' => (int) $instance['id'],
    ]);

    $row = $stmt->fetch();
    if ($row && (filter_var($row['can_view'], FILTER_VALIDATE_BOOLEAN) || filter_var($row['can_manage'], FILTER_VALIDATE_BOOLEAN))) {
        return;
    }

    logAccess('forbidden', ['json' => $json, 'instance_id' => $instance['id'], 'required_permission' => 'view'], $user);
    if ($json) {
        http_response_code(404);
        header('Content-Type: application/json');
        echo json_encode(['message' => 'Not found']);
        exit;
    }

    http_response_code(404);
    echo 'Not found';
    exit;
}

function clientIp() {
    return $_SERVER['REMOTE_ADDR'] ?? '';
}

function accessPath() {
    $uri = $_SERVER['REQUEST_URI'] ?? '';
    return substr($uri, 0, 500);
}

function logAccess($event, $metadata = [], $user = null) {
    try {
        $pdo = db();
        $user = $user ?: currentUser();
        $stmt = $pdo->prepare(
            'INSERT INTO user_access_logs (user_id, username, event, method, path, ip_address, user_agent, metadata)
             VALUES (:user_id, :username, :event, :method, :path, :ip_address, :user_agent, :metadata)'
        );
        $stmt->execute([
            ':user_id' => $user['id'] ?? null,
            ':username' => $user['username'] ?? ($metadata['username'] ?? null),
            ':event' => $event,
            ':method' => $_SERVER['REQUEST_METHOD'] ?? null,
            ':path' => accessPath(),
            ':ip_address' => clientIp(),
            ':user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? '',
            ':metadata' => json_encode($metadata),
        ]);
    } catch (Throwable $error) {
        error_log('access log failed: ' . $error->getMessage());
    }
}

function requireLogin($json = false) {
    $user = currentUser();
    if ($user) {
        return $user;
    }

    logAccess('auth_required', ['json' => $json], null);

    if ($json) {
        http_response_code(401);
        header('Content-Type: application/json');
        echo json_encode(['message' => 'Login required']);
        exit;
    }

    header('Location: login.php');
    exit;
}

function requireAdmin($user, $json = true) {
    if (isSuperadmin($user)) {
        return;
    }

    logAccess('forbidden', ['json' => $json, 'required_role' => 'superadmin'], $user);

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

function loginUser($user) {
    startSecureSession();
    session_regenerate_id(true);
    $_SESSION['user_id'] = (int) $user['id'];
    $_SESSION['username'] = $user['username'];
    $_SESSION['role'] = canonicalRole($user['role'] ?? 'member');
    $_SESSION['tenant_id'] = isset($user['tenant_id']) ? (int) $user['tenant_id'] : null;
}

function logoutUser() {
    startSecureSession();
    $_SESSION = [];

    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'] ?? '', $params['secure'], $params['httponly']);
    }

    session_destroy();
}
