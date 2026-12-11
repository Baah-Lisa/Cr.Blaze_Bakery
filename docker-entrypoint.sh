#!/bin/sh
set -eu

port="${PORT:-80}"
if [ -z "$(find /var/www/html/images -mindepth 1 -maxdepth 1 -print -quit)" ]; then
    cp -a /opt/seed-images/. /var/www/html/images/
    chown -R www-data:www-data /var/www/html/images
fi
if [ -f /opt/seed-images/hot-oven.jpg ] && [ ! -f /var/www/html/images/hot-oven.jpg ]; then
    cp /opt/seed-images/hot-oven.jpg /var/www/html/images/hot-oven.jpg
    chown www-data:www-data /var/www/html/images/hot-oven.jpg
fi
if [ -f /opt/seed-images/sprite-500ml.jpg ] && [ ! -f /var/www/html/images/sprite-500ml.jpg ]; then
    cp /opt/seed-images/sprite-500ml.jpg /var/www/html/images/sprite-500ml.jpg
    chown www-data:www-data /var/www/html/images/sprite-500ml.jpg
fi
if [ -f /opt/seed-images/fresh-sobolo-500ml.jpg ] && [ ! -f /var/www/html/images/fresh-sobolo-500ml.jpg ]; then
    cp /opt/seed-images/fresh-sobolo-500ml.jpg /var/www/html/images/fresh-sobolo-500ml.jpg
    chown www-data:www-data /var/www/html/images/fresh-sobolo-500ml.jpg
fi
if [ -f /opt/seed-images/cupcakes.jpg ] && [ ! -f /var/www/html/images/cupcakes.jpg ]; then
    cp /opt/seed-images/cupcakes.jpg /var/www/html/images/cupcakes.jpg
    chown www-data:www-data /var/www/html/images/cupcakes.jpg
fi
if [ -f /opt/seed-images/doughnut.jpg ] && [ ! -f /var/www/html/images/doughnut.jpg ]; then
    cp /opt/seed-images/doughnut.jpg /var/www/html/images/doughnut.jpg
    chown www-data:www-data /var/www/html/images/doughnut.jpg
fi
if [ -f /opt/seed-images/coca-cola-500ml.jpg ] && [ ! -f /var/www/html/images/coca-cola-500ml.jpg ]; then
    cp /opt/seed-images/coca-cola-500ml.jpg /var/www/html/images/coca-cola-500ml.jpg
    chown www-data:www-data /var/www/html/images/coca-cola-500ml.jpg
fi
sed -ri "s/^Listen 80$/Listen ${port}/" /etc/apache2/ports.conf
sed -ri "s/<VirtualHost \\*:80>/<VirtualHost *:${port}>/" /etc/apache2/sites-available/000-default.conf

exec apache2-foreground
