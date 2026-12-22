#!/usr/bin/env bash
set -euo pipefail
php "$(dirname "$0")/fixture.php" "$@"
