<?php

require_once __DIR__ . '/database.php';

header('Content-Type: application/json');

try {
    db()->query('SELECT 1');
    echo json_encode(['ok' => true]);
} catch (Throwable $error) {
    http_response_code(503);
    echo json_encode(['ok' => false]);
}
