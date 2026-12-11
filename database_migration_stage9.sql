-- Stage 9: use the bundled bread photo for the Hot Oven product.
UPDATE products
SET image = 'hot-oven.jpg'
WHERE name = 'Hot Oven'
  AND (image IS NULL OR image <> 'hot-oven.jpg');
