#!/usr/bin/env bash
# Checks the live site: bash deploy/aws/check.sh https://basair.azoclinic.duckdns.org dist
set -euo pipefail
URL="$1"; DIST="$2"; bad=0
for i in $(seq 1 30); do
    if [ "$(curl -s -o /dev/null -w '%{http_code}' "$URL/")" = 200 ]; then break; fi
    sleep 5
done
check() { # path, file, header that must be there
    local h b; h="$(mktemp)"; b="$(mktemp)"
    curl -sS -D "$h" -o "$b" "$URL/$1" || true
    if head -1 "$h" | grep -q ' 200' && cmp -s "$b" "$DIST/$2" && { [ -z "$3" ] || tr -d '\r' < "$h" | grep -qi "^$3"; }
    then echo "ok   /$1  $3"; else echo "FAIL /$1  (wanted: $3)"; cat "$h"; bad=1; fi
}
check '' index.html 'cache-control: no-cache$'
check index.html index.html 'cache-control: no-cache$'
check sw.js sw.js 'cache-control: no-cache$'
check manifest.webmanifest manifest.webmanifest 'cache-control: no-cache$'
check manifest.webmanifest manifest.webmanifest 'content-type: application/manifest+json'
check asr/ar.tzf.bin asr/ar.tzf.bin ''
while read -r f; do check "$f" "$f" 'content-type: application/wasm'; done < <(cd "$DIST" && find . -name '*.wasm' | sed 's#^\./##')
check sw.js sw.js 'permissions-policy: microphone=(self)'
exit $bad
