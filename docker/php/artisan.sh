#!/bin/sh
# Führt "php artisan" als Webserver-Benutzer aus. Als root angelegte Dateien
# (z. B. Logs) könnte die Webseite sonst nicht mehr beschreiben.
cd /var/www/html || exit 1
exec setpriv --reuid=www-data --regid=www-data --init-groups env HOME=/tmp php artisan "$@"
