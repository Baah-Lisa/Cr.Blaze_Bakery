<?php
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../includes/admin_auth.php';
require_admin();

$period = (string) ($_GET['period'] ?? 'month');
$status = (string) ($_GET['status'] ?? '');
$payment = (string) ($_GET['payment'] ?? '');
$from = (string) ($_GET['date_from'] ?? '');
$to = (string) ($_GET['date_to'] ?? '');

$allowed_periods = ['today', 'week', 'month', 'year', 'all', 'custom'];
if (!in_array($period, $allowed_periods, true)) {
    $period = 'month';
}

$where = [];
$params = [];
$types = '';
$date_column = 'o.order_date';

if ($period === 'today') {
    $where[] = 'DATE(' . $date_column . ') = CURDATE()';
} elseif ($period === 'week') {
    $where[] = $date_column . ' >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)';
} elseif ($period === 'month') {
    $where[] = $date_column . ' >= DATE_FORMAT(CURDATE(), "%Y-%m-01")';
} elseif ($period === 'year') {
    $where[] = $date_column . ' >= MAKEDATE(YEAR(CURDATE()), 1)';
} elseif ($period === 'custom') {
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)) {
        $where[] = $date_column . ' >= ?';
        $params[] = $from . ' 00:00:00';
        $types .= 's';
    }
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $to)) {
        $where[] = $date_column . ' < DATE_ADD(?, INTERVAL 1 DAY)';
        $params[] = $to . ' 00:00:00';
        $types .= 's';
    }
}

if (in_array($status, ['Pending', 'Confirmed', 'Processing', 'Ready for Delivery', 'Delivered', 'Cancelled'], true)) {
    $where[] = 'o.status = ?';
    $params[] = $status;
    $types .= 's';
}
if (in_array($payment, ['cod', 'momo'], true)) {
    $where[] = 'o.payment_method = ?';
    $params[] = $payment;
    $types .= 's';
}

$where_sql = $where ? ' WHERE ' . implode(' AND ', $where) : '';
$and_prefix = $where ? ' AND ' : ' WHERE ';

$execute_prepared = function (mysqli $conn, string $sql, string $types, array $params) {
    $stmt = mysqli_prepare($conn, $sql);
    if (!$stmt) {
        return false;
    }
    if ($params) {
        mysqli_stmt_bind_param($stmt, $types, ...$params);
    }
    mysqli_stmt_execute($stmt);
    return mysqli_stmt_get_result($stmt);
};

$base = 'FROM orders o' . $where_sql;
$metrics_result = [];
$metric_sql = [
    'orders' => 'SELECT COUNT(*) ' . $base,
    'verified_paid_orders' => 'SELECT COUNT(*) ' . $base . $and_prefix . 'o.payment_status = "paid" AND o.status <> "Cancelled"',
    'verified_paid_sales' => 'SELECT COALESCE(SUM(o.total_amount), 0) ' . $base . $and_prefix . 'o.payment_status = "paid" AND o.status <> "Cancelled"',
    'pending' => 'SELECT COUNT(*) ' . $base . $and_prefix . 'o.status = "Pending"',
    'completed' => 'SELECT COUNT(*) ' . $base . $and_prefix . 'o.status = "Delivered"',
    'cancelled' => 'SELECT COUNT(*) ' . $base . $and_prefix . 'o.status = "Cancelled"',
];

foreach ($metric_sql as $key => $sql) {
    $result = $execute_prepared($conn, $sql, $types, $params);
    $row = $result ? mysqli_fetch_row($result) : [0];
    $metrics_result[$key] = (float) ($row[0] ?? 0);
}

$customers_row = mysqli_fetch_row(mysqli_query($conn, 'SELECT COUNT(*) FROM customers'));
$customers = (int) ($customers_row[0] ?? 0);

$best_rows = [];
$best_res = $execute_prepared(
    $conn,
    'SELECT p.name, SUM(oi.quantity) AS sold, SUM(CASE WHEN o.payment_status = "paid" THEN oi.quantity * oi.price ELSE 0 END) AS paid_revenue, SUM(oi.quantity * oi.price) AS gross_ordered_value
     FROM order_items oi
     JOIN products p ON p.id = oi.product_id
     JOIN orders o ON o.id = oi.order_id'
    . $where_sql . $and_prefix . 'o.status <> "Cancelled"
     GROUP BY p.id, p.name
     ORDER BY sold DESC LIMIT 10',
    $types,
    $params
);
if ($best_res) {
    while ($row = mysqli_fetch_assoc($best_res)) {
        $best_rows[] = $row;
    }
}

