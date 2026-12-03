<?php
header('Content-Type: text/plain; charset=utf-8');

foreach (['mysqli', 'mbstring', 'curl'] as $extension) {
    if (!extension_loaded($extension)) {
        error_log('Cr. Blaze Bakery health check failed: required PHP extension unavailable.');
        http_response_code(503);
        echo 'unavailable';
        exit();
    }
}

try {
    require_once __DIR__ . '/db.php';
    if (!isset($conn) || !($conn instanceof mysqli) || !mysqli_ping($conn)) {
        throw new RuntimeException('Database health check failed.');
    }
} catch (Throwable $exception) {
    error_log('Cr. Blaze Bakery health check failed: database unavailable.');
    http_response_code(503);
    echo 'unavailable';
    exit();
}

http_response_code(200);
echo 'ok';
