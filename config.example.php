<?php
/**
 * Set Player — your settings.
 *
 * Copy this file to config.php and adjust it. config.php is not tracked by git,
 * so updates never overwrite your settings. Everything you leave out keeps the
 * default from settings.php. With Docker use the SET_* environment variables
 * in docker-compose.yml instead (they win over config.php).
 */

/* Name shown in the header, the app name and the lock-screen controls. */
$DJ_NAME    = 'DJ Name';

/* Footer credit. "bastelpingu" links to the project. Empty string hides the credit. */
$BRAND_NAME = 'bastelpingu';

/* Public HTTPS URL of this folder, with trailing slash. Used for link previews
   (WhatsApp, Telegram, Signal …). Empty = detected from the request. */
$SITE_URL   = '';   // e.g. 'https://sets.example.com/'

/* Interface language: 'auto' (browser language + DE/EN switch in the header), 'de' or 'en'. */
$LANGUAGE         = 'auto';
/* Used with 'auto' when the browser sends no supported language (also for link previews). */
$DEFAULT_LANGUAGE = 'en';

/* Time zone for upload dates. */
$TIMEZONE   = 'UTC';      // e.g. 'Europe/Zurich', 'Europe/Berlin'

/* Fallback share image (1200 × 630) for the homepage and sets without a cover.
   Put your own file e.g. into custom/ (ignored by git) and point to it here. */
$OG_IMAGE   = 'og-set.jpg';  // e.g. 'custom/og.jpg'

/* Automatic capitalization of set titles taken from file names. */
$TITLE_CASE  = true;                        // false = titles exactly like the file name
$TITLE_KEEP  = [];                          // e.g. ['dr.vogel' => 'Dr. Vogel', 'nova'] — fixed spellings
$TITLE_UPPER = ['dj', 'b2b', 'mc', 'vip', 'edm']; // always ALL CAPS
