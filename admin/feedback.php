<?php
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../includes/admin_auth.php';
require_once __DIR__ . '/../includes/audit.php';
require_admin();

$message = null;
$message_type = 'success';
$allowed_statuses = ['pending', 'under_review', 'resolved', 'closed'];
$allowed_categories = ['complaint', 'suggestion', 'feedback', 'product', 'delivery', 'payment'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!admin_csrf_is_valid($_POST['csrf_token'] ?? null)) {
        $message = 'Your request could not be verified.';
        $message_type = 'error';
    } else {
        $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
        $status = (string) ($_POST['status'] ?? '');
        $notes = trim((string) ($_POST['internal_notes'] ?? ''));
        $resolution = trim((string) ($_POST['resolution_details'] ?? ''));

        if (!$id || !in_array($status, $allowed_statuses, true) || mb_strlen($notes) > 2000 || mb_strlen($resolution) > 2000) {
            $message = 'Please select a valid feedback status and keep notes under 2,000 characters.';
            $message_type = 'error';
        } else {
            $stmt = mysqli_prepare($conn, 'UPDATE feedback SET status = ?, internal_notes = ?, resolution_details = ?, updated_at = CURRENT_TIMESTAMP WHERE id = ?');
            if ($stmt) {
                mysqli_stmt_bind_param($stmt, 'sssi', $status, $notes, $resolution, $id);
                if (mysqli_stmt_execute($stmt)) {
                    $message = 'Feedback #' . $id . ' updated to ' . $status . '.';
                    audit_log($conn, 'feedback.update', 'Updated feedback #' . $id . ' status to ' . $status, (string) $id);
                } else {
                    $message = 'Feedback could not be updated.';
                    $message_type = 'error';
                }
            }
        }
    }
}

$filter_status = (string) ($_GET['status'] ?? '');
$filter_category = (string) ($_GET['category'] ?? '');
$where = [];
$params = [];
$types = '';

if (in_array($filter_status, $allowed_statuses, true)) {
    $where[] = 'status = ?';
    $params[] = $filter_status;
    $types .= 's';
}
if (in_array($filter_category, $allowed_categories, true)) {
    $where[] = 'category = ?';
    $params[] = $filter_category;
    $types .= 's';
}

$query = 'SELECT * FROM feedback';
if ($where) {
    $query .= ' WHERE ' . implode(' AND ', $where);
}
$query .= ' ORDER BY submitted_at DESC';

$stmt = mysqli_prepare($conn, $query);
if ($stmt && $params) {
    mysqli_stmt_bind_param($stmt, $types, ...$params);
}
$rows = false;
if ($stmt) {
    mysqli_stmt_execute($stmt);
    $rows = mysqli_stmt_get_result($stmt);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Feedback Management - Cr. Blaze Bakery</title>
    <link rel="stylesheet" href="../assets/style.css">
</head>
<body>
<?php require __DIR__ . '/../includes/admin_nav.php'; ?>
<section class="cart-section">
    <h2>Complaints and Feedback</h2>
    <?php if ($message): ?>
        <p class="cart-message cart-message-<?php echo e($message_type); ?>"><?php echo e($message); ?></p>
    <?php endif; ?>

    <div class="checkout-form">
        <form method="GET" action="feedback.php">
            <label for="status">Status</label>
            <select id="status" name="status">
                <option value="">All statuses</option>
                <?php foreach ($allowed_statuses as $status): ?>
                    <option value="<?php echo e($status); ?>" <?php echo $filter_status === $status ? 'selected' : ''; ?>><?php echo e(ucwords(str_replace('_', ' ', $status))); ?></option>
                <?php endforeach; ?>
            </select>

            <label for="category">Category</label>
            <select id="category" name="category">
                <option value="">All categories</option>
                <?php foreach ($allowed_categories as $cat): ?>
                    <option value="<?php echo e($cat); ?>" <?php echo $filter_category === $cat ? 'selected' : ''; ?>><?php echo e(ucfirst($cat)); ?></option>
                <?php endforeach; ?>
            </select>

            <button type="submit" class="checkout-button">Filter</button>
            <p style="margin-top:8px;"><a href="feedback.php">Reset</a></p>
        </form>
    </div>

    <?php if (!$rows || mysqli_num_rows($rows) === 0): ?>
        <p class="empty-state">No feedback submissions matched your filters.</p>
    <?php else: ?>
        <?php while ($row = mysqli_fetch_assoc($rows)): ?>
            <div class="cart-item">
                <h3>
                    <?php echo e($row['subject']); ?>
                    <span class="badge"><?php echo e($row['category']); ?></span>
                    <span class="badge <?php echo $row['status'] === 'resolved' || $row['status'] === 'closed' ? 'badge-success' : 'badge-warning'; ?>">
                        <?php echo e(str_replace('_', ' ', $row['status'])); ?>
                    </span>
                </h3>
                <p>
                    From: <strong><?php echo e($row['customer_name']); ?></strong>
                    <?php if (!empty($row['phone'])): ?> | Phone: <?php echo e($row['phone']); ?><?php endif; ?>
                    <?php if (!empty($row['email'])): ?> | Email: <?php echo e($row['email']); ?><?php endif; ?>
                </p>
                <p>Submitted: <?php echo e($row['submitted_at']); ?><?php if (!empty($row['updated_at'])): ?> | Updated: <?php echo e($row['updated_at']); ?><?php endif; ?></p>
                <p><?php echo nl2br(e($row['message'])); ?></p>

                <form method="POST" action="feedback.php">
                    <input type="hidden" name="csrf_token" value="<?php echo e(admin_csrf_token()); ?>">
                    <input type="hidden" name="id" value="<?php echo (int) $row['id']; ?>">

                    <label>Status</label>
                    <select name="status">
                        <?php foreach ($allowed_statuses as $status): ?>
                            <option value="<?php echo e($status); ?>" <?php echo $row['status'] === $status ? 'selected' : ''; ?>><?php echo e(ucwords(str_replace('_', ' ', $status))); ?></option>
                        <?php endforeach; ?>
                    </select>

                    <label>Internal notes</label>
                    <textarea name="internal_notes" maxlength="2000"><?php echo e($row['internal_notes'] ?? ''); ?></textarea>

                    <label>Resolution details</label>
                    <textarea name="resolution_details" maxlength="2000"><?php echo e($row['resolution_details'] ?? ''); ?></textarea>

                    <button type="submit" class="cart-button">Update Feedback</button>
                </form>
            </div>
        <?php endwhile; ?>
    <?php endif; ?>
</section>
</body>
</html>
