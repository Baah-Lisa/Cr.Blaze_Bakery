<?php
require_once __DIR__ . '/includes/session.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/includes/security.php';
require_once __DIR__ . '/includes/paystack.php';
require_once __DIR__ . '/includes/notifications.php';
require_once __DIR__ . '/includes/audit.php';

$reference = strtoupper(trim((string) ($_GET['reference'] ?? $_GET['trxref'] ?? '')));
$verified = false;
$order_reference = null;

if (preg_match('/^CB-[A-F0-9]{12}$/', $reference)) {
    $response = paystack_verify($reference);
    $data = $response['data'] ?? null;
    if (($response['status'] ?? false) === true && is_array($data) && ($data['status'] ?? '') === 'success') {
        $transaction_active = false;
        try {
            mysqli_begin_transaction($conn);
            $transaction_active = true;

            $stmt = mysqli_prepare(
                $conn,
                'SELECT o.id, o.order_reference, o.total_amount, o.payment_status, o.status, o.customer_name, o.phone, o.address, c.email FROM orders o LEFT JOIN customers c ON c.id = o.customer_id WHERE o.payment_reference = ? AND o.payment_method = "momo" LIMIT 1 FOR UPDATE'
            );
            if ($stmt) {
                mysqli_stmt_bind_param($stmt, 's', $reference);
                mysqli_stmt_execute($stmt);
                $order = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

                $amount_matches = $order
                    && ($data['reference'] ?? '') === $reference
                    && (int) ($data['amount'] ?? 0) === (int) round((float) $order['total_amount'] * 100)
                    && strtoupper((string) ($data['currency'] ?? '')) === 'GHS'
                    && ($order['status'] ?? '') !== 'Cancelled'
                    && ($order['payment_status'] ?? '') !== 'refunded';

                if ($amount_matches) {
                    $order_reference = $order['order_reference'];
                    if ($order['payment_status'] === 'paid') {
                        mysqli_commit($conn);
                        $transaction_active = false;
                        $verified = true;
                    } else {
                        $update = mysqli_prepare($conn, 'UPDATE orders SET payment_status = "paid", payment_verified_at = CURRENT_TIMESTAMP WHERE id = ? AND payment_status <> "paid"');
                        if ($update) {
                            mysqli_stmt_bind_param($update, 'i', $order['id']);
                            $executed = mysqli_stmt_execute($update);
                            $changed = $executed && mysqli_stmt_affected_rows($update) === 1;
                            mysqli_commit($conn);
                            $transaction_active = false;
                            $verified = $executed;

                            if ($changed) {
                                $order['payment_status'] = 'paid';
                                send_order_notifications($conn, $order, (string) ($order['email'] ?? ''), (string) $order['phone']);
                                audit_log($conn, 'payment.verify', 'Verified Mobile Money payment for order ' . $order['order_reference'], (string) $order['id']);
                            }
                        }
                    }
                }
            }

            if ($transaction_active) {
                mysqli_rollback($conn);
            }
        } catch (Throwable $exception) {
            if ($transaction_active) {
                mysqli_rollback($conn);
            }
            error_log('Cr. Blaze Bakery payment verification error: ' . $exception->getMessage());
            $verified = false;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Payment Status - Cr. Blaze Bakery</title>
    <link rel="stylesheet" href="assets/style.css">
</head>
<body>
<?php require __DIR__ . '/includes/customer_nav.php'; ?>
<section class="cart-section">
    <div class="cart-item">
        <?php if ($verified): ?>
            <h2>Payment Verified</h2>
            <p class="cart-message cart-message-success">Your Mobile Money payment was verified successfully.</p>
            <?php if ($order_reference): ?>
                <p>Order Reference: <strong><?php echo e($order_reference); ?></strong></p>
                <p><a href="order_confirmation.php?ref=<?php echo rawurlencode($order_reference); ?>" class="shop-button">View Order Confirmation</a></p>
            <?php endif; ?>
        <?php else: ?>
            <h2>Payment Not Verified</h2>
            <p class="cart-message cart-message-error">We could not verify this payment. Your order remains pending. Please contact the bakery if money was deducted.</p>
        <?php endif; ?>
    </div>
    <p><a href="track_order.php">Track an Order</a> | <a href="index.php#products">Continue Shopping</a></p>
</section>
<footer>
    <p>&copy; 2026 Cr. Blaze Bakery. All rights reserved.</p>
</footer>
</body>
</html>
