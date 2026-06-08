<?php

require_once __DIR__ . '/auth.php';

$user = currentUser();
if ($user) {
    logAccess('logout', [], $user);
}

logoutUser();
header('Location: login.php');
exit;
