#!/bin/sh
# Keep Apache's standard worker identity even when the covers mount is read-only.
set -e

if [ "${1:-}" != apache2-foreground ]; then
    exec docker-php-entrypoint "$@"
fi

export APACHE_RUN_USER=www-data APACHE_RUN_GROUP=www-data
unset SET_PLAYER_LOCAL_COVERS
covers=/var/www/html/covers
local_covers=/var/www/html/cover-cache
uid="$(id -u)"

as_worker() {
    if [ "$uid" = 0 ]; then
        setpriv --reuid=www-data --regid=www-data --init-groups "$@"
    else
        "$@"
    fi
}

covers_writable() {
    as_worker sh -ec '
        lock="$1/.extract.lock"
        if [ -e "$lock" ] || [ -L "$lock" ]; then
            test -f "$lock" && test -w "$lock" || exit 1
        fi
        probe="$(mktemp "$1/.write-test.XXXXXXXX")"
        trap '\''rm -f "$probe"'\'' EXIT
        flock -n 9 9>>"$probe"
    ' sh "$1" 2>/dev/null
}

mkdir -p "$covers" 2>/dev/null || true
if covers_writable "$covers"; then
    :
elif [ "$uid" = 0 ] && chown -h www-data:www-data "$covers" 2>/dev/null && covers_writable "$covers"; then
    :
elif covers_writable "$local_covers"; then
    export SET_PLAYER_LOCAL_COVERS=1
    echo "set-player: $covers is not writable by Apache. Using $local_covers for generated covers and state." >&2
    # Keep an existing upload history (once; later runs keep the local copy).
    as_worker sh -c '
        [ -r "$2" ] && [ ! -e "$1/.set-state/uploads.json" ] || exit 0
        mkdir -p "$1/.set-state" && cp "$2" "$1/.set-state/uploads.json"
    ' sh "$local_covers" "$covers/.set-state/uploads.json" 2>/dev/null || true
else
    echo "set-player: Apache cannot write to $covers or $local_covers. Embedded covers will be skipped." >&2
fi

exec docker-php-entrypoint "$@"
