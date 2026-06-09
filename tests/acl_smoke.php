<?php
require_once __DIR__ . '/../auth.php';

if (canonicalRole('admin') !== 'superadmin') {
    fwrite(STDERR, "canonicalRole admin failed\n");
    exit(1);
}

if (!isSuperadmin(['role' => 'superadmin'])) {
    fwrite(STDERR, "isSuperadmin failed\n");
    exit(1);
}

if (!isTenantAdmin(['role' => 'tenant_admin'])) {
    fwrite(STDERR, "isTenantAdmin failed\n");
    exit(1);
}

$user = ['id' => 9, 'role' => 'member', 'tenant_id' => 2];
$query = visibleInstanceSql($user);
if (strpos($query['sql'], 'user_mikrotik_permissions') === false) {
    fwrite(STDERR, "member query missing permissions join\n");
    exit(1);
}

echo "ACL smoke passed\n";
