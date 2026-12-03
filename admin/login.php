<?php
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../includes/admin_auth.php';
require_once __DIR__ . '/../includes/audit.php';

if (!empty($_SESSION['admin_id'])) {
    header('Location: index.php');
    exit();
}

$error = null;
$username = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $lock_until = (int) ($_SESSION['admin_login_lock_until'] ?? 0);
    if (!csrf_token_is_valid($_POST['csrf_token'] ?? null)) {
        $error = 'Your login session could not be verified. Please try again.';
    } elseif ($lock_until > time()) {
        $remaining = $lock_until - time();
        $error = 'Too many failed login attempts. Please wait ' . $remaining . ' seconds before trying again.';
    } else {
        $username = trim((string) ($_POST['username'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');

        if ($username === '' || $password === '') {
            $error = 'Enter your username and password.';
        } else {
            $stmt = mysqli_prepare($conn, 'SELECT id, username, password_hash FROM admin_users WHERE username = ? LIMIT 1');
            $admin = null;
            if ($stmt) {
                mysqli_stmt_bind_param($stmt, 's', $username);
                mysqli_stmt_execute($stmt);
                $admin = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
            }

            if ($admin && password_verify($password, $admin['password_hash'])) {
                unset($_SESSION['admin_login_attempts'], $_SESSION['admin_login_lock_until']);
                session_regenerate_id(true);
                $_SESSION['admin_id'] = (int) $admin['id'];
                $_SESSION['admin_username'] = $admin['username'];
                $_SESSION['admin_csrf_token'] = bin2hex(random_bytes(32));

                $login_stmt = mysqli_prepare($conn, 'UPDATE admin_users SET last_login_at = CURRENT_TIMESTAMP WHERE id = ?');
                if ($login_stmt) {
                    mysqli_stmt_bind_param($login_stmt, 'i', $_SESSION['admin_id']);
                    mysqli_stmt_execute($login_stmt);
                }
                audit_log($conn, 'admin.login', 'Administrator signed in.', (string) $_SESSION['admin_id']);

                header('Location: index.php');
                exit();
            }

            $attempts = (int) ($_SESSION['admin_login_attempts'] ?? 0) + 1;
            $_SESSION['admin_login_attempts'] = $attempts;
            if ($attempts >= 5) {
                $_SESSION['admin_login_lock_until'] = time() + 60;
                $_SESSION['admin_login_attempts'] = 0;
            }
            audit_log($conn, 'admin.login_failed', 'Failed administrator login attempt for username: ' . mb_substr($username, 0, 80));
            $error = 'Invalid username or password.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Login - Cr. Blaze Bakery</title>
    <link rel="stylesheet" href="../assets/style.css">
</head>
<body>
<section class="cart-section">
    <h2>Administrator Login</h2>
    <?php if ($error): ?>
        <p class="cart-message cart-message-error"><?php echo e($error); ?></p>
    <?php endif; ?>
    <div class="checkout-form">
        <form method="POST" action="login.php">
            <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
            <label for="username">Username</label>
            <input id="username" name="username" type="text" maxlength="80" value="<?php echo e($username); ?>" required autocomplete="username">
            <label for="password">Password</label>
            <div class="password-field">
                <input id="password" name="password" type="password" required autocomplete="current-password">
                <button type="button" class="password-toggle" data-password-toggle aria-controls="password" aria-pressed="false">Show password</button>
            </div>
            <button type="submit" class="checkout-button">Log In</button>
        </form>
    </div>
    <p><a href="create_admin.php">First-time local administrator setup</a> | <a href="../index.php">Return to storefront</a></p>
</section>
<script src="../assets/password-toggle.js"></script>
</body>
</html>
