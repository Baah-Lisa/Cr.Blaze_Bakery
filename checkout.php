<?php
require_once __DIR__ . '/includes/session.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/security.php';

$cart = $_SESSION['cart'] ?? [];
$items = [];
$total = 0.0;
$error = null;
$notices = [];
$paystack_configured = (bool) getenv('PAYSTACK_SECRET_KEY');

if (empty($cart) || !is_array($cart)) {
    $error = 'Your cart is empty. Add a product before checking out.';
} else {
    try {
        $stmt = mysqli_prepare($conn, 'SELECT id, name, price, stock, is_active FROM products WHERE id = ?');
        if (!$stmt) {
            $error = 'Checkout is temporarily unavailable.';
        } else {
            foreach ($cart as $product_id => $requested_quantity) {
                $product_id = (int) $product_id;
                $requested_quantity = (int) $requested_quantity;
                if ($product_id < 1 || $requested_quantity < 1) {
                    unset($_SESSION['cart'][$product_id]);
                    continue;
                }

                mysqli_stmt_bind_param($stmt, 'i', $product_id);
                mysqli_stmt_execute($stmt);
                $product = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

                if (!$product || !(int) $product['is_active'] || (int) $product['stock'] < 1) {
                    unset($_SESSION['cart'][$product_id]);
                    $notices[] = 'An unavailable item was removed from your cart.';
                    continue;
                }

                $stock = (int) $product['stock'];
                $quantity = min($requested_quantity, $stock);
                if ($quantity !== $requested_quantity) {
                    $_SESSION['cart'][$product_id] = $quantity;
                    $notices[] = $product['name'] . ' quantity was adjusted to available stock (' . $stock . ').';
                }

                $subtotal = (float) $product['price'] * $quantity;
                $items[] = ['product' => $product, 'quantity' => $quantity, 'subtotal' => $subtotal];
                $total += $subtotal;
            }

            if (!$items && !$error) {
                $error = 'The products in your cart are no longer available.';
            }
        }
    } catch (Throwable $exception) {
        error_log('Cr. Blaze Bakery checkout error: ' . $exception->getMessage());
        $error = 'Checkout is temporarily unavailable.';
    }
}

$_SESSION['checkout_key'] ??= bin2hex(random_bytes(32));
$flash_message = get_flash_message();
$old = $_SESSION['checkout_old'] ?? [];
unset($_SESSION['checkout_old']);
if (!is_array($old)) {
    $old = [];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Checkout - Cr. Blaze Bakery</title>
    <link rel="stylesheet" href="assets/style.css">
</head>
<body>
<?php require __DIR__ . '/includes/customer_nav.php'; ?>
<section class="cart-section">
    <h2>Checkout</h2>

    <?php if ($flash_message): ?>
        <p class="cart-message cart-message-<?php echo e($flash_message['type']); ?>">
            <?php echo e($flash_message['message']); ?>
        </p>
    <?php endif; ?>

    <?php foreach ($notices as $notice): ?>
        <p class="cart-message cart-message-warning"><?php echo e($notice); ?></p>
    <?php endforeach; ?>

    <?php if ($error): ?>
        <p class="cart-message cart-message-error"><?php echo e($error); ?></p>
        <p><a href="cart.php" class="shop-button">Return to cart</a></p>
    <?php else: ?>
        <div class="checkout-form">
            <h3>Order total: GH&#8373;<?php echo number_format($total, 2); ?></h3>
            <p>Delivery is available throughout Nsawam. Enter your community and street below; house number is optional.</p>

            <div class="checkout-summary">
                <h3>Order summary</h3>
                <?php foreach ($items as $item): ?>
                    <p><?php echo e($item['product']['name']); ?> &times; <?php echo (int) $item['quantity']; ?> &mdash; GH&#8373;<?php echo number_format($item['subtotal'], 2); ?></p>
                <?php endforeach; ?>
            </div>

            <form action="place_order.php" method="POST">
                <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
                <input type="hidden" name="checkout_key" value="<?php echo e($_SESSION['checkout_key']); ?>">

                <label for="full_name">Full name</label>
                <input id="full_name" name="full_name" type="text" maxlength="100" autocomplete="name" value="<?php echo e($old['full_name'] ?? ''); ?>" required>

                <label for="phone">Phone number</label>
                <input id="phone" name="phone" type="tel" maxlength="20" autocomplete="tel" value="<?php echo e($old['phone'] ?? ''); ?>" required>

                <label for="email">Email address <span>(required for Mobile Money)</span></label>
                <input id="email" name="email" type="email" maxlength="100" autocomplete="email" value="<?php echo e($old['email'] ?? ''); ?>">

                <p>Town: <strong>Nsawam</strong> (fixed)</p>

                <label for="community">Community</label>
                <input id="community" name="community" type="text" maxlength="150" autocomplete="address-level3" value="<?php echo e($old['community'] ?? ''); ?>" required>

                <label for="street">Street name</label>
                <input id="street" name="street" type="text" maxlength="150" autocomplete="address-line1" value="<?php echo e($old['street'] ?? ''); ?>" required>

                <label for="house_number">House number (optional)</label>
                <input id="house_number" name="house_number" type="text" maxlength="30" autocomplete="address-line2" value="<?php echo e($old['house_number'] ?? ''); ?>">

                <label for="delivery_directions">Additional directions or landmark (optional)</label>
                <textarea id="delivery_directions" name="delivery_directions" maxlength="300" autocomplete="off"><?php echo e($old['delivery_directions'] ?? ''); ?></textarea>

                <label for="payment_method">Payment method</label>
                <select id="payment_method" name="payment_method" required>
                    <option value="cod" <?php echo ($old['payment_method'] ?? 'cod') === 'cod' ? 'selected' : ''; ?>>Cash on Delivery</option>
                    <option value="momo" <?php echo ($old['payment_method'] ?? '') === 'momo' ? 'selected' : ''; ?>>Mobile Money<?php echo $paystack_configured ? '' : ' (pending verification mode)'; ?></option>
                </select>
                <?php if (!$paystack_configured): ?>
                    <p id="momo-warning" class="cart-message cart-message-warning" hidden>
                        Mobile Money credentials are not configured yet. A Mobile Money order will remain pending until a configured payment provider verifies payment.
                    </p>
                <?php endif; ?>

                <label class="checkbox-label">
                    <input type="checkbox" name="delivery_confirmed" value="1" <?php echo ($old['delivery_confirmed'] ?? '') === '1' ? 'checked' : ''; ?> required>
                    I confirm this address is within Nsawam.
                </label>

                <button type="submit" class="checkout-button">Place Order</button>
            </form>
        </div>
    <?php endif; ?>
</section>
<?php if (!$error): ?>
<script>
    const paymentMethod = document.getElementById('payment_method');
    const emailField = document.getElementById('email');
    const momoWarning = document.getElementById('momo-warning');

    function updatePaymentRequirements() {
        const isMomo = paymentMethod.value === 'momo';
        emailField.required = isMomo;
        if (momoWarning) {
            momoWarning.hidden = !isMomo;
        }
    }

    paymentMethod.addEventListener('change', updatePaymentRequirements);
    updatePaymentRequirements();
</script>
<?php endif; ?>
<footer>
    <p>&copy; 2026 Cr. Blaze Bakery. All rights reserved.</p>
</footer>
</body>
</html>
