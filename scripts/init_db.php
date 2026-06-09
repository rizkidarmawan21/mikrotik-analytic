<?php

require_once __DIR__ . '/../database.php';

$pdo = db();
$migrations = glob(__DIR__ . '/../migrations/*.sql');
sort($migrations);

foreach ($migrations as $migrationPath) {
    $pdo->exec(file_get_contents($migrationPath));
}

$adminUsername = envValue('DASHBOARD_ADMIN_USERNAME', '');
$adminPassword = envValue('DASHBOARD_ADMIN_PASSWORD', '');
$userCount = (int) $pdo->query('SELECT COUNT(*) FROM dashboard_users')->fetchColumn();
$hasTenants = (bool) $pdo->query("SELECT to_regclass('public.tenants') IS NOT NULL")->fetchColumn();
$defaultTenantId = null;

if ($hasTenants) {
    $defaultTenantId = (int) $pdo->query("SELECT id FROM tenants WHERE slug = 'default' LIMIT 1")->fetchColumn();
}

if ($userCount === 0 && ($adminUsername === '' || $adminPassword === '')) {
    fwrite(STDERR, "No dashboard user exists. Set DASHBOARD_ADMIN_USERNAME and DASHBOARD_ADMIN_PASSWORD.\n");
    exit(1);
}

if ($adminUsername !== '' && $adminPassword !== '') {
    $stmt = $pdo->prepare('SELECT id FROM dashboard_users WHERE username = :username');
    $stmt->execute([':username' => $adminUsername]);

    if (!$stmt->fetch()) {
        $insert = $pdo->prepare(
            'INSERT INTO dashboard_users (username, password_hash, role, tenant_id)
             VALUES (:username, :password_hash, :role, :tenant_id)'
        );
        $insert->execute([
            ':username' => $adminUsername,
            ':password_hash' => password_hash($adminPassword, PASSWORD_DEFAULT),
            ':role' => 'superadmin',
            ':tenant_id' => $defaultTenantId,
        ]);
    } else {
        $update = $pdo->prepare(
            'UPDATE dashboard_users
             SET password_hash = :password_hash, role = :role, tenant_id = :tenant_id, is_active = true, updated_at = NOW()
             WHERE username = :username'
        );
        $update->execute([
            ':username' => $adminUsername,
            ':password_hash' => password_hash($adminPassword, PASSWORD_DEFAULT),
            ':role' => 'superadmin',
            ':tenant_id' => $defaultTenantId,
        ]);
    }
}

if ($defaultTenantId && $userCount > 0) {
    $stmt = $pdo->prepare('UPDATE dashboard_users SET tenant_id = :tenant_id WHERE tenant_id IS NULL');
    $stmt->execute([':tenant_id' => $defaultTenantId]);

    $stmt = $pdo->prepare('UPDATE mikrotik_instances SET tenant_id = :tenant_id WHERE tenant_id IS NULL');
    $stmt->execute([':tenant_id' => $defaultTenantId]);
}

echo "Database ready.\n";
