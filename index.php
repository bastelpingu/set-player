<?php
/**
 * Set Player — a self-hosted player for DJ sets. See README.md.
 *
 * Put audio files into ./sets/, optionally a cover with the same base name (set.mp3 -> set.jpg).
 * This script serves the player UI and answers ?list=1 with the set list as JSON.
 * Audio files are served directly by the web server, so HTTP Range / seeking just works.
 *
 * Settings live in config.php (copy config.example.php). Texts live in i18n.php.
 * Version history: CHANGELOG.md.
 */

/* ----------------------------- defaults ----------------------------- */
/* Do not edit here: put your own values into config.php. */
$DJ_NAME          = 'DJ Name';
$BRAND_NAME       = '';
$SITE_URL         = '';
$LANGUAGE         = 'auto';
$DEFAULT_LANGUAGE = 'en';
$TIMEZONE         = 'UTC';
$OG_IMAGE         = 'og-set.jpg';
$TITLE_CASE       = true;
$TITLE_KEEP       = [];
$TITLE_UPPER      = ['dj', 'b2b', 'mc', 'vip', 'edm'];
$SETS_DIR    = __DIR__ . '/sets';
$SETS_URL    = 'sets';
$AUDIO_EXT   = ['mp3', 'm4a', 'mp4', 'aac', 'ogg', 'opus', 'flac', 'wav'];
$IMAGE_EXT   = ['jpg', 'jpeg', 'png', 'webp'];
$COVER_DIR   = __DIR__ . '/covers';
$COVER_URL   = 'covers';
$STATE_DIR   = $COVER_DIR . '/.set-state';
if (is_file(__DIR__ . '/config.php')) {
    require __DIR__ . '/config.php';
}
$APP_VERSION = '2.1.0';   // bump together with VERSION in sw.js
require_once __DIR__ . '/set_helpers.php';
require_once __DIR__ . '/i18n.php';

