#!/bin/sh
set -eu

if [ "$#" -ne 1 ]; then
    printf 'Использование: sh tools/deployment/build-shared-release.sh /путь/к/новому-каталогу\n' >&2
    exit 2
fi

project=$(cd "$(dirname "$0")/../.." && pwd -P)
parent=$(cd "$(dirname "$1")" && pwd -P)
release="$parent/$(basename "$1")"
case "$release/" in
    "$project/"*)
        printf 'Выберите каталог выпуска за пределами рабочего дерева.\n' >&2
        exit 2
        ;;
esac

cd "$project"
npm run check:views
composer check-platform-reqs --lock --no-dev
mkdir "$release"

application="$release/jobboard"
web="$release/public_html"
mkdir -p "$web" "$application/bootstrap/cache" "$application/database" \
    "$application/storage/app/private" \
    "$application/storage/app/public" "$application/storage/framework/cache/data" \
    "$application/storage/framework/sessions" "$application/storage/framework/views" \
    "$application/storage/logs"

cp -R app config lang resources routes "$application/"
# The binary is owned by the operator. Its signed build digest belongs to the revision.
apk="${JOBBOARD_PUBLISHER_PROJECT:-$project}/resources/android/jobboard.apk"
test -f "$apk" && test ! -L "$apk" || { echo 'Отсутствует подписанный APK JobBoard' >&2; exit 1; }
cp "$apk" "$application/resources/android/jobboard.apk"
cp artisan composer.json composer.lock .env.example "$application/"
cp bootstrap/app.php bootstrap/providers.php "$application/bootstrap/"
python3 tools/deployment/release_catalog.py "$application/database/data"
cp -R database/factories database/migrations database/seeders "$application/database/"
test -s "$application/resources/contracts/openapi.json"

composer --working-dir="$application" install --no-dev --optimize-autoloader --no-interaction
ASSET_URL= npm run build -- --outDir "$web/build"
test -s "$web/build/manifest.json"
cp public/.htaccess public/index.php public/favicon.png "$web/"
cp public/service-worker.js "$web/"
cp -R public/pwa "$web/pwa"
cp -R public/maps "$web/maps"

printf 'Файлы выпуска готовы: %s\n' "$release"
