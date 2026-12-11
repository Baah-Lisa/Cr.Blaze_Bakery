-- Stage 11: set the supplied product photos for existing products.
UPDATE products
SET image = 'fresh-sobolo-500ml.jpg'
WHERE name = 'Fresh Sobolo (500ml)'
  AND (image IS NULL OR image <> 'fresh-sobolo-500ml.jpg');

UPDATE products
SET image = 'cupcakes.jpg'
WHERE name = 'Cupcakes'
  AND (image IS NULL OR image <> 'cupcakes.jpg');

UPDATE products
SET image = 'doughnut.jpg'
WHERE name = 'Doughnut'
  AND (image IS NULL OR image <> 'doughnut.jpg');

UPDATE products
SET image = 'coca-cola-500ml.jpg'
WHERE name = 'Coca-Cola (500ml)'
  AND (image IS NULL OR image <> 'coca-cola-500ml.jpg');
