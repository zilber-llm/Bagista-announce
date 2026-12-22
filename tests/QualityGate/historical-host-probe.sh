#!/usr/bin/env bash
set -euo pipefail
: "${BAGISTO_ROOT:?}"; [[ "${APP_ENV:-}" == testing && "${DB_DATABASE:-}" == announce_* ]]
log=$1
core="$BAGISTO_ROOT/packages/Webkul/Core/src/Core.php"
backup=$(mktemp); cp "$core" "$backup"
trap 'cp "$backup" "$core"; rm -f "$backup"' EXIT
sed "s/BAGISTO_VERSION = '2.5.1'/BAGISTO_VERSION = '2.5.2'/" "$backup" > "$core"
grep -Fq "BAGISTO_VERSION = '2.5.2'" "$core"
if (cd "$BAGISTO_ROOT" && php artisan --version) > "$log" 2>&1; then
    echo 'Historic host compatibility defect was not caught' >&2; exit 1
fi
grep -Fq 'Announce supports Bagisto 2.5.1 only' "$log"
echo 'DETECTED historical host-wide bootstrap failure with unsupported host version'
