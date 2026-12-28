# Abbild für den echten Server: Code und Bibliotheken stecken fest darin.
FROM composer:2 AS vendor
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --no-interaction --prefer-dist
COPY . .
RUN composer dump-autoload --no-dev --no-scripts --classmap-authoritative

FROM php:8.4-fpm AS app
RUN docker-php-ext-install -j"$(nproc)" pdo_mysql pcntl \
    && mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"
COPY docker/prod/php.ini "$PHP_INI_DIR/conf.d/zz-spiel.ini"
COPY docker/prod/fpm.conf /usr/local/etc/php-fpm.d/zz-spiel.conf
COPY docker/php/artisan.sh /usr/local/bin/artisan
COPY docker/prod/entrypoint.sh /usr/local/bin/entrypoint.sh
RUN chmod +x /usr/local/bin/artisan /usr/local/bin/entrypoint.sh
WORKDIR /var/www/html
COPY --from=vendor /app .
# Schreiben darf die Webseite nur hier.
RUN mkdir -p storage/logs storage/framework/cache/data storage/framework/sessions storage/framework/views bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache
ENTRYPOINT ["entrypoint.sh"]
CMD ["php-fpm"]

FROM caddy:2-alpine AS web
COPY docker/prod/Caddyfile /etc/caddy/Caddyfile
COPY public /var/www/html/public
