#!/usr/bin/env bash
# Run only against a disposable, installed and seeded Bagisto 2.5.1 test checkout.
set -euo pipefail
[[ -d "$BAGISTO_ROOT" ]] && [[ "$DB_DATABASE" == announce_* ]] && [[ "$APP_ENV" == testing ]]
module=$(cd "$(dirname "$0")/../.." && pwd)
core="$BAGISTO_ROOT/packages/Webkul/Core/src/Core.php"
fixture="$module/tests/Feature/UnsupportedHostTest.php"
old=$(mktemp)
test ! -e "$fixture"
cp "$core" "$old"
trap 'cp "$old" "$core"; rm -f "$old" "$fixture"' EXIT
sed "s/BAGISTO_VERSION = '2.5.1'/BAGISTO_VERSION = '2.5.2'/" "$old" > "$core"
grep -Fq "BAGISTO_VERSION = '2.5.2'" "$core"
cp "$module/tests/Integration/UnsupportedHostTest.php" "$fixture"
cd "$module"
php "$BAGISTO_ROOT/vendor/bin/pest" -c phpunit.xml tests/Feature/UnsupportedHostTest.php --colors=never
