<?php
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../includes/admin_auth.php';
require_admin();

$search = trim((string) ($_GET['q'] ?? ''));
$sql = 'SELECT c.id, c.full_name, c.phone, c.email, c.address, c.town, c.street, c.house_number, c.delivery_directions,
               (SELECT latest.delivery_location FROM orders latest WHERE latest.customer_id = c.id ORDER BY latest.order_date DESC, latest.id DESC LIMIT 1) AS latest_community,
               COUNT(o.id) AS order_count,
               COALESCE(SUM(CASE WHEN o.payment_status = "paid" AND o.status <> "Cancelled" THEN o.total_amount ELSE 0 END), 0) AS paid_total
        FROM customers c
        LEFT JOIN orders o ON o.customer_id = c.id';
$params = [];
$types = '';

if ($search !== '') {
    $like = '%' . $search . '%';
    $sql .= ' WHERE c.full_name LIKE ? OR c.phone LIKE ? OR c.email LIKE ? OR c.town LIKE ?
              OR EXISTS (SELECT 1 FROM orders community_search WHERE community_search.customer_id = c.id AND community_search.delivery_location LIKE ?)';
    $params = [$like, $like, $like, $like, $like];
    $types = 'sssss';
}

$sql .= ' GROUP BY c.id ORDER BY order_count DESC, c.full_name ASC';
$stmt = mysqli_prepare($conn, $sql);
if ($stmt && $params) {
    mysqli_stmt_bind_param($stmt, $types, ...$params);
}
$result = false;
if ($stmt) {
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Customers - Cr. Blaze Bakery</title>
    <link rel="stylesheet" href="../assets/style.css">
</head>
<body>
<?php require __DIR__ . '/../includes/admin_nav.php'; ?>
<section class="cart-section">
    <h2>Customers</h2>

    <div class="checkout-form">
        <form method="GET" action="customers.php">
            <label for="q">Search customers</label>
            <input id="q" name="q" type="text" maxlength="100" value="<?php echo e($search); ?>" placeholder="Name, phone, email, or community">
            <button type="submit" class="checkout-button">Search</button>
            <p style="margin-top:8px;"><a href="customers.php">Reset</a></p>
        </form>
    </div>

    <?php if (!$result || mysqli_num_rows($result) === 0): ?>
        <p class="empty-state">No customers matched your search.</p>
    <?php else: ?>
        <?php while ($customer = mysqli_fetch_assoc($result)): ?>
            <div class="cart-item">
                <h3><?php echo e($customer['full_name']); ?></h3>
                <p>
                    Phone: <?php echo e($customer['phone']); ?>
                    <?php if (!empty($customer['email'])): ?> | Email: <?php echo e($customer['email']); ?><?php endif; ?>
                </p>
                <p>Orders: <strong><?php echo (int) $customer['order_count']; ?></strong> | Verified Paid Spend: <strong>GH&#8373;<?php echo number_format((float) $customer['paid_total'], 2); ?></strong></p>
                <p>Town (customer profile, as recorded): <?php echo e($customer['town'] ?? ''); ?></p>
                <p>Most recent order community/delivery location: <?php echo e(($customer['latest_community'] ?? '') !== '' ? $customer['latest_community'] : 'Not recorded'); ?></p>
                <p>Street: <?php echo e($customer['street'] ?? ''); ?> | House number: <?php echo e(($customer['house_number'] ?? '') !== '' ? $customer['house_number'] : 'Not provided'); ?></p>
                <?php if (!empty($customer['address'])): ?>
                    <p>Full saved address: <?php echo e($customer['address']); ?></p>
                <?php endif; ?>
                <?php if (!empty($customer['delivery_directions'])): ?>
                    <p>Directions: <?php echo e($customer['delivery_directions']); ?></p>
                <?php endif; ?>
            </div>
        <?php endwhile; ?>
    <?php endif; ?>
</section>
</body>
</html>
