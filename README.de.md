# Set Player

**Ein selbst gehosteter Web-Player für DJ-Sets.** Aufnahmen in einen Ordner legen, Link teilen –
ohne Datenbank, ohne Build-Schritt, ohne Konto auf einer fremden Plattform.

[English](README.md) · **Deutsch**

<p align="center">
  <img src="docs/screenshot-desktop.jpg" alt="Set Player am Desktop (englische Oberfläche)" width="72%">
  &nbsp;
  <img src="docs/screenshot-mobile.jpg" alt="Set Player auf dem Handy" width="22%">
</p>

## Funktionen

- **Ordner rein, Player raus** – jede Audiodatei in `sets/` wird ein Set (MP3, M4A, AAC, OGG, Opus, FLAC, WAV, MP4).
- **Drehende Cover-Scheibe** – das Artwork dreht sich beim Abspielen wie eine Platte; ohne Cover gibt es die klassische Vinyl-Optik.
- **Covers automatisch** – ein Bild neben der Datei (`set.mp3` + `set.jpg`) oder das in der Datei eingebettete Artwork (braucht FFmpeg).
- **Läuft im Hintergrund** – Steuerung über Sperrbildschirm und Kopfhörer (Media Session), Sprünge ±15/30 s, als App installierbar (PWA).
- **Merkt sich die Position** – pro Set, im Browser der Hörer.
- **Übersteht Anrufe und Bluetooth-Wechsel** – baut die Audioausgabe neu auf, wenn ein Anruf oder der Wechsel zwischen Auto und Kopfhörer den Browser stumm zurücklässt.
- **Link-Vorschau pro Set** – WhatsApp, Telegram, Signal & Co. zeigen Cover, Titel, Länge und Datum, direkt vom Server erzeugt.
- **Deutsch und Englisch** – nach Browsersprache, umschaltbar im Footer oder fest in der Konfiguration.
- **Genaue Längen** – MP3-Längen liest PHP direkt aus den Frame-Headern; andere Formate über `ffprobe`, falls installiert.
- **Privat** – kein Tracking, keine externen Anfragen (Schriften liegen bei), kein Cookie ausser der optionalen Sprachwahl.

## Voraussetzungen

- PHP 8.0 oder neuer
- Ein Webserver, der statische Dateien normal ausliefert (Apache, nginx, Caddy …) – Spulen nutzt HTTP-Range-Anfragen, die alle unterstützen
- HTTPS für die App-Installation, das Teilen und die Sperrbildschirm-Steuerung
- Optional: **FFmpeg** (`ffmpeg` + `ffprobe`) für eingebettete Covers und Längen von Nicht-MP3-Dateien, **PHP GD** für kompakte Vorschaubilder

## Installation

1. Die Dateien in einen Ordner des Webservers kopieren, z. B. `/var/www/sets/`.
2. Eigene Einstellungen anlegen:
   ```bash
   cp config.example.php config.php
   nano config.php        # mindestens $DJ_NAME und $SITE_URL
   ```
3. PHP darf erzeugte Covers und Zustandsdaten schreiben (der Webserver-Benutzer heisst oft `www-data`):
   ```bash
   sudo chown -R www-data: covers/
   ```
4. Aufnahmen in `sets/` legen – fertig. Die URL des Ordners im Browser öffnen.

> **Mit `git clone` direkt ins Web-Verzeichnis?** Dann den Ordner `.git` sperren, z. B. Apache
> `RedirectMatch 404 /\.git` oder nginx `location ~ /\.git { deny all; }`.
> `covers/.set-state/` am besten gleich mitsperren.

## Sets hinzufügen

| Was | Wie |
|---|---|
| Titel | Aus dem Dateinamen: `dr.vogel - winter is coming.mp3` → **Dr. Vogel – Winter Is Coming** (automatische Gross-/Kleinschreibung, einstellbar) |
| Set-Datum | `2026-11-04-open-air.mp3` oder `open-air-2026-11-04.mp3` – sortiert nach diesem Datum |
| Cover | Bild mit gleichem Basisnamen: `open-air.jpg` / `.png` / `.webp`, sonst eingebettetes Artwork |
| Link zum Teilen | Jedes Set hat einen festen Link `?set=…`, abgeleitet vom Dateinamen |

Umbenennen ändert den Link: Bereits geteilte Links zeigen dann „Set nicht gefunden".

## Konfiguration

Alle Einstellungen stehen in `config.php` (siehe [`config.example.php`](config.example.php)). Git ignoriert
diese Datei, `git pull` überschreibt sie also nie.

| Einstellung | Standard | Bedeutung |
|---|---|---|
| `$DJ_NAME` | `'DJ Name'` | Name in der Kopfzeile, als App-Name und auf dem Sperrbildschirm |
| `$BRAND_NAME` | `''` | Optionaler „crafted by"-Chip im Footer |
| `$SITE_URL` | erkannt | Öffentliche HTTPS-URL des Ordners (mit `/` am Ende), für Link-Vorschauen |
| `$LANGUAGE` | `'auto'` | `'auto'`, `'de'` oder `'en'` |
| `$DEFAULT_LANGUAGE` | `'en'` | Rückfall bei `'auto'`, auch für Vorschau-Dienste |
| `$TIMEZONE` | `'UTC'` | Zeitzone für Upload-Daten, z. B. `'Europe/Zurich'` |
| `$OG_IMAGE` | `'og-set.jpg'` | Vorschaubild für Startseite und Sets ohne Cover, z. B. `'custom/og.jpg'` |
| `$TITLE_CASE` | `true` | Automatische Gross-/Kleinschreibung der Titel |
| `$TITLE_KEEP` | `[]` | Feste Schreibweisen, z. B. `['dr.vogel' => 'Dr. Vogel']` |
| `$TITLE_UPPER` | `['dj', 'b2b', …]` | Wörter, die immer gross geschrieben werden |

Eigene Bilder (z. B. ein persönliches Vorschaubild) gehören nach `custom/` – auch dieser Ordner wird von git ignoriert.

## Sprachen

Mit `$LANGUAGE = 'auto'` richtet sich der Player nach der Browsersprache und zeigt im Footer einen
Umschalter **DE · EN** (die Wahl wird in einem Cookie gespeichert). Alle Texte stehen in [`i18n.php`](i18n.php) –
für eine weitere Sprache einen Block kopieren, übersetzen und das Kürzel in `SET_LANGUAGES` ergänzen.

## Aktualisieren

```bash
git pull
```

`config.php`, `custom/`, `sets/` und `covers/` bleiben unberührt. Die Oberfläche wird von einem Service Worker
zwischengespeichert und aktualisiert sich beim nächsten Besuch, ohne ein laufendes Set zu unterbrechen.

## Lizenz

[MIT](LICENSE) © 2026 bastelpingu.
Die mitgelieferten Schriften Bebas Neue und Space Mono stehen unter der [SIL Open Font License 1.1](fonts/OFL.txt).
