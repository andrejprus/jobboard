#!/bin/bash
# Keep the historical entry point, using a fresh browser fixture rather than a running installation.
set -euo pipefail
cd "$(dirname "${BASH_SOURCE[0]}")/../.."

export DB_CONNECTION=sqlite
export DB_DATABASE=:memory:
export DB_URL=
"${PHP_BIN:-php}" vendor/bin/phpunit tests/Feature/JobAppliedMailTest.php tests/Feature/Cabinets/CabinetIsolationTest.php
npm run test:e2e -- --grep 'sign-in restores|publishes the selected resume|sends a protected attachment' "$@"
echo 'LIVE SMOKE OK'
