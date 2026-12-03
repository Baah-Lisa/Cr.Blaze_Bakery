<?php
require_once __DIR__ . '/includes/session.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/includes/security.php';
mysqli_report(MYSQLI_REPORT_OFF);

$reference = strtoupper(trim((string) ($_GET['ref'] ?? '')));
$order = null;
$items = [];
$migration_required = false;

if (preg_match('/^CB-[A-F0-9]{12}$/', $reference)) {
    $order_stmt = mysqli_prepare($conn, 'SELECT order_reference, customer_name, town, delivery_location, street, house_number, delivery_directions, total_amount, payment_method, payment_status, status, order_date FROM orders WHERE order_reference = ?');
    if ($order_stmt) {
        mysqli_stmt_bind_param($order_stmt, 's', $reference);
        mysqli_stmt_execute($order_stmt);
        $order = mysqli_fetch_assoc(mysqli_stmt_get_result($order_stmt));
    } else {
        $migration_required = true;
    }

    if ($order) {
        $item_stmt = mysqli_prepare($conn, 'SELECT oi.quantity, oi.price, p.name FROM order_items oi JOIN products p ON p.id = oi.product_id JOIN orders o ON o.id = oi.order_id WHERE o.order_reference = ?');
        if ($item_stmt) {
            mysqli_stmt_bind_param($item_stmt, 's', $reference);
            mysqli_stmt_execute($item_stmt);
            $result = mysqli_stmt_get_result($item_stmt);
            while ($item = mysqli_fetch_assoc($result)) {
                $items[] = $item;
            }
        }
    }
}

$flash_message = get_flash_message();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Order Confirmation - Cr. Blaze Bakery</title>
    <link rel="stylesheet" href="assets/style.css">
</head>
<body>
<?php require __DIR__ . '/includes/customer_nav.php'; ?>
<section class="cart-section">
    <?php if ($flash_message): ?>
        <p class="cart-message cart-message-<?php echo e($flash_message['type']); ?>">
            <?php echo e($flash_message['message']); ?>
        </p>
    <?php endif; ?>

    <?php if ($migration_required): ?>
        <h2>Checkout setup is incomplete</h2>
        <p>The database schema is missing required order columns. Please contact the administrator.</p>
    <?php elseif (!$order): ?>
        <h2>Order not found</h2>
        <p>We could not find that order reference.</p>
    <?php else: ?>
        <div class="cart-item">
            <h2>Thank you, <?php echo e($order['customer_name']); ?>!</h2>
            <p>Order reference: <strong><?php echo e($order['order_reference']); ?></strong></p>
            <p>Order date: <?php echo e($order['order_date']); ?></p>
            <p>Order status: <strong><?php echo e($order['status']); ?></strong></p>
            <p>Payment method: <?php echo e($order['payment_method'] === 'momo' ? 'Mobile Money' : 'Cash on Delivery'); ?></p>
            <p>Payment status: <strong><?php echo e($order['payment_status']); ?></strong></p>
            <?php if ($order['payment_method'] === 'momo' && $order['payment_status'] !== 'paid'): ?>
                <p class="cart-message cart-message-warning">Mobile Money payment remains pending until verified by the payment provider.</p>
            <?php endif; ?>
            <p>Town (as recorded): <?php echo e($order['town'] ?? ''); ?></p>
            <p>Community/delivery location (as recorded): <?php echo e($order['delivery_location'] ?? ''); ?></p>
            <p>Street: <?php echo e($order['street'] ?? ''); ?></p>
            <p>House number: <?php echo e(($order['house_number'] ?? '') !== '' ? $order['house_number'] : 'Not provided'); ?></p>
            <?php if (!empty($order['delivery_directions'])): ?>
                <p>Directions: <?php echo e($order['delivery_directions']); ?></p>
            <?php endif; ?>
            <hr class="section-divider">
            <h3>Order Items</h3>
            <?php foreach ($items as $item): ?>
                <p><?php echo e($item['name']); ?> &times; <?php echo (int) $item['quantity']; ?> &mdash; GH&#8373;<?php echo number_format((float) $item['price'] * (int) $item['quantity'], 2); ?></p>
            <?php endforeach; ?>
            <h3>Total: GH&#8373;<?php echo number_format((float) $order['total_amount'], 2); ?></h3>
        </div>
    <?php endif; ?>

    <p><a href="track_order.php" class="shop-button">Track Order</a></p>
    <p style="margin-top: 12px;"><a href="index.php#products">Continue Shopping</a></p>
</section>
<footer>
    <p>&copy; 2026 Cr. Blaze Bakery. All rights reserved.</p>
</footer>
</body>
</html>
