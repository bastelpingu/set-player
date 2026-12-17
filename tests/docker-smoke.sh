#!/bin/sh
# Use an isolated network and disposable data only. No ports or NAS shares needed.
set -eu
image=${1:-set-player:smoke}
work=$(mktemp -d)
container=
cleanup() {
    if [ -n "$container" ]; then
        docker logs --tail 30 "$container" >&2 || true
        docker rm -fv "$container" >/dev/null || true
    fi
    rm -rf "$work"
}
trap cleanup EXIT
mkdir "$work/sets" "$work/blocked"
chmod 755 "$work/sets" "$work/blocked"
docker run --rm --network none --entrypoint sh "$image" -ec '
    for file in *.php; do php -l "$file"; done >&2
    ffmpeg -nostdin -loglevel error -f lavfi -i anullsrc=r=44100:cl=stereo \
        -i icon-512.png -map 0:a -map 1:v -c:a libmp3lame -c:v copy -t 10 \
        -id3v2_version 3 -disposition:v:0 attached_pic /tmp/set.mp3
    cat /tmp/set.mp3
' >"$work/sets/test & demo.mp3"
chmod 644 "$work/sets/test & demo.mp3"

check() {
    container=$(docker run -d --network none -e SET_DJ_NAME=SmokeTest \
        -v "$work/sets:/var/www/html/sets:ro" -v "$1" "$image")
    docker exec -i "$container" php -- "$2" <<'PHP'
<?php
function check($ok, $message) {
    if (!$ok) throw new RuntimeException($message);
}
$base = 'http://127.0.0.1/';
for ($i = 0; $i < 30 && !@file_get_contents($base . 'manifest.php'); $i++) sleep(1);
$html = file_get_contents($base);
check(str_contains($html, 'SmokeTest') && str_contains($html, 'player.css?v='), 'Player HTML');
foreach (['player.css', 'player.js', 'fonts/dm-sans.woff2'] as $file) {
    check(file_get_contents($base . $file), $file);
}
for ($i = 0; $i < 6; $i++) {
    $sets = json_decode(file_get_contents($base . '?list=1'), true, 512, JSON_THROW_ON_ERROR);
    check(count($sets) === 1 && isset($sets[0]['url']), 'Expected one set');
    $set = $sets[0];
    if (!$set['cover_pending']) break;
    sleep(2);
}
check(str_starts_with($set['cover'] ?? '', "$argv[1]/auto-"), json_encode($set));
check(str_starts_with(file_get_contents($base . $set['cover']), "\xff\xd8"), 'Cover is not JPEG');
$page = file_get_contents($base . '?set=' . $set['id']);
check(preg_match('/property="og:image"\s+content="([^"]+)"/', $page, $match), 'Missing og:image');
check(str_starts_with($match[1], $base . $argv[1] . '/share-'), 'Unexpected share URL');
$preview = file_get_contents($match[1]);
$info = getimagesizefromstring($preview);
check($info && $info[2] === IMAGETYPE_JPEG && $info[0] >= 300 && strlen($preview) < 600000, 'Share JPEG');
check(is_file("$argv[1]/.set-state/uploads.json"), 'Missing upload history');
check(@file_get_contents($base . "$argv[1]/.set-state/uploads.json") === false, 'Exposed history');
$range = stream_context_create(['http' => ['header' => 'Range: bytes=0-15']]);
check(strlen(file_get_contents($base . $set['url'], false, $range)) === 16, 'Audio range');
echo "OK: {$set['cover']}, upload history, assets and seeking\n";
PHP
    docker rm -fv "$container" >/dev/null
    container=
}
check /var/www/html/covers covers
before=$(stat -c '%u:%g:%a' "$work/blocked")
check "$work/blocked:/var/www/html/covers:rw" cover-cache
test "$before" = "$(stat -c '%u:%g:%a' "$work/blocked")"
check "$work/blocked:/var/www/html/covers:ro" cover-cache
