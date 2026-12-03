<?php

require_once __DIR__ . '/notifications.php';

function order_allowed_statuses(): array
{
    return ['Pending', 'Confirmed', 'Processing', 'Ready for Delivery', 'Delivered', 'Cancelled'];
}

function order_allowed_next_statuses(string $current_status): array
{
    $transitions = [
        'Pending' => ['Confirmed', 'Processing', 'Cancelled'],
        'Confirmed' => ['Processing', 'Ready for Delivery', 'Cancelled'],
        'Processing' => ['Ready for Delivery', 'Delivered', 'Cancelled'],
        'Ready for Delivery' => ['Delivered', 'Cancelled'],
        'Delivered' => [],
        'Cancelled' => [],
    ];

    return $transitions[$current_status] ?? [];
}

/**
 * Transitions an order status inside a transaction and restores stock on cancellation.
 *
 * @return array{ok: bool, type: string, message: string}
 */
function transition_order_status(mysqli $conn, int $order_id, string $new_status): array
{
    if (!in_array($new_status, order_allowed_statuses(), true)) {
        return ['ok' => false, 'type' => 'error', 'message' => 'Invalid order status selected.'];
    }

    $transaction_active = false;
    try {
        mysqli_begin_transaction($conn);
        $transaction_active = true;

        $lock_stmt = mysqli_prepare($conn, 'SELECT id, order_reference, status FROM orders WHERE id = ? LIMIT 1 FOR UPDATE');
        if (!$lock_stmt) {
            throw new RuntimeException('Order lock failed.');
        }
        mysqli_stmt_bind_param($lock_stmt, 'i', $order_id);
        mysqli_stmt_execute($lock_stmt);
        $order = mysqli_fetch_assoc(mysqli_stmt_get_result($lock_stmt));

        if (!$order) {
            mysqli_rollback($conn);
            return ['ok' => false, 'type' => 'error', 'message' => 'Order not found.'];
        }

        $current_status = (string) $order['status'];
        if ($current_status === $new_status) {
            mysqli_rollback($conn);
            return ['ok' => true, 'type' => 'warning', 'message' => 'Order is already ' . $current_status . '.'];
        }

        $allowed_next = order_allowed_next_statuses($current_status);
        if (!in_array($new_status, $allowed_next, true)) {
            mysqli_rollback($conn);
            return [
                'ok' => false,
                'type' => 'error',
                'message' => 'Cannot change order ' . $order['order_reference'] . ' from ' . $current_status . ' to ' . $new_status . '.',
            ];
        }

        $restored_units = 0;
        if ($new_status === 'Cancelled' && $current_status !== 'Cancelled') {
            $items_stmt = mysqli_prepare($conn, 'SELECT product_id, quantity FROM order_items WHERE order_id = ?');
            $restock_stmt = mysqli_prepare($conn, 'UPDATE products SET stock = stock + ? WHERE id = ?');
            if (!$items_stmt || !$restock_stmt) {
                throw new RuntimeException('Stock restoration preparation failed.');
            }
            mysqli_stmt_bind_param($items_stmt, 'i', $order_id);
            mysqli_stmt_execute($items_stmt);
            $items_result = mysqli_stmt_get_result($items_stmt);
            while ($item = mysqli_fetch_assoc($items_result)) {
                $qty = (int) $item['quantity'];
                $pid = (int) $item['product_id'];
                if ($qty > 0) {
                    mysqli_stmt_bind_param($restock_stmt, 'ii', $qty, $pid);
                    if (!mysqli_stmt_execute($restock_stmt)) {
                        throw new RuntimeException('Stock restoration failed.');
                    }
                    $restored_units += $qty;
                }
            }
        }

        $update_stmt = mysqli_prepare($conn, 'UPDATE orders SET status = ? WHERE id = ?');
        if (!$update_stmt) {
            throw new RuntimeException('Order status update failed.');
        }
        mysqli_stmt_bind_param($update_stmt, 'si', $new_status, $order_id);
        if (!mysqli_stmt_execute($update_stmt)) {
            throw new RuntimeException('Order status update execution failed.');
        }

        mysqli_commit($conn);
        $transaction_active = false;

        $desc = 'Updated order ' . $order['order_reference'] . ' from ' . $current_status . ' to ' . $new_status;
        if ($restored_units > 0) {
            $desc .= ' (restored ' . $restored_units . ' item units to stock)';
        }
        audit_log($conn, 'order.update', $desc, (string) $order_id);

        $contact_stmt = mysqli_prepare(
            $conn,
            'SELECT o.id, o.order_reference, o.total_amount, o.payment_status, o.status, c.email, o.phone
             FROM orders o
             LEFT JOIN customers c ON c.id = o.customer_id
             WHERE o.id = ? LIMIT 1'
        );
        if ($contact_stmt) {
            mysqli_stmt_bind_param($contact_stmt, 'i', $order_id);
            if (mysqli_stmt_execute($contact_stmt)) {
                $updated_order = mysqli_fetch_assoc(mysqli_stmt_get_result($contact_stmt));
                if ($updated_order) {
                    send_order_notifications(
                        $conn,
                        $updated_order,
                        (string) ($updated_order['email'] ?? ''),
                        (string) ($updated_order['phone'] ?? ''),
                        true
                    );
                }
            }
        }

        return [
            'ok' => true,
            'type' => 'success',
            'message' => 'Order ' . $order['order_reference'] . ' updated to ' . $new_status . ($restored_units > 0 ? ' and stock restored.' : '.'),
        ];
    } catch (Throwable $exception) {
        if ($transaction_active) {
            mysqli_rollback($conn);
        }
        error_log('Cr. Blaze Bakery transition_order_status error: ' . $exception->getMessage());
        return ['ok' => false, 'type' => 'error', 'message' => 'Order status could not be updated right now.'];
    }
}
