# Test Report

## Environment

- PHP 8.2.12
- XAMPP Apache and MySQL
- Local database: `blaze_bakery`
- Local site: `http://localhost/Cr.blaze_bakery`

## Checks Performed

- PHP syntax: all project PHP files passed `php -l`.
- Database connection: passed.
- Local database migrations: tables through the current migration stages were present.
- Apache health endpoint: returned `200 ok`.
- Storefront: returned `200 text/html`.
- Cart: a browser-like session successfully obtained CSRF and added product 1.
- Cart-to-checkout: checkout form and server-calculated total rendered.
- Invalid CSRF: cart clear endpoint rejected the invalid token.
- Unauthorized administrator access: redirected to `/admin/login.php`.
- Protected PHP, SQL, and helper files: Apache returned `403`.
- Read-only database integrity: three active products and all stock quantities non-negative.
- Existing records remained unchanged during testing.
- Notification Stage 8 migration: backed up locally and applied successfully.
- Notification retry metadata: a failed/pending notification updated `attempt_count` from 1 to 2 and updated `last_attempt_at`.
- Disposable COD checkout: a temporary product and customer record created one order successfully, stock changed from 1 to 0, and all disposable records were removed afterward.
- Invalid cart CSRF: rejected and redirected to the cart page.
- Admin logout: direct GET logout is rejected and redirects unauthenticated or invalid-logout requests safely.
- Local Apache: health and storefront endpoints returned HTTP 200.
- Protected admin route: unauthenticated access returned HTTP 302 to the login flow.

## Remaining Verification

The following journeys require interactive confirmation or credentials:

- Real checkout and order creation
- Stock deduction and duplicate checkout
- Administrator login
- Product add/edit/deactivate
- Status transitions and cancellation stock restoration
- Paystack test payment
- Email/SMS delivery
- CSV export
- Real email/SMS delivery
- Paystack test callback
- Production Railway database

No live Railway database or live payment provider was used.

## Final Verification Phase

All disposable verification records were removed after testing. The local database was restored to its original record counts:

- 3 products
- 1 order
- 1 customer
- 0 feedback records
- 0 audit records
- 0 notification records
- 1 administrator

### Administrator verification

- Login: A disposable local administrator signed in and reached the dashboard successfully.
- Logout: Valid POST logout ended the session and redirected to login. Direct GET logout did not destroy the session.
- Product creation: Created a disposable product successfully.
- Product editing: Updated the disposable product name, price, and stock successfully.
- Product deactivation: Set the disposable product to inactive successfully.
- Order viewing: Loaded disposable order details.
- Status transitions: Rejected the invalid Pending-to-Delivered transition and accepted Confirmed before later cancelling the order.
- Cancellation restocking: A disposable order quantity of 2 restored product stock from 0 to 2.
- COD confirmation: Marked a disposable COD order paid and created `COD-CB-FEDCBA987654`.
- Feedback: Changed a disposable feedback record to resolved and stored internal/resolution notes.
- Customer search: Found the disposable customer by phone.
- Audit log: Administrator login, product, order, and payment actions appeared in audit results.
- Notification log: A failed SMS record showed two attempts and a last-attempt timestamp.

### Report verification

- A report request for all periods displayed summary figures.
- Independent SQL compared against the report result: 3 total orders, 1 paid non-cancelled order, and GHS 5.00 verified paid sales.
- A custom date range in 1900 returned the empty-data state.
- CSV export returned HTTP 200 with `text/csv; charset=utf-8`.
- CSV download used `filename="cr-blaze-bakery-report.csv"`.
- CSV summary values matched the database totals and identified cancelled/unpaid amounts as excluded.

### Deployment verification

- PHP 8.2 syntax checks passed.
- Apache health endpoint returned HTTP 200.
- Sensitive PHP, SQL, configuration, and helper paths returned HTTP 403.
- Stage 8 migration columns exist locally.
- Local Apache shows that delivery communities and Paystack credentials are not configured.
- Email/SMS providers are not locally configured.
- No production Railway database or live payment provider was accessed.
