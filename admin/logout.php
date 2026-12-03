<?php
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../includes/audit.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../includes/admin_auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !admin_csrf_is_valid($_POST['csrf_token'] ?? null)) {
    http_response_code(405);
    header('Location: index.php');
    exit();
}

if (!empty($_SESSION['admin_id'])) {
    audit_log($conn, 'admin.logout', 'Administrator signed out.', (string) $_SESSION['admin_id']);
}

$_SESSION = [];
if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
}
session_destroy();
header('Location: login.php');
exit();
