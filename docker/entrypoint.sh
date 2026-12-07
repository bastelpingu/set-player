#!/bin/sh
# Make sure PHP can write generated covers and state, also on a bind-mounted folder.
set -e
covers=/var/www/html/covers
mkdir -p "$covers"
if [ "$(stat -c %U "$covers")" != "www-data" ]; then
    chown www-data:www-data "$covers" 2>/dev/null || echo "set-player: cannot chown $covers – make it writable for uid 33 (www-data)" >&2
fi
exec docker-php-entrypoint "$@"
