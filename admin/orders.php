<?php
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../includes/admin_auth.php';
require_once __DIR__ . '/../includes/audit.php';
require_once __DIR__ . '/../includes/orders_helper.php';
require_admin();

$allowed_statuses = order_allowed_statuses();
$message = null;
$message_type = 'success';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!admin_csrf_is_valid($_POST['csrf_token'] ?? null)) {
        $message = 'Your request could not be verified.';
        $message_type = 'error';
    } else {
        $order_id = filter_input(INPUT_POST, 'order_id', FILTER_VALIDATE_INT);
        $status = (string) ($_POST['status'] ?? '');
        if ($order_id) {
            $outcome = transition_order_status($conn, $order_id, $status);
            $message = $outcome['message'];
            $message_type = $outcome['type'];
        } else {
            $message = 'Invalid order selected.';
            $message_type = 'error';
        }
    }
}

$search = trim((string) ($_GET['q'] ?? ''));
$filter_status = (string) ($_GET['status'] ?? '');
$filter_payment = (string) ($_GET['payment_status'] ?? '');
$filter_from = (string) ($_GET['date_from'] ?? '');
$filter_to = (string) ($_GET['date_to'] ?? '');

$where = [];
$params = [];
$types = '';

if ($search !== '') {
    $like = '%' . $search . '%';
    $where[] = '(order_reference LIKE ? OR customer_name LIKE ? OR phone LIKE ?)';
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $types .= 'sss';
}
if (in_array($filter_status, $allowed_statuses, true)) {
    $where[] = 'status = ?';
    $params[] = $filter_status;
    $types .= 's';
}
if (in_array($filter_payment, ['pending', 'paid', 'failed', 'refunded'], true)) {
    $where[] = 'payment_status = ?';
    $params[] = $filter_payment;
    $types .= 's';
}
if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $filter_from)) {
    $where[] = 'order_date >= ?';
    $params[] = $filter_from . ' 00:00:00';
    $types .= 's';
}
if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $filter_to)) {
    $where[] = 'order_date < DATE_ADD(?, INTERVAL 1 DAY)';
    $params[] = $filter_to . ' 00:00:00';
    $types .= 's';
}

$query = 'SELECT id, order_reference, customer_name, phone, town, delivery_location, total_amount, payment_method, payment_status, payment_reference, status, order_date FROM orders';
if ($where) {
    $query .= ' WHERE ' . implode(' AND ', $where);
}
$query .= ' ORDER BY order_date DESC';

$orders = false;
$order_stmt = mysqli_prepare($conn, $query);
if ($order_stmt && $params) {
    mysqli_stmt_bind_param($order_stmt, $types, ...$params);
}
if ($order_stmt) {
    mysqli_stmt_execute($order_stmt);
    $orders = mysqli_stmt_get_result($order_stmt);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Orders - Cr. Blaze Bakery</title>
    <link rel="stylesheet" href="../assets/style.css">
</head>
<body>
<?php require __DIR__ . '/../includes/admin_nav.php'; ?>
<section class="cart-section">
    <h2>Manage Orders</h2>
    <?php if ($message): ?>
        <p class="cart-message cart-message-<?php echo e($message_type); ?>"><?php echo e($message); ?></p>
    <?php endif; ?>

    <div class="checkout-form">
        <form method="GET" action="orders.php">
            <label for="q">Search (reference, name, or phone)</label>
            <input id="q" name="q" type="text" maxlength="100" value="<?php echo e($search); ?>" placeholder="CB-... or customer name or phone">

            <label for="status">Order status</label>
            <select id="status" name="status">
                <option value="">All statuses</option>
                <?php foreach ($allowed_statuses as $status): ?>
                    <option value="<?php echo e($status); ?>" <?php echo $filter_status === $status ? 'selected' : ''; ?>><?php echo e($status); ?></option>
                <?php endforeach; ?>
            </select>

            <label for="payment_status">Payment status</label>
            <select id="payment_status" name="payment_status">
                <option value="">All payment statuses</option>
                <?php foreach (['pending', 'paid', 'failed', 'refunded'] as $ps): ?>
                    <option value="<?php echo e($ps); ?>" <?php echo $filter_payment === $ps ? 'selected' : ''; ?>><?php echo e(ucfirst($ps)); ?></option>
                <?php endforeach; ?>
            </select>

            <label for="date_from">From date</label>
            <input id="date_from" name="date_from" type="date" value="<?php echo e($filter_from); ?>">

            <label for="date_to">To date</label>
            <input id="date_to" name="date_to" type="date" value="<?php echo e($filter_to); ?>">

            <button type="submit" class="checkout-button">Filter Orders</button>
            <p style="margin-top:8px;"><a href="orders.php">Reset filters</a></p>
        </form>
    </div>

    <?php if (!$orders || mysqli_num_rows($orders) === 0): ?>
        <p class="empty-state">No orders matched your current filters.</p>
    <?php else: ?>
        <?php while ($order = mysqli_fetch_assoc($orders)): ?>
            <?php $next_statuses = order_allowed_next_statuses((string) $order['status']); ?>
            <div class="cart-item">
                <h3>
                    <?php echo e($order['order_reference']); ?>
                    <span class="badge"><?php echo e($order['status']); ?></span>
                    <span class="badge <?php echo $order['payment_status'] === 'paid' ? 'badge-success' : 'badge-warning'; ?>">
                        <?php echo e(strtoupper($order['payment_method']) . ': ' . $order['payment_status']); ?>
                    </span>
                </h3>
                <p><?php echo e($order['customer_name']); ?> &mdash; <?php echo e($order['phone']); ?></p>
                <p>Town (as recorded): <?php echo e($order['town'] ?? ''); ?> | Community/delivery location (as recorded): <?php echo e($order['delivery_location'] ?? ''); ?></p>
                <p>Date: <?php echo e($order['order_date']); ?> | Total: <strong>GH&#8373;<?php echo number_format((float) $order['total_amount'], 2); ?></strong></p>
                <?php if (!empty($order['payment_reference'])): ?>
                    <p>Payment Ref: <code><?php echo e($order['payment_reference']); ?></code></p>
                <?php endif; ?>
                <p><a href="order_details.php?id=<?php echo (int) $order['id']; ?>">View order details &amp; payment actions</a></p>

                <?php if ($next_statuses): ?>
                    <form method="POST" action="orders.php">
                        <input type="hidden" name="csrf_token" value="<?php echo e(admin_csrf_token()); ?>">
                        <input type="hidden" name="order_id" value="<?php echo (int) $order['id']; ?>">
                        <select name="status">
                            <?php foreach ($next_statuses as $next_status): ?>
                                <option value="<?php echo e($next_status); ?>"><?php echo e($next_status); ?></option>
                            <?php endforeach; ?>
                        </select>
                        <button type="submit" class="cart-button">Update Status</button>
                    </form>
                <?php else: ?>
                    <p class="muted-note">Final status reached (<?php echo e($order['status']); ?>).</p>
                <?php endif; ?>
            </div>
        <?php endwhile; ?>
    <?php endif; ?>
</section>
</body>
</html>
