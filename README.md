# Set Player

**A self-hosted web player for DJ sets.** Drop your recordings into a folder and share a link —
no database, no build step, no account on someone else's platform.

**English** · [Deutsch](README.de.md)

<p align="center">
  <img src="docs/screenshot-desktop.jpg" alt="Set Player on desktop" width="72%">
  &nbsp;
  <img src="docs/screenshot-mobile.jpg" alt="Set Player on a phone (German interface)" width="22%">
</p>

## Features

- **Folder in, player out** – every audio file in `sets/` becomes a set (MP3, M4A, AAC, OGG, Opus, FLAC, WAV, MP4).
- **Spinning cover disc** – the artwork turns like a record while playing; without a cover you get a classic vinyl look.
- **Covers automatically** – an image next to the file (`set.mp3` + `set.jpg`), or the artwork embedded in the file (needs FFmpeg).
- **Plays in the background** – lock-screen and headset controls (Media Session), ±15/30 s skips, installable as an app (PWA).
- **Remembers where you stopped** – per set, in the listener's browser.
- **Survives calls and Bluetooth switches** – reopens the audio output when a phone call or a car/headphone switch leaves the browser silent.
- **Link previews per set** – WhatsApp, Telegram, Signal & co. show the cover, title, length and date, rendered by the server.
- **German and English** – picked from the browser language, switchable in the footer, or fixed in the config.
- **Accurate lengths** – MP3 length is read from the frame headers in PHP; other formats via `ffprobe` if installed.
- **Private by default** – no tracking, no external requests (fonts are bundled), no cookies except the optional language choice.

## Requirements

- PHP 8.0 or newer
- A web server that serves static files normally (Apache, nginx, Caddy …) – seeking uses HTTP range requests, which they all support
- HTTPS for installing the app, sharing and lock-screen controls
- Optional: **FFmpeg** (`ffmpeg` + `ffprobe`) for embedded covers and lengths of non-MP3 files, **PHP GD** for compact share images

## Installation

1. Copy the files into a folder of your web server, e.g. `/var/www/sets/`.
2. Create your settings:
   ```bash
   cp config.example.php config.php
   nano config.php        # at least $DJ_NAME and $SITE_URL
   ```
3. Let PHP write generated covers and state (the web server user is often `www-data`):
   ```bash
   sudo chown -R www-data: covers/
   ```
4. Put your recordings into `sets/` – done. Open the folder's URL in a browser.

> **Deploying with `git clone` into the web root?** Block the `.git` folder, e.g. Apache
> `RedirectMatch 404 /\.git` or nginx `location ~ /\.git { deny all; }`.
> It is also good practice to block `covers/.set-state/` the same way.

## Adding sets

| What | How |
|---|---|
| Title | From the file name: `dr.vogel - winter is coming.mp3` → **Dr. Vogel – Winter Is Coming** (automatic capitalization, configurable) |
| Set date | `2026-11-04-open-air.mp3` or `open-air-2026-11-04.mp3` – sorted by that date |
| Cover | Image with the same base name: `open-air.jpg` / `.png` / `.webp`, otherwise embedded artwork |
| Share link | Every set gets a stable link `?set=…` based on its file name |

Renaming a file changes its link, so links that were already shared will show "set not found".

## Configuration

All settings live in `config.php` (see [`config.example.php`](config.example.php)). It is ignored by git,
so `git pull` never overwrites it.

| Setting | Default | Meaning |
|---|---|---|
| `$DJ_NAME` | `'DJ Name'` | Name in the header, app name and lock screen |
| `$BRAND_NAME` | `''` | Optional "crafted by" chip in the footer |
| `$SITE_URL` | detected | Public HTTPS URL of the folder (with trailing `/`), used for link previews |
| `$LANGUAGE` | `'auto'` | `'auto'`, `'de'` or `'en'` |
| `$DEFAULT_LANGUAGE` | `'en'` | Fallback with `'auto'`, also for link-preview crawlers |
| `$TIMEZONE` | `'UTC'` | Time zone for upload dates |
| `$OG_IMAGE` | `'og-set.jpg'` | Share image for the homepage and sets without cover, e.g. `'custom/og.jpg'` |
| `$TITLE_CASE` | `true` | Automatic capitalization of titles |
| `$TITLE_KEEP` | `[]` | Fixed spellings, e.g. `['dr.vogel' => 'Dr. Vogel']` |
| `$TITLE_UPPER` | `['dj', 'b2b', …]` | Words always written in capitals |

Put your own images (e.g. a personal share image) into `custom/` – that folder is ignored by git too.

## Languages

With `$LANGUAGE = 'auto'` the player follows the browser language and shows a **DE · EN** switch in the
footer (the choice is stored in a cookie). All texts are in [`i18n.php`](i18n.php) – to add a language,
copy a block, translate it and add the code to `SET_LANGUAGES`. Pull requests welcome!

## Updating

```bash
git pull
```

Your `config.php`, `custom/`, `sets/` and `covers/` stay untouched. The app shell is cached by a service
worker; it updates itself on the next visit without interrupting a running set.

## License

[MIT](LICENSE) © 2026 bastelpingu.
The bundled fonts Bebas Neue and Space Mono are licensed under the [SIL Open Font License 1.1](fonts/OFL.txt).
