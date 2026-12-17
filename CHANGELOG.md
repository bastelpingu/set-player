# Changelog

## 2.3.7 — 2026-12-17

### Player

- Added a responsive turntable with full-disc artwork, a moving tonearm and a fallback record. The player respects reduced motion settings.
- Keep the orange progress bar visible while playing, paused and seeking. Clear the buffering message when playback advances after seeking in WebKit.
- Preview the latest set without loading audio. Shared links and listening history take priority.
- Search by title or date, switch languages in the header and open GitHub or the MIT license from the footer. DM Sans is served locally.

### Sharing and hosting

- Generate compact share JPEGs without replacing the original artwork. When the cover cache is read-only, serve a temporary JPEG with GD or FFmpeg. Use the site preview if an oversized cover cannot be converted.
- Keep preview generation independent of embedded cover extraction.
- Preserve ownership of mounted directories. The Compose example names the fallback volume so covers and history survive container replacement.
- Check playback ranges, embedded artwork, Open Graph images and cover storage before publishing the Docker image.
- Updated the English and German installation guides and desktop and mobile screenshots.

## 2.2.2 — 2026-12-08
- Docker: when Apache cannot write to a mounted covers directory (e.g. a NAS share), generated covers,
  upload history and the length cache use a local Docker volume automatically. Apache always runs
  as www-data. Existing NAS mounts work with the updated image; a readable upload history is copied over.

## 2.2.1 — 2026-12-07
- Embedded covers on slow hosts (Raspberry Pi, NAS, network shares, a freshly started container):
  a timeout of FFmpeg is no longer cached as "no artwork" for 24 h. The next poll retries with more
  time; after four timeouts it pauses for one hour.
- A clear log message when the covers folder is not writable (embedded covers were skipped silently).

## 2.2.0 — 2026-12-07
- Docker: image with PHP, Apache, FFmpeg and GD (`ghcr.io/bastelpingu/set-player`, amd64 + arm64),
  `docker-compose.yml`, built by GitHub Actions for every version tag.
- All settings can also come from `SET_*` environment variables (they win over `config.php`).
- Settings are loaded in one place (`settings.php`); the language cookie is marked secure behind an HTTPS proxy.

## 2.1.0 — 2026-12-05
- German and English interface: browser language, DE · EN switch in the footer, or fixed in the config.
- Settings moved to `config.php` (not tracked by git); `config.example.php` documents them.
- Web app manifest is generated (`manifest.php`) and carries the configured name.
- Share image, time zone and site URL are configurable; no hard-coded host names left.
- Footer brand chip is optional.

## 2.0.1 — 2026-12-05
- The spinning full-cover disc is back (without a cover: classic vinyl with a label).

## 2.0.0 — 2026-12-05
- Compact "now playing" row on phones; the header shrinks once a set is selected.
- Two columns from 1000 px: sticky disc on the left, list on the right.
- Player bar: −15 s / +30 s buttons, status in the sub line, share as an icon; lower bar overall.
- Larger hit area for the progress bar; one-line list entries.
- Self-hosted fonts, better contrast for small text.

## 1.9.1 — 2026-11-07
- An output rebuild also cancels a pending device-change rebuild (no double reload).

## 1.9 / 1.8 / 1.7 — 2026-11-07
- Audio output recovery after phone calls and Bluetooth switches (car ↔ phone), with
  "pause wins" semantics and buffer kept on a normal pause/play.
- MP3 length without Xing/VBRI header: frames are counted (VBR-correct) within a time budget.

## 1.6 — 2026-11-06
- Automatic title case for set names (configurable).

## 1.5 / 1.4 — 2026-11-05
- Link previews list facts only (length, set date, upload date); length shown in list and player.
- MP3 length read in PHP, other formats via `ffprobe`.

## 1.3 / 1.2 — 2026-11-05
- Compact JPEG share images; per-set link previews rendered by the server.
- Permanent upload history ("online since").

## 1.1 — 2026-11-05
- Guarded playback, resume position, set links, PWA, cached embedded artwork.
