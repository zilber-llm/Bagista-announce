#!/usr/bin/env bash
# Runs against two new containers, not against an existing Bagisto installation.
set -euo pipefail

root=$(cd "$(dirname "$0")/../.." && pwd -P)
tmp=$(mktemp -d)
tmp=$(cd "$tmp" && pwd -P)
job="announce-release-$(basename "$tmp" | tr '[:upper:]' '[:lower:]' | tr -cd '[:alnum:]')"
image="bagisto-announce-test:php84"

cleanup() {
    docker rm -fv "$job-test" >/dev/null 2>&1 || true
    docker rm -fv "$job-db" >/dev/null 2>&1 || true
    docker network rm "$job" >/dev/null 2>&1 || true
    rm -rf "$tmp"
}
trap cleanup EXIT
trap 'exit 130' INT
trap 'exit 143' TERM

docker info >/dev/null
mkdir -p "$tmp/candidate" "$tmp/distribution" "$tmp/legacy" "$tmp/priors"
# Copy only source and test inputs. Neither local configuration nor Git credentials enter Docker.
git -C "$root" archive HEAD | tar -C "$tmp/distribution" -xf -
# Test harness is separate; merchant installation always comes from the exported tree.
tar -C "$root" -cf - .gitattributes CHANGELOG.md composer.json phpunit.xml src tests docs README.md | tar -C "$tmp/candidate" -xf -
git -C "$root" archive v1.0.0 | tar -C "$tmp/legacy" -xf -
# Discover released versions instead of freezing a single previous version.
while IFS= read -r tag; do
    [[ "$tag" =~ ^v[0-9]+\.[0-9]+\.[0-9]+$ && "$tag" != v1.0.0 ]] || continue
    mkdir -p "$tmp/priors/${tag#v}"
    git -C "$root" archive "$tag" | tar -C "$tmp/priors/${tag#v}" -xf -
done < <(git -C "$root" tag --list 'v*' --sort=version:refname)
test -d "$tmp/priors/1.1.0"
test -d "$tmp/priors/1.1.1"
if [[ -n ${BAGISTO_RELEASE_ARCHIVE:-} ]]; then
    cp "$BAGISTO_RELEASE_ARCHIVE" "$tmp/bagisto.tar.gz"
fi
docker build -t "$image" "$root/tests/Release"
docker network create "$job" >/dev/null
docker run -d --name "$job-db" --network "$job" --network-alias release-db \
    -e MARIADB_DATABASE=announce_release -e MARIADB_USER=announce \
    -e MARIADB_PASSWORD=release-test-only -e MARIADB_RANDOM_ROOT_PASSWORD=1 \
    mariadb:11.4 >/dev/null
db_ready=0
for ((i=0; i<90; i++)); do
    if docker exec "$job-db" healthcheck.sh --connect --innodb_initialized >/dev/null 2>&1; then
        db_ready=1
        break
    fi
    sleep 1
done
if [[ $db_ready != 1 ]]; then
    docker logs --tail 35 "$job-db" >&2
    exit 1
fi
docker_cache=()
if [[ -n ${BAGISTO_RELEASE_COMPOSER_FILES:-} ]]; then
    cache=$(cd "$BAGISTO_RELEASE_COMPOSER_FILES" && pwd -P)
    docker_cache=(-v "$cache:/public-composer-files:ro")
fi
docker run --rm --name "$job-test" --network "$job" -v "$tmp:/inputs:ro" ${docker_cache[@]+"${docker_cache[@]}"} "$image" \
    bash /inputs/candidate/tests/Release/in-container.sh
