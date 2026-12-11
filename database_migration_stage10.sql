-- Stage 10: use the bundled drink photo for the Sprite (500ml) product.
UPDATE products
SET image = 'sprite-500ml.jpg'
WHERE name = 'Sprite (500ml)'
  AND (image IS NULL OR image <> 'sprite-500ml.jpg');
