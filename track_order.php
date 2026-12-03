<?php
require_once __DIR__ . '/includes/session.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/includes/security.php';

$order = null;
$items = [];
$error = null;
$reference = '';
$phone = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_token_is_valid($_POST['csrf_token'] ?? null)) {
        $error = 'Your request could not be verified. Please try again.';
    } else {
        $reference = strtoupper(trim((string) ($_POST['order_reference'] ?? '')));
        $phone = trim((string) ($_POST['phone'] ?? ''));

        if (!preg_match('/^(CB-[A-F0-9]{12}|LEGACY-\d+)$/', $reference) || $phone === '' || mb_strlen($phone) > 20) {
            $error = 'Enter a valid order reference and the phone number used for the order.';
        } else {
            try {
                $stmt = mysqli_prepare($conn, 'SELECT id, order_reference, customer_name, town, delivery_location, street, house_number, total_amount, payment_method, payment_status, status, order_date FROM orders WHERE order_reference = ? AND phone = ? LIMIT 1');
                if ($stmt) {
                    mysqli_stmt_bind_param($stmt, 'ss', $reference, $phone);
                    mysqli_stmt_execute($stmt);
                    $order = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
                }

                if (!$order) {
                    $error = 'We could not find an order matching both details.';
                } else {
                    $item_stmt = mysqli_prepare($conn, 'SELECT oi.quantity, oi.price, p.name FROM order_items oi JOIN products p ON p.id = oi.product_id WHERE oi.order_id = ?');
                    if ($item_stmt) {
                        mysqli_stmt_bind_param($item_stmt, 'i', $order['id']);
                        mysqli_stmt_execute($item_stmt);
                        $result = mysqli_stmt_get_result($item_stmt);
                        while ($item = mysqli_fetch_assoc($result)) {
                            $items[] = $item;
                        }
                    }
                }
            } catch (Throwable $exception) {
                error_log('Cr. Blaze Bakery track_order error: ' . $exception->getMessage());
                $error = 'Order tracking is temporarily unavailable. Please try again shortly.';
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Track Order - Cr. Blaze Bakery</title>
    <link rel="stylesheet" href="assets/style.css">
</head>
<body>
<?php require __DIR__ . '/includes/customer_nav.php'; ?>
<section class="cart-section">
    <h2>Track Your Order</h2>
    <p>Enter your order reference and the phone number used for the order.</p>

    <?php if ($error): ?>
        <p class="cart-message cart-message-error"><?php echo e($error); ?></p>
    <?php endif; ?>

    <div class="checkout-form">
        <form method="POST" action="track_order.php">
            <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
            <label for="order_reference">Order reference</label>
            <input id="order_reference" name="order_reference" type="text" maxlength="32" value="<?php echo e($reference); ?>" placeholder="CB-ABC123DEF456" required>

            <label for="phone">Phone number</label>
            <input id="phone" name="phone" type="tel" maxlength="20" value="<?php echo e($phone); ?>" required>

            <button type="submit" class="checkout-button">Find Order</button>
        </form>
    </div>

    <?php if ($order): ?>
        <div class="cart-item">
            <h3>Order <?php echo e($order['order_reference']); ?></h3>
            <p>Placed on: <?php echo e($order['order_date']); ?></p>
            <p>Status: <strong><?php echo e($order['status']); ?></strong></p>
            <p>Payment: <?php echo e($order['payment_method'] === 'momo' ? 'Mobile Money' : 'Cash on Delivery'); ?> &mdash; <strong><?php echo e($order['payment_status']); ?></strong></p>
            <?php if (!empty($order['town']) || !empty($order['delivery_location'])): ?>
                <p>Town (as recorded): <?php echo e($order['town'] ?? ''); ?></p>
                <p>Community/delivery location (as recorded): <?php echo e($order['delivery_location'] ?? ''); ?></p>
            <?php endif; ?>
            <?php if (!empty($order['street'])): ?><p>Street: <?php echo e($order['street']); ?></p><?php endif; ?>
            <p>House number: <?php echo e(($order['house_number'] ?? '') !== '' ? $order['house_number'] : 'Not provided'); ?></p>
            <hr class="section-divider">
            <?php foreach ($items as $item): ?>
                <p><?php echo e($item['name']); ?> &times; <?php echo (int) $item['quantity']; ?> &mdash; GH&#8373;<?php echo number_format((float) $item['price'] * (int) $item['quantity'], 2); ?></p>
            <?php endforeach; ?>
            <h3>Total: GH&#8373;<?php echo number_format((float) $order['total_amount'], 2); ?></h3>
        </div>
    <?php endif; ?>

    <p><a href="index.php#products">Continue Shopping</a></p>
</section>
<footer>
    <p>&copy; 2026 Cr. Blaze Bakery. All rights reserved.</p>
</footer>
</body>
</html>
