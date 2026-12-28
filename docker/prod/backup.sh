#!/bin/sh
# Sichert die Datenbank beim Start und danach täglich nach ./backups.
set -u
# Sicherungen enthalten Spielerdaten, nur der Besitzer darf sie lesen.
umask 077
backup() {
    file="/backups/spiel-$(date +%Y-%m-%d_%H-%M-%S).sql.gz"
    # Erst fertig schreiben, dann umbenennen: Halbe Sicherungen sehen nie fertig aus.
    if mariadb-dump --host=db --user="$DB_USERNAME" --password="$DB_PASSWORD" --single-transaction --quick "$DB_DATABASE" > /tmp/dump.sql \
        && gzip -c /tmp/dump.sql > "$file.teil" && mv "$file.teil" "$file"; then
        echo "Gesichert: $file"
        find /backups -name 'spiel-*.sql.gz' -mtime "+${BACKUP_DAYS:-14}" -delete
    else
        echo "FEHLER: Sicherung gescheitert" >&2
        rm -f "$file.teil"
        status=1
    fi
    rm -f /tmp/dump.sql
}

status=0
if [ "${1:-}" = once ]; then
    backup
    exit "$status"
fi
trap 'exit 0' TERM INT
while true; do
    backup
    sleep 86400 &
    wait $!
done
