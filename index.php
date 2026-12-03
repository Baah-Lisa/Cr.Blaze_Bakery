<?php
require_once __DIR__ . '/includes/session.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/includes/security.php';

$products = [];
$load_error = null;
try {
    $result = mysqli_query($conn, 'SELECT id, name, description, price, image, stock FROM products WHERE is_active = 1 ORDER BY id ASC');
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $products[] = $row;
        }
    }
} catch (Throwable $exception) {
    error_log('Cr. Blaze Bakery product loading failed: ' . $exception->getMessage());
    $load_error = 'Products are temporarily unavailable. Please try again shortly.';
}

$flash_message = get_flash_message();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Cr. Blaze Bakery</title>
    <link rel="stylesheet" href="assets/style.css">
</head>
<body>
    <?php require __DIR__ . '/includes/customer_nav.php'; ?>

    <section class="welcome">
        <h1>Welcome to Cr. Blaze Bakery!</h1>
        <p>Delicious treats, freshly prepared to make your day sweeter.</p>
        <a href="#products" class="shop-button">Explore Our Products</a>
    </section>

    <section id="products" class="products-section">
        <h2>Our Products</h2>
        <p>Discover our delicious bakery treats.</p>

        <?php if ($flash_message): ?>
            <p class="cart-message cart-message-<?php echo e($flash_message['type']); ?>">
                <?php echo e($flash_message['message']); ?>
            </p>
        <?php endif; ?>

        <?php if ($load_error): ?>
            <p class="cart-message cart-message-error"><?php echo e($load_error); ?></p>
        <?php elseif (!$products): ?>
            <p class="empty-state">No products are currently available. Please check back soon.</p>
        <?php else: ?>
            <div class="products">
                <?php foreach ($products as $product): ?>
                    <?php
                    $image_file = basename((string) ($product['image'] ?? ''));
                    if (!preg_match('/^[A-Za-z0-9._-]+$/', $image_file) || !is_file(__DIR__ . '/images/' . $image_file)) {
                        $image_file = 'cookies.jpg';
                    }
                    $image_path = 'images/' . rawurlencode($image_file);
                    $stock = (int) $product['stock'];
                    ?>
                    <div class="product">
                        <img src="<?php echo e($image_path); ?>" alt="<?php echo e($product['name']); ?>">
                        <h3><?php echo e($product['name']); ?></h3>
                        <p><?php echo e($product['description'] ?? ''); ?></p>
                        <p class="price-tag">GH&#8373;<?php echo number_format((float) $product['price'], 2); ?></p>
                        <p>
                            <?php if ($stock > 0): ?>
                                Available: <?php echo $stock; ?>
                            <?php else: ?>
                                <span class="badge badge-danger">Out of stock</span>
                            <?php endif; ?>
                        </p>
                        <form action="add_to_cart.php" method="POST">
                            <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
                            <input type="hidden" name="product_id" value="<?php echo (int) $product['id']; ?>">
                            <button type="submit" class="cart-button" <?php echo $stock < 1 ? 'disabled' : ''; ?>>
                                <?php echo $stock < 1 ? 'Out of Stock' : 'Add to Cart'; ?>
                            </button>
                        </form>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>

    <section id="about" class="about-section">
        <h2>About Us</h2>
        <p>
            Cr. Blaze Bakery is dedicated to bringing you delicious treats made with love.
            We believe every bite should bring happiness.
        </p>
    </section>

    <section id="contact" class="contact-section">
        <h2>Contact Us</h2>
        <p>Have questions, feedback, or want to check on an order?</p>
        <p>We would love to hear from you! <a href="feedback.php">Send us feedback</a> or <a href="track_order.php">track your order</a>.</p>
    </section>

    <footer>
        <p>&copy; 2026 Cr. Blaze Bakery. All rights reserved.</p>
    </footer>
</body>
</html>
