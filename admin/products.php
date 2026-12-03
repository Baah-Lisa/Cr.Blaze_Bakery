<?php
require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../db.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../includes/admin_auth.php';
require_once __DIR__ . '/../includes/audit.php';
require_admin();

$message = null;
$message_type = 'success';
$editing = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!admin_csrf_is_valid($_POST['csrf_token'] ?? null)) {
        $message = 'Your request could not be verified.';
        $message_type = 'error';
    } else {
        $action = $_POST['action'] ?? '';
        $product_id = filter_input(INPUT_POST, 'product_id', FILTER_VALIDATE_INT);

        if ($action === 'delete' && $product_id) {
            try {
                $stmt = mysqli_prepare($conn, 'DELETE FROM products WHERE id = ?');
                if ($stmt) {
                    mysqli_stmt_bind_param($stmt, 'i', $product_id);
                    if (mysqli_stmt_execute($stmt) && mysqli_stmt_affected_rows($stmt) === 1) {
                        $message = 'Product deleted.';
                        audit_log($conn, 'product.delete', 'Deleted product #' . $product_id, (string) $product_id);
                    } else {
                        $message = 'Product could not be deleted.';
                        $message_type = 'error';
                    }
                }
            } catch (Throwable $exception) {
                error_log('Cr. Blaze Bakery product delete note: ' . $exception->getMessage());
                $message = 'Product is linked to existing orders and cannot be hard-deleted. Use Deactivate instead.';
                $message_type = 'warning';
            }
        } elseif ($action === 'toggle_active' && $product_id) {
            $new_state = ($_POST['new_state'] ?? '0') === '1' ? 1 : 0;
            $stmt = mysqli_prepare($conn, 'UPDATE products SET is_active = ? WHERE id = ?');
            if ($stmt) {
                mysqli_stmt_bind_param($stmt, 'ii', $new_state, $product_id);
                if (mysqli_stmt_execute($stmt)) {
                    $label = $new_state ? 'activated' : 'deactivated';
                    $message = 'Product ' . $label . '.';
                    audit_log($conn, $new_state ? 'product.activate' : 'product.deactivate', ucfirst($label) . ' product #' . $product_id, (string) $product_id);
                }
            }
        } elseif ($action === 'save') {
            $name = trim((string) ($_POST['name'] ?? ''));
            $description = trim((string) ($_POST['description'] ?? ''));
            $price = filter_input(INPUT_POST, 'price', FILTER_VALIDATE_FLOAT);
            $stock = filter_input(INPUT_POST, 'stock', FILTER_VALIDATE_INT);

            if ($name === '' || mb_strlen($name) > 100 || mb_strlen($description) > 2000 || $price === false || $price <= 0 || $stock === false || $stock < 0) {
                $message = 'Enter a valid name, price greater than 0, and non-negative stock quantity.';
                $message_type = 'error';
            } else {
                $price = round((float) $price, 2);
                $image_name = null;
                if (!empty($_FILES['image']['tmp_name'])) {
                    if ($_FILES['image']['error'] !== UPLOAD_ERR_OK || $_FILES['image']['size'] > 2 * 1024 * 1024) {
                        $message = 'The image must be uploaded cleanly and be no larger than 2 MB.';
                        $message_type = 'error';
                    } else {
                        $finfo = new finfo(FILEINFO_MIME_TYPE);
                        $mime = $finfo->file($_FILES['image']['tmp_name']);
                        $extensions = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
                        if (!isset($extensions[$mime]) || !is_uploaded_file($_FILES['image']['tmp_name'])) {
                            $message = 'Only JPG, PNG, and WebP images are allowed.';
                            $message_type = 'error';
                        } else {
                            $image_name = bin2hex(random_bytes(16)) . '.' . $extensions[$mime];
                            if (!move_uploaded_file($_FILES['image']['tmp_name'], __DIR__ . '/../images/' . $image_name)) {
                                $message = 'The uploaded image could not be saved.';
                                $message_type = 'error';
                                $image_name = null;
                            }
                        }
                    }
                }

                if (!$message) {
                    try {
                        if ($product_id) {
                            if ($image_name) {
                                $stmt = mysqli_prepare($conn, 'UPDATE products SET name = ?, description = ?, price = ?, stock = ?, image = ? WHERE id = ?');
                                mysqli_stmt_bind_param($stmt, 'ssdisi', $name, $description, $price, $stock, $image_name, $product_id);
                            } else {
                                $stmt = mysqli_prepare($conn, 'UPDATE products SET name = ?, description = ?, price = ?, stock = ? WHERE id = ?');
                                mysqli_stmt_bind_param($stmt, 'ssdii', $name, $description, $price, $stock, $product_id);
                            }
                        } else {
                            $image_name ??= 'cookies.jpg';
                            $stmt = mysqli_prepare($conn, 'INSERT INTO products (name, description, price, stock, image, is_active) VALUES (?, ?, ?, ?, ?, 1)');
                            mysqli_stmt_bind_param($stmt, 'ssdis', $name, $description, $price, $stock, $image_name);
                        }

                        if ($stmt && mysqli_stmt_execute($stmt)) {
                            $saved_id = $product_id ?: (int) mysqli_insert_id($conn);
                            $message = 'Product saved.';
                            audit_log($conn, $product_id ? 'product.update' : 'product.create', ($product_id ? 'Updated' : 'Created') . ' product: ' . $name, (string) $saved_id);
                        } else {
                            $message = 'The product could not be saved.';
                            $message_type = 'error';
                        }
                    } catch (Throwable $exception) {
                        error_log('Cr. Blaze Bakery product save error: ' . $exception->getMessage());
                        $message = 'The product could not be saved.';
                        $message_type = 'error';
                    }
                }
            }
        }
    }
}

