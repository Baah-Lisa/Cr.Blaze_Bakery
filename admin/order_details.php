<?php
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../includes/admin_auth.php';
require_once __DIR__ . '/../includes/audit.php';
require_once __DIR__ . '/../includes/orders_helper.php';
require_once __DIR__ . '/../includes/paystack.php';
require_once __DIR__ . '/../includes/notifications.php';
require_admin();

$order_id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
$message = null;
$message_type = 'success';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $order_id) {
    if (!admin_csrf_is_valid($_POST['csrf_token'] ?? null)) {
        $message = 'Your request could not be verified.';
        $message_type = 'error';
    } else {
        $action = $_POST['action'] ?? '';
        if ($action === 'update_status') {
            $outcome = transition_order_status($conn, $order_id, (string) ($_POST['status'] ?? ''));
            $message = $outcome['message'];
            $message_type = $outcome['type'];
        } elseif ($action === 'confirm_cod_payment') {
            $transaction_active = false;
            try {
                mysqli_begin_transaction($conn);
                $transaction_active = true;

                $lock = mysqli_prepare($conn, 'SELECT o.id, o.order_reference, o.total_amount, o.payment_method, o.payment_status, o.status, o.phone, c.email FROM orders o LEFT JOIN customers c ON c.id = o.customer_id WHERE o.id = ? LIMIT 1 FOR UPDATE');
                mysqli_stmt_bind_param($lock, 'i', $order_id);
                mysqli_stmt_execute($lock);
                $locked_order = mysqli_fetch_assoc(mysqli_stmt_get_result($lock));

                if (!$locked_order || $locked_order['payment_method'] !== 'cod') {
                    mysqli_rollback($conn);
                    $transaction_active = false;
                    $message = 'Only Cash on Delivery orders can be confirmed manually here.';
                    $message_type = 'error';
                } elseif ($locked_order['status'] === 'Cancelled') {
                    mysqli_rollback($conn);
                    $transaction_active = false;
                    $message = 'Cancelled orders cannot be marked as paid.';
                    $message_type = 'error';
                } elseif ($locked_order['payment_status'] === 'refunded') {
                    mysqli_rollback($conn);
                    $transaction_active = false;
                    $message = 'Refunded orders cannot be marked as paid.';
                    $message_type = 'error';
                } elseif ($locked_order['payment_status'] === 'paid') {
                    mysqli_rollback($conn);
                    $transaction_active = false;
                    $message = 'This order is already marked as paid.';
                    $message_type = 'warning';
                } else {
                    $pay_ref = 'COD-' . $locked_order['order_reference'];
                    $upd = mysqli_prepare($conn, 'UPDATE orders SET payment_status = "paid", payment_reference = COALESCE(payment_reference, ?), payment_verified_at = CURRENT_TIMESTAMP WHERE id = ? AND payment_status <> "paid"');
                    mysqli_stmt_bind_param($upd, 'si', $pay_ref, $order_id);
                    if (!mysqli_stmt_execute($upd) || mysqli_stmt_affected_rows($upd) !== 1) {
                        mysqli_rollback($conn);
                        $transaction_active = false;
                        $message = 'Cash on Delivery payment could not be recorded.';
                        $message_type = 'error';
                    } else {
                        mysqli_commit($conn);
                        $transaction_active = false;

                        $locked_order['payment_status'] = 'paid';
                        send_order_notifications($conn, $locked_order, (string) ($locked_order['email'] ?? ''), (string) $locked_order['phone']);
                        audit_log($conn, 'payment.cod_confirm', 'Confirmed Cash on Delivery payment for order ' . $locked_order['order_reference'], (string) $order_id);
                        $message = 'Cash on Delivery payment recorded as paid.';
                    }
                }
            } catch (Throwable $exception) {
                if ($transaction_active) {
                    mysqli_rollback($conn);
                }
                error_log('Cr. Blaze Bakery COD confirm error: ' . $exception->getMessage());
                $message = 'Could not update payment status right now.';
                $message_type = 'error';
            }
        } elseif ($action === 'verify_paystack') {
            $stmt = mysqli_prepare($conn, 'SELECT o.id, o.order_reference, o.total_amount, o.payment_method, o.payment_status, o.payment_reference, o.status, o.phone, c.email FROM orders o LEFT JOIN customers c ON c.id = o.customer_id WHERE o.id = ? LIMIT 1');
            mysqli_stmt_bind_param($stmt, 'i', $order_id);
            mysqli_stmt_execute($stmt);
            $ord = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

            if (!$ord || $ord['payment_method'] !== 'momo' || empty($ord['payment_reference'])) {
                $message = 'This order does not have a Paystack payment reference to verify.';
                $message_type = 'error';
            } elseif (!getenv('PAYSTACK_SECRET_KEY')) {
                $message = 'PAYSTACK_SECRET_KEY is not configured on the server.';
                $message_type = 'warning';
            } elseif ($ord['status'] === 'Cancelled' || $ord['payment_status'] === 'refunded') {
                $message = 'Cancelled or refunded orders cannot be marked as paid.';
                $message_type = 'error';
            } else {
                $response = paystack_verify((string) $ord['payment_reference']);
                $data = $response['data'] ?? null;
                if (
                    ($response['status'] ?? false) === true
                    && is_array($data)
                    && ($data['status'] ?? '') === 'success'
                    && ($data['reference'] ?? '') === $ord['payment_reference']
                    && (int) ($data['amount'] ?? 0) === (int) round((float) $ord['total_amount'] * 100)
                    && strtoupper((string) ($data['currency'] ?? '')) === 'GHS'
                    && $ord['status'] !== 'Cancelled'
                ) {
                    try {
                        mysqli_begin_transaction($conn);
                        $lock = mysqli_prepare($conn, 'SELECT payment_status, status FROM orders WHERE id = ? LIMIT 1 FOR UPDATE');
                        mysqli_stmt_bind_param($lock, 'i', $order_id);
                        mysqli_stmt_execute($lock);
                        $locked = mysqli_fetch_assoc(mysqli_stmt_get_result($lock));

                        if (!$locked || $locked['status'] === 'Cancelled' || $locked['payment_status'] === 'refunded') {
                            mysqli_rollback($conn);
                            $message = 'Cancelled or refunded orders cannot be marked as paid.';
                            $message_type = 'error';
                        } elseif ($locked['payment_status'] === 'paid') {
                            mysqli_commit($conn);
                            $message = 'This order is already marked as paid.';
                            $message_type = 'warning';
                        } else {
                            $upd = mysqli_prepare($conn, 'UPDATE orders SET payment_status = "paid", payment_verified_at = CURRENT_TIMESTAMP WHERE id = ? AND payment_status <> "paid"');
                            mysqli_stmt_bind_param($upd, 'i', $order_id);
                            if (!mysqli_stmt_execute($upd) || mysqli_stmt_affected_rows($upd) !== 1) {
                                mysqli_rollback($conn);
                                $message = 'Paystack payment could not be recorded.';
                                $message_type = 'error';
                            } else {
                                mysqli_commit($conn);
                                $ord['payment_status'] = 'paid';
                                send_order_notifications($conn, $ord, (string) ($ord['email'] ?? ''), (string) $ord['phone']);
                                audit_log($conn, 'payment.verify', 'Admin triggered Paystack verification for order ' . $ord['order_reference'], (string) $order_id);
                                $message = 'Paystack transaction verified successfully.';
                            }
                        }
                    } catch (Throwable $exception) {
                        mysqli_rollback($conn);
                        error_log('Cr. Blaze Bakery admin Paystack verification error: ' . $exception->getMessage());
                        $message = 'Paystack payment could not be recorded right now.';
                        $message_type = 'error';
                    }
                } else {
                    $message = 'Paystack did not confirm a matching successful GHS payment.';
                    $message_type = 'error';
                }
            }
        }
    }
}

