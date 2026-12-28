# Das Spiel ins Internet stellen

## Was du brauchst

- Einen Server mit Linux (z. B. Ubuntu oder Debian), 2 GB Arbeitsspeicher und Docker mit
  Compose ab Version 2.24. Einfaches Webhosting ohne Docker reicht nicht.
- Eine Domain, deren **A-Eintrag** auf die IPv4-Adresse des Servers zeigt. Lege keinen
  AAAA-Eintrag (IPv6) an, die Einrichtung ist bewusst nur für IPv4 ausgelegt.
- Zugangsdaten eines E-Mail-Anbieters (SMTP). Ohne Bestätigungsmail kann niemand spielen.
- Offene Ports 80 und 443 in der Firewall des Anbieters.

## Installieren

1. Kopiere das Projekt auf den Server, zum Beispiel nach `/opt/spiel`, **ohne** deine lokale `.env`.
2. Starte im Projektordner `./deploy.sh`. Beim ersten Mal legt es nur die Datei `.env` an
   und erzeugt darin sichere Schlüssel.
3. Trage in der `.env` ein: `SITE_ADDRESS` (`spiel.example.com`), `APP_URL`
   (`https://spiel.example.com`), `APP_NAME` und alle `MAIL_`-Werte.
4. Lege `resources/legal/impressum.txt` und `resources/legal/datenschutz.txt` an (reiner Text).
5. Starte `./deploy.sh` noch einmal. Das HTTPS-Zertifikat holt sich der Webserver selbst.
6. Registriere dich im Spiel und ernenne dich zum Admin:

```bash
docker compose exec app artisan game:role DeinName admin
```

Danach erscheint oben „Verwaltung“. Dort lassen sich auch Moderatoren ernennen.

## Aktualisieren

Neue Dateien über den Ordner kopieren (`.env`, `backups`, `besucher` und `resources/legal` bleiben),
dann `./deploy.sh`. Es sichert vorher die Datenbank. Während des Wechsels ist das Spiel
einige Sekunden nicht erreichbar, fällige Ereignisse holt es danach nach.

Auch nach Änderungen an `.env` oder `config/game` ist `./deploy.sh` nötig.

## Sicherungen

Der Container `backup` sichert die Datenbank täglich nach `backups/` und löscht Dateien nach
`BACKUP_DAYS` Tagen. **Kopiere sie regelmäßig auf einen anderen Rechner**, zusammen mit der
`.env`. Sofort sichern:

```bash
docker compose run --rm --no-deps backup once
```

Wiederherstellen (ersetzt den jetzigen Stand, Dateiname anpassen):

```bash
docker compose stop web app worker
gunzip -c backups/spiel-DATUM.sql.gz | docker compose exec -T db sh -c 'mariadb -u"$MARIADB_USER" -p"$MARIADB_PASSWORD" "$MARIADB_DATABASE"'
docker compose up -d --wait
```

## Im Betrieb

| Zweck | Befehl |
|---|---|
| Läuft alles? | `docker compose ps` |
| Fehler ansehen | `docker compose logs --tail 100 app worker` |
| Sicherungen prüfen | `docker compose logs backup` |
| Wartungsmodus an / aus | `docker compose exec app artisan down` / `artisan up` |

- Die Übersicht der Verwaltung warnt, wenn der Worker stehen bleibt oder Ereignisse scheitern.
- Eine Überwachung von außen kann `https://DEINE-DOMAIN/up` abfragen.
- Ändere `DB_PASSWORD` nach der Installation nicht mehr in der `.env`, die Datenbank
  übernimmt es nur beim allerersten Start.
- `GAME_SPEED` gilt nur für die erste Welt und nur beim ersten Start. Weitere Welten legst du unter *Verwaltung > Welten* an.
- Halte Server und Docker aktuell und melde dich per SSH-Schlüssel statt mit Passwort an.

## Rechtliches

Texte für Impressum und Datenschutz kann das Spiel nicht liefern, lass sie im Zweifel prüfen.
Diese Daten speichert es:

| Daten | Wie lange |
|---|---|
| Spielername, E-Mail-Adresse, verschlüsseltes Passwort, letzte Aktivität | bis zur Kontolöschung |
| Sitzung mit IP-Adresse und Browserkennung | 4 Stunden nach der letzten Aktivität, dann bei einem der nächsten Aufrufe gelöscht |
| IP-Adresse und Browserkennung je Spieler und Tag, dazu ein Fingerabdruck davon (gegen Mehrfachkonten, sichtbar für Admins) | 30 Tage |
| Besuchertabellen im Ordner `besucher`: IP-Adresse, Browserangaben, Sprachen, Herkunft, erste Seite, Spielername | 14 Tage |
| Gewonnene Welten (Ruhmeshalle, Abzeichen im Profil) | bis zur Kontolöschung, danach ohne Namen |
| Profiltext und Profilbild je Welt | bis zur Änderung oder Kontolöschung |
| Zugriffsprotokoll des Webservers mit IP-Adresse | bis 5 Dateien zu je 10 MB voll sind |
| Nachrichten, Forumsbeiträge | bleiben nach der Kontolöschung ohne Namen erhalten |
| Kampfberichte anderer Spieler | behalten den Spielernamen |
| Meldungen und Protokoll der Spielleitung | unbegrenzt, Freitexte können Namen enthalten |
| Datenbanksicherungen | 14 Tage |

Cookies: Sitzung, Schutz vor gefälschten Formularen und auf Wunsch „Angemeldet bleiben“ und heller oder dunkler Modus.
Es gibt keine Werbung, keine Statistikdienste und keine eingebundenen fremden Dateien.
Spieler können ihr Konto unter „Konto“ selbst löschen.
