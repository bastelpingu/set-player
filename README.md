# Set Player

[**Live demo**](https://set.bastelpingu.cc/) · [Installation](#installation) · [Updating](#updating) · [Changelog](CHANGELOG.md) · [Deutsch](README.de.md)

**Host your DJ sets on your own server.** Put recordings in `sets/` and share a link to any mix. The player reads the folder directly, with no database or build step.

<p align="center">
  <a href="docs/screenshot-desktop.jpg"><img src="docs/screenshot-desktop.jpg" width="68%" alt="Desktop player with a picture disc, tonearm and ten DJ sets"></a>
  <a href="docs/screenshot-mobile.jpg"><img src="docs/screenshot-mobile.jpg" width="29%" alt="Mobile player showing Winter Is Here!, the set list and playback controls"></a>
</p>

## Features

- **Turntable** – The artwork spins edge to edge on a picture disc. The tonearm follows playback. A black record with an orange label appears when artwork is missing. The player respects reduced motion settings.
- **Long mixes** – The orange progress bar stays visible when paused and while seeking. Jump back 15 seconds or ahead 30 seconds. The browser remembers where you stopped in each set.
- **Search** – Filter by title or date while the music keeps playing.
- **Sharing** – Each set has its own link. The server provides the title, duration, date and a compact preview image for WhatsApp, Telegram and Signal. The player keeps the original artwork.
- **Mobile playback** – Install the player as a web app over HTTPS. Supported browsers also offer lock screen and headset controls.
- **Languages and privacy** – English and German, locally hosted fonts and no tracking. Only a manual language selection sets a cookie.

The player lists MP3, M4A, AAC, OGG, Opus, FLAC, WAV and MP4 files. Playback support depends on the browser.

## Installation

Use the Docker image for amd64 or arm64, or install the PHP files directly on your web server. Both options run the same player.

### Docker

For a new install, use Docker with Compose. In the editor set `SET_DJ_NAME` and set `SET_SITE_URL` to the public address including its trailing slash.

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

Put your recordings in `sets/` and open `http://<server>:8080/`. Check `/?list=1` for detected sets. The image includes Apache, PHP, GD and FFmpeg. Use a reverse proxy for HTTPS.

**NAS and Portainer**

- Mount the music folder read-only, e.g. `/mnt/nas/sets:/var/www/html/sets:ro`. In Portainer the absolute path refers to the Docker host.
- Keep the two named volumes for `covers` and `cover-cache` local. The default setup needs no `user:` override. Apache reads the recordings as `www-data`.
- Even mode `775` on a mounted covers folder may prevent writes if the user and group do not match. If Apache cannot write there, the container uses `cover-cache` for generated images, upload history and durations. It leaves ownership of the NAS directory unchanged.
- For missing covers, check `docker compose logs --tail=50 set-player`. Look for `Using /var/www/html/cover-cache`. If that directory is blocked too, check both volumes. For `cover: null`, also check that the audio file contains artwork. A value of `cover_pending: true` means processing is still pending.

#### Build and test the image locally

Run these commands from the source directory.

```bash
docker build -t set-player:smoke .
sh tests/docker-smoke.sh set-player:smoke
```

To run your local build, replace the service's `image:` line with `build: .` and run `docker compose up -d --build`.

### Classic web server

Use PHP 8.0+ with `ctype` and a web server supporting HTTP range requests. FFmpeg and ffprobe enable embedded artwork and durations for additional formats. PHP GD creates compact share images. Installing the web app requires HTTPS.

Download the [source archive](https://github.com/bastelpingu/set-player/archive/refs/heads/main.zip) and extract it outside the web root. This example assumes Debian with `www-data`. Adjust the destination to match your web server and run these commands in the source directory.

```bash
web=/var/www/sets
sudo mkdir -p "$web/sets" "$web/covers"
sudo cp -R index.php manifest.php settings.php set_helpers.php i18n.php \
  player.css player.js sw.js fonts icon-*.png og-set.jpg LICENSE "$web/"
sudo chown www-data:www-data "$web/covers"
sudo cp -n config.example.php "$web/config.php"
sudo nano "$web/config.php"
```

Set `$DJ_NAME` and `$SITE_URL`. Put your recordings in the destination's `sets/` folder and open the URL. Block HTTP access to `covers/.set-state/` and disable directory listings on your web server.

## Adding sets

| What | How |
|---|---|
| Title | From the file name: `dr.vogel - winter is coming.mp3` → **Dr. Vogel – Winter Is Coming** (automatic capitalization, configurable) |
| Set date | `2026-11-04-open-air.mp3` or `open-air-2026-11-04.mp3` – sorted by that date |
| Cover | Image with the same base name: `open-air.jpg` / `.png` / `.webp`, otherwise embedded artwork |
| Share link | Every set gets a stable link `?set=…` based on its file name |

Renaming a file changes its link, so links that were already shared will show "set not found".

### Missing artwork in chat previews

The player keeps the original cover. When sharing, PHP creates a separate JPEG up to 640 × 640 px and 180 KB in the cover cache. If the cache is read-only, the server can generate a temporary JPEG at `?share=…`. Allow this query through your reverse proxy. PHP needs GD or FFmpeg and a writable temporary directory to resize a large cover. When resizing is unavailable, a large cover is replaced by the site preview.

Check the `og:image` URL in the HTML source of the shared set. It should load directly over HTTPS without a login. If you see a generic image, check PHP logs, the permissions of `covers/` and `.share.lock`, and GD or FFmpeg. Copy a fresh link from the player after an update. [WhatsApp preview requirements](https://developers.facebook.com/docs/whatsapp/link-previews/)

## Configuration

Classic install: `config.php` (see [`config.example.php`](config.example.php)) – ignored by git, so
`git pull` never overwrites it. Docker: the environment variables in `docker-compose.yml`.
If both are set, the environment variable wins.

| config.php | Docker | Default | Meaning |
|---|---|---|---|
| `$DJ_NAME` | `SET_DJ_NAME` | `DJ Name` | Name in the header, app name and lock screen |
| `$BRAND_NAME` | `SET_BRAND_NAME` | `bastelpingu` | The logo and “GitHub” open the project. “MIT License” opens the license file. Other names appear as plain text. Set to an empty string to hide. |
| `$SITE_URL` | `SET_SITE_URL` | detected | Public HTTPS URL (with trailing `/`), used for link previews |
| `$LANGUAGE` | `SET_LANGUAGE` | `auto` | `auto`, `de` or `en` |
| `$DEFAULT_LANGUAGE` | `SET_DEFAULT_LANGUAGE` | `en` | Fallback with `auto`, also for link-preview crawlers |
| `$TIMEZONE` | `SET_TIMEZONE` (or `TZ`) | `UTC` | Time zone for upload dates |
| `$OG_IMAGE` | `SET_OG_IMAGE` | `og-set.jpg` | Share image for the homepage and sets without cover, e.g. `custom/og.jpg` |
| `$TITLE_CASE` | `SET_TITLE_CASE` | `true` | Automatic capitalization of titles |
| `$TITLE_KEEP` | `SET_TITLE_KEEP` | – | Fixed spellings in Docker, e.g. `dr.vogel=Dr. Vogel,nova` |
| `$TITLE_UPPER` | `SET_TITLE_UPPER` | `dj,b2b,mc,vip,edm` | Words always written in capitals |

Own images (e.g. a personal share image) go into `custom/` – ignored by git; with Docker mount it as a volume.

## Languages

With `$LANGUAGE = 'auto'` the player follows the browser language and shows a **DE · EN** switch in the
header (the choice is stored in a cookie). All texts are in [`i18n.php`](i18n.php) – to add a language,
copy a block, translate it and add the code to `SET_LANGUAGES`. Pull requests welcome!

## Updating

**Footer after upgrading from 2.2.2** – An existing empty brand setting still hides the credit. To show the project logo and links to GitHub and the MIT license, use `$BRAND_NAME = 'bastelpingu';` in `config.php` or `SET_BRAND_NAME: "bastelpingu"` in Compose.

**Docker** – Keep the existing Compose file and project name. If pinned, update the image tag first. Run the following commands from the same directory.

```bash
docker compose pull && docker compose up -d
docker compose ps
```

When moving an existing anonymous fallback cache to the new named volume, back up and migrate its contents including `.set-state/` first. Docker does not transfer that data automatically.

**Classic** – Copy the runtime files listed above again, including `player.css` and `fonts/`. Keep `config.php`, `custom/`, `sets/` and `covers/`. The service worker fetches the new UI on the next visit.

## License

[MIT](LICENSE) © 2026 bastelpingu.
The bundled fonts Bebas Neue, Space Mono and [DM Sans](fonts/DM-Sans-OFL.txt) are licensed under the [SIL Open Font License 1.1](fonts/OFL.txt).
