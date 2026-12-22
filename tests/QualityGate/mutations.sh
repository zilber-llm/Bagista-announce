#!/usr/bin/env bash
set -euo pipefail
: "${BAGISTO_ROOT:?Disposable installed host needed}"
: "${APP_ENV:?}"
: "${DB_DATABASE:?}"
[[ "$APP_ENV" == testing && "$DB_DATABASE" == announce_* ]]
root=$(cd "$(dirname "$0")/../.." && pwd -P)
installed=$(cd "$BAGISTO_ROOT/vendor/norea/bagisto-announce" && pwd -P)
# Refuse to mutate a merchant checkout: this is only the isolated release exercise.
case "$installed" in /work/distribution|/app/extension) ;; *) echo "Unexpected mutation sandbox: $installed" >&2; exit 1 ;; esac
cd "$root"
run_test() { "$BAGISTO_ROOT/vendor/bin/pest" --configuration=phpunit.xml "$1" --colors=never; }
probe() (
  set -euo pipefail
  local file="$installed/$1" testfile="$2" from="$3" to="$4"
  local backup log
  backup=$(mktemp); log=$(mktemp)
  cp "$file" "$backup"
  trap 'cp "$backup" "$file"; rm -f "$backup" "$log"' EXIT
  run_test "$testfile" > "$log" 2>&1 || { cat "$log"; exit 1; }
  grep -Eq 'Tests:.*passed' "$log"
  php -r '$p=$argv[1];$raw=file_get_contents($p);$new=str_replace($argv[2],$argv[3],$raw,$n);if($n!==1){fwrite(STDERR,"Mutation must match exactly once\n");exit(1);}file_put_contents($p,$new);' "$file" "$from" "$to"
  if run_test "$testfile" > "$log" 2>&1; then
     cat "$log"; echo "SURVIVED: $file" >&2; exit 1
  fi
  # A syntax/bootstrap failure is not proof of detection. Require assertion failure(s) and a completed run.
  grep -Eq 'Tests:.*[1-9][0-9]* failed' "$log" && grep -Eq 'Failed asserting|Expected.*to (be|throw)|Exception .* not thrown' "$log" || { cat "$log"; exit 1; }
  if grep -Eq 'ParseError|Class.*not found|RuntimeException.*disposable database' "$log"; then cat "$log"; exit 1; fi
  echo "KILLED: $1 ($testfile)"
)
probe src/Services/ComingSoon.php tests/Feature/ProductInvariantTest.php 'if ($this->enabled($productId)) {' 'if (false) {'
probe src/Services/CampaignService.php tests/Feature/CampaignBatchInvariantTest.php '$campaign->increment('\''sent_count'\'');' '/* deliberate missing counter update */'
echo 'PASS: both critical mutation probes killed and source restored.'
