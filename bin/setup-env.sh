#!/usr/bin/env bash
# Target only wp-env's development site.
set -euo pipefail
cd "$(dirname "$0")/.."
plugin_dir="wp-content/plugins/$(basename "$PWD")"
wp() { npx wp-env run cli -- php -d memory_limit=512M /usr/local/bin/wp --require="$plugin_dir/bin/wp-downloads.php" "$@"; }

wp language core install fa_IR
wp site switch-language fa_IR
if ! wp plugin is-installed wp-parsidate; then
    wp plugin install wp-parsidate
fi
wp plugin activate wp-parsidate
wp eval-file "$plugin_dir/bin/setup-env.php"

# Some plugins and themes have no published Persian language pack.
for type in plugin theme; do
    wp language "$type" install --all fa_IR ||
        echo "Warning: some $type translations could not be installed." >&2
done
