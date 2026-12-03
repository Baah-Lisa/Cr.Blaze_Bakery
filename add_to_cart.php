<?php
require_once __DIR__ . '/includes/session.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/includes/security.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_token_is_valid($_POST['csrf_token'] ?? null)) {
        set_flash_message('error', 'Your request could not be verified. Please try again.');
        header('Location: index.php#products');
        exit();
    }

    $product_id = filter_input(INPUT_POST, 'product_id', FILTER_VALIDATE_INT);

    if (!$product_id || $product_id < 1) {
        set_flash_message('error', 'That product could not be added to your cart.');
        header('Location: index.php#products');
        exit();
    }

    try {
        $stmt = mysqli_prepare($conn, 'SELECT id, name, price, stock FROM products WHERE id = ? AND is_active = 1');
        if (!$stmt) {
            throw new RuntimeException('Product query preparation failed.');
        }

        mysqli_stmt_bind_param($stmt, 'i', $product_id);
        mysqli_stmt_execute($stmt);
        $product = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));

        if ($product && (int) $product['stock'] > 0) {
            if (!isset($_SESSION['cart']) || !is_array($_SESSION['cart'])) {
                $_SESSION['cart'] = [];
            }

            if (!isset($_SESSION['cart'][$product_id])) {
                $_SESSION['cart'][$product_id] = 1;
                set_flash_message('success', $product['name'] . ' was added to your cart.');
            } elseif ((int) $_SESSION['cart'][$product_id] < (int) $product['stock']) {
                $_SESSION['cart'][$product_id] = (int) $_SESSION['cart'][$product_id] + 1;
                set_flash_message('success', $product['name'] . ' quantity increased in your cart.');
            } else {
                set_flash_message('warning', 'You already have the maximum available quantity of ' . $product['name'] . ' in your cart.');
            }
        } else {
            set_flash_message('error', 'That product is unavailable.');
        }
    } catch (Throwable $exception) {
        error_log('Cr. Blaze Bakery add_to_cart error: ' . $exception->getMessage());
        set_flash_message('error', 'Could not update your cart right now. Please try again.');
    }

    header('Location: index.php#products');
    exit();
}

header('Location: index.php');
exit();
