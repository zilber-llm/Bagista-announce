#!/usr/bin/env bash
set -uo pipefail
root=$(cd "$(dirname "$0")/../.." && pwd -P)
cd "$root"
if [[ -n $(git status --porcelain) ]]; then
    echo 'Commit the exact candidate before verifying its exported archive.' >&2
    exit 1
fi
candidate=$(git rev-parse HEAD) || exit 1
status=0
node tests/Integration/card-status.cjs || status=1
bash tests/Release/check-dist.sh || status=1
bash tests/Release/run.sh || status=1
if [[ $(git rev-parse HEAD) != "$candidate" || -n $(git status --porcelain) ]]; then
    echo 'RELEASE BLOCKED: candidate changed while checks were running; rerun the exact committed candidate.' >&2
    status=1
else
    python3 tests/QualityGate/attest.py || status=1
fi
if (( status != 0 )); then echo 'Quality Gate: BLOCKED' >&2; else echo 'Quality Gate: PASS: automated stages and exact-candidate review attestations'; fi
exit "$status"
