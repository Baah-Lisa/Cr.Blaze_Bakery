# MVP Presentation Guide

## Five-Minute Demonstration

1. Open the homepage and explain the PHP/MySQL architecture.
2. Browse products and add one to the cart.
3. Update its quantity and open checkout.
4. Explain server-side price and stock validation.
5. Use valid local test details to place an order.
6. Open the confirmation and tracking screens.
7. Sign in to the administrator area.
8. Show product management and order status transitions.
9. Open reports and explain verified paid revenue.
10. Show feedback and audit or notification records.

## Likely Lecturer Questions

- **What is the problem?** Manual bakery ordering and management can be slow and inconsistent.
- **Why PHP/MySQL?** PHP handles server-side workflows while MySQL provides structured persistent records.
- **How is the cart secure?** CSRF tokens protect submissions and database prices are reused instead of browser prices.
- **How is stock protected?** Checkout validates stock while locking product rows inside a transaction.
- **How are payments verified?** COD is recorded only by an administrator after receipt; Paystack is verified server-side against reference, amount, and GHS currency.
- **How are duplicate submissions prevented?** Checkout sessions use an idempotency key and unique order key.
- **How are reports calculated?** Verified revenue includes only paid, non-cancelled orders.

## Student-Friendly Demonstration Script

### Simple explanation

Cr. Blaze Bakery is a website and management system. Customers browse products, place orders, and track them. Administrators manage products, stock, orders, payments, reports, feedback, and audit records.

### Five-minute local demonstration

1. Start at the homepage and explain that products come from MySQL.
2. Add a product to the cart and change the quantity.
3. Open checkout and explain that totals and stock are checked on the server.
4. Place a local disposable COD order and show the confirmation reference.
5. Log in as the administrator and open Orders.
6. Show order details and a valid status transition.
7. Open Products and explain deactivation and low stock.
8. Open Reports and explain that paid revenue excludes unpaid and cancelled orders.
9. Open Feedback and Audit Log.
10. End with known limitations: Paystack, email, SMS, and Railway production settings require external credentials.

### Likely lecturer questions

- **What is an e-commerce system?** It supports online product display, cart management, checkout, orders, payment states, and customer communication.
- **What is a management information system?** It collects and organizes operational data so authorized staff can make decisions and manage processes.
- **Where are prices taken from?** The server reads prices from the `products` table; browser-submitted prices are not trusted.
- **How does checkout prevent overselling?** `FOR UPDATE` locks product rows and stock is deducted inside a database transaction.
- **How are duplicate orders prevented?** Checkout uses a unique idempotency key stored with the order.
- **How is COD confirmed?** An administrator records receipt of Cash on Delivery payment; the customer is not trusted to mark it paid.
- **How is Paystack paid status set?** A server-side API verification must confirm success, reference, GHS currency, and the exact order amount.
- **How is verified revenue calculated?** Only `payment_status = 'paid'` and non-cancelled orders are included.
- **How are cancellations safe?** A valid cancellation restores the quantities through a transaction and prevents later terminal-status changes.
- **How is authorization protected?** Administrator pages call `require_admin()` and mutations use separate administrator CSRF tokens.
- **How is data protected from SQL injection?** Database inputs use MySQLi prepared statements.
- **How is XSS addressed?** Dynamic output is escaped with `e()` or `htmlspecialchars()`.
- **What does `notification_logs` prove?** It proves an attempted delivery outcome. `sent` means provider acceptance, while `pending` and `failed` do not prove delivery.
- **Why should Paystack be tested before production?** The current local environment has no Paystack credentials or test transaction verification.
