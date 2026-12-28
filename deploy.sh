#!/bin/sh
# Installiert oder aktualisiert das Spiel auf dem Server. Siehe DEPLOYMENT.md
set -eu
cd "$(dirname "$0")"

if [ ! -f .env ]; then
    (umask 077 && cp .env.production.example .env)
    key="base64:$(openssl rand -base64 32)"
    sed -i "s|^APP_KEY=.*|APP_KEY=$key|; s|^DB_PASSWORD=.*|DB_PASSWORD=$(openssl rand -hex 24)|" .env
    echo "Die Datei .env ist angelegt. Trage dort Domain und E-Mail-Zugang ein"
    echo "und starte ./deploy.sh dann noch einmal."
    exit 0
fi

if ! grep -q '^COMPOSE_FILE=compose.prod.yaml' .env; then
    echo "Diese .env gehört zur lokalen Entwicklung, nicht zum Server." >&2
    exit 1
fi
for name in SITE_ADDRESS APP_URL APP_KEY DB_PASSWORD MAIL_HOST MAIL_FROM_ADDRESS; do
    if ! grep -q "^$name=." .env; then
        echo "In der .env fehlt noch $name." >&2
        exit 1
    fi
done
for file in impressum datenschutz; do
    [ -s "resources/legal/$file.txt" ] || echo "HINWEIS: resources/legal/$file.txt fehlt noch."
done

docker compose build
# Vor jedem Update sichern. Scheitert das, bleibt die alte Fassung laufen.
if [ -n "$(docker compose ps --status running -q db)" ]; then
    docker compose run --rm --no-deps backup once
fi
docker compose up -d --wait
docker image prune -f --filter label=com.docker.compose.project=aufbauspiel-prod >/dev/null
echo "Fertig. Das Spiel läuft unter $(grep '^APP_URL=' .env | cut -d= -f2-)"
