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
        'role' => $_SESSION['role'] ?? 'member',
    ];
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
    if (($user['role'] ?? 'member') === 'admin') {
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

function loginUser($user) {
    startSecureSession();
    session_regenerate_id(true);
    $_SESSION['user_id'] = (int) $user['id'];
    $_SESSION['username'] = $user['username'];
    $_SESSION['role'] = $user['role'] ?? 'member';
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
