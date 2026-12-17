<?php
/**
 * Set Player — interface texts (German / English) and language selection.
 *
 * Add a language by copying one block below, translating it and adding its code to
 * SET_LANGUAGES. Keys in 'js' are passed to player.js; {0}, {1} are placeholders there,
 * %s / %d are sprintf placeholders on the PHP side.
 */

const SET_LANGUAGES = ['de', 'en'];

function set_texts(string $lang): array
{
    $texts = [
        'de' => [
            'html_lang'        => 'de',
            'og_locale'        => 'de_CH',
            'date_locale'      => 'de-CH',
            'meta_title'       => '%s — DJ Sets',
            'meta_description' => 'Live-Mixe & Aufnahmen, direkt im Browser streamen.',
            'fact_set_date'    => 'Set vom %s',
            'fact_online'      => 'Online seit %s',
            'fact_upload'      => 'Upload ca. %s',
            'fallback_desc'    => 'DJ-Set',
            'notfound_title'   => 'Set nicht gefunden — %s',
            'notfound_desc'    => 'Dieses Set ist nicht mehr verfügbar. Weitere Sets findest du auf der Startseite.',
            'list_unavailable' => 'Die Set-Liste ist momentan nicht verfügbar.',
            'all_sets'         => 'Alle Sets',
            'loading_sets'     => 'Sets werden geladen…',
            'np_region'        => 'Aktuelles Set',
            'search'           => 'Sets durchsuchen',
            'no_results'       => 'Keine passenden Sets gefunden.',
            'github'           => 'Bastelpingu – Set Player auf GitHub (neuer Tab)',
            'license'          => 'MIT-Lizenz',
            'license_link'     => 'MIT-Lizenz auf GitHub lesen (neuer Tab)',
            'btn_prev'         => 'Vorheriges Set',
            'btn_back'         => '15 Sekunden zurück',
            'btn_play'         => 'Abspielen',
            'btn_fwd'          => '30 Sekunden vor',
            'btn_next'         => 'Nächstes Set',
            'seek'             => 'Position im Set',
            'share'            => 'Set teilen',
            'copy_link'        => 'Link zum Kopieren',
            'language'         => 'Sprache',
            'manifest_desc'    => 'DJ-Sets von %s',
            'js' => [
                'open_search'    => 'Sets durchsuchen',
                'close_search'   => 'Suche schliessen',
                'count'          => '{0} Sets',
                'count_one'      => '1 Set',
                'empty'          => 'Hier gibt es bald neue Sets.',
                'retry'          => 'Erneut versuchen',
                'offline'        => 'Du bist offline. Zum Laden und Hören der Sets brauchst du eine Verbindung.',
                'load_failed'    => 'Die Sets konnten nicht geladen werden. Prüfe deine Verbindung und versuche es nochmals.',
                'upload_unknown' => 'Upload-Datum unbekannt',
                'online_since'   => 'Online seit {0}',
                'upload_approx'  => 'Upload ca. {0}',
                'np_latest'      => 'Neuestes Set',
                'np_playing'     => 'Läuft jetzt',
                'np_loading'     => 'lädt…',
                'np_paused'      => 'pausiert',
                'np_ready'       => 'bereit',
                'loading'        => 'Wird geladen…',
                'resume_at'      => 'Weiterhören ab {0}',
                'tap_play'       => 'Zum Abspielen bitte auf Play tippen.',
                'play_failed'    => 'Wiedergabe fehlgeschlagen. Bitte nochmals auf Play tippen.',
                'interrupted'    => 'Unterbrochen · Play spielt weiter ab {0}',
                'buffering'      => 'Puffert…',
                'err_network'    => 'Verbindung unterbrochen. Bitte nochmals auf Play tippen.',
                'err_decode'     => 'Diese Audiodatei konnte nicht gelesen werden.',
                'err_source'     => 'Datei nicht erreichbar oder Audioformat nicht unterstützt.',
                'notfound_title' => 'Set nicht gefunden',
                'notfound'       => 'Dieses geteilte Set ist nicht mehr verfügbar.',
                'copy_manual'    => 'Link markieren und kopieren.',
                'copied'         => 'Set-Link kopiert.',
                'output_changed' => 'Audioausgabe gewechselt…',
                'play'           => 'Abspielen',
                'pause'          => 'Pause',
                'position'       => '{0} von {1}',
            ],
        ],
        'en' => [
            'html_lang'        => 'en',
            'og_locale'        => 'en_US',
            'date_locale'      => 'en-GB',
            'meta_title'       => '%s — DJ Sets',
            'meta_description' => 'Live mixes & recordings, streamed right in your browser.',
            'fact_set_date'    => 'Set from %s',
            'fact_online'      => 'Online since %s',
            'fact_upload'      => 'Uploaded approx. %s',
            'fallback_desc'    => 'DJ set',
            'notfound_title'   => 'Set not found — %s',
            'notfound_desc'    => 'This set is no longer available. You can find more sets on the homepage.',
            'list_unavailable' => 'The set list is currently unavailable.',
            'all_sets'         => 'All sets',
            'loading_sets'     => 'Loading sets…',
            'np_region'        => 'Current set',
            'search'           => 'Search sets',
            'no_results'       => 'No matching sets.',
            'github'           => 'Bastelpingu – Set Player on GitHub (new tab)',
            'license'          => 'MIT License',
            'license_link'     => 'Read the MIT License on GitHub (new tab)',
            'btn_prev'         => 'Previous set',
            'btn_back'         => 'Back 15 seconds',
            'btn_play'         => 'Play',
            'btn_fwd'          => 'Forward 30 seconds',
            'btn_next'         => 'Next set',
            'seek'             => 'Position in set',
            'share'            => 'Share set',
            'copy_link'        => 'Link to copy',
            'language'         => 'Language',
            'manifest_desc'    => 'DJ sets by %s',
            'js' => [
                'open_search'    => 'Search sets',
                'close_search'   => 'Close search',
                'count'          => '{0} sets',
                'count_one'      => '1 set',
                'empty'          => 'New sets coming soon.',
                'retry'          => 'Try again',
                'offline'        => 'You are offline. Loading and playing sets needs a connection.',
                'load_failed'    => 'The sets could not be loaded. Check your connection and try again.',
                'upload_unknown' => 'Upload date unknown',
                'online_since'   => 'Online since {0}',
                'upload_approx'  => 'Uploaded approx. {0}',
                'np_latest'      => 'Latest set',
                'np_playing'     => 'Now playing',
                'np_loading'     => 'loading…',
                'np_paused'      => 'paused',
                'np_ready'       => 'ready',
                'loading'        => 'Loading…',
                'resume_at'      => 'Resume at {0}',
                'tap_play'       => 'Tap play to start.',
                'play_failed'    => 'Playback failed. Please tap play again.',
                'interrupted'    => 'Interrupted · play resumes at {0}',
                'buffering'      => 'Buffering…',
                'err_network'    => 'Connection lost. Please tap play again.',
                'err_decode'     => 'This audio file could not be read.',
                'err_source'     => 'File not reachable or audio format not supported.',
                'notfound_title' => 'Set not found',
                'notfound'       => 'This shared set is no longer available.',
                'copy_manual'    => 'Select the link and copy it.',
                'copied'         => 'Set link copied.',
                'output_changed' => 'Audio output changed…',
                'play'           => 'Play',
                'pause'          => 'Pause',
                'position'       => '{0} of {1}',
            ],
        ],
    ];
    return $texts[$lang] ?? $texts['en'];
}

