<?php
require_once __DIR__ . '/includes/session.php';
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/includes/security.php';

$message = null;
$message_type = 'success';
$old = [
    'customer_name' => '',
    'phone' => '',
    'email' => '',
    'category' => 'feedback',
    'subject' => '',
    'message' => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $old = [
        'customer_name' => trim((string) ($_POST['customer_name'] ?? '')),
        'phone' => trim((string) ($_POST['phone'] ?? '')),
        'email' => trim((string) ($_POST['email'] ?? '')),
        'category' => (string) ($_POST['category'] ?? 'feedback'),
        'subject' => trim((string) ($_POST['subject'] ?? '')),
        'message' => trim((string) ($_POST['message'] ?? '')),
    ];

    $honeypot = trim((string) ($_POST['website'] ?? ''));
    $last_submitted = (int) ($_SESSION['last_feedback_at'] ?? 0);

    if (!csrf_token_is_valid($_POST['csrf_token'] ?? null)) {
        $message = 'Your feedback could not be verified. Please try again.';
        $message_type = 'error';
    } elseif ($honeypot !== '') {
        $message = 'Your submission could not be accepted.';
        $message_type = 'error';
    } elseif ($last_submitted > 0 && (time() - $last_submitted) < 10) {
        $message = 'Please wait a few seconds before submitting another feedback message.';
        $message_type = 'warning';
    } else {
        $allowed = ['complaint', 'suggestion', 'feedback', 'product', 'delivery', 'payment'];
        if (
            $old['customer_name'] === '' || mb_strlen($old['customer_name']) > 100
            || mb_strlen($old['phone']) > 20
            || ($old['email'] !== '' && (!filter_var($old['email'], FILTER_VALIDATE_EMAIL) || mb_strlen($old['email']) > 100))
            || !in_array($old['category'], $allowed, true)
            || $old['subject'] === '' || mb_strlen($old['subject']) > 150
            || $old['message'] === '' || mb_strlen($old['message']) > 2000
        ) {
            $message = 'Please complete all required feedback fields with valid information.';
            $message_type = 'error';
        } else {
            try {
                $stmt = mysqli_prepare($conn, 'INSERT INTO feedback (customer_name, phone, email, category, subject, message) VALUES (?, ?, ?, ?, ?, ?)');
                if (!$stmt) {
                    throw new RuntimeException('Feedback preparation failed.');
                }
                mysqli_stmt_bind_param(
                    $stmt,
                    'ssssss',
                    $old['customer_name'],
                    $old['phone'],
                    $old['email'],
                    $old['category'],
                    $old['subject'],
                    $old['message']
                );
                if (mysqli_stmt_execute($stmt)) {
                    $_SESSION['last_feedback_at'] = time();
                    $message = 'Thank you. Your feedback was submitted and is pending review.';
                    $old = [
                        'customer_name' => '',
                        'phone' => '',
                        'email' => '',
                        'category' => 'feedback',
                        'subject' => '',
                        'message' => '',
                    ];
                } else {
                    $message = 'Feedback could not be submitted right now.';
                    $message_type = 'error';
                }
            } catch (Throwable $exception) {
                error_log('Cr. Blaze Bakery feedback submit error: ' . $exception->getMessage());
                $message = 'Feedback could not be submitted right now.';
                $message_type = 'error';
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Feedback - Cr. Blaze Bakery</title>
    <link rel="stylesheet" href="assets/style.css">
</head>
<body>
<?php require __DIR__ . '/includes/customer_nav.php'; ?>
<section class="cart-section">
    <h2>Complaints and Feedback</h2>
    <p>Share a complaint, product review, delivery note, or suggestion with our team.</p>

    <?php if ($message): ?>
        <p class="cart-message cart-message-<?php echo e($message_type); ?>">
            <?php echo e($message); ?>
        </p>
    <?php endif; ?>

    <div class="checkout-form">
        <form method="POST" action="feedback.php">
            <input type="hidden" name="csrf_token" value="<?php echo e(csrf_token()); ?>">
            <div class="hp-field" aria-hidden="true">
                <label for="website">Website</label>
                <input id="website" name="website" type="text" tabindex="-1" autocomplete="off">
            </div>

            <label for="customer_name">Full name</label>
            <input id="customer_name" name="customer_name" maxlength="100" value="<?php echo e($old['customer_name']); ?>" required>

            <label for="phone">Phone number (optional)</label>
            <input id="phone" name="phone" maxlength="20" type="tel" value="<?php echo e($old['phone']); ?>">

            <label for="email">Email address (optional)</label>
            <input id="email" name="email" maxlength="100" type="email" value="<?php echo e($old['email']); ?>">

            <label for="category">Category</label>
            <select id="category" name="category" required>
                <option value="complaint" <?php echo $old['category'] === 'complaint' ? 'selected' : ''; ?>>Complaint</option>
                <option value="suggestion" <?php echo $old['category'] === 'suggestion' ? 'selected' : ''; ?>>Suggestion</option>
                <option value="feedback" <?php echo $old['category'] === 'feedback' ? 'selected' : ''; ?>>General feedback</option>
                <option value="product" <?php echo $old['category'] === 'product' ? 'selected' : ''; ?>>Product complaint</option>
                <option value="delivery" <?php echo $old['category'] === 'delivery' ? 'selected' : ''; ?>>Delivery complaint</option>
                <option value="payment" <?php echo $old['category'] === 'payment' ? 'selected' : ''; ?>>Payment complaint</option>
            </select>

            <label for="subject">Subject</label>
            <input id="subject" name="subject" maxlength="150" value="<?php echo e($old['subject']); ?>" required>

            <label for="message">Message</label>
            <textarea id="message" name="message" maxlength="2000" required><?php echo e($old['message']); ?></textarea>

            <button type="submit" class="checkout-button">Submit Feedback</button>
        </form>
    </div>
    <p><a href="index.php">Return to homepage</a></p>
</section>
<footer>
    <p>&copy; 2026 Cr. Blaze Bakery. All rights reserved.</p>
</footer>
</body>
</html>