$order = null;
$items = [];

if ($order_id) {
    $stmt = mysqli_prepare($conn, 'SELECT o.id, o.order_reference, o.customer_name, o.phone, c.email, o.address, o.town, o.street, o.house_number, o.delivery_directions, o.delivery_location, o.total_amount, o.payment_method, o.payment_status, o.payment_reference, o.payment_verified_at, o.status, o.order_date FROM orders o LEFT JOIN customers c ON c.id = o.customer_id WHERE o.id = ?');
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, 'i', $order_id);
        mysqli_stmt_execute($stmt);
        $order = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    }

    if ($order) {
        $item_stmt = mysqli_prepare($conn, 'SELECT oi.quantity, oi.price, p.name FROM order_items oi JOIN products p ON p.id = oi.product_id WHERE oi.order_id = ?');
        if ($item_stmt) {
            mysqli_stmt_bind_param($item_stmt, 'i', $order_id);
            mysqli_stmt_execute($item_stmt);
            $result = mysqli_stmt_get_result($item_stmt);
            while ($item = mysqli_fetch_assoc($result)) {
                $items[] = $item;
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
    <title>Order Details - Cr. Blaze Bakery</title>
    <link rel="stylesheet" href="../assets/style.css">
</head>
<body>
<?php require __DIR__ . '/../includes/admin_nav.php'; ?>
<section class="cart-section">
    <h2>Order Details</h2>
    <p class="no-print"><a href="orders.php">Back to Orders</a> | <a href="#" onclick="window.print();return false;">Print Order Slip</a></p>

    <?php if ($message): ?>
        <p class="cart-message cart-message-<?php echo e($message_type); ?>"><?php echo e($message); ?></p>
    <?php endif; ?>

    <?php if (!$order): ?>
        <p class="cart-message cart-message-error">Order not found.</p>
    <?php else: ?>
        <?php $next_statuses = order_allowed_next_statuses((string) $order['status']); ?>
        <div class="cart-item">
            <h3><?php echo e($order['order_reference']); ?></h3>
            <p>Order Date: <?php echo e($order['order_date']); ?></p>
            <p>Customer: <?php echo e($order['customer_name']); ?></p>
            <p>Phone: <?php echo e($order['phone']); ?></p>
            <?php if (!empty($order['email'])): ?>
                <p>Email: <?php echo e($order['email']); ?></p>
            <?php endif; ?>
            <p>Address: <?php echo nl2br(e($order['address'] ?? '')); ?></p>
            <p>Town (as recorded): <?php echo e($order['town'] ?? ''); ?></p>
            <p>Community/delivery location (as recorded): <?php echo e($order['delivery_location'] ?? ''); ?></p>
            <p>Street: <?php echo e($order['street'] ?? ''); ?></p>
            <p>House number: <?php echo e(($order['house_number'] ?? '') !== '' ? $order['house_number'] : 'Not provided'); ?></p>
            <?php if (!empty($order['delivery_directions'])): ?>
                <p>Directions/landmark: <?php echo nl2br(e($order['delivery_directions'])); ?></p>
            <?php endif; ?>
            <p>Order status: <strong><?php echo e($order['status']); ?></strong></p>
            <p>Payment method: <?php echo e($order['payment_method'] === 'momo' ? 'Mobile Money' : 'Cash on Delivery'); ?></p>
            <p>Payment status: <strong><?php echo e($order['payment_status']); ?></strong></p>
            <?php if (!empty($order['payment_reference'])): ?>
                <p>Payment reference: <code><?php echo e($order['payment_reference']); ?></code></p>
            <?php endif; ?>
            <?php if (!empty($order['payment_verified_at'])): ?>
                <p>Payment verified at: <?php echo e($order['payment_verified_at']); ?></p>
            <?php endif; ?>

            <hr class="section-divider">
            <h3>Items</h3>
            <?php foreach ($items as $item): ?>
                <p><?php echo e($item['name']); ?> &times; <?php echo (int) $item['quantity']; ?> &mdash; GH&#8373;<?php echo number_format((float) $item['price'] * (int) $item['quantity'], 2); ?></p>
            <?php endforeach; ?>
            <h3>Total: GH&#8373;<?php echo number_format((float) $order['total_amount'], 2); ?></h3>

            <div class="no-print" style="margin-top: 16px;">
                <?php if ($next_statuses): ?>
                    <form method="POST" action="order_details.php?id=<?php echo (int) $order['id']; ?>">
                        <input type="hidden" name="csrf_token" value="<?php echo e(admin_csrf_token()); ?>">
                        <input type="hidden" name="action" value="update_status">
                        <label for="status_select">Update Order Status:</label>
                        <select id="status_select" name="status">
                            <?php foreach ($next_statuses as $next_status): ?>
                                <option value="<?php echo e($next_status); ?>"><?php echo e($next_status); ?></option>
                            <?php endforeach; ?>
                        </select>
                        <button type="submit" class="cart-button">Update Status</button>
                    </form>
                <?php endif; ?>

                <?php if ($order['payment_method'] === 'cod' && $order['payment_status'] === 'pending' && $order['status'] !== 'Cancelled'): ?>
                    <form method="POST" action="order_details.php?id=<?php echo (int) $order['id']; ?>" style="margin-top: 10px;">
                        <input type="hidden" name="csrf_token" value="<?php echo e(admin_csrf_token()); ?>">
                        <input type="hidden" name="action" value="confirm_cod_payment">
                        <button type="submit" class="cart-button">Confirm Cash Payment Received</button>
                    </form>
                <?php elseif ($order['payment_method'] === 'momo' && $order['payment_status'] !== 'paid'): ?>
                    <?php if (!empty($order['payment_reference']) && getenv('PAYSTACK_SECRET_KEY')): ?>
                        <form method="POST" action="order_details.php?id=<?php echo (int) $order['id']; ?>" style="margin-top: 10px;">
                            <input type="hidden" name="csrf_token" value="<?php echo e(admin_csrf_token()); ?>">
                            <input type="hidden" name="action" value="verify_paystack">
                            <button type="submit" class="cart-button">Verify with Paystack</button>
                        </form>
                    <?php else: ?>
                        <p class="muted-note">Mobile Money orders can only be marked paid after server-side verification with Paystack.</p>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>
</section>
</body>
</html>
