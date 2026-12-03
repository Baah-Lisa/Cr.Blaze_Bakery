<?php
$current_admin_page = basename($_SERVER['PHP_SELF'] ?? '');
$admin_links = [
    'index.php' => 'Dashboard',
    'products.php' => 'Products',
    'orders.php' => 'Orders',
    'customers.php' => 'Customers',
    'reports.php' => 'Reports',
    'feedback.php' => 'Feedback',
    'audit.php' => 'Audit Log',
    'notifications.php' => 'Notifications',
];
?>
<header class="site-header admin-header">
    <img src="../images/logo.jpg" alt="Cr. Blaze Bakery Logo" class="logo">
    <div>
        <h2>Cr. Blaze Bakery Admin</h2>
        <p>Signed in as <strong><?php echo htmlspecialchars($_SESSION['admin_username'] ?? '', ENT_QUOTES, 'UTF-8'); ?></strong></p>
    </div>
</header>
<nav class="navbar admin-nav">
    <?php foreach ($admin_links as $file => $label): ?>
        <a href="<?php echo htmlspecialchars($file, ENT_QUOTES, 'UTF-8'); ?>" class="<?php echo $current_admin_page === $file ? 'active-nav' : ''; ?>">
            <?php echo htmlspecialchars($label, ENT_QUOTES, 'UTF-8'); ?>
        </a>
    <?php endforeach; ?>
    <a href="../index.php" target="_blank" rel="noopener">Storefront</a>
    <form action="logout.php" method="POST" style="display:inline;">
        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(admin_csrf_token(), ENT_QUOTES, 'UTF-8'); ?>">
        <button type="submit" class="cart-button secondary-button">Log out</button>
    </form>
</nav>
