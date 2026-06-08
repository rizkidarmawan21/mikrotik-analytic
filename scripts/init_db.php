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

if ($userCount === 0 && ($adminUsername === '' || $adminPassword === '')) {
    fwrite(STDERR, "No dashboard user exists. Set DASHBOARD_ADMIN_USERNAME and DASHBOARD_ADMIN_PASSWORD.\n");
    exit(1);
}

if ($adminUsername !== '' && $adminPassword !== '') {
    $stmt = $pdo->prepare('SELECT id FROM dashboard_users WHERE username = :username');
    $stmt->execute([':username' => $adminUsername]);

    if (!$stmt->fetch()) {
        $insert = $pdo->prepare(
            'INSERT INTO dashboard_users (username, password_hash, role)
             VALUES (:username, :password_hash, :role)'
        );
        $insert->execute([
            ':username' => $adminUsername,
            ':password_hash' => password_hash($adminPassword, PASSWORD_DEFAULT),
            ':role' => 'admin',
        ]);
    }
}

echo "Database ready.\n";
