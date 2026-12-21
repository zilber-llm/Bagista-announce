#!/usr/bin/env bash
set -euo pipefail

export APP_ENV=testing APP_DEBUG=false APP_URL=http://localhost APP_LOCALE=en
export DB_CONNECTION=mysql DB_HOST=release-db DB_PORT=3306 DB_DATABASE=announce_release DB_USERNAME=announce DB_PASSWORD=release-test-only
export CACHE_STORE=array SESSION_DRIVER=array QUEUE_CONNECTION=database MAIL_MAILER=array RESPONSE_CACHE_DRIVER=array
export COMPOSER_NO_INTERACTION=1
mkdir -p /work/{core,candidate,legacy,prior}
cp -R /inputs/candidate/. /work/candidate/
cp -R /inputs/legacy/. /work/legacy/
cp -R /inputs/prior/. /work/prior/
if [[ -f /inputs/bagisto.tar.gz ]]; then
    archive=/inputs/bagisto.tar.gz
else
    archive=/work/bagisto.tar.gz
    curl -fsSL --retry 3 https://codeload.github.com/bagisto/bagisto/tar.gz/refs/tags/v2.5.1 -o "$archive"
fi
tar -xzf "$archive" -C /work/core --strip-components=1
export BAGISTO_ROOT=/work/core
export ANNOUNCE_V100=/work/legacy

cd "$BAGISTO_ROOT"
test ! -e .git
[[ -z ${COMPOSER_ROOT_VERSION:-} ]]
cp .env.example .env
cp composer.lock /work/upstream-lock.json
if [[ -d /public-composer-files ]]; then
    cache=$(composer config cache-files-dir)
    mkdir -p "$cache"
    cp -R /public-composer-files/. "$cache/"
fi
composer show --self | grep -F '1.0.0+no-version-set'
php -v
composer --working-dir=/work/candidate validate --strict --no-ansi
composer install --prefer-dist --no-progress --no-ansi
php artisan key:generate --force --no-ansi
php artisan migrate --force --no-ansi
php artisan db:seed --force --no-ansi
php artisan storage:link --no-ansi

select_package() {
    local dir=$1 version=$2
    composer config --json repositories.announce "{\"type\":\"path\",\"url\":\"$dir\",\"options\":{\"symlink\":true,\"versions\":{\"norea/bagisto-announce\":\"$version\"}}}"
    composer require "norea/bagisto-announce:$version" --prefer-dist --no-progress --no-ansi
}
candidate_version=$(php -r 'echo (require "/work/candidate/src/Resources/manifest.php")["version"];')
select_package /work/candidate "$candidate_version"
php /work/candidate/tests/Release/check-lock.php /work/upstream-lock.json "$PWD/composer.lock"
composer check-platform-reqs --no-ansi
php artisan migrate --force --no-ansi
php artisan optimize:clear --no-ansi
php artisan responsecache:clear --no-ansi
php /work/candidate/tests/Release/verify.php installed
if php /work/candidate/tests/Release/verify.php invalid-mode >/work/negative-control.log 2>&1; then
    echo 'Standalone verification returned success for a known failure.' >&2
    exit 1
fi
grep -Fq 'Choose installed, uninstall, removed or active-preflight.' /work/negative-control.log
echo 'PASS: standalone test failure propagates a nonzero exit status.'
(
    cd /work/candidate
    "$BAGISTO_ROOT/vendor/bin/pest" --configuration=phpunit.xml --colors=never
    bash tests/Release/check-unsupported-host.sh
    "$BAGISTO_ROOT/vendor/bin/pint" --config="$BAGISTO_ROOT/pint.json" --test
    find src tests -type f -name '*.php' ! -name '*.blade.php' -print0 | xargs -0 -n1 php -l >/work/lint.log
    printf 'PASS: syntax lint for %s PHP files.\n' "$(wc -l </work/lint.log)"
)
# First use a closed loopback port, then an isolated SMTP receiver in this container.
worker_fixture=/work/candidate/tests/Release/worker-fixture.php
php "$worker_fixture" queue
MAIL_MAILER=smtp MAIL_HOST=127.0.0.1 MAIL_PORT=2527 php artisan queue:work database --queue=announce-mail --once --tries=3 --timeout=10 --no-ansi
php "$worker_fixture" failure
php /work/candidate/tests/Release/smtp-sink.php >/work/smtp.log 2>&1 &
smtp_pid=$!
trap 'kill "$smtp_pid" 2>/dev/null || true' EXIT
for ((i=0; i<10; i++)); do
    [[ -f /work/smtp-ready ]] && break
    sleep 1
done
test -f /work/smtp-ready
MAIL_MAILER=smtp MAIL_HOST=127.0.0.1 MAIL_PORT=2526 php artisan queue:work database --queue=announce-mail --once --tries=3 --timeout=10 --no-ansi
php "$worker_fixture" success
MAIL_MAILER=smtp MAIL_HOST=127.0.0.1 MAIL_PORT=2526 php artisan queue:work database --queue=announce-mail --once --tries=3 --timeout=10 --no-ansi
php "$worker_fixture" duplicate
kill "$smtp_pid" 2>/dev/null || true
trap - EXIT

php /work/candidate/tests/Release/verify.php uninstall
composer remove norea/bagisto-announce --no-progress --no-ansi
php artisan optimize:clear --no-ansi
php /work/candidate/tests/Release/verify.php removed
php /work/candidate/tests/Release/check-lock.php /work/upstream-lock.json "$PWD/composer.lock"

select_package /work/prior 1.1.0
php artisan migrate --force --no-ansi
php /work/candidate/tests/Release/verify-prior-upgrade.php seed
select_package /work/candidate "$candidate_version"
php artisan migrate --force --no-ansi
php /work/candidate/tests/Release/verify-prior-upgrade.php check
php /work/candidate/tests/Release/verify.php uninstall
composer remove norea/bagisto-announce --no-progress --no-ansi
php artisan optimize:clear --no-ansi
php /work/candidate/tests/Release/verify.php removed

select_package /work/legacy 1.0.0
php /work/candidate/tests/Integration/legacy-fixture.php /work/legacy.json
select_package /work/candidate "$candidate_version"
php /work/candidate/tests/Release/verify.php active-preflight
php artisan migrate --force --no-ansi
php /work/candidate/tests/Integration/verify-upgrade.php /work/legacy.json
php artisan migrate:rollback --step=1 --force --no-ansi
php artisan migrate --force --no-ansi
php /work/candidate/tests/Integration/verify-upgrade.php /work/legacy.json
php /work/candidate/tests/Integration/orphan-preflight.php
php /work/candidate/tests/Integration/verify-upgrade.php /work/legacy.json
php /work/candidate/tests/Release/verify.php installed
php /work/candidate/tests/Release/check-lock.php /work/upstream-lock.json "$PWD/composer.lock"
printf '\nPASS: clean install, feature suite, uninstall, legacy upgrade, rollback/reapply and both migration preflights.\n'
