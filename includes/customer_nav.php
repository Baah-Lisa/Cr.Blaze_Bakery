<?php
$cart_count = 0;
if (!empty($_SESSION['cart']) && is_array($_SESSION['cart'])) {
    foreach ($_SESSION['cart'] as $qty) {
        $cart_count += max(0, (int) $qty);
    }
}
?>
<nav class="navbar">
    <a href="index.php">Home</a>
    <a href="index.php#products">Our Products</a>
    <a href="index.php#about">About Us</a>
    <a href="index.php#contact">Contact</a>
    <a href="feedback.php">Feedback</a>
    <a href="cart.php">View Cart<?php echo $cart_count > 0 ? ' (' . $cart_count . ')' : ''; ?></a>
    <a href="track_order.php">Track Order</a>
</nav>
<header class="site-header">
    <img src="images/logo.jpg" alt="Cr. Blaze Bakery Logo" class="logo">
    <div>
        <h2>Cr. Blaze Bakery</h2>
        <p>Freshly baked happiness, made with love!</p>
    </div>
</header>
