<?php
/** Set Player 1.9 — metadata, durations, compact share images and upload history. */
declare(strict_types=1);

function set_json_response($data, int $status = 200): void
{
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    try {
        $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
            | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR);
    } catch (JsonException $e) {
        $status = 500;
        $json = '{"error":"Die Set-Liste konnte nicht erstellt werden."}';
        error_log('Set Player: JSON encoding failed: ' . $e->getMessage());
    }
    http_response_code($status);
    echo $json;
}

function set_title_date(string $base): array
{
    $date = null;
    $title = $base;
    $match = [];
    if (preg_match('/^(\d{4}-\d{2}-\d{2})[ _-]+(.+)$/s', $base, $match)) {
        $candidate = $match[1];
        $candidateTitle = $match[2];
    } elseif (preg_match('/^(.+?)[ _-]+(\d{4}-\d{2}-\d{2})$/s', $base, $match)) {
        $candidate = $match[2];
        $candidateTitle = $match[1];
    } else {
        $candidate = '';
        $candidateTitle = $base;
    }
    if ($candidate !== '') {
        [$year, $month, $day] = array_map('intval', explode('-', $candidate));
        if (checkdate($month, $day, $year)) {
            $date = $candidate;
            $title = $candidateTitle;
        }
    }
    // "Artist - Title" keeps a visible separator; other dashes/underscores become spaces.
    $title = str_replace(' - ', ' – ', $title);
    $title = trim((string) preg_replace('/\s+/u', ' ', str_replace(['_', '-'], ' ', $title)));
    $title = set_pretty_title($title);
    return [$title !== '' ? $title : $base, $date];
}

/**
 * Automatic title case for names taken from file names, e.g.
 * "dr.vogel just for fun2.0" -> "Dr. Vogel Just for Fun 2.0" (via $TITLE_KEEP).
 * Words with a capital letter already typed in the file name stay exactly as they are.
 */
function set_pretty_title(string $title): string
{
    global $TITLE_CASE, $TITLE_KEEP, $TITLE_UPPER, $TITLE_SMALL;
    if (($TITLE_CASE ?? true) === false || $title === '') {
        return $title;
    }
    $lower = static fn(string $v): string => function_exists('mb_strtolower') ? mb_strtolower($v, 'UTF-8') : strtolower($v);
    $upper = static fn(string $v): string => function_exists('mb_strtoupper') ? mb_strtoupper($v, 'UTF-8') : strtoupper($v);
    $keep = [];
    // List entries keep their spelling ('nova'); 'dr.vogel' => 'Dr. Vogel' maps a file-name word to a display form.
    foreach ((array) ($TITLE_KEEP ?? []) as $key => $word) {
        $keep[$lower(is_string($key) ? $key : (string) $word)] = (string) $word;
    }
    $upperWords = array_map($lower, (array) ($TITLE_UPPER ?? ['dj', 'b2b', 'mc', 'vip', 'edm']));
    $smallWords = array_map($lower, (array) ($TITLE_SMALL ?? ['a', 'an', 'the', 'and', 'or',
        'for', 'of', 'in', 'on', 'at', 'to', 'by', 'vs', 'feat', 'ft', 'und', 'im', 'am', 'vom',
        'von', 'zum', 'zur', 'mit', 'aus', 'auf', 'der', 'die', 'das', 'dem', 'den']));
    $words = explode(' ', $title);
    $lastIndex = count($words) - 1;
    foreach ($words as $i => $word) {
        $plain = $lower(trim($word, '()[]{}.,!?:;"\''));
        // Manually capitalized words (DJ, McFly, Nova) always win.
        if ($word !== $lower($word)) {
            continue;
        }
        if (isset($keep[$plain])) {
            $words[$i] = str_ireplace($plain, $keep[$plain], $word);
            continue;
        }
        // Dotted names like dr.vogel stay as typed.
        if (preg_match('/\p{L}\.\p{L}/u', $word)) {
            continue;
        }
        if (in_array($plain, $upperWords, true)) {
            $words[$i] = $upper($word);
            continue;
        }
        // Small words stay lowercase, except first/last word and right after "–" or ":".
        if ($i > 0 && $i < $lastIndex && in_array($plain, $smallWords, true)
            && !preg_match('/[–—:]$/u', $words[$i - 1])) {
            continue;
        }
        // "fun2.0" -> "fun 2.0", "vol2" -> "vol 2" (needs 3+ letters, so "b2b" or "mp3" stay).
        $word = (string) preg_replace('/^(\p{Ll}{3,})(\d+(?:\.\d+)*)$/u', '$1 $2', $word);
        $words[$i] = (string) preg_replace_callback('/\p{Ll}/u',
            static fn(array $m): string => $upper($m[0]), $word, 1);
    }
    return implode(' ', $words);
}

