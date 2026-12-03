<?php
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../includes/admin_auth.php';
require_admin();

$filter_channel = (string) ($_GET['channel'] ?? '');
$filter_status = (string) ($_GET['status'] ?? '');
$where = [];
$params = [];
$types = '';

if (in_array($filter_channel, ['email', 'sms'], true)) {
    $where[] = 'n.channel = ?';
    $params[] = $filter_channel;
    $types .= 's';
}
if (in_array($filter_status, ['pending', 'sent', 'failed'], true)) {
    $where[] = 'n.status = ?';
    $params[] = $filter_status;
    $types .= 's';
}

$sql = 'SELECT n.*, o.order_reference FROM notification_logs n LEFT JOIN orders o ON o.id = n.order_id';
if ($where) {
    $sql .= ' WHERE ' . implode(' AND ', $where);
}
$sql .= ' ORDER BY n.created_at DESC, n.id DESC LIMIT 500';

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
    <title>Notifications - Cr. Blaze Bakery</title>
    <link rel="stylesheet" href="../assets/style.css">
</head>
<body>
<?php require __DIR__ . '/../includes/admin_nav.php'; ?>
<section class="cart-section">
    <h2>Notification Logs</h2>
    <p class="muted-note">
        <code>sent</code> indicates delivery was accepted by the configured provider;
        <code>pending</code> indicates the notification was logged because the channel is not configured;
        <code>failed</code> indicates a configured delivery attempt failed.
    </p>

    <div class="checkout-form">
        <form method="GET" action="notifications.php">
            <label for="channel">Channel</label>
            <select id="channel" name="channel">
                <option value="">All channels</option>
                <option value="email" <?php echo $filter_channel === 'email' ? 'selected' : ''; ?>>Email</option>
                <option value="sms" <?php echo $filter_channel === 'sms' ? 'selected' : ''; ?>>SMS</option>
            </select>

            <label for="status">Outcome</label>
            <select id="status" name="status">
                <option value="">All outcomes</option>
                <option value="sent" <?php echo $filter_status === 'sent' ? 'selected' : ''; ?>>Sent</option>
                <option value="pending" <?php echo $filter_status === 'pending' ? 'selected' : ''; ?>>Pending (not configured)</option>
                <option value="failed" <?php echo $filter_status === 'failed' ? 'selected' : ''; ?>>Failed</option>
            </select>

            <button type="submit" class="checkout-button">Filter</button>
        </form>
    </div>

    <?php if (!$result || mysqli_num_rows($result) === 0): ?>
        <p class="empty-state">No notification logs matched your filters.</p>
    <?php else: ?>
        <?php while ($row = mysqli_fetch_assoc($result)): ?>
            <div class="cart-item">
                <h3>
                    <?php echo e(strtoupper($row['channel'])); ?>
                    <span class="badge <?php echo $row['status'] === 'sent' ? 'badge-success' : ($row['status'] === 'failed' ? 'badge-danger' : 'badge-warning'); ?>">
                        <?php echo e($row['status']); ?>
                    </span>
                </h3>
                <p>
                    Order: <?php echo e($row['order_reference'] ?? 'N/A'); ?>
                    | Recipient: <?php echo e($row['recipient']); ?>
                    <?php if (!empty($row['provider_reference'])): ?> | Note/Ref: <code><?php echo e($row['provider_reference']); ?></code><?php endif; ?>
                </p>
                <p>Created: <?php echo e($row['created_at']); ?><?php if (!empty($row['sent_at'])): ?> | Sent: <?php echo e($row['sent_at']); ?><?php endif; ?></p>
                <p>Delivery attempts: <?php echo (int) ($row['attempt_count'] ?? 1); ?><?php if (!empty($row['last_attempt_at'])): ?> | Last attempt: <?php echo e($row['last_attempt_at']); ?><?php endif; ?></p>
                <p><?php echo e($row['message'] ?? ''); ?></p>
            </div>
        <?php endwhile; ?>
    <?php endif; ?>
</section>
</body>
</html>
