# Database Guide

## Local Setup

Create `blaze_bakery`, import `database_schema.sql`, and configure the `BLAZE_DB_*` environment variables.

For an existing installation, back up the database before running migration Stage 3 through Stage 8 once.

## Core Tables

- `products`: catalogue, price, stock, and active state
- `customers`: customer contact and delivery data
- `orders`: order totals, payment state, status, and delivery metadata
- `order_items`: line items and historical unit prices
- `admin_users`: administrator credentials
- `audit_logs`: administrator and payment actions
- `notification_logs`: email/SMS attempts and provider references
- `feedback`: customer feedback and complaint resolution data

## Integrity Rules

- Product purchases use database prices.
- Stock is locked and deducted inside an order transaction.
- Order references and checkout idempotency keys are unique.
- Cancellation restores stock.
- Paid reports exclude cancelled and unpaid orders.