$stock_rows = [];
$stock_res = mysqli_query($conn, 'SELECT name, price, stock, is_active FROM products ORDER BY stock ASC, name ASC');
if ($stock_res) {
    while ($row = mysqli_fetch_assoc($stock_res)) {
        $stock_rows[] = $row;
    }
}

$low_rows = [];
$low_res = mysqli_query($conn, 'SELECT name, stock FROM products WHERE is_active = 1 AND stock <= 5 ORDER BY stock ASC, name ASC');
if ($low_res) {
    while ($row = mysqli_fetch_assoc($low_res)) {
        $low_rows[] = $row;
    }
}

$method_rows = [];
$methods_res = $execute_prepared(
    $conn,
    'SELECT o.payment_method, o.payment_status, COUNT(*) AS order_count, COALESCE(SUM(CASE WHEN o.payment_status = "paid" AND o.status <> "Cancelled" THEN o.total_amount ELSE 0 END), 0) AS paid_total '
    . $base . ' GROUP BY o.payment_method, o.payment_status ORDER BY o.payment_method, o.payment_status',
    $types,
    $params
);
if ($methods_res) {
    while ($row = mysqli_fetch_assoc($methods_res)) {
        $method_rows[] = $row;
    }
}

$sales_over_time = [];
$timeline_res = $execute_prepared(
    $conn,
    'SELECT DATE(o.order_date) AS sale_day,
            COUNT(*) AS total_orders,
            SUM(CASE WHEN o.payment_status = "paid" AND o.status <> "Cancelled" THEN 1 ELSE 0 END) AS paid_orders,
            COALESCE(SUM(CASE WHEN o.payment_status = "paid" AND o.status <> "Cancelled" THEN o.total_amount ELSE 0 END), 0) AS verified_paid_sales
     ' . $base . '
     GROUP BY DATE(o.order_date)
     ORDER BY sale_day DESC LIMIT 60',
    $types,
    $params
);
if ($timeline_res) {
    while ($row = mysqli_fetch_assoc($timeline_res)) {
        $sales_over_time[] = $row;
    }
}

$filtered_orders = [];
$orders_res = $execute_prepared(
    $conn,
    'SELECT o.order_reference, o.customer_name, o.phone, o.town, o.total_amount, o.payment_method, o.payment_status, o.status, o.order_date '
    . $base . ' ORDER BY o.order_date DESC LIMIT 500',
    $types,
    $params
);
if ($orders_res) {
    while ($row = mysqli_fetch_assoc($orders_res)) {
        $filtered_orders[] = $row;
    }
}

