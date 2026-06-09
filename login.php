<?php

require_once __DIR__ . '/auth.php';

startSecureSession();

if (currentUser()) {
    header('Location: index.php');
    exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = (string) ($_POST['password'] ?? '');

    if ($username === '' || $password === '') {
        $error = 'Username dan password wajib diisi.';
        logAccess('login_failed', ['username' => $username, 'reason' => 'empty_input']);
    } else {
        try {
            $pdo = db();
            $hasTenants = (bool) $pdo->query("SELECT to_regclass('public.tenants') IS NOT NULL")->fetchColumn();
            $sql = $hasTenants
                ? 'SELECT u.*, t.name AS tenant_name
                   FROM dashboard_users u
                   LEFT JOIN tenants t ON t.id = u.tenant_id
                   WHERE u.username = :username AND u.is_active = true'
                : 'SELECT * FROM dashboard_users WHERE username = :username AND is_active = true';
            $stmt = $pdo->prepare($sql);
            $stmt->execute([':username' => $username]);
            $user = $stmt->fetch();

            if ($user && password_verify($password, $user['password_hash'])) {
                loginUser($user);
                $pdo->prepare('UPDATE dashboard_users SET last_login_at = NOW(), updated_at = NOW() WHERE id = :id')
                    ->execute([':id' => $user['id']]);
                logAccess('login_success', ['username' => $username], [
                    'id' => (int) $user['id'],
                    'username' => $user['username'],
                ]);
                header('Location: ' . (isSuperadmin($user) ? '/superadmin/index.php' : 'index.php'));
                exit;
            }

            $error = 'Username atau password salah.';
            logAccess('login_failed', ['username' => $username, 'reason' => 'invalid_credentials']);
        } catch (Throwable $exception) {
            error_log('login failed: ' . $exception->getMessage());
            $error = 'Login gagal. Database belum siap.';
            logAccess('login_failed', ['username' => $username, 'reason' => 'database_error']);
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login Dashboard MikroTik</title>
    <meta name="theme-color" content="#0f172a">
    <meta name="application-name" content="MikroTik Analytics">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="default">
    <meta name="apple-mobile-web-app-title" content="MikroTik">
    <link rel="manifest" href="/manifest.json">
    <link rel="apple-touch-icon" href="/pwa-icon.svg">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body { background: #f8f9fa; min-height: 100vh; display: grid; place-items: center; }
        .login-box { width: min(420px, calc(100vw - 32px)); }
    </style>
</head>
<body>
    <main class="login-box">
        <div class="card shadow-sm">
            <div class="card-body p-4">
                <h1 class="h4 mb-4">Login Dashboard</h1>
                <?php if ($error !== ''): ?>
                    <div class="alert alert-danger"><?= htmlspecialchars($error) ?></div>
                <?php endif; ?>
                <form method="post">
                    <div class="mb-3">
                        <label for="username" class="form-label">Username</label>
                        <input id="username" name="username" class="form-control" autocomplete="username" required autofocus>
                    </div>
                    <div class="mb-4">
                        <label for="password" class="form-label">Password</label>
                        <div class="input-group">
                            <input id="password" name="password" type="password" class="form-control" autocomplete="current-password" required>
                            <button id="togglePasswordButton" class="btn btn-outline-secondary" type="button" aria-label="Show password">Show</button>
                        </div>
                    </div>
                    <button type="submit" class="btn btn-primary w-100">Login</button>
                </form>
            </div>
        </div>
    </main>
    <script>
    const passwordInput = document.getElementById('password');
    const togglePasswordButton = document.getElementById('togglePasswordButton');

    togglePasswordButton.addEventListener('click', () => {
        const isHidden = passwordInput.type === 'password';
        passwordInput.type = isHidden ? 'text' : 'password';
        togglePasswordButton.textContent = isHidden ? 'Hide' : 'Show';
        togglePasswordButton.setAttribute('aria-label', isHidden ? 'Hide password' : 'Show password');
    });

    if ('serviceWorker' in navigator) {
        window.addEventListener('load', () => {
            navigator.serviceWorker.register('/sw.js').catch(() => {});
        });
    }
    </script>
</body>
</html>