/**
 * Picks the interface language: a fixed $setting wins; with 'auto' a ?lang= switch
 * (remembered in a cookie), then the cookie, then the browser's Accept-Language,
 * then $default (also used by link-preview crawlers that send no language).
 */
function set_pick_language(string $setting, string $default, string $cookiePath, ?bool $secure = null): string
{
    if (in_array($setting, SET_LANGUAGES, true)) {
        return $setting;
    }
    $default = in_array($default, SET_LANGUAGES, true) ? $default : 'en';
    $requested = $_GET['lang'] ?? null;
    if (is_string($requested) && in_array($requested, SET_LANGUAGES, true)) {
        if (!headers_sent()) {
            setcookie('set_lang', $requested, ['expires' => time() + 31536000, 'path' => $cookiePath,
                'secure' => $secure ?? set_is_https(), 'httponly' => true, 'samesite' => 'Lax']);
        }
        return $requested;
    }
    $cookie = $_COOKIE['set_lang'] ?? null;
    if (is_string($cookie) && in_array($cookie, SET_LANGUAGES, true)) {
        return $cookie;
    }
    $header = (string) ($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? '');
    $candidates = [];
    foreach (explode(',', $header) as $i => $part) {
        if (!preg_match('/^\s*([a-zA-Z]{1,8})(?:-[a-zA-Z0-9]{1,8})*\s*(?:;\s*q\s*=\s*([01](?:\.\d{0,3})?))?\s*$/', $part, $m)) {
            continue;
        }
        $q = isset($m[2]) && $m[2] !== '' ? (float) $m[2] : 1.0;
        if ($q > 0) {
            $candidates[] = [strtolower($m[1]), $q, $i];
        }
    }
    usort($candidates, static fn(array $a, array $b): int => ($b[1] <=> $a[1]) ?: ($a[2] <=> $b[2]));
    foreach ($candidates as [$code]) {
        if (in_array($code, SET_LANGUAGES, true)) {
            return $code;
        }
    }
    return $default;
}

function set_is_https(): bool
{
    return (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off')
        || (int) ($_SERVER['SERVER_PORT'] ?? 0) === 443;
}

/** Date for display: 05.12.2026 (de) or 5 Dec 2026 (en). */
function set_format_date(int $timestamp, string $lang, string $timezone): string
{
    try {
        $zone = new DateTimeZone($timezone);
    } catch (Throwable $e) {
        $zone = new DateTimeZone('UTC');
    }
    $date = (new DateTimeImmutable('@' . $timestamp))->setTimezone($zone);
    return $date->format($lang === 'de' ? 'd.m.Y' : 'j M Y');
}
