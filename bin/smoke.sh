#!/usr/bin/env bash
# Runs the end-to-end smoke test inside wp-env (fake gateway). Needs `npm run env:start` first.
set -euo pipefail
cd "$(dirname "$0")/.."
wp() { npx wp-env run cli -- php -d memory_limit=512M /usr/local/bin/wp "$@"; }
plugin_dir="wp-content/plugins/$(basename "$PWD")"
wp eval-file "$plugin_dir/tests/integration/setup.php"
wp eval-file "$plugin_dir/tests/integration/smoke.php"
