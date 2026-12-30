#!/usr/bin/env bash
# Builds both apps for the browser into build/webapps/{wameed,partners}, as the server serves them (/wameed/, /partners/):
#   bash tool/web.sh [more flutter flags, such as --dart-define=DEMO=true]
# They call the site they are opened from, so no SERVER is needed.
set -euo pipefail
cd "$(dirname "$0")/.."
out=build/webapps
rm -rf "$out" && mkdir -p "$out"
flags=(--release --no-web-resources-cdn --no-wasm-dry-run "$@")
flutter build web -t lib/main.dart --base-href /wameed/ -o "$out/wameed" "${flags[@]}"
flutter build web -t lib/main_partner.dart --base-href /partners/ -o "$out/partners" "${flags[@]}"

# The partners' app has its own name and icon when it is put on the home screen.
p="$out/partners"
sed -i.bak -e 's/وميض للتوصيل/وميض شركاء/g' -e 's/content="وميض"/content="وميض شركاء"/' -e 's/"short_name": "وميض"/"short_name": "وميض شركاء"/' \
    -e 's/اللي تشتهيه يوصل لباب بيتك/للسواق والمطاعم والمحلات/' "$p/index.html" "$p/manifest.json"
rm -f "$p"/*.bak
cp tool/web_partner/*.png "$p/icons/"
cp tool/web_partner/Icon-192.png "$p/favicon.png"
# Symbols for debugging the drawing engine: nobody downloads them.
find "$out" -name '*.symbols' -delete
du -sh "$out"/*
