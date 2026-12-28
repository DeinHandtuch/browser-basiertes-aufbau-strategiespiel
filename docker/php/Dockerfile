FROM php:8.4-fpm

RUN docker-php-ext-install -j"$(nproc)" pdo_mysql pcntl

COPY entrypoint.sh /usr/local/bin/entrypoint.sh
COPY artisan.sh /usr/local/bin/artisan
RUN chmod +x /usr/local/bin/entrypoint.sh /usr/local/bin/artisan

WORKDIR /var/www/html
ENTRYPOINT ["entrypoint.sh"]
CMD ["php-fpm"]
