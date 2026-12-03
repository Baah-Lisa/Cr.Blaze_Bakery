<?php
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../includes/admin_auth.php';
require_admin();

function scalar_query(mysqli $conn, string $query): float
{
    try {
        $result = mysqli_query($conn, $query);
        $row = $result ? mysqli_fetch_row($result) : [0];
        return (float) ($row[0] ?? 0);
    } catch (Throwable $exception) {
        error_log('Cr. Blaze Bakery dashboard query error: ' . $exception->getMessage());
        return 0.0;
    }
}

$total_products = (int) scalar_query($conn, 'SELECT COUNT(*) FROM products WHERE is_active = 1');
$total_orders = (int) scalar_query($conn, 'SELECT COUNT(*) FROM orders');
$pending_orders = (int) scalar_query($conn, "SELECT COUNT(*) FROM orders WHERE status = 'Pending'");
$paid_orders = (int) scalar_query($conn, "SELECT COUNT(*) FROM orders WHERE payment_status = 'paid' AND status <> 'Cancelled'");
$delivered_orders = (int) scalar_query($conn, "SELECT COUNT(*) FROM orders WHERE status = 'Delivered'");
$low_stock_count = (int) scalar_query($conn, 'SELECT COUNT(*) FROM products WHERE is_active = 1 AND stock <= 5');
$open_feedback_count = (int) scalar_query($conn, "SELECT COUNT(*) FROM feedback WHERE status IN ('pending', 'under_review')");
$verified_sales = scalar_query($conn, "SELECT COALESCE(SUM(total_amount), 0) FROM orders WHERE payment_status = 'paid' AND status <> 'Cancelled'");

$low_stock_products = [];
$low_res = mysqli_query($conn, 'SELECT id, name, stock FROM products WHERE is_active = 1 AND stock <= 5 ORDER BY stock ASC, name ASC LIMIT 10');
if ($low_res) {
    while ($row = mysqli_fetch_assoc($low_res)) {
        $low_stock_products[] = $row;
    }
}

$recent_orders = [];
$orders_res = mysqli_query($conn, 'SELECT id, order_reference, customer_name, total_amount, payment_method, payment_status, status, order_date FROM orders ORDER BY order_date DESC LIMIT 5');
if ($orders_res) {
    while ($row = mysqli_fetch_assoc($orders_res)) {
        $recent_orders[] = $row;
    }
}

$recent_feedback = [];
try {
    $fb_res = mysqli_query($conn, 'SELECT id, customer_name, category, subject, status, submitted_at FROM feedback ORDER BY submitted_at DESC LIMIT 5');
    if ($fb_res) {
        while ($row = mysqli_fetch_assoc($fb_res)) {
            $recent_feedback[] = $row;
        }
    }
} catch (Throwable $exception) {
    error_log('Cr. Blaze Bakery dashboard feedback query error: ' . $exception->getMessage());
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard - Cr. Blaze Bakery</title>
    <link rel="stylesheet" href="../assets/style.css">
</head>
<body>
<?php require __DIR__ . '/../includes/admin_nav.php'; ?>
<section class="cart-section">
    <h2>Administrator Dashboard</h2>

    <div class="products">
        <div class="product stat-card"><h3>Active Products</h3><p class="stat-value"><?php echo $total_products; ?></p></div>
        <div class="product stat-card"><h3>Total Orders</h3><p class="stat-value"><?php echo $total_orders; ?></p></div>
        <div class="product stat-card"><h3>Pending Orders</h3><p class="stat-value"><?php echo $pending_orders; ?></p></div>
        <div class="product stat-card"><h3>Verified Paid Orders</h3><p class="stat-value"><?php echo $paid_orders; ?></p></div>
        <div class="product stat-card"><h3>Delivered Orders</h3><p class="stat-value"><?php echo $delivered_orders; ?></p></div>
        <div class="product stat-card"><h3>Verified Paid Sales</h3><p class="stat-value">GH&#8373;<?php echo number_format($verified_sales, 2); ?></p></div>
        <div class="product stat-card"><h3>Low-Stock Items</h3><p class="stat-value"><?php echo $low_stock_count; ?></p></div>
        <div class="product stat-card"><h3>Open Feedback</h3><p class="stat-value"><?php echo $open_feedback_count; ?></p></div>
    </div>

    <div class="admin-panel">
        <h3>Low-Stock Products (5 or fewer)</h3>
        <?php if (!$low_stock_products): ?>
            <p class="empty-state">All active products currently have sufficient stock.</p>
        <?php else: ?>
            <table class="data-table">
                <thead>
                    <tr><th>Product</th><th>Remaining Stock</th><th>Action</th></tr>
                </thead>
                <tbody>
                    <?php foreach ($low_stock_products as $item): ?>
                        <tr>
                            <td><?php echo e($item['name']); ?></td>
                            <td><span class="badge <?php echo (int) $item['stock'] === 0 ? 'badge-danger' : 'badge-warning'; ?>"><?php echo (int) $item['stock']; ?></span></td>
                            <td><a href="products.php?edit=<?php echo (int) $item['id']; ?>">Restock</a></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>

    <div class="admin-panel">
        <h3>Recent Orders</h3>
        <?php if (!$recent_orders): ?>
            <p class="empty-state">No orders have been placed yet.</p>
        <?php else: ?>
            <table class="data-table">
                <thead>
                    <tr><th>Reference</th><th>Customer</th><th>Total</th><th>Order Status</th><th>Payment</th><th>Date</th><th>Details</th></tr>
                </thead>
                <tbody>
                    <?php foreach ($recent_orders as $order): ?>
                        <tr>
                            <td><?php echo e($order['order_reference']); ?></td>
                            <td><?php echo e($order['customer_name']); ?></td>
                            <td>GH&#8373;<?php echo number_format((float) $order['total_amount'], 2); ?></td>
                            <td><span class="badge"><?php echo e($order['status']); ?></span></td>
                            <td><?php echo e(strtoupper($order['payment_method']) . ' / ' . $order['payment_status']); ?></td>
                            <td><?php echo e($order['order_date']); ?></td>
                            <td><a href="order_details.php?id=<?php echo (int) $order['id']; ?>">View</a></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <p style="margin-top:10px;"><a href="orders.php">View all orders</a></p>
        <?php endif; ?>
    </div>

    <div class="admin-panel">
        <h3>Recent Customer Feedback</h3>
        <?php if (!$recent_feedback): ?>
            <p class="empty-state">No customer feedback or complaints submitted yet.</p>
        <?php else: ?>
            <table class="data-table">
                <thead>
                    <tr><th>Subject</th><th>Customer</th><th>Category</th><th>Status</th><th>Submitted</th></tr>
                </thead>
                <tbody>
                    <?php foreach ($recent_feedback as $fb): ?>
                        <tr>
                            <td><?php echo e($fb['subject']); ?></td>
                            <td><?php echo e($fb['customer_name']); ?></td>
                            <td><?php echo e($fb['category']); ?></td>
                            <td><span class="badge"><?php echo e($fb['status']); ?></span></td>
                            <td><?php echo e($fb['submitted_at']); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <p style="margin-top:10px;"><a href="feedback.php">Manage feedback</a></p>
        <?php endif; ?>
    </div>
</section>
</body>
</html>
