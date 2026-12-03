<?php

function audit_log(mysqli $conn, string $action, string $description, ?string $record_reference = null): void
{
    $admin_id = isset($_SESSION['admin_id']) ? (int) $_SESSION['admin_id'] : null;
    $admin_username = $_SESSION['admin_username'] ?? null;
    $ip_address = $_SERVER['REMOTE_ADDR'] ?? null;

    try {
        $stmt = mysqli_prepare($conn, 'INSERT INTO audit_logs (admin_id, admin_username, action, description, record_reference, ip_address) VALUES (?, ?, ?, ?, ?, ?)');
        if ($stmt) {
            mysqli_stmt_bind_param($stmt, 'isssss', $admin_id, $admin_username, $action, $description, $record_reference, $ip_address);
            if (!mysqli_stmt_execute($stmt)) {
                error_log('Cr. Blaze Bakery audit log insert failed.');
            }
        }
    } catch (Throwable $exception) {
        error_log('Cr. Blaze Bakery audit log error: ' . $exception->getMessage());
    }
}