if (isset($_GET['edit'])) {
    $edit_id = filter_input(INPUT_GET, 'edit', FILTER_VALIDATE_INT);
    if ($edit_id) {
        $stmt = mysqli_prepare($conn, 'SELECT id, name, description, price, stock, image, is_active FROM products WHERE id = ?');
        mysqli_stmt_bind_param($stmt, 'i', $edit_id);
        mysqli_stmt_execute($stmt);
        $editing = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    }
}

$products = mysqli_query($conn, 'SELECT id, name, description, price, stock, image, is_active FROM products ORDER BY is_active DESC, id DESC');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Products - Cr. Blaze Bakery</title>
    <link rel="stylesheet" href="../assets/style.css">
</head>
<body>
<?php require __DIR__ . '/../includes/admin_nav.php'; ?>
<section class="cart-section">
    <h2>Manage Products</h2>
    <?php if ($message): ?>
        <p class="cart-message cart-message-<?php echo e($message_type); ?>"><?php echo e($message); ?></p>
    <?php endif; ?>

    <div class="checkout-form">
        <h3><?php echo $editing ? 'Edit Product' : 'Add Product'; ?></h3>
        <form method="POST" action="products.php" enctype="multipart/form-data">
            <input type="hidden" name="csrf_token" value="<?php echo e(admin_csrf_token()); ?>">
            <input type="hidden" name="action" value="save">
            <?php if ($editing): ?>
                <input type="hidden" name="product_id" value="<?php echo (int) $editing['id']; ?>">
            <?php endif; ?>

            <label for="prod_name">Name</label>
            <input id="prod_name" name="name" maxlength="100" required value="<?php echo e($editing['name'] ?? ''); ?>">

            <label for="prod_desc">Description</label>
            <textarea id="prod_desc" name="description" maxlength="2000"><?php echo e($editing['description'] ?? ''); ?></textarea>

            <label for="prod_price">Price (GH&#8373;)</label>
            <input id="prod_price" name="price" type="number" min="0.01" step="0.01" required value="<?php echo e((string) ($editing['price'] ?? '')); ?>">

            <label for="prod_stock">Stock quantity</label>
            <input id="prod_stock" name="stock" type="number" min="0" required value="<?php echo e((string) ($editing['stock'] ?? '0')); ?>">

            <label for="prod_image">Image (JPG, PNG, WebP; max 2 MB)</label>
            <input id="prod_image" name="image" type="file" accept="image/jpeg,image/png,image/webp">

            <button type="submit" class="checkout-button">Save Product</button>
            <?php if ($editing): ?>
                <p style="margin-top:10px;"><a href="products.php">Cancel edit</a></p>
            <?php endif; ?>
        </form>
    </div>

    <?php if (!$products || mysqli_num_rows($products) === 0): ?>
        <p class="empty-state">No products found. Add your first bakery product above.</p>
    <?php else: ?>
        <?php while ($product = mysqli_fetch_assoc($products)): ?>
            <?php
            $active = (int) $product['is_active'] === 1;
            $stock = (int) $product['stock'];
            ?>
            <div class="cart-item">
                <h3>
                    <?php echo e($product['name']); ?>
                    <?php if (!$active): ?>
                        <span class="badge badge-danger">Inactive</span>
                    <?php elseif ($stock === 0): ?>
                        <span class="badge badge-danger">Out of stock</span>
                    <?php elseif ($stock <= 5): ?>
                        <span class="badge badge-warning">Low stock</span>
                    <?php endif; ?>
                </h3>
                <p><?php echo e($product['description'] ?? ''); ?></p>
                <p>GH&#8373;<?php echo number_format((float) $product['price'], 2); ?> | Stock: <?php echo $stock; ?></p>
                <div class="action-row">
                    <a href="products.php?edit=<?php echo (int) $product['id']; ?>" class="cart-button">Edit</a>
                    <form method="POST" action="products.php" style="display:inline">
                        <input type="hidden" name="csrf_token" value="<?php echo e(admin_csrf_token()); ?>">
                        <input type="hidden" name="action" value="toggle_active">
                        <input type="hidden" name="product_id" value="<?php echo (int) $product['id']; ?>">
                        <input type="hidden" name="new_state" value="<?php echo $active ? '0' : '1'; ?>">
                        <button type="submit" class="cart-button secondary-button"><?php echo $active ? 'Deactivate' : 'Activate'; ?></button>
                    </form>
                    <form method="POST" action="products.php" style="display:inline" onsubmit="return confirm('Delete this product? Products in past orders cannot be deleted.');">
                        <input type="hidden" name="csrf_token" value="<?php echo e(admin_csrf_token()); ?>">
                        <input type="hidden" name="action" value="delete">
                        <input type="hidden" name="product_id" value="<?php echo (int) $product['id']; ?>">
                        <button type="submit" class="cart-button secondary-button">Delete</button>
                    </form>
                </div>
            </div>
        <?php endwhile; ?>
    <?php endif; ?>
</section>
</body>
</html>