$basePath = rtrim(str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/'))), '/') . '/';
if ($SITE_URL === '') {
    // Detected from the request; set $SITE_URL in config.php for stable link previews.
    $host = preg_replace('/[^A-Za-z0-9.\-:\[\]]/', '', (string) ($_SERVER['HTTP_HOST'] ?? 'localhost'));
    $SITE_URL = (set_is_https() ? 'https://' : 'http://') . $host . $basePath;
}
$SITE_URL = rtrim($SITE_URL, '/') . '/';
$OG_IMAGE = ltrim(str_replace('..', '', (string) $OG_IMAGE), '/');
$lang = set_pick_language((string) $LANGUAGE, (string) $DEFAULT_LANGUAGE, $basePath);
$T = set_texts($lang);
$t = static fn(string $key, ...$args): string => $args ? vsprintf($T[$key], $args) : $T[$key];

$isList = isset($_GET['list']);
$requestedSet = array_key_exists('set', $_GET) ? $_GET['set'] : null;
$hasSetLink = array_key_exists('set', $_GET);
$validSetId = is_string($requestedSet) && preg_match('/^[a-f0-9]{24}$/D', $requestedSet);
$selectedSet = null;
$files = [];
$images = [];
if ($isList || ($hasSetLink && $validSetId)) {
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
if ($isList || ($hasSetLink && $validSetId)) {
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
        $duration = set_duration($full, $file, $stat, $STATE_DIR, $ffprobe, $durationDeadline);
        [$title, $date] = set_title_date(pathinfo($file, PATHINFO_FILENAME));
        $entry = ['id' => $id, 'title' => $title, 'date' => $date,
            'url' => $SETS_URL . '/' . rawurlencode($file),
            'cover' => $art['cover'], 'cover_pending' => $art['cover_pending'],
            'size' => $stat['size'], 'mtime' => $stat['mtime'], 'duration' => $duration,
            'revision' => $stat['mtime'] . '-' . $stat['size'],
            'share_token' => substr(hash('sha256', ($art['cover'] ?? $OG_IMAGE)
                . '|' . $stat['mtime'] . '-' . $stat['size']), 0, 12)];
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
    $previewImage = set_preview_image($selectedSet['cover'], __DIR__, $SITE_URL, $COVER_DIR, $COVER_URL, $OG_IMAGE);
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
<meta name="theme-color" content="#0b0910">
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
<style>
  /* Self-hosted fonts (SIL Open Font License, see fonts/OFL.txt): no request to Google, also offline in the app. */
  @font-face { font-family: "Bebas Neue"; font-weight: 400; font-display: swap; src: url("fonts/bebas-neue-400.woff2") format("woff2"); }
  @font-face { font-family: "Space Mono"; font-weight: 400; font-display: swap; src: url("fonts/space-mono-400.woff2") format("woff2"); }
  @font-face { font-family: "Space Mono"; font-weight: 700; font-display: swap; src: url("fonts/space-mono-700.woff2") format("woff2"); }

  :root {
    --bg:     #0b0910;
    --panel:  #16131c;
    --line:   #2a2533;
    --line-2: #1f1a27;
    --ink:    #f3eef7;
    --muted:  #8b8398;
    --muted-2:#807893;  /* 4.7:1 on --bg, readable for small text */
    --hot:    #ff2d6f;  /* tire-smoke magenta */
    --amber:  #ffb23e;  /* sodium-light amber */
    --max:    760px;
    --d: 124px;         /* diameter of the spinning disc */
  }

  * { box-sizing: border-box; }
  html, body { margin: 0; background: var(--bg); }

  body {
    color: var(--ink);
    font-family: "Space Mono", ui-monospace, SFMono-Regular, Menlo, monospace;
    -webkit-font-smoothing: antialiased;
    background:
      radial-gradient(130% 80% at 50% -8%, rgba(255,45,111,.16), rgba(255,178,62,.04) 38%, transparent 62%),
      var(--bg);
    /* room for the fixed player bar; player.js measures the real height */
    padding: 0 0 calc(160px + env(safe-area-inset-bottom)) 0;
  }

  /* film-grain texture overlay */
  body::before {
    content: "";
    position: fixed; inset: 0; z-index: 0; pointer-events: none;
    opacity: .5; mix-blend-mode: overlay;
    background-image: url("data:image/svg+xml;utf8,<svg xmlns='http://www.w3.org/2000/svg' width='120' height='120'><filter id='n'><feTurbulence type='fractalNoise' baseFrequency='0.85' numOctaves='2'/></filter><rect width='120' height='120' filter='url(%23n)' opacity='0.4'/></svg>");
  }

  .wrap { position: relative; z-index: 1; max-width: var(--max); margin: 0 auto; padding: 0 22px; }

  /* ---- masthead ---- */
  header.mast {
    position: relative; z-index: 1;
    padding: 42px 22px 22px;
    max-width: var(--max); margin: 0 auto;
    border-bottom: 1px solid var(--line);
  }
  .live { display: flex; align-items: center; gap: 9px; margin: 0 0 12px; }
  .live .dot {
    width: 7px; height: 7px; border-radius: 50%;
    background: var(--hot); opacity: .45;
  }
  /* the dot only pulses while something is playing */
  body.spinning .live .dot { opacity: 1; box-shadow: 0 0 12px var(--hot); animation: pulseGlow 1.6s ease-in-out infinite; }
  .kicker { margin: 0; font-size: 11px; letter-spacing: .32em; text-transform: uppercase; color: var(--hot); }
  h1.logo {
    font-family: "Bebas Neue", Impact, sans-serif; font-weight: 400;
    font-size: clamp(54px, 14.5vw, 116px); line-height: .82; margin: 0;
    letter-spacing: .012em;
  }
  h1.logo b { color: var(--amber); font-weight: 400; }
  .tag { color: var(--muted); font-size: 12.5px; margin: 14px 0 0; letter-spacing: .04em; max-width: 46ch; line-height: 1.6; }

  /* ---- layout: one column; from 1000 px disc left + list right ---- */
  .layout { display: block; }

  /* ---- now playing: spinning disc. With a cover the whole artwork fills the disc,
     without one it is a classic vinyl record with a label. ---- */
  .np { display: flex; align-items: center; gap: 18px; padding: 22px 0 8px; }
  body:not(.has-set) .np { display: none; }
  .deck { position: relative; flex: none; width: var(--d); height: var(--d); display: grid; place-items: center; }
  .deck .halo {
    position: absolute; inset: -6%; border-radius: 50%;
    background: radial-gradient(closest-side, rgba(255,45,111,.30), rgba(255,178,62,.12) 55%, transparent 72%);
    filter: blur(14px);
  }
  .deck .shadow {
    position: absolute; width: 80%; height: 13%; bottom: -4%; border-radius: 50%;
    background: radial-gradient(closest-side, rgba(255,45,111,.42), transparent 72%);
    filter: blur(8px); opacity: .55;
  }
  body.spinning .deck .shadow { animation: pulseGlow 2.4s ease-in-out infinite; }
  .vinyl {
    position: relative; width: 100%; height: 100%; border-radius: 50%;
    box-shadow: 0 24px 70px rgba(0,0,0,.6), inset 0 0 0 1px rgba(255,255,255,.06);
    background:
      repeating-radial-gradient(circle at 50% 50%, #0c0a10 0 1.4px, #1a1623 1.4px 3px),
      radial-gradient(circle at 38% 32%, rgba(255,255,255,.10), transparent 42%), #0e0b13;
    background-size: cover; background-position: center;
    animation: spin 9s linear infinite; animation-play-state: paused;
  }
  body.spinning .vinyl { animation-play-state: running; }
  .vinyl .ring { position: absolute; inset: 0; border-radius: 50%; box-shadow: inset 0 0 0 6px rgba(0,0,0,.5); }
  .vinyl .label {
    position: absolute; top: 50%; left: 50%; width: 37%; height: 37%;
    transform: translate(-50%,-50%); border-radius: 50%; overflow: hidden;
    background: radial-gradient(circle at 50% 38%, #ffc25e, var(--hot) 78%);
    box-shadow: 0 4px 16px rgba(0,0,0,.45);
  }
  .vinyl .label svg { position: absolute; inset: 0; width: 100%; height: 100%; display: none; }
  .vinyl .label text {
    font-family: "Bebas Neue", Impact, sans-serif; font-size: 13px; letter-spacing: 1.2px; fill: #140d16;
  }
  .vinyl .spindle {
    position: absolute; top: 50%; left: 50%; width: 5%; height: 5%; min-width: 6px; min-height: 6px;
    transform: translate(-50%,-50%); border-radius: 50%; background: var(--bg);
    box-shadow: inset 0 0 0 2px rgba(255,255,255,.2); z-index: 2;
  }
  /* full-cover mode: the artwork (inline background from player.js) replaces the grooves */
  .vinyl.has-cover .ring,
  .vinyl.has-cover .label,
  .vinyl.has-cover .spindle { display: none; }

  .np-text { min-width: 0; flex: 1; }
  .np-label { margin: 0 0 6px; font-size: 10px; letter-spacing: .32em; text-transform: uppercase; color: var(--hot); }
  .np-title {
    font-family: "Bebas Neue", Impact, sans-serif; font-size: 30px; line-height: .95; letter-spacing: .02em;
    display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden;
  }
  .np-sub { margin: 8px 0 0; color: var(--muted); font-size: 11px; letter-spacing: .04em; line-height: 1.5; }

  /* once a set is selected, the header takes less room on phones */
  @media (max-width: 999px) {
    body.has-set header.mast { padding-top: 26px; padding-bottom: 16px; }
    body.has-set h1.logo { font-size: clamp(40px, 11vw, 64px); }
    body.has-set .tag { display: none; }
  }

  /* ---- section divider ---- */
  .sec { display: flex; align-items: center; gap: 12px; padding: 24px 2px 8px; }
  .sec h2 { margin: 0; font-family: "Bebas Neue", Impact, sans-serif; font-size: 18px; letter-spacing: .14em; color: var(--muted); text-transform: uppercase; font-weight: 400; }
  .sec .rule { flex: 1; height: 1px; background: linear-gradient(90deg, var(--line), transparent); }
  .sec .count { font-size: 11px; color: var(--muted); letter-spacing: .1em; }

  /* ---- set list ---- */
  ul.list { list-style: none; margin: 0; padding: 0; }
  ul.list li + li { border-top: 1px solid var(--line-2); }
  .row {
    position: relative; display: flex; align-items: center; gap: 14px;
    width: 100%; text-align: left;
    background: none; border: 0; color: inherit; cursor: pointer;
    padding: 12px 8px 12px 12px;
    font-family: inherit; border-radius: 12px; transition: background .16s;
  }
  @media (hover: hover) {
    .row:hover { background: rgba(255,255,255,.035); }
    .row:hover .title { color: var(--amber); }
  }
  .row[aria-current="true"] { background: linear-gradient(90deg, rgba(255,45,111,.12), rgba(255,45,111,0) 75%); }
  .row .accent {
    position: absolute; left: 0; top: 20%; bottom: 20%; width: 3px; border-radius: 3px;
    background: linear-gradient(var(--hot), var(--amber)); box-shadow: 0 0 12px rgba(255,45,111,.6);
    opacity: 0;
  }
  .row[aria-current="true"] .accent { opacity: 1; }
  .row .num { font-size: 11px; color: var(--muted-2); width: 20px; flex: none; text-align: right; font-variant-numeric: tabular-nums; }
  .row .art {
    position: relative; width: 56px; height: 56px; flex: none; border-radius: 8px;
    box-shadow: 0 6px 16px rgba(0,0,0,.45), inset 0 0 0 1px rgba(255,255,255,.07);
    background:
      repeating-radial-gradient(circle at 50% 50%, #0c0a10 0 1.2px, #1a1623 1.2px 2.6px), #0e0b13;
    background-size: cover; background-position: center;
    display: grid; place-items: center; overflow: hidden;
  }
  .row .art .dot { width: 18px; height: 18px; border-radius: 50%; background: radial-gradient(circle at 50% 38%, #ffc25e, var(--hot) 80%); }
  .row .art.has-cover .dot { display: none; }
  .row .meta { min-width: 0; flex: 1; }
  .row .title {
    display: block; font-family: "Bebas Neue", Impact, sans-serif; font-size: 25px; line-height: 1;
    letter-spacing: .02em; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; transition: color .15s;
  }
  .row .sub {
    display: block; font-size: 11px; color: var(--muted); margin-top: 6px; letter-spacing: .04em;
    white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
  }
  .row[aria-current="true"] .title { color: var(--hot); }
  .row .mini-eq { display: none; gap: 3px; align-items: flex-end; height: 18px; width: 22px; flex: none; }
  .row[aria-current="true"] .mini-eq { display: flex; }

  .empty, .loading { color: var(--muted); font-size: 13px; padding: 40px 4px; }

  /* ---- footer logo ---- */
  footer.brand { position: relative; z-index: 1; display: flex; flex-direction: column; align-items: center; gap: 14px; padding: 64px 0 8px; text-align: center; }
  footer.brand .by { font-size: 10px; letter-spacing: .4em; text-transform: uppercase; color: var(--muted-2); }
  .brand-chip {
    position: relative; display: flex; align-items: center; gap: 14px; padding: 14px 26px;
    border: 1px solid var(--line); border-radius: 999px;
    background: linear-gradient(135deg, rgba(255,45,111,.07), rgba(255,178,62,.05));
    box-shadow: 0 8px 30px rgba(0,0,0,.4);
  }
  .brand-chip .disc {
    position: relative; width: 34px; height: 34px; flex: none; border-radius: 50%;
    background: repeating-radial-gradient(circle at 50% 50%, #0c0a10 0 1px, #1a1623 1px 2.2px), #0e0b13;
    display: grid; place-items: center; box-shadow: inset 0 0 0 1px rgba(255,255,255,.06);
    animation: spin 6s linear infinite;
  }
  .brand-chip .disc .lab { width: 12px; height: 12px; border-radius: 50%; background: radial-gradient(circle at 50% 38%, #ffc25e, var(--hot) 80%); }
  .brand-chip .disc .pin { position: absolute; width: 3px; height: 3px; border-radius: 50%; background: var(--bg); }
  .brand-chip .name {
    font-family: "Bebas Neue", Impact, sans-serif; font-size: 30px; line-height: 1; letter-spacing: .06em;
    text-transform: lowercase;
    background: linear-gradient(90deg, var(--hot), var(--amber));
    -webkit-background-clip: text; background-clip: text; color: transparent;
  }
  footer.brand .url { font-size: 10px; letter-spacing: .18em; color: var(--muted-2); }
  .lang-switch { display: flex; gap: 4px; margin-top: 4px; }
  .lang-switch a {
    font-size: 11px; letter-spacing: .14em; color: var(--muted); text-decoration: none;
    padding: 6px 10px; border: 1px solid transparent; border-radius: 999px;
  }
  .lang-switch a:hover { color: var(--amber); }
  .lang-switch a[aria-current="true"] { color: var(--ink); border-color: var(--line); }

  /* ---- player bar ---- */
  .player {
    position: fixed; left: 0; right: 0; bottom: 0; z-index: 20;
    background: rgba(16,13,22,.88);
    backdrop-filter: blur(18px); -webkit-backdrop-filter: blur(18px);
    border-top: 1px solid var(--line);
    box-shadow: 0 -10px 40px rgba(0,0,0,.5);
    padding: 10px 0 calc(8px + env(safe-area-inset-bottom));
    transform: translateY(120%); transition: transform .28s cubic-bezier(.2,.8,.2,1);
  }
  .player.on { transform: translateY(0); }
  .player-in { max-width: var(--max); margin: 0 auto; padding: 0 18px; }

  /* equalizer signature */
  .eq { display: none; gap: 3px; align-items: flex-end; height: 24px; width: 28px; flex: none; }
  .eq span { flex: 1; height: 100%; border-radius: 2px; background: var(--hot); transform-origin: bottom; transform: scaleY(.25); }
  .eq span:nth-child(2), .eq span:nth-child(4) { background: var(--amber); }
  .mini-eq span { flex: 1; height: 100%; border-radius: 2px; background: var(--hot); transform-origin: bottom; transform: scaleY(.25); }
  .mini-eq span:nth-child(2) { background: var(--amber); }
  .player.playing .eq span,
  .row.is-playing .mini-eq span { animation: eqb .9s ease-in-out infinite; }
  .player.playing .eq span:nth-child(2) { animation-delay: .15s; }
  .player.playing .eq span:nth-child(3) { animation-delay: .30s; }
  .player.playing .eq span:nth-child(4) { animation-delay: .45s; }
  .row.is-playing .mini-eq span:nth-child(2) { animation-delay: .18s; }
  .row.is-playing .mini-eq span:nth-child(3) { animation-delay: .34s; }

  @keyframes eqb { 0%,100% { transform: scaleY(.25); } 50% { transform: scaleY(1); } }
  @keyframes spin { to { transform: rotate(360deg); } }
  @keyframes pulseGlow { 0%,100% { opacity: .55; } 50% { opacity: 1; } }
  @media (prefers-reduced-motion: reduce) {
    .player.playing .eq span, .row.is-playing .mini-eq span { animation: none; transform: scaleY(.6); }
    .vinyl, .brand-chip .disc, body.spinning .live .dot, body.spinning .deck .shadow { animation: none !important; }
  }

  .nowrow { display: flex; align-items: center; gap: 12px; }
  .now { flex: 1; min-width: 0; }
  .now-title {
    font-family: "Bebas Neue", Impact, sans-serif; font-size: 23px; line-height: 1; letter-spacing: .02em;
    white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
  }
  /* sub line: set facts, or the current status message if there is one */
  .now-sub {
    color: var(--muted); font-size: 11px; margin-top: 5px; letter-spacing: .03em; line-height: 1.4;
    white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
  }
  .now-sub.has-status #nowSub { display: none; }
  .playback-status { margin: 0; }
  .now-sub.has-status .playback-status { color: var(--amber); }
  .now-sub.is-error { white-space: normal; }
  .now-sub.is-error .playback-status { color: #ff8dab; }

  .controls { display: flex; align-items: center; gap: 2px; flex: none; }
  .btn {
    background: none; border: 0; color: var(--ink); cursor: pointer; padding: 0;
    width: 44px; height: 44px; border-radius: 50%; display: grid; place-items: center; font-family: inherit;
    -webkit-tap-highlight-color: transparent;
  }
  .btn:hover { color: var(--amber); }
  .btn svg { width: 26px; height: 26px; fill: currentColor; }
  .btn .skip-num { font-family: "Space Mono", monospace; font-weight: 700; font-size: 6.6px; letter-spacing: -.3px; }
  .btn.desk { display: none; }
  .btn.desk svg { width: 20px; height: 20px; }
  .btn.play {
    background: linear-gradient(135deg, var(--hot), #ff5a4a); color: #120f18;
    width: 52px; height: 52px; margin: 0 4px; box-shadow: 0 8px 26px rgba(255,45,111,.45);
  }
  .btn.play:hover { color: #120f18; filter: brightness(1.08); }
  .btn.play svg { width: 24px; height: 24px; }

  /* scrubber: large hit area, thin line */
  .scrub { display: flex; align-items: center; gap: 10px; margin-top: 4px; }
  .time { font-size: 11px; color: var(--muted); width: 50px; flex: none; font-variant-numeric: tabular-nums; }
  .time.end { text-align: right; }
  .track { position: relative; flex: 1; height: 36px; cursor: pointer; touch-action: none; }
  .track .rail, .track .fill { position: absolute; top: 50%; left: 0; height: 4px; transform: translateY(-50%); border-radius: 4px; transition: height .15s; }
  .track .rail { right: 0; background: var(--line); }
  .track .fill { width: 0; background: linear-gradient(90deg, var(--hot), var(--amber)); }
  .track:hover .rail, .track:hover .fill, .track.dragging .rail, .track.dragging .fill { height: 6px; }
  .track .knob {
    position: absolute; top: 50%; left: 0; width: 14px; height: 14px; transform: translate(-50%,-50%);
    background: var(--ink); border-radius: 50%; box-shadow: 0 0 0 4px rgba(255,45,111,.28);
    transition: transform .15s;
  }
  .track.dragging .knob { transform: translate(-50%,-50%) scale(1.25); }
  .icon-btn {
    flex: none; width: 36px; height: 36px; display: grid; place-items: center; padding: 0;
    border: 1px solid var(--line); border-radius: 50%; background: var(--panel);
    color: var(--ink); cursor: pointer;
  }
  .icon-btn svg { width: 17px; height: 17px; fill: currentColor; }
  .icon-btn:hover { color: var(--amber); border-color: var(--amber); }
  .retry-btn {
    border: 1px solid var(--line); border-radius: 6px; background: var(--panel);
    color: var(--ink); padding: 7px 10px; font: inherit; font-size: 11px; cursor: pointer;
  }
  .retry-btn:hover { color: var(--amber); border-color: var(--amber); }
  .share-fallback { margin: 2px 0 6px; font-size: 11px; color: var(--muted); }
  .share-fallback input { display: block; width: 100%; margin-top: 5px; padding: 8px;
    background: var(--bg); color: var(--ink); border: 1px solid var(--line); border-radius: 5px; }
  .share-fallback[hidden] { display: none; }

  @media (min-width: 600px) {
    .eq { display: flex; }
    .btn.desk { display: grid; }
    .player-in { padding: 0 22px; }
    .player { padding-top: 12px; }
    .now-title { font-size: 25px; }
  }
  @media (max-width: 380px) {
    .player-in { padding-left: 12px; padding-right: 12px; }
    .btn { width: 40px; height: 40px; }
    .btn.play { width: 48px; height: 48px; margin: 0 2px; }
    .time { width: 42px; }
    .row { gap: 10px; padding-left: 8px; }
    .row .num { display: none; }
    .row .title { font-size: 22px; }
    :root { --d: 104px; }
  }

  /* ---- desktop: disc left (sticky), list right ---- */
  @media (min-width: 1000px) {
    :root { --max: 1180px; --d: 300px; }
    .layout { display: grid; grid-template-columns: 400px minmax(0, 1fr); gap: 0 56px; align-items: start; }
    .np, body:not(.has-set) .np {
      display: flex; flex-direction: column; align-items: center; text-align: center; gap: 28px;
      position: sticky; top: 0; padding: 44px 0 24px;
    }
    .vinyl .label svg { display: block; }
    .np-text { flex: none; width: 100%; }
    .np-label { font-size: 11px; margin-bottom: 8px; }
    .np-title { font-size: clamp(36px, 3.4vw, 48px); }
    .np-sub { font-size: 12px; }
    .sec { padding-top: 40px; }
  }
  :focus-visible { outline: 2px solid var(--amber); outline-offset: 2px; }
</style>
</head>
<body>

<header class="mast">
  <div class="live">
    <span class="dot" aria-hidden="true"></span>
    <p class="kicker"><?= set_html($t('kicker')) ?></p>
  </div>
  <h1 class="logo"><?= set_html($DJ_NAME) ?> <b>sets</b></h1>
  <p class="tag"><?= set_html($t('tagline')) ?></p>
</header>

<main class="wrap layout">
  <section class="np" id="np" aria-label="<?= set_html($t('np_region')) ?>">
    <div class="deck" aria-hidden="true">
      <div class="shadow"></div>
      <div class="halo"></div>
      <div class="vinyl" id="vinyl">
        <div class="ring"></div>
        <div class="label" id="vinylLabel">
          <svg viewBox="0 0 100 100">
            <defs><path id="labelRing" d="M50,50 m-34,0 a34,34 0 1,1 68,0 a34,34 0 1,1 -68,0"/></defs>
            <text><textPath href="#labelRing" textLength="210" lengthAdjust="spacing"><?= set_html($djUpper) ?> · SETS · <?= set_html($djUpper) ?> · SETS ·</textPath></text>
          </svg>
        </div>
        <div class="spindle"></div>
      </div>
    </div>
    <div class="np-text">
      <p class="np-label" id="npLabel"><?= set_html($t('np_idle_label')) ?></p>
      <div class="np-title" id="npTitle"><?= set_html($t('np_idle_title')) ?></div>
      <p class="np-sub" id="npSub"><?= set_html($t('np_idle_sub')) ?></p>
    </div>
  </section>

  <div class="listcol">
    <div class="sec">
      <h2><?= set_html($t('all_sets')) ?></h2>
      <span class="rule"></span>
      <span class="count" id="count"></span>
    </div>

    <ul class="list" id="list">
      <li class="loading"><?= set_html($t('loading_sets')) ?></li>
    </ul>
  </div>
</main>

<footer class="brand">
<?php if ($BRAND_NAME !== ''): ?>
  <span class="by"><?= set_html($t('crafted_by')) ?></span>
  <div class="brand-chip">
    <span class="disc" aria-hidden="true"><span class="lab"></span><span class="pin"></span></span>
    <span class="name"><?= set_html($BRAND_NAME) ?></span>
  </div>
<?php endif; ?>
  <span class="url"><?= set_html($siteName) ?></span>
<?php if ($langLinks): ?>
  <nav class="lang-switch" aria-label="<?= set_html($t('language')) ?>">
<?php foreach ($langLinks as $code => $href): ?>
    <a href="<?= set_html($href) ?>" hreflang="<?= $code ?>" lang="<?= $code ?>"<?= $code === $lang ? ' aria-current="true"' : '' ?>><?= strtoupper($code) ?></a>
<?php endforeach; ?>
  </nav>
<?php endif; ?>
</footer>

<!-- player bar -->
<div class="player" id="player">
  <div class="player-in">
    <div class="nowrow">
      <div class="eq" aria-hidden="true"><span></span><span></span><span></span><span></span></div>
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
        <div class="rail"></div>
        <div class="fill" id="fill"></div>
        <div class="knob" id="knob"></div>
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
