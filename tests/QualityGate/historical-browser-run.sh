#!/usr/bin/env bash
set -euo pipefail
: "${BAGISTO_ROOT:?}"; [[ "${APP_ENV:-}" == testing && "${DB_DATABASE:-}" == announce_* ]]
log=$1
root=$(cd "$(dirname "$0")/../.." && pwd -P)
tmp=$(mktemp -d); server=0
cleanup() { if (( server > 0 )); then kill "$server" 2>/dev/null || true; wait "$server" 2>/dev/null || true; fi; rm -rf "$tmp"; }
trap cleanup EXIT
export APP_URL=http://127.0.0.1:8000 SESSION_DRIVER=file CACHE_STORE=array MAIL_MAILER=array
export NOTIFY_PROOF_DB="$DB_DATABASE" QUALITY_BASE_URL="$APP_URL" QUALITY_PRODUCTS_JSON="$tmp/products.json" ANNOUNCE_FIXTURE_SUFFIX="history-$(date +%s)-$$"
php "$root/tests/Integration/notify-responsive-seed.php" > "$QUALITY_PRODUCTS_JSON"
cd "$BAGISTO_ROOT/public"
php -S 127.0.0.1:8000 "$BAGISTO_ROOT/vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php" > "$tmp/server.log" 2>&1 &
server=$!
for i in {1..30}; do curl -fsS "$QUALITY_BASE_URL/admin/login" >/dev/null && break; sleep 1; done
curl -fsS "$QUALITY_BASE_URL/admin/login" >/dev/null
if node "$root/tests/QualityGate/stock-form-contract.cjs" > "$log" 2>&1; then
    echo 'Historic form geometry defect was not caught' >&2; exit 1
fi
grep -Eq 'Form must be in the information flow below product title|Page and controls must fit viewport|Form must be aligned with product information' "$log"
echo 'DETECTED historic default form geometry defect'
