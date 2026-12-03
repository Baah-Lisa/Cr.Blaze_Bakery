<?php
require_once __DIR__ . '/includes/session.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/security.php';
require_once __DIR__ . '/includes/paystack.php';
require_once __DIR__ . '/includes/notifications.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !csrf_token_is_valid($_POST['csrf_token'] ?? null)) {
    set_flash_message('error', 'Your request could not be verified. Please try again.');
    header('Location: checkout.php');
    exit();
}

$posted_key = (string) ($_POST['checkout_key'] ?? '');
$last_completed = $_SESSION['last_completed_order'] ?? null;
if (
    is_array($last_completed)
    && !empty($last_completed['key'])
    && !empty($last_completed['ref'])
    && hash_equals((string) $last_completed['key'], $posted_key)
) {
    header('Location: order_confirmation.php?ref=' . rawurlencode((string) $last_completed['ref']));
    exit();
}

if (empty($_SESSION['checkout_key']) || !hash_equals((string) $_SESSION['checkout_key'], $posted_key)) {
    set_flash_message('error', 'This checkout session has expired. Please review your order and try again.');
    header('Location: checkout.php');
    exit();
}

$full_name = trim((string) ($_POST['full_name'] ?? ''));
$phone = trim((string) ($_POST['phone'] ?? ''));
$email = trim((string) ($_POST['email'] ?? ''));
$delivery_address = normalize_delivery_address($_POST);
$town = $delivery_address['town'];
$community = $delivery_address['community'];
$street = $delivery_address['street'];
$house_number = $delivery_address['house_number'];
$delivery_directions = trim((string) ($_POST['delivery_directions'] ?? ''));
$address = implode(', ', array_filter(
    [$house_number, $street, $community, $town, $delivery_directions],
    static fn(string $part): bool => $part !== ''
));
$payment_method = $_POST['payment_method'] ?? '';
$delivery_confirmed = ($_POST['delivery_confirmed'] ?? '') === '1';

$_SESSION['checkout_old'] = [
    'full_name' => $full_name,
    'phone' => $phone,
    'email' => $email,
    'community' => $community,
    'street' => $street,
    'house_number' => $house_number,
    'delivery_directions' => $delivery_directions,
    'payment_method' => $payment_method,
    'delivery_confirmed' => $delivery_confirmed ? '1' : '',
];

// Validate required customer, delivery, and payment inputs server-side.
if (
    $full_name === '' || mb_strlen($full_name) > 100
    || $phone === '' || mb_strlen($phone) > 20
    || ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) || mb_strlen($email) > 100
    || ($payment_method === 'momo' && $email === '')
    || !$delivery_address['is_valid']
    || mb_strlen($delivery_directions) > 300
    || mb_strlen($address) > 500
    || !in_array($payment_method, ['cod', 'momo'], true)
    || !$delivery_confirmed
) {
    set_flash_message('error', 'Please provide your community and street, complete the required checkout fields, and confirm the delivery location.');
    header('Location: checkout.php');
    exit();
}

$cart = $_SESSION['cart'] ?? [];
if (!$cart || !is_array($cart)) {
    unset($_SESSION['checkout_old']);
    set_flash_message('error', 'Your cart is empty.');
    header('Location: cart.php');
    exit();
}

try {
    $existing_stmt = mysqli_prepare($conn, 'SELECT order_reference FROM orders WHERE idempotency_key = ? LIMIT 1');
    if ($existing_stmt) {
        $existing_key = (string) $_SESSION['checkout_key'];
        mysqli_stmt_bind_param($existing_stmt, 's', $existing_key);
        mysqli_stmt_execute($existing_stmt);
        $existing_order = mysqli_fetch_assoc(mysqli_stmt_get_result($existing_stmt));
        if ($existing_order && !empty($existing_order['order_reference'])) {
            $_SESSION['cart'] = [];
            $_SESSION['last_completed_order'] = ['key' => $existing_key, 'ref' => $existing_order['order_reference']];
            unset($_SESSION['checkout_key'], $_SESSION['checkout_old']);
            header('Location: order_confirmation.php?ref=' . rawurlencode($existing_order['order_reference']));
            exit();
        }
    }
} catch (Throwable $exception) {
    error_log('Cr. Blaze Bakery idempotency lookup error: ' . $exception->getMessage());
}

