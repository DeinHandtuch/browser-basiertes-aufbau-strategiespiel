#!/bin/sh
set -e
cd /var/www/html

for i in $(seq 60); do
    php -r "exit(@fsockopen('db', 3306) ? 0 : 1);" && break
    sleep 1
done

# Vorberechnen beschleunigt jede Anfrage.
artisan package:discover
artisan config:cache
artisan route:cache
artisan view:cache

# Tabellen ändert nur der PHP-Container, nicht der Worker.
if [ "$1" = php-fpm ]; then
    # Ordner vom Server, dort liegen die Besuchertabellen.
    mkdir -p besucher
    chown www-data:www-data besucher
    artisan migrate --force
fi

exec "$@"
