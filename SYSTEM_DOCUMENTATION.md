# Cr. Blaze Bakery System Documentation

## Customer Workflow

1. Browse active products on the homepage.
2. Add products through CSRF-protected cart forms.
3. Adjust quantities or remove products in the cart.
4. Review server-calculated totals at checkout.
5. Submit validated delivery and payment information.
6. Place an order through a database transaction.
7. Receive an order reference and confirmation.
8. Track the order using the reference and checkout phone number.

## Administrator Workflow

1. Create the first administrator through the protected setup page.
2. Sign in at `/admin/login.php`.
3. Manage products, stock, and product availability.
4. Filter and review orders.
5. Apply valid order status transitions.
6. Record COD payment or trigger Paystack verification.
7. Review reports, feedback, notifications, customers, and audit records.

## Database Relationships

- `customers` can be associated with multiple `orders`.
- `orders` can contain multiple `order_items`.
- `order_items.product_id` identifies the purchased product.
- `notification_logs.order_id` and `audit_logs` provide operational records.
- `feedback` is independent customer-submitted record data.

## Order Statuses

- Pending
- Confirmed
- Processing
- Ready for Delivery
- Delivered
- Cancelled

Terminal statuses are Delivered and Cancelled. Cancellation restores order quantities to stock inside the status-transition transaction.

## Payment Statuses

- Pending
- Paid
- Failed
- Refunded

Paid revenue reports exclude cancelled orders and include only `payment_status='paid'`.
