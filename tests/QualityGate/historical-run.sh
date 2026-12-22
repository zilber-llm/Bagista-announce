#!/usr/bin/env bash
# Execute invariant tests against the package ALREADY installed on an isolated stock host.
# Nonzero assertions are observations. Missing classes, bootstrap errors, or zero tests
# are infrastructure/compatibility failures and may not be called a caught defect.
set -euo pipefail
version=${1:?historical version required}
: "${BAGISTO_ROOT:?Disposable installed Bagisto}"
[[ "${APP_ENV:-}" == testing && "${DB_DATABASE:-}" == announce_* ]]
root=$(cd "$(dirname "$0")/../.." && pwd -P)
export ANNOUNCE_HISTORICAL=1
export QUALITY_PACKAGE_ROOT=$(cd "$BAGISTO_ROOT/vendor/norea/bagisto-announce" && pwd -P)
case "$QUALITY_PACKAGE_ROOT" in /work/priors/*|/tmp/announce-history-*) ;; *) echo "Unexpected historical source $QUALITY_PACKAGE_ROOT" >&2; exit 1 ;; esac
out=${QUALITY_HISTORY_OUTPUT:-/tmp/announce-history-${version}}
mkdir -p "$out"
php -r '$manifest=require getenv("QUALITY_PACKAGE_ROOT")."/src/Resources/manifest.php";echo json_encode($manifest),PHP_EOL;' > "$out/manifest.json"
cd "$root"
set +e
php tests/QualityGate/static.php > "$out/static.log" 2>&1
"$BAGISTO_ROOT/vendor/bin/pest" --configuration=phpunit.xml --log-junit "$out/pest.xml" --colors=never \
 tests/Feature/ProductInvariantTest.php tests/Feature/SubscriptionStateInvariantTest.php \
 tests/Feature/CampaignBatchInvariantTest.php tests/Feature/HostAndDeliveryInvariantTest.php \
 tests/Feature/CartTransitionInvariantTest.php tests/Feature/CatalogIntegrationInvariantTest.php \
 tests/Feature/CampaignFaultInvariantTest.php tests/Feature/IntegrationContractTest.php tests/Feature/ConfigurationInvariantTest.php > "$out/pest.log" 2>&1
rc=$?
set -e
echo "Historical Pest exit=$rc; evidence=$out"
case "$version" in
    1.1.0)
        grep -Fq 'Status glossary mismatch: hi_IN admin.status.queued' "$out/static.log"
        grep -Fq 'Data access outside repository:' "$out/static.log"
        grep -Fq 'README current version must match manifest 1.1.0-dev' "$out/static.log"
        ;;
    1.1.1)
        grep -Fq 'Stale branch-alias' "$out/static.log"
        ;;
    1.1.2)
        grep -Fq 'compatibility.php missing' "$out/static.log"
        grep -Fq 'Native menu missing' "$out/static.log"
        grep -Fq 'non-standard symbolic route name' "$out/static.log"
        grep -Fq 'README current version must match' "$out/static.log"
        ;;
esac
test -s "$out/pest.xml"
php tests/QualityGate/history-summary.php "$out/pest.xml" "$version"

# Older releases must exhibit their actual storefront and host behavior, not just fail static checks.
if [[ "$version" == 1.1.0 || "$version" == 1.1.1 ]]; then
    if QUALITY_PACKAGE_ROOT="$QUALITY_PACKAGE_ROOT" node tests/Integration/card-status.cjs > "$out/card.log" 2>&1; then
        echo "Historical card defect unexpectedly survived the gate" >&2; exit 1
    fi
    case "$version" in
        1.1.0) grep -Fq 'Card render lacks bounded per-card status lookup' "$out/card.log" ;;
        1.1.1) grep -Fq '429: native price/purchase controls must return after lookup failure' "$out/card.log" ;;
    esac
    bash tests/QualityGate/historical-host-probe.sh "$out/host.log"
    bash tests/QualityGate/historical-browser-run.sh "$out/form.log"
elif [[ "$version" == 1.1.2 ]]; then
    if bash tests/QualityGate/browser-run.sh > "$out/browser.log" 2>&1; then
        echo "Known-bad v1.1.2 was not rejected by the browser gate" >&2; exit 1
    fi
    grep -Fq "No such validator 'string' exists" "$out/browser.log"
    grep -Fq 'Unusable email input:' "$out/browser.log"
    grep -Fq 'Native permission navigation missing' "$out/browser.log"
fi
