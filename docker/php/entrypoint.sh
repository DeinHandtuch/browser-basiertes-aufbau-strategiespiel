#!/bin/sh
set -e
cd /var/www/html

# www-data bekommt die Benutzer-ID des Projektordners. So gehören neue
# Dateien unter Linux dir und nicht einem fremden Benutzer.
uid=$(stat -c %u composer.json)
gid=$(stat -c %g composer.json)
if [ "$uid" != 0 ]; then
    groupmod -o -g "$gid" www-data
    usermod -o -u "$uid" www-data >/dev/null
fi

# Bei "docker compose restart" starten alle Container gleichzeitig.
echo "Warte auf die Datenbank ..."
for i in $(seq 60); do
    php -r "exit(@fsockopen('db', 3306) ? 0 : 1);" && break
    sleep 1
done

# Die Einrichtung macht nur der PHP-Container, nicht der Worker.
if [ "$1" = php-fpm ]; then
    if [ ! -f .env ]; then
        cp .env.example .env
        chown "$uid:$gid" .env
    fi
    if ! grep -q '^APP_KEY=.' .env; then
        php artisan key:generate --force
    fi

    mkdir -p storage/logs storage/framework/cache/data storage/framework/sessions storage/framework/views bootstrap/cache besucher
    chown -R www-data:www-data storage bootstrap/cache besucher

    artisan package:discover
    artisan migrate --force
fi

exec "$@"
