#!/usr/bin/env bash
# Build from a clean staging directory without replacing local development tools.
set -euo pipefail
cd "$(dirname "$0")/.."
root=$PWD
stage=$(mktemp -d)
trap 'rm -rf "$stage"' EXIT

cp -R composer.json composer.lock package.json package-lock.json webpack.config.js assets src "$stage/"
cd "$stage"
mkdir vendor-prefixed
composer install --no-interaction --prefer-dist
composer install --no-dev --no-scripts --no-interaction --prefer-dist
rm -rf vendor/adsefid vendor/nyholm vendor/psr vendor/bin
composer dump-autoload --no-dev --no-scripts --optimize --no-interaction
npm ci
npm run build

mkdir -p adsefid/assets
cp assets/otp.css adsefid/assets/
cp -R composer.json "$root"/{adsefid.php,uninstall.php,readme.txt,LICENSE,blocks,languages} adsefid/
mv src build vendor vendor-prefixed adsefid/
find adsefid -type f \( -name .DS_Store -o -name .gitignore -o -name .php-cs-fixer.php \) -delete
for asset in index order-box otp; do
    test -s "adsefid/build/$asset.js"
    test -s "adsefid/build/$asset.asset.php"
done
test -s adsefid/build/style-index.css
test -s adsefid/build/style-index-rtl.css
php -r 'require "adsefid/vendor/autoload.php"; exit(class_exists(Adsefid\WP\Plugin::class) && class_exists(Adsefid\WP\Vendor\Adsefid\Sdk\ClientConfig::class) ? 0 : 1);'
zip -qr adsefid.zip adsefid
mkdir -p "$root/dist"
rsync -a --delete adsefid/ "$root/dist/adsefid/"
mv adsefid.zip "$root/dist/"
echo "Built dist/adsefid.zip"
