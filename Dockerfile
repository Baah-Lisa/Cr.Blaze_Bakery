FROM php:8.2-apache

RUN apt-get update \
    && apt-get install -y --no-install-recommends libcurl4-openssl-dev libonig-dev \
    && docker-php-ext-install mysqli mbstring curl \
    && rm -rf /var/lib/apt/lists/* \
    && a2enmod headers rewrite \
    && printf '%s\n' '<Directory /var/www/html>' '    AllowOverride All' '    Require all granted' '</Directory>' > /etc/apache2/conf-available/bakery.conf \
    && a2enconf bakery

WORKDIR /var/www/html
COPY . /var/www/html/
COPY docker-entrypoint.sh /usr/local/bin/docker-entrypoint.sh

RUN chmod +x /usr/local/bin/docker-entrypoint.sh \
    && mkdir -p /opt/seed-images \
    && cp -a /var/www/html/images/. /opt/seed-images/ \
    && chown -R www-data:www-data /var/www/html/images \
    && chmod 775 /var/www/html/images

EXPOSE 80
CMD ["docker-entrypoint.sh"]
