<?php
/**
 * Set Player — a self-hosted player for DJ sets. See README.md.
 *
 * Put audio files into ./sets/, optionally a cover with the same base name (set.mp3 -> set.jpg).
 * This script serves the player UI and answers ?list=1 with the set list as JSON.
 * Audio files are served directly by the web server, so HTTP Range / seeking just works.
 *
 * Settings: config.php (classic) or SET_* environment variables (Docker), see settings.php.
 * Texts live in i18n.php.
 * Version history: CHANGELOG.md.
 */

/* Settings: defaults, config.php, then SET_* environment variables (Docker). */
require __DIR__ . '/settings.php';
$APP_VERSION = '2.3.7';   // bump together with VERSION in sw.js
require_once __DIR__ . '/set_helpers.php';
require_once __DIR__ . '/i18n.php';

$basePath = rtrim(str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/'))), '/') . '/';
if ($SITE_URL === '') {
    // Detected from the request; set $SITE_URL / SET_SITE_URL for stable link previews (required behind a reverse proxy).
    $host = preg_replace('/[^A-Za-z0-9.\-:\[\]]/', '', (string) ($_SERVER['HTTP_HOST'] ?? 'localhost'));
    $SITE_URL = (set_is_https() ? 'https://' : 'http://') . $host . $basePath;
}
$SITE_URL = rtrim($SITE_URL, '/') . '/';
$OG_IMAGE = ltrim(str_replace('..', '', (string) $OG_IMAGE), '/');
$lang = set_pick_language((string) $LANGUAGE, (string) $DEFAULT_LANGUAGE, $basePath,
    set_is_https() || str_starts_with($SITE_URL, 'https://'));
$T = set_texts($lang);
$t = static fn(string $key, ...$args): string => $args ? vsprintf($T[$key], $args) : $T[$key];

$isList = isset($_GET['list']);
$requestedSet = $_GET['set'] ?? null;
$shareRequest = isset($_GET['share']);
if ($shareRequest) {
    if (!is_string($_GET['share']) || $isList || isset($_GET['set'])
        || !preg_match('/^([a-f0-9]{24})-([a-f0-9]{12})\.jpg$/D', $_GET['share'], $shareParts)) {
        http_response_code(404);
        exit;
    }
    $requestedSet = $shareParts[1];
}
$hasSetLink = array_key_exists('set', $_GET);
$validSetId = is_string($requestedSet) && preg_match('/^[a-f0-9]{24}$/D', $requestedSet);
$selectedSet = null;
$files = [];
$images = [];
if ($isList || $validSetId) {
    $scan = is_dir($SETS_DIR) ? @scandir($SETS_DIR) : false;
    if ($scan === false && $isList) {
        set_json_response(['error' => $t('list_unavailable')], 503);
        exit;
    }
    $files = $scan !== false ? $scan : [];
    foreach ($files as $file) {
        $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
        if (in_array($ext, $IMAGE_EXT, true) && is_file($SETS_DIR . '/' . $file)) {
            $images[pathinfo($file, PATHINFO_FILENAME)][$ext] = $file;
        }
    }
}

/* --------------------- list + server-rendered share metadata --------------------- */
if ($isList || $validSetId) {
    $sets = [];
    $artConfig = ['sets_dir' => $SETS_DIR, 'sets_url' => $SETS_URL,
        'cover_dir' => $COVER_DIR, 'cover_url' => $COVER_URL,
        'image_ext' => $IMAGE_EXT, 'ffmpeg' => set_find_ffmpeg()];
    $ffprobe = set_find_binary('ffprobe');
    $coverDeadline = microtime(true) + ($isList ? 3.0 : 1.6);
    $durationDeadline = microtime(true) + ($isList ? 2.5 : 1.5);
    foreach ($files as $file) {
        $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
        if (!in_array($ext, $AUDIO_EXT, true)) {
            continue;
        }
        $id = substr(hash('sha256', $file), 0, 24);
        if (!$isList && $id !== $requestedSet) {
            continue;
        }
        $full = $SETS_DIR . '/' . $file;
        if (!is_file($full) || !is_readable($full) || ($stat = @stat($full)) === false) {
            continue;
        }
        $art = set_file_cover($file, $stat, $images, $artConfig, $coverDeadline);
        $shareToken = substr(hash('sha256', ($art['cover'] ?? $OG_IMAGE)
            . '|' . $stat['mtime'] . '-' . $stat['size']), 0, 12);
        if ($shareRequest) {
            if ($art['cover'] !== null && $shareToken === $shareParts[2]) {
                set_stream_share_image(__DIR__, $art['cover']);
                exit;
            }
            break;
        }
        $duration = set_duration($full, $file, $stat, $STATE_DIR, $ffprobe, $durationDeadline);
        [$title, $date] = set_title_date(pathinfo($file, PATHINFO_FILENAME));
        $entry = ['id' => $id, 'title' => $title, 'date' => $date,
            'url' => $SETS_URL . '/' . rawurlencode($file),
            'cover' => $art['cover'], 'cover_pending' => $art['cover_pending'],
            'size' => $stat['size'], 'mtime' => $stat['mtime'], 'duration' => $duration,
            'revision' => $stat['mtime'] . '-' . $stat['size'],
            'share_token' => $shareToken];
        if (!$isList) {
            $selectedSet = $entry;
            break;
        }
        $sets[] = $entry;
    }
    if ($isList) {
        $sets = set_upload_dates($sets, $STATE_DIR);
        // Keep set-date ordering; upload history is an independent, permanent field.
        usort($sets, static function (array $a, array $b): int {
            $timeA = $a['date'] !== null ? strtotime($a['date'] . 'T12:00:00+00:00') : $a['mtime'];
            $timeB = $b['date'] !== null ? strtotime($b['date'] . 'T12:00:00+00:00') : $b['mtime'];
            return ($timeB <=> $timeA) ?: ($b['mtime'] <=> $a['mtime']) ?: strcmp($a['id'], $b['id']);
        });
        set_json_response($sets);
        exit;
    }
}
if ($shareRequest) {
    http_response_code(404);
    exit;
}
$siteName = (string) (parse_url($SITE_URL, PHP_URL_HOST) ?: $DJ_NAME);
$metaTitle = $t('meta_title', $DJ_NAME);
$metaDescription = $t('meta_description');
$canonicalUrl = $SITE_URL;
$previewImage = null;
if ($selectedSet !== null) {
    // Read-only for the first import: a single preview never initializes the whole history.
    [$selectedSet] = set_upload_dates([$selectedSet], $STATE_DIR, null, false);
    // The set title stands alone: sets on this page are not necessarily by $DJ_NAME.
    $metaTitle = $selectedSet['title'];
    $facts = [];
    if (($length = set_human_duration($selectedSet['duration'])) !== null) {
        $facts[] = '🎧 ' . $length;
    }
    if ($selectedSet['date'] !== null) {
        $facts[] = $t('fact_set_date', set_format_date((int) strtotime($selectedSet['date'] . 'T12:00:00+00:00'), $lang, 'UTC'));
    }
    if ($selectedSet['uploaded_at'] > 0) {
        $facts[] = $t($selectedSet['upload_source'] === 'first_seen' ? 'fact_online' : 'fact_upload',
            set_format_date($selectedSet['uploaded_at'], $lang, $TIMEZONE));
    }
    $metaDescription = $facts ? implode(' · ', $facts) : $t('fallback_desc');
    $canonicalUrl = rtrim($SITE_URL, '/') . '/?set=' . $selectedSet['id'];
    $dynamicUrl = $SITE_URL . '?share=' . $selectedSet['id'] . '-' . $selectedSet['share_token'] . '.jpg';
    $previewImage = set_preview_image($selectedSet['cover'], __DIR__, $SITE_URL, $COVER_DIR, $COVER_URL,
        $OG_IMAGE, $dynamicUrl);
    header('Cache-Control: no-cache');
} elseif ($hasSetLink) {
    http_response_code(404);
    header('Cache-Control: no-store');
    $metaTitle = $t('notfound_title', $DJ_NAME);
    $metaDescription = $t('notfound_desc');
}

if ($previewImage === null) {
    $previewImage = set_preview_image(null, __DIR__, $SITE_URL, $COVER_DIR, $COVER_URL, $OG_IMAGE);
}
$shareUrl = $selectedSet !== null ? $canonicalUrl . '&pv=' . rawurlencode($APP_VERSION . '-' . $selectedSet['share_token']) : $canonicalUrl;

/* ------------------------------- page ------------------------------ */
$djUpper = function_exists('mb_strtoupper') ? mb_strtoupper($DJ_NAME, 'UTF-8') : strtoupper($DJ_NAME);
// The page depends on the chosen language.
header('Vary: Accept-Language, Cookie');
// Language switch links keep the current set link.
$langLinks = [];
if (!in_array($LANGUAGE, SET_LANGUAGES, true)) {
    foreach (SET_LANGUAGES as $code) {
        $query = array_intersect_key($_GET, ['set' => 1, 't' => 1]);
        $query['lang'] = $code;
        $langLinks[$code] = '?' . http_build_query($query);
    }
}
?>
<!doctype html>
<html lang="<?= set_html($T['html_lang']) ?>" prefix="og: https://ogp.me/ns#">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="theme-color" content="#111214">
<meta name="description" content="<?= set_html($metaDescription) ?>">
<link rel="canonical" href="<?= set_html($canonicalUrl) ?>">
<link rel="manifest" href="manifest.php">
<link rel="icon" type="image/png" href="icon-192.png">
<link rel="apple-touch-icon" href="icon-192.png">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
<title><?= set_html($metaTitle) ?></title>

<!-- Link previews for WhatsApp / Telegram / Signal etc. (Open Graph) -->
<meta property="og:type"         content="website">
<meta property="og:locale"       content="<?= set_html($T['og_locale']) ?>">
<meta property="og:site_name"    content="<?= set_html($siteName) ?>">
<meta property="og:title"        content="<?= set_html($metaTitle) ?>">
<meta property="og:description"  content="<?= set_html($metaDescription) ?>">
<meta property="og:url"          content="<?= set_html($shareUrl) ?>">
<meta property="og:image"        content="<?= set_html($previewImage['url']) ?>">
<meta property="og:image:secure_url" content="<?= set_html($previewImage['url']) ?>">
<meta property="og:image:type"   content="<?= set_html($previewImage['type']) ?>">
<meta property="og:image:width"  content="<?= (int) $previewImage['width'] ?>">
<meta property="og:image:height" content="<?= (int) $previewImage['height'] ?>">
<meta property="og:image:alt"    content="<?= set_html($metaTitle) ?>">
<meta name="twitter:card"        content="summary_large_image">
<meta name="twitter:title"       content="<?= set_html($metaTitle) ?>">
<meta name="twitter:description" content="<?= set_html($metaDescription) ?>">
<meta name="twitter:image"       content="<?= set_html($previewImage['url']) ?>">

<link rel="preload" href="fonts/bebas-neue-400.woff2" as="font" type="font/woff2" crossorigin>
<link rel="preload" href="fonts/space-mono-400.woff2" as="font" type="font/woff2" crossorigin>
<link rel="preload" href="fonts/dm-sans.woff2" as="font" type="font/woff2" crossorigin>
<link rel="stylesheet" href="player.css?v=<?= rawurlencode($APP_VERSION) ?>">
</head>
<body>

<header class="mast wrap">
  <h1 class="logo">
    <svg viewBox="0 0 46 40" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="4" stroke-linecap="round">
      <path d="M3 17v6m6-12v18m6-25v32m6-22v12m6-17v22m6-25v28m6-20v12m5-8v4"/>
    </svg>
    <span><?= set_html($DJ_NAME) ?> <b>Sets</b></span>
  </h1>
<?php if ($langLinks): ?>
  <nav class="lang-switch" aria-label="<?= set_html($t('language')) ?>">
<?php foreach ($langLinks as $code => $href): ?>
    <a href="<?= set_html($href) ?>" hreflang="<?= $code ?>" lang="<?= $code ?>"<?= $code === $lang ? ' aria-current="true"' : '' ?>><?= strtoupper($code) ?></a>
<?php endforeach; ?>
  </nav>
<?php endif; ?>
</header>

<main class="wrap layout">
  <section class="np" id="np" aria-label="<?= set_html($t('np_region')) ?>" hidden>
    <div class="deck" id="deck">
      <div class="vinyl">
        <span class="rotor" id="rotor">
          <span id="picture" role="img" hidden></span>
          <span class="label" aria-hidden="true">
            <svg viewBox="0 0 100 100">
              <defs><path id="labelRing" d="M50,50 m-34,0 a34,34 0 1,1 68,0 a34,34 0 1,1 -68,0"/></defs>
              <text><textPath href="#labelRing" textLength="210" lengthAdjust="spacing"><?= set_html($djUpper) ?> · SETS · <?= set_html($djUpper) ?> · SETS ·</textPath></text>
            </svg>
          </span>
        </span>
        <span class="spindle" aria-hidden="true"></span>
      </div>
      <svg class="arm" viewBox="0 0 440 368" fill="none" aria-hidden="true">
        <defs>
          <linearGradient id="metal" x2="1" y2=".82">
            <stop stop-color="#50535a"/><stop offset=".32" stop-color="#dbdad6"/><stop offset=".62" stop-color="#676970"/><stop offset="1" stop-color="#b9b9b2"/>
          </linearGradient>
          <linearGradient id="armMetal" gradientUnits="userSpaceOnUse" x1="399" x2="407" href="#tube"/>
          <linearGradient id="tube">
            <stop stop-color="#45474c"/><stop offset=".16" stop-color="#96989d"/><stop offset=".31" stop-color="#e2e0d9"/><stop offset=".6" stop-color="#8c8e93"/><stop offset="1" stop-color="#303238"/>
          </linearGradient>
        </defs>
        <circle cx="403" cy="56" r="29" fill="#111214" stroke="#4c4d52"/>
        <circle cx="403" cy="56" r="24" fill="#26272c" stroke="#07080a" stroke-width="3"/>
        <g class="pivot">
          <path d="M403 15V56" stroke="#717279" stroke-width="9"/>
          <rect x="389" y="6" width="28" height="20" rx="3" fill="url(#tube)" stroke="#17181c"/>
          <path d="M390 11h26m-26 9h26" stroke="#26282b" stroke-width="2"/>
          <path d="M403 64V206Q403 217 412 230T411 254" stroke="#121316" stroke-width="11"/>
          <path d="M403 64V206Q403 217 412 230T411 254" stroke="url(#armMetal)" stroke-width="8"/>
          <path d="M401 74V206Q401 217 410 230T409 254" stroke="#e6e6e5" stroke-opacity=".55" stroke-width="1.5"/>
          <rect x="396" y="71" width="14" height="24" rx="2" fill="url(#tube)"/>
          <path d="M396 88h14m-14 4h14" stroke="#25262a" stroke-width="2"/>
          <circle cx="403" cy="56" r="18" fill="url(#metal)" stroke="#16181b"/>
          <circle cx="403" cy="56" r="13" fill="#25262a"/>
          <circle cx="403" cy="56" r="7" fill="url(#metal)"/>
          <path d="M399 56h8" stroke="#17181b" stroke-width="2"/>
          <g transform="rotate(19 411 254)">
            <path d="M411 241v15" stroke="#121318" stroke-width="13"/>
            <rect x="404.5" y="245" width="13" height="7" fill="url(#tube)"/>
            <rect x="402" y="253" width="18" height="29" rx="3" fill="#292b30" stroke="#55575c"/>
            <path d="M419 258h15" stroke="#b3b3b5" stroke-width="3" stroke-linecap="round"/>
            <rect x="404" y="270" width="14" height="13" rx="1" fill="#ff7744"/>
            <path d="M407 259h8m-8 4h8" stroke="#88898d" stroke-width="2"/>
          </g>
        </g>
      </svg>
    </div>
    <div class="np-info">
      <div class="np-text">
        <p class="np-label" id="npLabel"></p>
        <h2 class="np-title" id="npTitle"></h2>
        <p class="np-sub" id="npSub"></p>
      </div>
      <button class="btn play" id="deckPlay" type="button" aria-label="<?= set_html($t('btn_play')) ?>">
        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M7 4v16l13-8z"/></svg>
      </button>
    </div>
  </section>

  <section class="listcol" aria-labelledby="setsHeading">
    <div class="sec">
      <h2 id="setsHeading"><?= set_html($t('all_sets')) ?></h2>
      <span id="count"></span>
      <button type="button" id="searchBtn" class="btn" aria-label="<?= set_html($t('search')) ?>" title="<?= set_html($t('search')) ?>" aria-controls="search" aria-expanded="false" hidden>
        <svg viewBox="0 0 24 24" aria-hidden="true"><g class="magnifier"><circle cx="10.5" cy="10.5" r="7"/><path d="M16 16l5 5"/></g><path class="close" d="M5 5l14 14M5 19 19 5"/></svg>
      </button>
    </div>
    <input type="search" id="search" aria-label="<?= set_html($t('search')) ?>" placeholder="<?= set_html($t('search')) ?>" autocomplete="off" hidden>
    <ul class="list" id="list">
      <li class="loading"><?= set_html($t('loading_sets')) ?></li>
    </ul>
    <p class="empty" id="noResults" role="status" hidden><?= set_html($t('no_results')) ?></p>
  </section>
</main>

<footer class="brand wrap">
<?php if ($BRAND_NAME !== ''): ?>
<?php if (strcasecmp(trim($BRAND_NAME), 'bastelpingu') === 0): ?>
  <a class="signature" href="https://github.com/bastelpingu/set-player" target="_blank" rel="noopener noreferrer"
     aria-label="<?= set_html($t('github')) ?>" title="<?= set_html($t('github')) ?>">
    <span class="disc" aria-hidden="true"></span><?= set_html($BRAND_NAME) ?>
    <span class="github-label">GitHub</span>
    <svg viewBox="0 0 16 16" width="13" height="13" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><path d="M3 13 13 3M4 3h9v9"/></svg>
  </a>
  <a class="license" href="https://github.com/bastelpingu/set-player/blob/main/LICENSE" target="_blank" rel="noopener noreferrer"
     aria-label="<?= set_html($t('license_link')) ?>" title="<?= set_html($t('license_link')) ?>"><?= set_html($t('license')) ?></a>
<?php else: ?>
  <span class="signature"><span class="disc" aria-hidden="true"></span><?= set_html($BRAND_NAME) ?></span>
<?php endif; ?>
<?php endif; ?>
  <span class="url"><?= set_html($siteName) ?></span>
</footer>

<!-- player bar -->
<div class="player" id="player">
  <div class="player-in">
    <div class="nowrow">
      <div class="art" id="nowArt" aria-hidden="true"></div>
      <div class="now">
        <div class="now-title" id="nowTitle">—</div>
        <div class="now-sub" id="nowSubWrap">
          <span id="nowSub"></span>
          <span class="playback-status" id="playbackStatus" role="status" aria-live="polite"></span>
        </div>
      </div>
      <div class="controls">
        <button class="btn desk" id="prev" type="button" aria-label="<?= set_html($t('btn_prev')) ?>">
          <svg viewBox="0 0 24 24"><path d="M6 6h2v12H6zm3.5 6l8.5 6V6z"/></svg>
        </button>
        <button class="btn" id="back" type="button" aria-label="<?= set_html($t('btn_back')) ?>">
          <svg viewBox="0 0 24 24"><path d="M12 4.6A8.4 8.4 0 1 1 3.6 13" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/><path d="M8.2 4.6l4.4-3.1v6.2z"/><text class="skip-num" x="12" y="15.7" text-anchor="middle">15</text></svg>
        </button>
        <button class="btn play" id="play" type="button" aria-label="<?= set_html($t('btn_play')) ?>">
          <svg id="playIcon" viewBox="0 0 24 24"><path d="M8 5v14l11-7z"/></svg>
        </button>
        <button class="btn" id="fwd" type="button" aria-label="<?= set_html($t('btn_fwd')) ?>">
          <svg viewBox="0 0 24 24"><g transform="translate(24 0) scale(-1 1)"><path d="M12 4.6A8.4 8.4 0 1 1 3.6 13" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/><path d="M8.2 4.6l4.4-3.1v6.2z"/></g><text class="skip-num" x="12" y="15.7" text-anchor="middle">30</text></svg>
        </button>
        <button class="btn desk" id="next" type="button" aria-label="<?= set_html($t('btn_next')) ?>">
          <svg viewBox="0 0 24 24"><path d="M16 6h2v12h-2zM6 6l8.5 6L6 18z"/></svg>
        </button>
      </div>
    </div>
    <div class="scrub">
      <span class="time" id="cur">0:00</span>
      <div class="track" id="track" role="slider" aria-label="<?= set_html($t('seek')) ?>" tabindex="0"
           aria-valuemin="0" aria-valuemax="100" aria-valuenow="0">
        <div class="rail" aria-hidden="true"></div>
      </div>
      <span class="time end" id="dur">0:00</span>
      <button class="icon-btn" id="share" type="button" aria-label="<?= set_html($t('share')) ?>" title="<?= set_html($t('share')) ?>">
        <svg viewBox="0 0 24 24"><path d="M16 5l-1.42 1.42-1.59-1.59V16h-1.98V4.83L9.42 6.42 8 5l4-4 4 4zm4 5v11c0 1.1-.9 2-2 2H6c-1.11 0-2-.9-2-2V10c0-1.11.89-2 2-2h3v2H6v11h12V10h-3V8h3c1.1 0 2 .89 2 2z"/></svg>
      </button>
    </div>
    <div class="share-fallback" id="shareFallback" hidden>
      <label for="shareLink"><?= set_html($t('copy_link')) ?></label>
      <input id="shareLink" type="url" readonly>
    </div>
  </div>
</div>

<audio id="audio" preload="metadata"></audio>

<script id="playerConfig" type="application/json"><?= json_encode(['dj' => $DJ_NAME, 'site' => $siteName, 'version' => $APP_VERSION,
    'lang' => $lang, 'locale' => $T['date_locale'], 'timezone' => $TIMEZONE, 't' => $T['js']], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE) ?></script>
<script src="player.js?v=<?= rawurlencode($APP_VERSION) ?>" defer></script>
</body>
</html>
