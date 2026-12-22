#!/usr/bin/env bash
set -euo pipefail
: "${BAGISTO_ROOT:?Disposable Bagisto root required}"
root=$(cd "$(dirname "$0")/../.." && pwd -P)
tmp=$(mktemp -d)
server=0
cleanup() { if (( server > 0 )); then kill "$server" 2>/dev/null || true; wait "$server" 2>/dev/null || true; fi; rm -rf "$tmp"; }
trap cleanup EXIT
export APP_ENV=testing APP_URL=http://127.0.0.1:8000 SESSION_DRIVER=file CACHE_STORE=array MAIL_MAILER=array
export NOTIFY_PROOF_DB="${DB_DATABASE:?}"
export ANNOUNCE_FIXTURE_SUFFIX="gate-$(date +%s)-$$"
export QUALITY_BASE_URL="$APP_URL"
export QUALITY_FIXTURE_COMMAND="$root/tests/QualityGate/fixture-run.sh"
export QUALITY_CONFIG_JSON="$tmp/config.json"
export QUALITY_PRODUCTS_JSON="$tmp/products.json"
php "$root/tests/QualityGate/fixture.php" > "$QUALITY_CONFIG_JSON"
php "$root/tests/Integration/notify-responsive-seed.php" > "$QUALITY_PRODUCTS_JSON"
cd "$BAGISTO_ROOT/public"
php -S 127.0.0.1:8000 "$BAGISTO_ROOT/vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php" > "$tmp/server.log" 2>&1 &
server=$!
for i in {1..30}; do
    if curl -fsS "$QUALITY_BASE_URL/admin/login" >/dev/null; then break; fi
    sleep 1
done
if ! curl -fsS "$QUALITY_BASE_URL/admin/login" >/dev/null; then cat "$tmp/server.log" >&2; exit 1; fi
status=0
node "$root/tests/QualityGate/stock-form-contract.cjs" || status=1
node "$root/tests/QualityGate/browser.cjs" || status=1
exit "$status"
