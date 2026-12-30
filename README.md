# Aufbauspiel (Arbeitstitel: Grenzmark)

Persistentes Aufbau-Strategiespiel für den Browser. Laravel, MariaDB, Docker.

## Starten

Du brauchst nur Docker (Docker Desktop unter Windows und macOS). Im Projektordner:

```bash
docker compose up -d
```

Der erste Start dauert einige Minuten, weil alles heruntergeladen wird. Danach:

- Spiel: http://localhost:8080
- Abgefangene E-Mails: http://localhost:8025

Unter Windows liegt der Ordner am besten im WSL-Dateisystem, sonst ist die Seite langsam.

## Alltag

| Zweck | Befehl |
|---|---|
| Tests ausführen | `docker compose exec app artisan test` |
| Testkonto anlegen (test@example.com / password) | `docker compose exec app artisan db:seed` |
| Zum Admin ernennen | `docker compose exec app artisan game:role DeinName admin` |
| Fehlerausgabe ansehen | `docker compose logs app worker` |
| Anhalten, Daten bleiben erhalten | `docker compose down` |
| Nach einem Update | `docker compose up -d --build`, dann `docker compose exec app artisan view:clear` und `docker compose restart` |

Ist ein Port belegt, kopiere `.env.example` nach `.env` (falls noch nicht vorhanden),
ändere dort `APP_PORT` und `APP_URL` oder `MAILPIT_PORT` und starte neu.

Wie das Spiel ins Internet kommt, steht in [DEPLOYMENT.md](DEPLOYMENT.md).

## Einstellungen

- `.env`: Spielname (`APP_NAME`), Tempo der ersten Welt (`GAME_SPEED`, zählt nur beim allerersten Start), Zugangsdaten. Gehört nie in Git.
- `config/game/world.php`: Kartengröße, verlassene Dörfer und wie weit sie wachsen (`growth`), Anfängerschutz, Zeitzone, Ort für Tag und Nacht in der Dorfansicht (`sun`), Punkte je Burgbild auf der Karte (`map_stage_points`)
- `config/game/economy.php`: Produktion, Lager, Startrohstoffe
- `config/game/buildings.php`: Kosten, Bauzeiten, Voraussetzungen, Startstufen, Bevölkerung je Gebäude (`population`, voll ausgebaut zusammen 10.000)
- `config/game/market.php`: Händler, Laufzeit, erlaubtes Tauschverhältnis
- `config/game/social.php`: Stammesgröße, Textlängen, Einträge je Seite
- `config/game/combat.php`: Wall, Verluste, Rammböcke, Versteck, Zustimmung, Spionage
- `config/game/units.php`: Werte, Kosten und Ausbildungszeiten der Truppen
- `config/game/troops.php`: Bevölkerung (Bauernhof 30 = 24.000), Ausbildung, Rückruf
- `config/game/construction.php`: Kostenwachstum, Bauschleife (`extra_slots`: weitere Plätze durch das Hauptgebäude), Erstattung, Punkte eines fertigen Dorfs (`max_points`), sofort fertigstellen (`instant_finish_seconds`, 0 = aus)
- `config/game/victory.php`: Vorgaben der Siegziele, wer im Stamm mitgewinnt
- `config/game/moderation.php`: Erkennung von Mehrfachkonten, Sperrdauern, Löschfristen
- `config/game/security.php`: Anfragelimits, reservierte Namen

## Mehrere Welten

Ein Admin legt Welten unter *Verwaltung > Welten* an. Zum Admin wird man so:

```bash
docker compose exec app artisan game:role DeinName admin
```

- Jede Welt hat eigene Karte, Dörfer, Stämme, Rangliste, Berichte und eigenen Anfängerschutz. Konto, Freunde und Nachrichten gelten überall.
- Die Geschwindigkeit (Rohstoffe, Bauen, Ausbildung, Händler) lässt sich jederzeit ändern, höchstens 5000. Beim Speichern werden alle Dörfer mit dem alten Tempo abgerechnet. Laufende Aufträge werden fertig wie geplant.
- Der Anfängerschutz steht je Welt in echten Stunden. Eine Änderung gilt für neue Spieler, 0 schaltet ihn ab.
- Das Tempo der Truppen und die Zustimmung je Stunde sind davon getrennt und lassen sich jederzeit ändern. Neue Werte gelten ab dann, nicht rückwirkend.
- Das Wachstum der Barbarendörfer lässt sich jederzeit ändern. 1 heißt eine Stufe alle 12 Stunden, geteilt durch die Geschwindigkeit der Welt. 0 schaltet es ab.
- *Barbarendörfer je Spieler* und das *Spielerlimit* gelten je Welt und lassen sich jederzeit ändern. Ein kleinerer Wert entfernt weder Dörfer noch Spieler.
- Eine geschlossene Welt nimmt keine neuen Spieler auf.
- Beim Löschen verschwindet alles in der Welt für immer, deshalb musst du ihren Namen eintippen. Die letzte Welt bleibt.