if (($_GET['export'] ?? '') === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="cr-blaze-bakery-report.csv"');
    $out = fopen('php://output', 'w');

    fputcsv($out, ['Section', 'Metric / Reference', 'Value / Details', 'Extra']);
    fputcsv($out, ['Summary', 'Total Orders', (int) $metrics_result['orders'], '']);
    fputcsv($out, ['Summary', 'Verified Paid Orders', (int) $metrics_result['verified_paid_orders'], 'Excludes unpaid and cancelled orders']);
    fputcsv($out, ['Summary', 'Verified Paid Sales (GHS)', number_format($metrics_result['verified_paid_sales'], 2, '.', ''), 'Only payment_status=paid and non-cancelled']);
    fputcsv($out, ['Summary', 'Pending Orders', (int) $metrics_result['pending'], '']);
    fputcsv($out, ['Summary', 'Delivered Orders', (int) $metrics_result['completed'], '']);
    fputcsv($out, ['Summary', 'Cancelled Orders', (int) $metrics_result['cancelled'], '']);
    fputcsv($out, ['Summary', 'Total Customers', $customers, '']);

    foreach ($sales_over_time as $day) {
        fputcsv($out, [
            'Sales Over Time',
            csv_safe_cell($day['sale_day']),
            number_format((float) $day['verified_paid_sales'], 2, '.', ''),
            'Orders: ' . (int) $day['total_orders'] . ', Paid: ' . (int) $day['paid_orders'],
        ]);
    }

    foreach ($best_rows as $prod) {
        fputcsv($out, [
            'Best-Selling Products',
            csv_safe_cell($prod['name']),
            'Units sold: ' . (int) $prod['sold'],
            'Verified paid revenue GHS ' . number_format((float) $prod['paid_revenue'], 2, '.', ''),
        ]);
    }

    foreach ($filtered_orders as $ord) {
        fputcsv($out, [
            'Filtered Orders',
            csv_safe_cell($ord['order_reference']),
            csv_safe_cell($ord['customer_name'] . ' (' . $ord['phone'] . ')'),
            csv_safe_cell($ord['status'] . ' | ' . $ord['payment_method'] . '/' . $ord['payment_status'] . ' | GHS ' . number_format((float) $ord['total_amount'], 2, '.', '') . ' | ' . $ord['order_date']),
        ]);
    }

    fclose($out);
    exit();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reports and Analytics - Cr. Blaze Bakery</title>
    <link rel="stylesheet" href="../assets/style.css">
</head>
<body>
<?php require __DIR__ . '/../includes/admin_nav.php'; ?>
<section class="cart-section">
    <h2>Reports and Analytics</h2>
    <p class="no-print">
        <a href="reports.php?<?php echo e(http_build_query(array_merge($_GET, ['export' => 'csv']))); ?>" class="cart-button">Export CSV</a>
        <a href="#" onclick="window.print();return false;" class="cart-button secondary-button">Print Report</a>
    </p>

    <div class="checkout-form no-print">
        <form method="GET" action="reports.php">
            <label for="period">Period</label>
            <select id="period" name="period">
                <option value="today" <?php echo $period === 'today' ? 'selected' : ''; ?>>Today</option>
                <option value="week" <?php echo $period === 'week' ? 'selected' : ''; ?>>Last 7 days</option>
                <option value="month" <?php echo $period === 'month' ? 'selected' : ''; ?>>This month</option>
                <option value="year" <?php echo $period === 'year' ? 'selected' : ''; ?>>This year</option>
                <option value="all" <?php echo $period === 'all' ? 'selected' : ''; ?>>All time</option>
                <option value="custom" <?php echo $period === 'custom' ? 'selected' : ''; ?>>Custom range</option>
            </select>

            <label for="date_from">From</label>
            <input id="date_from" type="date" name="date_from" value="<?php echo e($from); ?>">

            <label for="date_to">To</label>
            <input id="date_to" type="date" name="date_to" value="<?php echo e($to); ?>">

            <label for="status">Order status</label>
            <select id="status" name="status">
                <option value="">All statuses</option>
                <?php foreach (['Pending', 'Confirmed', 'Processing', 'Ready for Delivery', 'Delivered', 'Cancelled'] as $option): ?>
                    <option value="<?php echo e($option); ?>" <?php echo $status === $option ? 'selected' : ''; ?>><?php echo e($option); ?></option>
                <?php endforeach; ?>
            </select>

            <label for="payment">Payment method</label>
            <select id="payment" name="payment">
                <option value="">All payment methods</option>
                <option value="cod" <?php echo $payment === 'cod' ? 'selected' : ''; ?>>Cash on Delivery</option>
                <option value="momo" <?php echo $payment === 'momo' ? 'selected' : ''; ?>>Mobile Money</option>
            </select>

            <button type="submit" class="checkout-button">Apply Filters</button>
        </form>
    </div>

    <div class="products">
        <div class="product stat-card"><h3>Verified Paid Sales</h3><p class="stat-value">GH&#8373;<?php echo number_format($metrics_result['verified_paid_sales'], 2); ?></p></div>
        <div class="product stat-card"><h3>Verified Paid Orders</h3><p class="stat-value"><?php echo (int) $metrics_result['verified_paid_orders']; ?></p></div>
        <div class="product stat-card"><h3>Total Orders</h3><p class="stat-value"><?php echo (int) $metrics_result['orders']; ?></p></div>
        <div class="product stat-card"><h3>Pending Orders</h3><p class="stat-value"><?php echo (int) $metrics_result['pending']; ?></p></div>
        <div class="product stat-card"><h3>Delivered Orders</h3><p class="stat-value"><?php echo (int) $metrics_result['completed']; ?></p></div>
        <div class="product stat-card"><h3>Cancelled Orders</h3><p class="stat-value"><?php echo (int) $metrics_result['cancelled']; ?></p></div>
        <div class="product stat-card"><h3>Customers</h3><p class="stat-value"><?php echo $customers; ?></p></div>
    </div>

    <div class="admin-panel">
        <h3>How These Reports Are Calculated</h3>
        <p class="muted-note">
            <strong>Verified Paid Sales</strong> and <strong>Verified Paid Orders</strong> count only orders where <code>payment_status = 'paid'</code> and <code>status &lt;&gt; 'Cancelled'</code>.
            Unpaid Cash on Delivery, pending Mobile Money, failed, refunded, and cancelled orders are excluded from paid revenue and are never double-counted.
        </p>
    </div>

    <div class="admin-panel">
        <h3>Sales Over Time</h3>
        <?php if (!$sales_over_time): ?>
            <p class="empty-state">No orders matched the selected filters.</p>
        <?php else: ?>
            <table class="data-table">
                <thead>
                    <tr><th>Date</th><th>Total Orders</th><th>Verified Paid Orders</th><th>Verified Paid Sales</th></tr>
                </thead>
                <tbody>
                    <?php foreach ($sales_over_time as $day): ?>
                        <tr>
                            <td><?php echo e($day['sale_day']); ?></td>
                            <td><?php echo (int) $day['total_orders']; ?></td>
                            <td><?php echo (int) $day['paid_orders']; ?></td>
                            <td>GH&#8373;<?php echo number_format((float) $day['verified_paid_sales'], 2); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>

    <div class="admin-panel">
        <h3>Best-Selling Products (Excludes Cancelled Orders)</h3>
        <?php if (!$best_rows): ?>
            <p class="empty-state">No non-cancelled product sales found for the selected filters.</p>
        <?php else: ?>
            <table class="data-table">
                <thead>
                    <tr><th>Product</th><th>Units Sold</th><th>Verified Paid Revenue</th><th>Total Ordered Value</th></tr>
                </thead>
                <tbody>
                    <?php foreach ($best_rows as $row): ?>
                        <tr>
                            <td><?php echo e($row['name']); ?></td>
                            <td><?php echo (int) $row['sold']; ?></td>
                            <td>GH&#8373;<?php echo number_format((float) $row['paid_revenue'], 2); ?></td>
                            <td>GH&#8373;<?php echo number_format((float) $row['gross_ordered_value'], 2); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>

    <div class="admin-panel">
        <h3>Payment Method &amp; Status Breakdown</h3>
        <?php if (!$method_rows): ?>
            <p class="empty-state">No payment records matched the selected filters.</p>
        <?php else: ?>
            <table class="data-table">
                <thead>
                    <tr><th>Method</th><th>Payment Status</th><th>Orders</th><th>Verified Paid Amount</th></tr>
                </thead>
                <tbody>
                    <?php foreach ($method_rows as $row): ?>
                        <tr>
                            <td><?php echo e($row['payment_method'] === 'momo' ? 'Mobile Money' : 'Cash on Delivery'); ?></td>
                            <td><?php echo e($row['payment_status']); ?></td>
                            <td><?php echo (int) $row['order_count']; ?></td>
                            <td>GH&#8373;<?php echo number_format((float) $row['paid_total'], 2); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>

    <div class="admin-panel">
        <h3>Current Stock Levels</h3>
        <?php if (!$stock_rows): ?>
            <p class="empty-state">No products found in inventory.</p>
        <?php else: ?>
            <table class="data-table">
                <thead>
                    <tr><th>Product</th><th>Unit Price</th><th>Stock</th><th>State</th></tr>
                </thead>
                <tbody>
                    <?php foreach ($stock_rows as $row): ?>
                        <?php $qty = (int) $row['stock']; ?>
                        <tr>
                            <td><?php echo e($row['name']); ?></td>
                            <td>GH&#8373;<?php echo number_format((float) $row['price'], 2); ?></td>
                            <td><?php echo $qty; ?></td>
                            <td>
                                <?php if (!(int) $row['is_active']): ?>
                                    <span class="badge badge-danger">Inactive</span>
                                <?php elseif ($qty === 0): ?>
                                    <span class="badge badge-danger">Out of stock</span>
                                <?php elseif ($qty <= 5): ?>
                                    <span class="badge badge-warning">Low stock</span>
                                <?php else: ?>
                                    <span class="badge badge-success">In stock</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>

    <div class="admin-panel">
        <h3>Low-Stock Alert List (5 or fewer)</h3>
        <?php if (!$low_rows): ?>
            <p class="empty-state">No active products are currently low in stock.</p>
        <?php else: ?>
            <table class="data-table">
                <thead>
                    <tr><th>Product</th><th>Remaining Stock</th></tr>
                </thead>
                <tbody>
                    <?php foreach ($low_rows as $row): ?>
                        <tr>
                            <td><?php echo e($row['name']); ?></td>
                            <td><?php echo (int) $row['stock']; ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>
</section>
</body>
</html>