$order_reference = 'CB-' . strtoupper(bin2hex(random_bytes(6)));
$payment_status = 'pending';
$order_status = 'Pending';

mysqli_begin_transaction($conn);
$transaction_active = true;

try {
    $customer_lookup = mysqli_prepare($conn, 'SELECT id, email FROM customers WHERE phone = ? ORDER BY id DESC LIMIT 1');
    $customer_id = 0;
    if ($customer_lookup) {
        mysqli_stmt_bind_param($customer_lookup, 's', $phone);
        mysqli_stmt_execute($customer_lookup);
        $existing_customer = mysqli_fetch_assoc(mysqli_stmt_get_result($customer_lookup));
        if ($existing_customer) {
            $customer_id = (int) $existing_customer['id'];
            $effective_email = $email !== '' ? $email : (string) ($existing_customer['email'] ?? '');
            $customer_update = mysqli_prepare($conn, 'UPDATE customers SET full_name = ?, email = ?, address = ?, town = ?, street = ?, house_number = ?, delivery_directions = ? WHERE id = ?');
            if ($customer_update) {
                mysqli_stmt_bind_param($customer_update, 'sssssssi', $full_name, $effective_email, $address, $town, $street, $house_number, $delivery_directions, $customer_id);
                mysqli_stmt_execute($customer_update);
            }
        }
    }

    if ($customer_id < 1) {
        $customer_stmt = mysqli_prepare($conn, 'INSERT INTO customers (full_name, phone, email, address, town, street, house_number, delivery_directions) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
        if (!$customer_stmt) {
            throw new RuntimeException('Customer preparation failed.');
        }
        mysqli_stmt_bind_param($customer_stmt, 'ssssssss', $full_name, $phone, $email, $address, $town, $street, $house_number, $delivery_directions);
        if (!mysqli_stmt_execute($customer_stmt)) {
            throw new RuntimeException('Customer insert failed.');
        }
        $customer_id = (int) mysqli_insert_id($conn);
    }

    $total = 0.0;
    $validated_items = [];
    $product_stmt = mysqli_prepare($conn, 'SELECT id, price, stock, is_active FROM products WHERE id = ? FOR UPDATE');
    if (!$product_stmt) {
        throw new RuntimeException('Product preparation failed.');
    }

    foreach ($cart as $product_id => $requested_quantity) {
        $product_id = (int) $product_id;
        $quantity = (int) $requested_quantity;
        mysqli_stmt_bind_param($product_stmt, 'i', $product_id);
        if (!mysqli_stmt_execute($product_stmt)) {
            throw new RuntimeException('Product lookup failed.');
        }
        $product = mysqli_fetch_assoc(mysqli_stmt_get_result($product_stmt));

        if (!$product || !(int) $product['is_active'] || $quantity < 1 || $quantity > (int) $product['stock']) {
            throw new RuntimeException('Product availability changed. Please review your cart.');
        }

        $price = (float) $product['price'];
        $total += $price * $quantity;
        $validated_items[] = ['product_id' => $product_id, 'quantity' => $quantity, 'price' => $price];
    }

    if (!$validated_items) {
        throw new RuntimeException('Your cart is empty.');
    }

    $order_stmt = mysqli_prepare($conn, 'INSERT INTO orders (order_reference, customer_id, customer_name, phone, address, town, street, house_number, delivery_directions, delivery_location, total_amount, payment_method, payment_status, status, idempotency_key) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
    if (!$order_stmt) {
        throw new RuntimeException('Order preparation failed.');
    }
    $idempotency_key = (string) $_SESSION['checkout_key'];
    mysqli_stmt_bind_param(
        $order_stmt,
        'sisssssssssdsss',
        $order_reference,
        $customer_id,
        $full_name,
        $phone,
        $address,
        $town,
        $street,
        $house_number,
        $delivery_directions,
        $community,
        $total,
        $payment_method,
        $payment_status,
        $order_status,
        $idempotency_key
    );
    if (!mysqli_stmt_execute($order_stmt)) {
        throw new RuntimeException('Order insert failed.');
    }
    $order_id = (int) mysqli_insert_id($conn);

    $item_stmt = mysqli_prepare($conn, 'INSERT INTO order_items (order_id, product_id, quantity, price) VALUES (?, ?, ?, ?)');
    $stock_stmt = mysqli_prepare($conn, 'UPDATE products SET stock = stock - ? WHERE id = ? AND stock >= ?');
    if (!$item_stmt || !$stock_stmt) {
        throw new RuntimeException('Order item preparation failed.');
    }

    foreach ($validated_items as $item) {
        mysqli_stmt_bind_param($item_stmt, 'iiid', $order_id, $item['product_id'], $item['quantity'], $item['price']);
        if (!mysqli_stmt_execute($item_stmt)) {
            throw new RuntimeException('Order item insert failed.');
        }
        mysqli_stmt_bind_param($stock_stmt, 'iii', $item['quantity'], $item['product_id'], $item['quantity']);
        if (!mysqli_stmt_execute($stock_stmt)) {
            throw new RuntimeException('Stock update failed.');
        }
        if (mysqli_stmt_affected_rows($stock_stmt) !== 1) {
            throw new RuntimeException('Stock changed while placing the order.');
        }
    }

    mysqli_commit($conn);
    $transaction_active = false;
    $_SESSION['cart'] = [];
    $_SESSION['last_completed_order'] = ['key' => $idempotency_key, 'ref' => $order_reference];
    unset($_SESSION['checkout_key'], $_SESSION['checkout_old']);

    if ($payment_method === 'cod') {
        send_order_notifications($conn, [
            'id' => $order_id,
            'order_reference' => $order_reference,
            'total_amount' => $total,
            'payment_status' => 'pending',
            'status' => $order_status,
        ], $email, $phone);
    }

    if ($payment_method === 'momo' && getenv('PAYSTACK_SECRET_KEY') && $email !== '') {
        $callback_url = rtrim((string) (getenv('BLAZE_PUBLIC_URL') ?: 'http://localhost/Cr.blaze_bakery'), '/') . '/payment_callback.php';
        $payment = paystack_initialize($email, $total, $order_reference, $callback_url);
        $authorization_url = $payment['data']['authorization_url'] ?? null;
        $payment_reference = $payment['data']['reference'] ?? null;
        if ($authorization_url && $payment_reference) {
            $payment_stmt = mysqli_prepare($conn, 'UPDATE orders SET payment_reference = ? WHERE id = ?');
            if ($payment_stmt) {
                mysqli_stmt_bind_param($payment_stmt, 'si', $payment_reference, $order_id);
                if (mysqli_stmt_execute($payment_stmt) && mysqli_stmt_affected_rows($payment_stmt) === 1) {
                    header('Location: ' . $authorization_url);
                    exit();
                }
            }
            error_log('Cr. Blaze Bakery payment reference could not be saved for order ' . $order_reference . '.');
        }
        set_flash_message('warning', 'Your order was recorded, but Mobile Money payment could not be initialized right now. Payment remains pending.');
    }

    header('Location: order_confirmation.php?ref=' . rawurlencode($order_reference));
    exit();
} catch (Throwable $exception) {
    if ($transaction_active) {
        mysqli_rollback($conn);
    }
    error_log('Cr. Blaze Bakery order error: ' . $exception->getMessage());
    set_flash_message('error', $exception->getMessage() === 'Product availability changed. Please review your cart.'
        ? 'Some items in your cart are no longer available in that quantity. Please review your cart.'
        : 'We could not place your order right now. Please try again or contact the bakery.');
    header('Location: checkout.php');
    exit();
}
