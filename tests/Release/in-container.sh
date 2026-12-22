#!/usr/bin/env bash
set -euo pipefail

export APP_ENV=testing APP_DEBUG=false APP_URL=http://localhost APP_LOCALE=en
export DB_CONNECTION=mysql DB_HOST=release-db DB_PORT=3306 DB_DATABASE=announce_release DB_USERNAME=announce DB_PASSWORD=release-test-only
export CACHE_STORE=array SESSION_DRIVER=array QUEUE_CONNECTION=database MAIL_MAILER=array RESPONSE_CACHE_DRIVER=array
export COMPOSER_NO_INTERACTION=1
mkdir -p /work/{core,candidate,distribution,legacy,priors}
cp -R /inputs/distribution/. /work/distribution/
cp -R /inputs/candidate/. /work/candidate/
cp -R /inputs/legacy/. /work/legacy/
cp -R /inputs/priors/. /work/priors/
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
# Snapshot all core source trees before extension installation (not generated cache or vendor).
find packages app routes -type f -print0 | sort -z | xargs -0 sha256sum > /work/core-source-before.sha256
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
select_package /work/distribution "$candidate_version"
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
quality_failed=0
php /work/candidate/tests/QualityGate/static.php || quality_failed=1
(
    cd /work/candidate
    "$BAGISTO_ROOT/vendor/bin/pest" --configuration=phpunit.xml --colors=never
) || quality_failed=1
bash /work/candidate/tests/Release/check-unsupported-host.sh || quality_failed=1
(
    cd /work/candidate
    "$BAGISTO_ROOT/vendor/bin/pint" --config="$BAGISTO_ROOT/pint.json" --test &&
    find src tests -type f -name '*.php' ! -name '*.blade.php' -print0 | xargs -0 -n1 php -l >/work/lint.log
) || quality_failed=1
bash /work/candidate/tests/QualityGate/mutations.sh || quality_failed=1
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

# Every released version with the modern data schema is tested as an upgrade source.
for prior in /work/priors/*; do
    prior_version=$(basename "$prior")
    if ! php -r 'exit(version_compare($argv[1], $argv[2], "<") ? 0 : 1);' "$prior_version" "$candidate_version"; then continue; fi
    select_package "$prior" "$prior_version"
    php artisan migrate --force --no-ansi
    case "$prior_version" in
        1.1.0|1.1.1|1.1.2)
            bash /work/candidate/tests/QualityGate/historical-run.sh "$prior_version" || quality_failed=1
            ;;
    esac
    php /work/candidate/tests/Release/verify-prior-upgrade.php seed "$prior_version"
    select_package /work/distribution "$candidate_version"
    php artisan migrate --force --no-ansi
    php /work/candidate/tests/Release/verify-prior-upgrade.php check "$prior_version"
    php /work/candidate/tests/Release/verify.php uninstall
    composer remove norea/bagisto-announce --no-progress --no-ansi
    php artisan optimize:clear --no-ansi
    php /work/candidate/tests/Release/verify.php removed
done

select_package /work/legacy 1.0.0
php /work/candidate/tests/Integration/legacy-fixture.php /work/legacy.json
select_package /work/distribution "$candidate_version"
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

# Real browser consumes the installed distribution after lifecycle tests.
bash /work/candidate/tests/QualityGate/browser-run.sh || quality_failed=1
find packages app routes -type f -print0 | sort -z | xargs -0 sha256sum > /work/core-source-after.sha256
diff -u /work/core-source-before.sha256 /work/core-source-after.sha256 || quality_failed=1
exit "$quality_failed"