## Siegziele

Beim Anlegen einer Welt wählst du ein Ziel. Es steht danach fest. Welten ohne Ziel bekommen nachträglich eines unter *Verwaltung > Welten > Siegziel festlegen*.

- *Stammesherrschaft* und *Alleinherrschaft*: Ein Stamm oder ein Spieler hält lange genug einen Anteil aller Spielerdörfer, und mehr als jeder andere. Barbarendörfer zählen nicht. Fällt er darunter, beginnt die Zeit von vorn.
- *Zeitrunde*: Am Ende gewinnt, wer die meisten Punkte hat, je nach Wahl Spieler oder Stamm.
- Alle Zeiten sind echte Zeit, egal wie schnell die Welt läuft.
- Nach dem Sieg steht die Welt still. Der Sieger kommt in die Ruhmeshalle auf der Startseite und behält ein Abzeichen im Profil, auch wenn du die Welt löschst.
- Vorgaben für das Formular stehen in `config/game/victory.php`.

## Spieler sperren und Rundmeldungen

- *Verwaltung > Spieler*: jeden Spieler für eine Dauer oder dauerhaft sperren, mit Begründung.
- Dort lassen sich auch Text und Bild eines Spielerprofils entfernen. Profilbilder liegen in der Datenbank, Grenzen stehen in `config/game/social.php`.
- *Verwaltung > Rundmeldungen* (nur Admins): Alle Spieler sehen die Meldung oben auf der Seite, bis sie auf „Verstanden“ klicken.

## Neues ohne Neuladen

- Offene Spielseiten fragen alle 3 Sekunden nach Nachrichten, Berichten, Angriffen und Lieferungen und tauschen nur die betroffenen Stellen aus. Der Abstand steht in `config/game/live.php`.
- Der Browser-Teil steht in `public/js/live.js`, die Antwort des Servers in `app/Game/LiveNews.php`. Austauschbare Stellen tragen in den Vorlagen `data-live`.
- Meldungen, Protokoll und Zugriffe können Admins in der Verwaltung ankreuzen und löschen.

## Zugriffe und Besucher

- *Verwaltung > Zugriffe* (nur Admins): IP-Adresse und Browser der Spieler, je Tag ein Eintrag, 30 Tage lang.
- Ordner `besucher`: jeden Tag eine Tabelle mit allen Besuchern, auch ohne Konto. LibreOffice und Excel öffnen sie direkt. Nach 14 Tagen wird sie gelöscht.
- Abschalten: `VISITOR_LOG=false` in der `.env`. Fristen stehen in `config/game/moderation.php`. Beides gehört in die Datenschutzerklärung.

## Wo liegt was?

- `routes/web.php`: alle Adressen der Seite
- `app/Game`: Spielregeln und Berechnungen
- `app/Game/Combat`: Kampfregeln, Angriff, Spionage, Eroberung, Berichte
- `app/Game/Trade`: Markt
- `app/Social`: Stämme, Forum, Nachrichten, Ranglisten
- `app/Moderation`: Sperren, Mehrfachkonten, Kontolöschung, Aufräumen
- `app/Game/Events`: Ereignisse mit Endzeit, z. B. fertige Gebäude
- `app/Http/Controllers`: was bei einem Aufruf passiert
- `app/Http/Requests`: Prüfung der Formulareingaben
- `resources/views`: die HTML-Seiten
- `resources/views/village/scene.blade.php`: gezeichnete Dorfansicht, `art.blade.php`: die Gebäude darin
- `app/Game/BuildingInfo.php`: Angaben auf den Gebäudeseiten
- `public/css/game.css`: das Aussehen
- `public/js/game.js`: mitlaufende Rohstoffe und Countdowns
- `database/migrations`: Aufbau der Datenbank
- `tests`: automatische Tests
- `docker`, `compose.yaml`: lokale Umgebung
- `docker/prod`, `compose.prod.yaml`, `deploy.sh`: echter Server, siehe DEPLOYMENT.md

## Wie Ereignisse ablaufen

Jeder Bauauftrag legt ein Ereignis mit Endzeit in der Tabelle `game_events` an. Der
Container `worker` arbeitet sie streng nach Zeit ab. Fällt er aus, holen Seitenaufrufe
die Rückstände nach, mit demselben Ergebnis. Ein Ereignis, das fünfmal scheitert,
bekommt den Status `failed`, und der Fehler steht in `storage/logs`.

Eine Rekrutierung legt nur ein Ereignis für das Ende an. Wie viele Einheiten bis dahin
fertig sind, wird wie bei den Rohstoffen aus der Zeit berechnet.
