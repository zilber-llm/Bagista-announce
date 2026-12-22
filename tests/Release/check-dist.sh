#!/usr/bin/env bash
set -euo pipefail
root=$(git rev-parse --show-toplevel)
contents=$(git -C "$root" archive --format=tar HEAD | tar -tf -)
for path in composer.json README.md LICENSE src/ docs/BAGISTO-LICENSE docs/store-owner-guide.md; do
    grep -Fx "$path" <<< "$contents" >/dev/null
done
if grep -E '^(\.github/|tests/|phpunit\.xml$|AGENTS\.md$|docs/(review-evidence/|marketplace-|release-status\.md$|automated-tests\.md$|quality-gate(-evidence)?\.md$))' <<< "$contents"; then
    echo 'Internal materials leaked into the distribution.' >&2
    exit 1
fi
echo 'Distribution keeps runtime, licence, and merchant docs only (checked Git archive).'

python3 "$root/tests/QualityGate/distribution.py"
