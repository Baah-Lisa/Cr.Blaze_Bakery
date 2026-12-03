<?php
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../includes/admin_auth.php';
require_admin();

$filter_action = trim((string) ($_GET['action'] ?? ''));
$sql = 'SELECT * FROM audit_logs';
$params = [];
$types = '';

if ($filter_action !== '') {
    $sql .= ' WHERE action LIKE ?';
    $params[] = $filter_action . '%';
    $types = 's';
}
$sql .= ' ORDER BY created_at DESC, id DESC LIMIT 500';

$stmt = mysqli_prepare($conn, $sql);
if ($stmt && $params) {
    mysqli_stmt_bind_param($stmt, $types, ...$params);
}
$result = false;
if ($stmt) {
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Audit Log - Cr. Blaze Bakery</title>
    <link rel="stylesheet" href="../assets/style.css">
</head>
<body>
<?php require __DIR__ . '/../includes/admin_nav.php'; ?>
<section class="cart-section">
    <h2>Audit Log</h2>
    <p class="muted-note">Read-only trail of important administrative and payment events.</p>

    <div class="checkout-form">
        <form method="GET" action="audit.php">
            <label for="action_filter">Action prefix</label>
            <select id="action_filter" name="action">
                <option value="">All actions</option>
                <option value="admin." <?php echo $filter_action === 'admin.' ? 'selected' : ''; ?>>Admin authentication</option>
                <option value="product." <?php echo $filter_action === 'product.' ? 'selected' : ''; ?>>Products</option>
                <option value="order." <?php echo $filter_action === 'order.' ? 'selected' : ''; ?>>Orders</option>
                <option value="payment." <?php echo $filter_action === 'payment.' ? 'selected' : ''; ?>>Payments</option>
                <option value="feedback." <?php echo $filter_action === 'feedback.' ? 'selected' : ''; ?>>Feedback</option>
            </select>
            <button type="submit" class="checkout-button">Filter</button>
        </form>
    </div>

    <?php if (!$result || mysqli_num_rows($result) === 0): ?>
        <p class="empty-state">No audit records matched your filter.</p>
    <?php else: ?>
        <?php while ($row = mysqli_fetch_assoc($result)): ?>
            <div class="cart-item">
                <h3><?php echo e($row['action']); ?></h3>
                <p>
                    Actor: <strong><?php echo e($row['admin_username'] ?? 'System'); ?></strong>
                    | Time: <?php echo e($row['created_at']); ?>
                    <?php if (!empty($row['record_reference'])): ?> | Record Ref: #<?php echo e($row['record_reference']); ?><?php endif; ?>
                    <?php if (!empty($row['ip_address'])): ?> | IP: <?php echo e($row['ip_address']); ?><?php endif; ?>
                </p>
                <p><?php echo e($row['description']); ?></p>
            </div>
        <?php endwhile; ?>
    <?php endif; ?>
</section>
</body>
</html>
