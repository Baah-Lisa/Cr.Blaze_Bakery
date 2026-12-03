-- Stage 7: safe product deactivation support without breaking existing order history.
ALTER TABLE products
    ADD COLUMN is_active TINYINT(1) NOT NULL DEFAULT 1 AFTER stock;
