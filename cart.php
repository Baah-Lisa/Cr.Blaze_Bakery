<?php
require_once __DIR__ . '/includes/session.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/includes/security.php';

$cart = $_SESSION['cart'] ?? [];
$cart_items = [];
$total = 0.0;
$notices = [];

if (!empty($cart) && is_array($cart)) {
    try {
        $stmt = mysqli_prepare($conn, 'SELECT id, name, price, stock, is_active FROM products WHERE id = ?');
        if ($stmt) {
            foreach ($cart as $product_id => $quantity) {
                $product_id = (int) $product_id;
                $quantity = (int) $quantity;
                if ($product_id < 1 || $quantity < 1) {
                    unset($_SESSION['cart'][$product_id]);
                    continue;
                }

                mysqli_stmt_bind_param($stmt, 'i', $product_id);
                mysqli_stmt_execute($stmt);
                $product = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

                if (!$product || !(int) $product['is_active']) {
                    unset($_SESSION['cart'][$product_id]);
                    $notices[] = 'An unavailable product was removed from your cart.';
                    continue;
                }

                $stock = (int) $product['stock'];
                if ($stock < 1) {
                    unset($_SESSION['cart'][$product_id]);
                    $notices[] = $product['name'] . ' is out of stock and was removed from your cart.';
                    continue;
                }

                if ($quantity > $stock) {
                    $quantity = $stock;
                    $_SESSION['cart'][$product_id] = $stock;
                    $notices[] = $product['name'] . ' quantity was adjusted to available stock (' . $stock . ').';
                }

                $subtotal = (float) $product['price'] * $quantity;
                $total += $subtotal;
                $cart_items[] = [
                    'id' => $product_id,
                    'name' => $product['name'],
                    'price' => (float) $product['price'],
                    'stock' => $stock,
                    'quantity' => $quantity,
                    'subtotal' => $subtotal,
                ];
            }
        }
    } catch (Throwable $exception) {
        error_log('Cr. Blaze Bakery cart load error: ' . $exception->getMessage());
        $notices[] = 'Some cart items could not be verified right now.';
    }
}

$flash_message = get_flash_message();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Shopping Cart - Cr. Blaze Bakery</title>
    <link rel="stylesheet" href="assets/style.css">
</head>
<body>
<?php require __DIR__ . '/includes/customer_nav.php'; ?>
<section class="cart-section">
    <h2>My Shopping Cart</h2>

    <?php if ($flash_message): ?>
        <p class="cart-message cart-message-<?php echo e($flash_message['type']); ?>">
            <?php echo e($flash_message['message']); ?>
        </p>
    <?php endif; ?>

    <?php foreach ($notices as $notice): ?>
        <p class="cart-message cart-message-warning"><?php echo e($notice); ?></p>
    <?php endforeach; ?>

    <?php if (empty($cart_items)): ?>
        <p class="empty-state">Your shopping cart is empty.</p>
        <p><a href="index.php#products" class="shop-button">Continue Shopping</a></p>
    <?php else: ?>
        <?php foreach ($cart_items as $item): ?>
            <div class="cart-item">
                <h3><?php echo e($item['name']); ?></h3>
                <p>Price: GH&#8373;<?php echo number_format($item['price'], 2); ?> | Available stock: <?php echo (int) $item['stock']; ?></p>

                <form action="update_cart.php" method="POST" class="inline-form">
                    <input type="hidden" name="product_id" value="<?php echo (int) $item['id']; ?>">
                    <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
                    <label for="quantity-<?php echo (int) $item['id']; ?>">Quantity:</label>
                    <input id="quantity-<?php echo (int) $item['id']; ?>" type="number" name="quantity" value="<?php echo (int) $item['quantity']; ?>" min="1" max="<?php echo (int) $item['stock']; ?>" required>
                    <button type="submit" class="cart-button">Update Quantity</button>
                </form>

                <form action="update_cart.php" method="POST" class="inline-form">
                    <input type="hidden" name="action" value="remove">
                    <input type="hidden" name="product_id" value="<?php echo (int) $item['id']; ?>">
                    <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
                    <button type="submit" class="cart-button secondary-button">Remove</button>
                </form>

                <p><strong>Subtotal: GH&#8373;<?php echo number_format($item['subtotal'], 2); ?></strong></p>
            </div>
        <?php endforeach; ?>

        <div class="cart-summary-box">
            <h3>Total: GH&#8373;<?php echo number_format($total, 2); ?></h3>
            <div class="action-row">
                <a href="checkout.php" class="shop-button">Proceed to Checkout</a>
                <form action="update_cart.php" method="POST" style="display:inline;">
                    <input type="hidden" name="action" value="clear">
                    <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
                    <button type="submit" class="cart-button secondary-button">Clear Cart</button>
                </form>
            </div>
            <p style="margin-top: 16px;"><a href="index.php#products">Continue Shopping</a></p>
        </div>
    <?php endif; ?>
</section>
<footer>
    <p>&copy; 2026 Cr. Blaze Bakery. All rights reserved.</p>
</footer>
</body>
</html>
