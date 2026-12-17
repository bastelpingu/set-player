# Set Player

[**Live-Demo**](https://set.bastelpingu.cc/) · [Installation](#installation) · [Aktualisieren](#aktualisieren) · [Änderungen](CHANGELOG.md) · [English](README.md)

**Deine DJ-Sets auf deinem eigenen Server.** Lege Aufnahmen in `sets/` ab und teile den Link zu einem Set. Der Player liest die Dateien direkt aus dem Ordner. Du brauchst weder eine Datenbank noch einen Build-Schritt.

<p align="center">
  <a href="docs/screenshot-desktop.jpg"><img src="docs/screenshot-desktop.jpg" width="68%" alt="Desktop mit Schallplatte, Tonarm und zehn DJ-Sets"></a>
  <a href="docs/screenshot-mobile.jpg"><img src="docs/screenshot-mobile.jpg" width="29%" alt="Handy mit Winter Is Here!, Set-Liste und Wiedergabesteuerung"></a>
</p>

## Funktionen

- **Plattenspieler** – Das Cover dreht sich bis zum Rand der Platte. Der Tonarm folgt der Wiedergabe. Fehlt das Cover, erscheint eine schwarze Platte mit orangefarbenem Etikett. Die Einstellung für reduzierte Bewegung wird berücksichtigt.
- **Lange Sets** – Der orange Balken zeigt die Hörposition auch in der Pause und beim Spulen. Springe 15 Sekunden zurück oder 30 Sekunden vor. Der Browser merkt sich die Position pro Set.
- **Suche** – Filtere die Liste nach Titel oder Datum, während die Musik weiterläuft.
- **Teilen** – Jedes Set hat einen eigenen Link. Für WhatsApp, Telegram und Signal liefert der Server Titel, Dauer, Datum und ein kompaktes Vorschaubild. Im Player bleibt das Original sichtbar.
- **Unterwegs** – Installiere den Player über HTTPS als Web-App. Unterstützte Browser zeigen die Steuerung auch auf dem Sperrbildschirm und reagieren auf Headset-Tasten.
- **Sprache und Datenschutz** – Deutsch und Englisch, lokal eingebundene Schriften und kein Tracking. Nur die manuelle Sprachwahl verwendet ein Cookie.

Der Player erkennt MP3, M4A, AAC, OGG, Opus, FLAC, WAV und MP4. Welche Formate sich abspielen lassen, hängt vom Browser ab.

## Installation

Nutze das fertige Docker-Image für amd64 oder arm64 oder installiere die PHP-Dateien direkt auf deinem Webserver. Beide Varianten verwenden denselben Player.

### Docker

Für eine neue Installation brauchst du Docker mit Compose. Trage im Editor deinen Namen unter `SET_DJ_NAME` und die öffentliche Adresse mit abschliessendem Schrägstrich unter `SET_SITE_URL` ein.

```bash
mkdir -p set-player && cd set-player
curl -fsSLO https://raw.githubusercontent.com/bastelpingu/set-player/main/docker-compose.yml
mkdir -p sets
nano docker-compose.yml
docker compose config -q
docker compose pull
docker compose up -d
docker compose ps
```

Lege deine Aufnahmen in `sets/` und öffne `http://<server>:8080/`. Unter `/?list=1` siehst du die erkannten Sets. Das Image enthält Apache, PHP, GD und FFmpeg. Für HTTPS kannst du einen Reverse Proxy davorschalten.

**NAS und Portainer**

- Binde den Musikordner schreibgeschützt ein, z. B. `/mnt/nas/sets:/var/www/html/sets:ro`. In Portainer bezieht sich der absolute Pfad auf den Docker-Host.
- Lass die beiden benannten Volumes für `covers` und `cover-cache` lokal. Für den Standardbetrieb brauchst du keinen eigenen `user:`-Eintrag. Apache liest die Sets als `www-data`.
- Bei einem eingebundenen Cover-Ordner kann selbst `775` zu wenig sein, wenn Benutzer und Gruppe nicht passen. Bei fehlendem Schreibzugriff nutzt der Container `cover-cache` für Bilder, Upload-Verlauf und Laufzeiten. Der Besitzer des NAS-Ordners bleibt unverändert.
- Prüfe bei fehlenden Bildern `docker compose logs --tail=50 set-player`. Die Meldung `Using /var/www/html/cover-cache` zeigt den Wechsel an. Ist auch dieser Ordner gesperrt, kontrolliere beide Volumes. Prüfe bei `cover: null` ausserdem, ob die Audiodatei ein Bild enthält. Bei `cover_pending: true` läuft die Verarbeitung noch.

#### Docker-Image lokal bauen und testen

Führe diese Befehle im entpackten Quellordner aus.

```bash
docker build -t set-player:smoke .
sh tests/docker-smoke.sh set-player:smoke
```

Für den lokalen Dauerbetrieb ersetze im Compose-Dienst `image:` durch `build: .` und starte mit `docker compose up -d --build`.

### Klassischer Webserver

Du brauchst PHP ab 8.0 mit `ctype` und einen Webserver mit Unterstützung für HTTP-Range-Anfragen. FFmpeg und ffprobe lesen eingebettete Cover und Laufzeiten weiterer Formate. PHP GD erzeugt kompakte Vorschaubilder. Für die Installation als Web-App brauchst du HTTPS.

Lade das [Quellarchiv](https://github.com/bastelpingu/set-player/archive/refs/heads/main.zip) herunter und entpacke es ausserhalb des Webverzeichnisses. Das Beispiel nutzt Debian mit `www-data`. Passe den Zielpfad an deinen Webserver an. Führe die Befehle im Quellordner aus.

```bash
web=/var/www/sets
sudo mkdir -p "$web/sets" "$web/covers"
sudo cp -R index.php manifest.php settings.php set_helpers.php i18n.php \
  player.css player.js sw.js fonts icon-*.png og-set.jpg LICENSE "$web/"
sudo chown www-data:www-data "$web/covers"
sudo cp -n config.example.php "$web/config.php"
sudo nano "$web/config.php"
```

Setze `$DJ_NAME` und `$SITE_URL`. Lege deine Musik in `sets/` im Zielverzeichnis und öffne die URL. Sperre im Webserver den Zugriff auf `covers/.set-state/` und deaktiviere Verzeichnislisten.

## Sets hinzufügen

| Was | Wie |
|---|---|
| Titel | Aus dem Dateinamen: `dr.vogel - winter is coming.mp3` → **Dr. Vogel – Winter Is Coming** (automatische Gross-/Kleinschreibung, einstellbar) |
| Set-Datum | `2026-11-04-open-air.mp3` oder `open-air-2026-11-04.mp3` – sortiert nach diesem Datum |
| Cover | Bild mit gleichem Basisnamen: `open-air.jpg` / `.png` / `.webp`, sonst eingebettetes Artwork |
| Link zum Teilen | Jedes Set hat einen festen Link `?set=…`, abgeleitet vom Dateinamen |

Beim Umbenennen ändert sich der Link. Bereits geteilte Links zeigen dann «Set nicht gefunden».

### Fehlendes Bild in der Chat-Vorschau

Der Player zeigt das Originalbild. Für die Link-Vorschau erzeugt PHP ein eigenes JPEG mit höchstens 640 × 640 Pixeln und 180 KB im Cover-Cache. Bei einem schreibgeschützten Cache kann der Server über `?share=…` ein temporäres JPEG liefern. Lass diese Abfrage im Reverse Proxy zu. Zum Verkleinern benötigt PHP GD oder FFmpeg und bei der temporären Ausgabe ein beschreibbares temporäres Verzeichnis. Falls sich ein grosses Cover nicht verkleinern lässt, erscheint das Vorschaubild der Seite.

Prüfe die URL aus `og:image` im Quelltext des geteilten Sets. Das Bild sollte über HTTPS ohne Anmeldung abrufbar sein. Bei einem Standardbild prüfe die PHP-Logs, die Rechte für `covers/` und `.share.lock` sowie GD oder FFmpeg. Kopiere nach einem Update einen frischen Link aus dem Player. [Vorgaben von WhatsApp](https://developers.facebook.com/docs/whatsapp/link-previews/)

## Konfiguration

Klassisch: `config.php` (siehe [`config.example.php`](config.example.php)) – von git ignoriert, `git pull`
überschreibt sie also nie. Docker: die Umgebungsvariablen in `docker-compose.yml`. Ist beides gesetzt,
gewinnt die Umgebungsvariable.

| config.php | Docker | Standard | Bedeutung |
|---|---|---|---|
| `$DJ_NAME` | `SET_DJ_NAME` | `DJ Name` | Name in der Kopfzeile, als App-Name und auf dem Sperrbildschirm |
| `$BRAND_NAME` | `SET_BRAND_NAME` | `bastelpingu` | Das Logo und „GitHub“ öffnen das Projekt. „MIT-Lizenz“ führt zur Lizenzdatei. Andere Namen erscheinen ohne Link, ein leerer Wert blendet das Logo aus. |
| `$SITE_URL` | `SET_SITE_URL` | erkannt | Öffentliche HTTPS-URL (mit `/` am Ende), für Link-Vorschauen |
| `$LANGUAGE` | `SET_LANGUAGE` | `auto` | `auto`, `de` oder `en` |
| `$DEFAULT_LANGUAGE` | `SET_DEFAULT_LANGUAGE` | `en` | Rückfall bei `auto`, auch für Vorschau-Dienste |
| `$TIMEZONE` | `SET_TIMEZONE` (oder `TZ`) | `UTC` | Zeitzone für Upload-Daten, z. B. `Europe/Zurich` |
| `$OG_IMAGE` | `SET_OG_IMAGE` | `og-set.jpg` | Vorschaubild für Startseite und Sets ohne Cover, z. B. `custom/og.jpg` |
| `$TITLE_CASE` | `SET_TITLE_CASE` | `true` | Automatische Gross-/Kleinschreibung der Titel |
| `$TITLE_KEEP` | `SET_TITLE_KEEP` | – | Feste Schreibweisen in Docker, z. B. `dr.vogel=Dr. Vogel,nova` |
| `$TITLE_UPPER` | `SET_TITLE_UPPER` | `dj,b2b,mc,vip,edm` | Wörter, die immer gross geschrieben werden |

Eigene Bilder (z. B. ein persönliches Vorschaubild) gehören nach `custom/` – von git ignoriert; mit Docker als Volume einbinden.

## Sprachen

Mit `$LANGUAGE = 'auto'` richtet sich der Player nach der Browsersprache und zeigt im Kopfbereich einen
Umschalter **DE · EN** (die Wahl wird in einem Cookie gespeichert). Alle Texte stehen in [`i18n.php`](i18n.php) –
für eine weitere Sprache einen Block kopieren, übersetzen und das Kürzel in `SET_LANGUAGES` ergänzen.

## Aktualisieren

**Footer nach dem Update von 2.2.2** – Eine bisher leere Markenangabe blendet die Fusszeile weiterhin aus. Für das Logo und die Links zu GitHub und zur MIT-Lizenz setze in `config.php` den Wert `$BRAND_NAME = 'bastelpingu';` oder in Compose `SET_BRAND_NAME: "bastelpingu"`.

**Docker** – Behalte die bestehende Compose-Datei und den Projektnamen. Bei fest eingetragener Version aktualisiere zuerst den Image-Tag. Führe im bisherigen Ordner die folgenden Befehle aus.

```bash
docker compose pull && docker compose up -d
docker compose ps
```

Wenn du den bisherigen anonymen Cache auf das neue benannte Volume umstellst, sichere und übertrage vorher dessen Inhalt einschliesslich `.set-state/`. Docker kopiert diese Daten beim Wechsel nicht automatisch.

**Klassisch** – Kopiere die oben aufgeführten Programmdateien inklusive `player.css` und `fonts/` erneut. Behalte `config.php`, `custom/`, `sets/` und `covers/`. Der Service Worker lädt die neue Oberfläche beim nächsten Besuch.

## Lizenz

[MIT](LICENSE) © 2026 bastelpingu.
Die mitgelieferten Schriften Bebas Neue, Space Mono und [DM Sans](fonts/DM-Sans-OFL.txt) stehen unter der [SIL Open Font License 1.1](fonts/OFL.txt).