function set_html(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function set_file_cover(string $filename, array $stat, array $images, array $config,
    float $deadline): array
{
    $base = pathinfo($filename, PATHINFO_FILENAME);
    foreach ($config['image_ext'] as $extension) {
        if (!isset($images[$base][$extension])) {
            continue;
        }
        $imageFile = $images[$base][$extension];
        $imageStat = @stat($config['sets_dir'] . '/' . $imageFile);
        if ($imageStat !== false && $imageStat['size'] > 0) {
            return ['cover' => $config['sets_url'] . '/' . rawurlencode($imageFile)
                . '?v=' . $imageStat['mtime'] . '-' . $imageStat['size'], 'cover_pending' => false];
        }
    }
    return set_cached_cover($config['sets_dir'] . '/' . $filename, $filename, $stat,
        $config['cover_dir'], $config['cover_url'], $config['ffmpeg'], $deadline);
}

/** Fallbacks for old files are explicitly estimates, never filesystem ctime as an upload date. */
function set_upload_dates(array $sets, string $directory, ?int $now = null,
    bool $allowInitialImport = true): array
{
    $now = $now ?? time();
    $path = $directory . '/uploads.json';
    // A single shared-set preview must never perform the one-time import of all sets.
    if (!$allowInitialImport && !is_file($path)) {
        foreach ($sets as &$set) {
            $set['uploaded_at'] = max(0, (int) $set['mtime']);
            $set['upload_source'] = 'file_mtime';
        }
        unset($set);
        return $sets;
    }
    $lock = false;
    $temporary = false;
    $history = null;
    $canWrite = false;
    $stored = false;
    $newEntries = [];
    foreach ($sets as &$set) {
        $set['uploaded_at'] = max(0, (int) $set['mtime']);
        $set['upload_source'] = 'file_mtime';
    }
    unset($set);
    if (!is_dir($directory) && !@mkdir($directory, 0755, true) && !is_dir($directory)) {
        return $sets;
    }
    try {
        $lock = @fopen($directory . '/uploads.lock', 'c');
        $canWrite = $lock !== false && flock($lock, LOCK_EX | LOCK_NB);
        if (is_file($path)) {
            $json = @file_get_contents($path);
            $history = $json !== false ? json_decode($json, true) : null;
            // Do not replace a damaged history with made-up dates.
            if (!is_array($history) || ($history['version'] ?? null) !== 1
                || !isset($history['sets']) || !is_array($history['sets'])) {
                return $sets;
            }
        } elseif (!$canWrite) {
            return $sets;
        }
        $initialImport = $history === null;
        if ($initialImport) {
            $history = ['version' => 1, 'initialized_at' => $now, 'sets' => []];
        }
        $dirty = $initialImport;
        foreach ($sets as &$set) {
            $id = $set['id'];
            $record = $history['sets'][$id] ?? null;
            if (is_array($record) && isset($record['uploaded_at'], $record['source'])
                && is_int($record['uploaded_at']) && $record['uploaded_at'] > 0
                && in_array($record['source'], ['first_seen', 'file_mtime'], true)) {
                $set['uploaded_at'] = $record['uploaded_at'];
                $set['upload_source'] = $record['source'];
                continue;
            }
            if (!$canWrite || array_key_exists($id, $history['sets'])) {
                // An existing but malformed record is not a newly uploaded set.
                continue;
            }
            $record = ['uploaded_at' => $initialImport ? max(0, (int) $set['mtime']) : $now,
                'source' => $initialImport ? 'file_mtime' : 'first_seen'];
            $history['sets'][$id] = $record;
            $newEntries[$id] = $record;
            $dirty = true;
        }
        unset($set);
        if ($canWrite && $dirty) {
            $temporary = @tempnam($directory, '.uploads-');
            $json = json_encode($history, JSON_UNESCAPED_SLASHES);
            if ($temporary !== false && $json !== false
                && @file_put_contents($temporary, $json) === strlen($json)) {
                @chmod($temporary, 0600);
                $stored = @rename($temporary, $path);
            }
        }
        // Only advertise newly captured timestamps after their durable write succeeds.
        if ($stored) {
            foreach ($sets as &$set) {
                if (isset($newEntries[$set['id']])) {
                    $set['uploaded_at'] = $newEntries[$set['id']]['uploaded_at'];
                    $set['upload_source'] = $newEntries[$set['id']]['source'];
                }
            }
            unset($set);
        }
        return $sets;
    } finally {
        if ($temporary !== false && is_file($temporary)) {
            @unlink($temporary);
        }
        if ($lock !== false) {
            if ($canWrite) {
                flock($lock, LOCK_UN);
            }
            fclose($lock);
        }
    }
}

function set_share_jpeg_valid(string $path): bool
{
    clearstatcache(true, $path);
    $size = @filesize($path);
    if ($size === false || $size < 4 || $size > 180000
        || @file_get_contents($path, false, null, -2, 2) !== "\xff\xd9") {
        return false;
    }
    $image = @getimagesize($path);
    return $image !== false && $image[2] === IMAGETYPE_JPEG
        && $image[0] >= 300 && $image[1] >= 200 && max($image[0], $image[1]) <= 640;
}

function set_share_jpeg_gd(string $source, string $target, array $info): bool
{
    if (!function_exists('imagecreatefromstring') || !function_exists('imagecreatetruecolor')
        || !function_exists('imagejpeg') || $info[0] * $info[1] > 12000000
        || @filesize($source) > 20000000) {
        return false;
    }
    $input = false;
    $canvas = false;
    try {
        $bytes = @file_get_contents($source);
        if ($bytes === false || ($input = @imagecreatefromstring($bytes)) === false) {
            return false;
        }
        $canvas = imagecreatetruecolor(640, 640);
        imagefill($canvas, 0, 0, imagecolorallocate($canvas, 11, 9, 16));
        $ratio = min(640 / $info[0], 640 / $info[1]);
        $width = max(1, (int) round($info[0] * $ratio));
        $height = max(1, (int) round($info[1] * $ratio));
        imagecopyresampled($canvas, $input, intdiv(640 - $width, 2), intdiv(640 - $height, 2),
            0, 0, $width, $height, $info[0], $info[1]);
        foreach ([85, 75, 60] as $quality) {
            if (@imagejpeg($canvas, $target, $quality) && set_share_jpeg_valid($target)) {
                return true;
            }
        }
    } catch (Throwable $e) {
        return false;
    } finally {
        if ($input !== false) {
            imagedestroy($input);
        }
        if ($canvas !== false) {
            imagedestroy($canvas);
        }
    }
    return false;
}

function set_render_share_jpeg(string $source, string $target, array $info, float $deadline): bool
{
    if (set_share_jpeg_valid($source) && @copy($source, $target) && set_share_jpeg_valid($target)) {
        return true;
    }
    if (set_share_jpeg_gd($source, $target, $info)) {
        return true;
    }
    $binary = set_find_ffmpeg();
    if ($binary === null) {
        return false;
    }
    foreach ([5, 10, 15] as $quality) {
        $remaining = $deadline - microtime(true);
        if ($remaining < 0.15) {
            break;
        }
        if (set_extract_cover($binary, $source, $target, min(1.2, $remaining - 0.05), $quality, true)
            && set_share_jpeg_valid($target)) {
            return true;
        }
    }
    return false;
}

// Read-only deployments can still serve a JPEG for a known set. The source is
// resolved by the same server-side folder scan as the player, never from a URL path.
function set_stream_share_image(string $root, string $cover): void
{
    $source = $root . '/' . rawurldecode((string) parse_url($cover, PHP_URL_PATH));
    $info = @getimagesize($source);
    $tmp = $info ? @tempnam(sys_get_temp_dir(), 'set-preview-') : false;
    $bytes = false;
    if ($tmp !== false) {
        try {
            if (set_render_share_jpeg($source, $tmp, $info, microtime(true) + 2.5)) {
                $bytes = @file_get_contents($tmp);
            }
        } finally {
            @unlink($tmp);
        }
    }
    if (!$bytes) {
        error_log('Set Player: cannot render preview. Check PHP GD or FFmpeg and the PHP temp directory.');
        header('Cache-Control: no-store');
        $bytes = @file_get_contents($root . '/og-set.jpg');
    } else {
        header('Cache-Control: public, max-age=86400');
    }
    if (!$bytes) {
        http_response_code(404);
        return;
    }
    header('Content-Type: image/jpeg');
    header('X-Content-Type-Options: nosniff');
    header('Content-Length: ' . strlen($bytes));
    echo $bytes;
}

function set_share_jpeg(string $source, string $relative, array $info,
    string $directory, string $url): ?array
{
    $stat = @stat($source);
    if ($stat === false) {
        return null;
    }
    $key = 'share-' . substr(hash('sha256', 'share-v1|' . $relative . '|'
        . $stat['mtime'] . '|' . $stat['size']), 0, 40) . '.jpg';
    $path = $directory . '/' . $key;
    $result = static function () use ($path, $url, $key): array {
        $dimensions = getimagesize($path);
        return ['url' => rtrim($url, '/') . '/' . $key, 'type' => 'image/jpeg',
            'width' => $dimensions[0], 'height' => $dimensions[1]];
    };
    if (set_share_jpeg_valid($path)) {
        return $result();
    }
    if ((!is_dir($directory) && !@mkdir($directory, 0775, true) && !is_dir($directory))
        || !is_writable($directory)) {
        return null;
    }
    // An embedded cover extraction must not block unrelated link previews.
    $lock = @fopen($directory . '/.share.lock', 'c');
    if ($lock === false) {
        return null;
    }
    $deadline = microtime(true) + 2.5;
    $locked = false;
    $temporary = false;
    try {
        // Briefly wait for another decoder, bounded by the same overall deadline.
        do {
            $locked = flock($lock, LOCK_EX | LOCK_NB);
            if ($locked) {
                break;
            }
            usleep(20000);
        } while (microtime(true) < $deadline - 0.15);
        if (!$locked) {
            return null;
        }
        if (set_share_jpeg_valid($path)) {
            return $result();
        }
        $temporary = @tempnam($directory, '.share-');
        if ($temporary === false) {
            return null;
        }
        if (set_render_share_jpeg($source, $temporary, $info, $deadline)) {
            @chmod($temporary, 0644);
            if (@rename($temporary, $path)) {
                return $result();
            }
        }
        return null;
    } finally {
        if ($temporary !== false && is_file($temporary)) {
            @unlink($temporary);
        }
        if ($locked) {
            flock($lock, LOCK_UN);
        }
        fclose($lock);
    }
}

function set_preview_image(?string $cover, string $root, string $siteUrl,
    ?string $directory = null, string $url = 'covers', string $fallbackFile = 'og-set.jpg',
    ?string $dynamicUrl = null): array
{
    $base = rtrim($siteUrl, '/') . '/';
    $default = ['url' => $base . 'og-set.jpg', 'type' => 'image/jpeg', 'width' => 1200, 'height' => 630];
    $relative = $cover !== null ? rawurldecode((string) parse_url($cover, PHP_URL_PATH)) : $fallbackFile;
    $source = $root . '/' . $relative;
    $info = @getimagesize($source);
    if ($info && isset($info['mime'])) {
        $optimized = set_share_jpeg($source, $relative, $info, $directory ?? $root . '/covers',
            $base . trim($url, '/'));
        if ($optimized !== null) {
            return $optimized;
        }
        // Never send a large original as the last resort. WhatsApp limits images to 600 KB.
        $size = @filesize($source);
        if ($size && $size < 600000 && $info[0] >= 300 && $info[0] <= 4 * $info[1]
            && in_array($info['mime'], ['image/jpeg', 'image/png'], true)) {
            $path = $cover ?? implode('/', array_map('rawurlencode', explode('/', $relative)));
            return ['url' => $base . $path, 'type' => $info['mime'], 'width' => $info[0], 'height' => $info[1]];
        }
        if ($cover !== null && $dynamicUrl !== null
            && ((function_exists('imagecreatefromstring') && function_exists('imagejpeg')) || set_find_ffmpeg())) {
            error_log('Set Player: share cache unavailable. Serving a temporary JPEG. Check covers permissions and .share.lock.');
            return ['url' => $dynamicUrl, 'type' => 'image/jpeg', 'width' => 640, 'height' => 640];
        }
    }
    if ($cover !== null) {
        return set_preview_image(null, $root, $siteUrl, $directory, $url, $fallbackFile);
    }
    return $default;
}

function set_find_ffmpeg(): ?string
{
    return set_find_binary('ffmpeg');
}

function set_find_binary(string $name): ?string
{
    // No shell is needed, and hosts with disabled process functions still work.
    if (!function_exists('proc_open') || !function_exists('proc_get_status')
        || !function_exists('proc_terminate') || !function_exists('proc_close')) {
        return null;
    }
    $directories = array_unique(array_merge(['/usr/bin', '/usr/local/bin'],
        explode(PATH_SEPARATOR, (string) getenv('PATH'))));
    foreach ($directories as $directory) {
        if ($directory === '' || $directory[0] !== DIRECTORY_SEPARATOR) {
            continue;
        }
        $path = rtrim($directory, DIRECTORY_SEPARATOR) . '/' . $name;
        if (is_file($path) && is_executable($path)) {
            return $path;
        }
    }
    return null;
}

function set_extract_cover(string $binary, string $source, string $target, float $seconds,
    int $quality = 3, bool $square = false, ?bool &$timedOutResult = null): bool
{
    $timedOutResult = false;
    $filter = 'scale=640:640:force_original_aspect_ratio=decrease';
    if ($square) {
        $filter .= ',pad=640:640:(ow-iw)/2:(oh-ih)/2:color=0x0b0910,setsar=1';
    }
    $command = [$binary, '-nostdin', '-hide_banner', '-loglevel', 'error',
        '-threads', '1', '-i', $source, '-map', '0:v:0', '-frames:v', '1', '-an',
        '-vf', $filter, '-threads', '1', '-q:v', (string) $quality,
        '-f', 'image2', '-y', $target];
    // Array arguments bypass the shell. Both attached artwork and MP4 video work.
    $pipes = [];
    try {
        $process = @proc_open($command, [0 => ['file', '/dev/null', 'r'],
            1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes);
    } catch (Throwable $e) {
        return false;
    }
    if (!is_resource($process)) {
        return false;
    }
    $deadline = microtime(true) + max(0.05, $seconds);
    $timedOut = false;
    do {
        $state = proc_get_status($process);
        if (!$state['running']) {
            break;
        }
        if (microtime(true) >= $deadline) {
            $timedOut = true;
            proc_terminate($process);
            usleep(50000);
            $state = proc_get_status($process);
            if ($state['running']) {
                proc_terminate($process, 9);
            }
            break;
        }
        usleep(10000);
    } while (true);
    $closed = proc_close($process);
    $exitCode = $state['exitcode'] >= 0 ? $state['exitcode'] : $closed;
    $timedOutResult = $timedOut;
    if ($timedOut || $exitCode !== 0) {
        return false;
    }
    $image = @getimagesize($target);
    return $image !== false && $image[2] === IMAGETYPE_JPEG && $image[0] > 0
        && $image[1] > 0 && $image[0] <= 640 && $image[1] <= 640;
}

function set_cached_cover(string $source, string $filename, array $stat, string $directory,
    string $url, ?string $ffmpeg, float $deadline): array
{
    // Size also changes during uploads; the version prefix allows future format changes.
    $key = 'auto-' . substr(hash('sha256', 'v2|' . $filename . '|' . $stat['mtime']
        . '|' . $stat['size']), 0, 40);
    $imagePath = $directory . '/' . $key . '.jpg';
    $missingPath = $directory . '/' . $key . '.missing';
    // Timeouts are not "no artwork": slow hosts (Raspberry Pi, NAS, network shares, a cold
    // container) get more time on the next poll and only give up after a few tries.
    $slowPath = $directory . '/' . $key . '.slow';
    $result = ['cover' => null, 'cover_pending' => false];
    if (is_file($imagePath) && @filesize($imagePath) > 0) {
        $result['cover'] = $url . '/' . $key . '.jpg';
        return $result;
    }
    // Expected failures (e.g. audio without artwork) are retried after 24 hours.
    if (is_file($missingPath) && (int) @filemtime($missingPath) > time() - 86400) {
        return $result;
    }
    if ($ffmpeg === null) {
        return $result;
    }
    if (!is_dir($directory) && !@mkdir($directory, 0775, true) && !is_dir($directory)) {
        return $result;
    }
    if (!is_writable($directory)) {
        static $warned = false;
        if (!$warned) {
            $warned = true;
            error_log('Set Player: cannot write to ' . $directory
                . ' – embedded covers are skipped. Make it writable for the web server user.');
        }
        return $result;
    }
    $result['cover_pending'] = true;
    $attempts = is_file($slowPath) ? max(0, (int) @file_get_contents($slowPath)) : 0;
    $needed = $attempts > 0 ? 1.0 : 0.15;   // a retry after a timeout needs a real time slot
    if ($deadline - microtime(true) < $needed) {
        return $result;
    }
    // One extraction per app at a time, including requests from different visitors.
    $lock = @fopen($directory . '/.extract.lock', 'c');
    if ($lock === false) {
        $result['cover_pending'] = false;
        return $result;
    }
    if (!flock($lock, LOCK_EX | LOCK_NB)) {
        fclose($lock);
        return $result;
    }
    $temporary = false;
    try {
        clearstatcache(true, $imagePath);
        clearstatcache(true, $missingPath);
        if (is_file($imagePath) && @filesize($imagePath) > 0) {
            $result['cover'] = $url . '/' . $key . '.jpg';
            $result['cover_pending'] = false;
            return $result;
        }
        if (is_file($missingPath) && (int) @filemtime($missingPath) > time() - 86400) {
            $result['cover_pending'] = false;
            return $result;
        }
        $temporary = @tempnam($directory, '.art-');
        if ($temporary === false) {
            $result['cover_pending'] = false;
            return $result;
        }
        $timedOut = false;
        $ok = set_extract_cover($ffmpeg, $source, $temporary,
            min($attempts > 0 ? 2.9 : 1.5, max(0.05, $deadline - microtime(true) - 0.05)),
            3, false, $timedOut);
        if ($ok) {
            @chmod($temporary, 0644);
            if (@rename($temporary, $imagePath)) {
                $result['cover'] = $url . '/' . $key . '.jpg';
                @unlink($missingPath);
            }
            @unlink($slowPath);
        } elseif ($timedOut && $attempts + 1 < 4) {
            // Try again with more time on the next poll of the player.
            @file_put_contents($slowPath, (string) ($attempts + 1));
            return $result;
        } elseif ($timedOut) {
            // Still too slow: pause for one hour instead of the 24 h used for "no artwork".
            if (@file_put_contents($temporary, 'timeout') !== false) {
                @chmod($temporary, 0644);
                @rename($temporary, $missingPath);
                @touch($missingPath, time() - 86400 + 3600);
            }
            @unlink($slowPath);
        } else {
            // Publish the negative cache atomically too. Never publish a partial JPEG.
            if (@file_put_contents($temporary, (string) time()) !== false) {
                @chmod($temporary, 0644);
                @rename($temporary, $missingPath);
            }
        }
        $result['cover_pending'] = false;
        return $result;
    } finally {
        if ($temporary !== false && is_file($temporary)) {
            @unlink($temporary);
        }
        flock($lock, LOCK_UN);
        fclose($lock);
    }
}

/* ------------------------------ durations ------------------------------ */

/** Human readable length for previews, e.g. "1 h 58 min". */
function set_human_duration(?int $seconds): ?string
{
    if ($seconds === null || $seconds <= 0) {
        return null;
    }
    if ($seconds < 60) {
        return $seconds . ' s';
    }
    $minutes = (int) round($seconds / 60);
    $hours = intdiv($minutes, 60);
    $rest = $minutes % 60;
    if ($hours === 0) {
        return $rest . ' min';
    }
    return $hours . ' h' . ($rest > 0 ? ' ' . $rest . ' min' : '');
}


/**
 * Parses MPEG audio headers (Xing/Info, VBRI, otherwise counts all frames) without
 * starting a process. $complete is false if the time budget cut the result short.
 */
function set_mp3_duration(string $path, int $size, ?float $deadline = null,
    ?bool &$complete = null): ?float
{
    $complete = true;
    $deadline = $deadline ?? microtime(true) + 2.0;
    static $bitrates = [
        '1-1' => [0, 32, 64, 96, 128, 160, 192, 224, 256, 288, 320, 352, 384, 416, 448],
        '1-2' => [0, 32, 48, 56, 64, 80, 96, 112, 128, 160, 192, 224, 256, 320, 384],
        '1-3' => [0, 32, 40, 48, 56, 64, 80, 96, 112, 128, 160, 192, 224, 256, 320],
        '2-1' => [0, 32, 48, 56, 64, 80, 96, 112, 128, 144, 160, 176, 192, 224, 256],
        '2-2' => [0, 8, 16, 24, 32, 40, 48, 56, 64, 80, 96, 112, 128, 144, 160],
        '2-3' => [0, 8, 16, 24, 32, 40, 48, 56, 64, 80, 96, 112, 128, 144, 160],
    ];
    static $rates = [3 => [44100, 48000, 32000], 2 => [22050, 24000, 16000], 0 => [11025, 12000, 8000]];
    $handle = @fopen($path, 'rb');
    if ($handle === false) {
        return null;
    }
    try {
        $start = 0;
        $head = fread($handle, 10);
        // Skip ID3v2 tags; embedded cover art can make them several megabytes large.
        if ($head !== false && strlen($head) === 10 && substr($head, 0, 3) === 'ID3') {
            $start = 10 + (((ord($head[6]) & 0x7f) << 21) | ((ord($head[7]) & 0x7f) << 14)
                | ((ord($head[8]) & 0x7f) << 7) | (ord($head[9]) & 0x7f))
                + ((ord($head[5]) & 0x10) ? 10 : 0);
        }
        $end = $size;
        if ($size > 128 && fseek($handle, -128, SEEK_END) === 0 && fread($handle, 3) === 'TAG') {
            $end -= 128;
        }
        if ($start >= $end || fseek($handle, $start) !== 0) {
            return null;
        }
        $buffer = fread($handle, 131072);
        if ($buffer === false) {
            return null;
        }
        $length = strlen($buffer);
        $parseIn = static function (string $buffer, int $length, int $at) use ($bitrates, $rates): ?array {
            if ($at + 4 > $length || ord($buffer[$at]) !== 0xff
                || (ord($buffer[$at + 1]) & 0xe0) !== 0xe0) {
                return null;
            }
            $b1 = ord($buffer[$at + 1]);
            $b2 = ord($buffer[$at + 2]);
            $version = ($b1 >> 3) & 3;
            $layer = 4 - (($b1 >> 1) & 3);
            $bitrateIndex = $b2 >> 4;
            $rateIndex = ($b2 >> 2) & 3;
            if ($version === 1 || $layer === 4 || $bitrateIndex === 0 || $bitrateIndex === 15
                || $rateIndex === 3) {
                return null;
            }
            $bitrate = $bitrates[($version === 3 ? '1' : '2') . '-' . $layer][$bitrateIndex] * 1000;
            $rate = $rates[$version][$rateIndex];
            $padding = ($b2 >> 1) & 1;
            $samples = $layer === 1 ? 384 : ($layer === 3 && $version !== 3 ? 576 : 1152);
            $frame = $layer === 1 ? (intdiv(12 * $bitrate, $rate) + $padding) * 4
                : intdiv($samples / 8 * $bitrate, $rate) + $padding;
            $mono = (ord($buffer[$at + 3]) >> 6) === 3;
            return ['bitrate' => $bitrate, 'rate' => $rate, 'samples' => $samples,
                'frame' => $frame, 'layer' => $layer, 'side' => $version === 3
                    ? ($mono ? 17 : 32) : ($mono ? 9 : 17)];
        };
        $parse = static fn(int $at): ?array => $parseIn($buffer, $length, $at);
        for ($i = 0; $i + 4 <= $length; $i++) {
            $header = $parse($i);
            if ($header === null || $header['frame'] < 24) {
                continue;
            }
            // A random 0xFF byte is only accepted if the next frame header follows it.
            $next = $i + $header['frame'];
            if ($next + 4 <= $length && $parse($next) === null) {
                continue;
            }
            $xing = $i + 4 + $header['side'];
            $tag = substr($buffer, $xing, 4);
            if (($tag === 'Xing' || $tag === 'Info') && $xing + 12 <= $length) {
                $flags = unpack('N', substr($buffer, $xing + 4, 4))[1];
                if ($flags & 1) {
                    $frames = unpack('N', substr($buffer, $xing + 8, 4))[1];
                    if ($frames > 0) {
                        return $frames * $header['samples'] / $header['rate'];
                    }
                }
            }
            $vbri = $i + 36;
            if (substr($buffer, $vbri, 4) === 'VBRI' && $vbri + 18 <= $length) {
                $frames = unpack('N', substr($buffer, $vbri + 14, 4))[1];
                if ($frames > 0) {
                    return $frames * $header['samples'] / $header['rate'];
                }
            }
            // No Xing/VBRI: the bitrate of the first frame says nothing about a VBR file.
            $ownLimit = microtime(true) + 2.0;
            $result = set_mp3_walk_frames($handle, $start + $i, $end, $parseIn,
                min($deadline, $ownLimit), $complete);
            // Only a shortened shared budget makes the result provisional. If the file
            // itself needs over 2 s, its estimate is kept instead of rescanning each time.
            if (!$complete && $deadline >= $ownLimit) {
                $complete = true;
            }
            return $result;
        }
        return null;
    } finally {
        fclose($handle);
    }
}

/**
 * Counts all frames from $first to $end in 1 MB blocks. Exact for CBR and VBR.
 * At the deadline the counted part is extrapolated by its byte share and
 * $complete is set to false (the caller then does not cache the estimate).
 */
function set_mp3_walk_frames($handle, int $first, int $end, callable $parseIn,
    float $deadline, ?bool &$complete = null): ?float
{
    $complete = true;
    if (microtime(true) >= $deadline) {
        $complete = false;
        return null;
    }
    $seconds = 0.0;
    $position = $first;
    $buffer = '';
    $bufferStart = $first;
    $frames = 0;
    $steps = 0;
    $synced = true;
    if (fseek($handle, $first) !== 0) {
        return null;
    }
    while ($position + 4 <= $end) {
        // The budget is checked on every step, also while skipping damaged data.
        if ((++$steps & 1023) === 0 && microtime(true) >= $deadline) {
            $complete = false;
            $walked = $position - $first;
            return $frames > 0 && $walked > 0 ? $seconds * ($end - $first) / $walked : null;
        }
        $offset = $position - $bufferStart;
        if ($offset + 4 > strlen($buffer)) {
            if ($offset < strlen($buffer)) {
                // Keep the unread tail; the file pointer is right behind the buffer.
                $buffer = (string) substr($buffer, $offset);
            } else {
                // The last frame ended beyond the buffer: continue reading exactly there.
                $buffer = '';
                if (fseek($handle, $position) !== 0) {
                    break;
                }
            }
            $bufferStart = $position;
            $offset = 0;
            $chunk = fread($handle, 1048576);
            if ($chunk === false || $chunk === '') {
                break;
            }
            $buffer .= $chunk;
        }
        $length = strlen($buffer);
        $header = $parseIn($buffer, $length, $offset);
        // After lost sync a header only counts if the next frame header follows it,
        // so random bytes in a damaged block are not counted as audio.
        if ($header !== null && $header['frame'] >= 24 && !$synced) {
            $follow = $offset + $header['frame'];
            if ($follow + 4 <= $length && $parseIn($buffer, $length, $follow) === null) {
                $header = null;
            }
        }
        if ($header === null || $header['frame'] < 24) {
            // Lost sync (e.g. a damaged block): jump to the next byte pattern that can be
            // a frame header. The regex runs in C, so long 0xFF/0x00 runs cost no time.
            $synced = false;
            $match = [];
            $found = preg_match('/\xff[\xe0-\xff][\x10-\xef]/', $buffer, $match,
                PREG_OFFSET_CAPTURE, $offset + 1);
            // At the block end keep the last 2 bytes, a header may continue in the next block.
            $position = $bufferStart + ($found ? $match[0][1] : max($offset + 1, $length - 2));
            continue;
        }
        $synced = true;
        $seconds += $header['samples'] / $header['rate'];
        $position += $header['frame'];
        $frames++;
    }
    return $frames > 0 ? $seconds : null;
}

/** Asks ffprobe for the container duration; without a shell and with a hard time limit. */
function set_probe_duration(string $binary, string $source, float $seconds): ?float
{
    $command = [$binary, '-v', 'error', '-show_entries', 'format=duration',
        '-of', 'default=noprint_wrappers=1:nokey=1', $source];
    $pipes = [];
    try {
        $process = @proc_open($command, [0 => ['file', '/dev/null', 'r'],
            1 => ['pipe', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes);
    } catch (Throwable $e) {
        return null;
    }
    if (!is_resource($process)) {
        return null;
    }
    stream_set_blocking($pipes[1], false);
    $output = '';
    $deadline = microtime(true) + max(0.05, $seconds);
    $timedOut = false;
    do {
        $output .= (string) stream_get_contents($pipes[1]);
        $state = proc_get_status($process);
        if (!$state['running']) {
            break;
        }
        if (microtime(true) >= $deadline) {
            $timedOut = true;
            proc_terminate($process, 9);
            break;
        }
        usleep(10000);
    } while (strlen($output) < 4096);
    $output .= (string) stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    proc_close($process);
    $value = trim($output);
    if ($timedOut || !is_numeric($value) || (float) $value <= 0) {
        return null;
    }
    return (float) $value;
}

/**
 * Length in whole seconds, cached per file version in the state directory.
 * MP3s are read directly by PHP; other formats use ffprobe if it is installed.
 */
function set_duration(string $source, string $filename, array $stat, string $stateDir,
    ?string $ffprobe, float $deadline): ?int
{
    $directory = $stateDir . '/durations';
    // v3: frame count fixed at 1 MB block boundaries (v1/v2 caches could be off).
    $key = substr(hash('sha256', 'dur-v3|' . $filename . '|' . $stat['mtime'] . '|'
        . $stat['size']), 0, 40);
    $cache = $directory . '/' . $key . '.txt';
    $cached = @file_get_contents($cache);
    if ($cached !== false) {
        $cached = trim($cached);
        if (ctype_digit($cached) && (int) $cached > 0) {
            return (int) $cached;
        }
        if ($cached === 'none' && (int) @filemtime($cache) > time() - 86400) {
            return null;
        }
    }
    $seconds = null;
    $definitive = true;
    $complete = true;
    if (strtolower(pathinfo($filename, PATHINFO_EXTENSION)) === 'mp3') {
        // The MP3 scan shares the time budget of the whole list request.
        $seconds = set_mp3_duration($source, (int) $stat['size'], $deadline, $complete);
        if (!$complete) {
            // Budget used up: show an estimate (or nothing) now, finish on a later request.
            return $seconds !== null ? (int) round($seconds) : null;
        }
    }
    if ($seconds === null) {
        $remaining = $deadline - microtime(true);
        if ($ffprobe !== null && $remaining > 0.2) {
            $seconds = set_probe_duration($ffprobe, $source, min(2.0, $remaining - 0.05));
        } else {
            // Not tried yet (no time left / no ffprobe): do not remember as failed.
            $definitive = $ffprobe === null;
        }
    }
    $value = $seconds !== null ? (int) round($seconds) : null;
    if ($value !== null || $definitive) {
        if ((is_dir($directory) || @mkdir($directory, 0755, true) || is_dir($directory))
            && is_writable($directory)) {
            $temporary = @tempnam($directory, '.dur-');
            if ($temporary !== false) {
                if (@file_put_contents($temporary, $value !== null ? (string) $value : 'none') !== false) {
                    @chmod($temporary, 0644);
                    @rename($temporary, $cache);
                }
                if (is_file($temporary)) {
                    @unlink($temporary);
                }
            }
        }
    }
    return $value;
}
