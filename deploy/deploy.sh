#!/usr/bin/env bash
# Runs on the shared AWS server, after the workflow has unpacked the build into $APP/site.new.
#   bash deploy.sh basair.azoclinic.duckdns.org
# Touches only $APP, the basair-web container and, on the first run, one block added to the end of the
# shared Caddyfile (backed up, and put back if Caddy refuses it). No other site is changed.
set -euo pipefail
DOMAIN="$1"
APP="${APP:-/home/ubuntu/basair}"
CADDYFILE="${CADDYFILE:-/home/ubuntu/headscale/Caddyfile}"
NETWORK="${NETWORK:-headscale_default}"

for f in index.html sw.js manifest.webmanifest asr/ar.tzf.bin; do
    [ -s "$APP/site.new/$f" ] || { echo "Build is missing $f"; exit 1; }
done

echo "==> New version"
chmod -R a+rX "$APP"
rm -rf "$APP/site.old"
if [ -d "$APP/site" ]; then mv "$APP/site" "$APP/site.old"; fi
mv "$APP/site.new" "$APP/site"

echo "==> Container"
# The image the shared Caddy already runs, so nothing is downloaded.
image="$(sudo docker inspect -f '{{.Image}}' caddy)"
if sudo docker container inspect basair-web >/dev/null 2>&1; then sudo docker rm -f basair-web >/dev/null; fi
sudo docker run -d --name basair-web --restart unless-stopped --memory 128m --network "$NETWORK" \
    -v "$APP:/srv/basair:ro" "$image" caddy run --config /srv/basair/Caddyfile --adapter caddyfile >/dev/null

echo "==> Shared Caddy"
if grep -qF "$DOMAIN {" "$CADDYFILE"; then
    echo "Already serves $DOMAIN."
else
    inner=""
    for m in $(sudo docker inspect -f '{{range .Mounts}}{{.Source}}={{.Destination}} {{end}}' caddy); do
        src="${m%%=*}"; dst="${m#*=}"
        if [ "$src" = "$CADDYFILE" ]; then inner="$dst"; break; fi
        case "$CADDYFILE" in "$src"/*) inner="$dst${CADDYFILE#"$src"}";; esac
    done
    [ -n "$inner" ] || { echo "The shared Caddyfile is not mounted in the caddy container; nothing was changed."; exit 1; }
    backup="$CADDYFILE.bak-basair-$(date +%Y%m%d_%H%M%S)"
    sudo cp -p "$CADDYFILE" "$backup"
    printf '\n# Basair (deploy/aws in hakamiraqi/basair)\n%s {\n\tencode zstd gzip\n\treverse_proxy basair-web:80\n}\n' "$DOMAIN" \
        | sudo tee -a "$CADDYFILE" >/dev/null
    if sudo docker exec caddy caddy validate --config "$inner" --adapter caddyfile >/dev/null 2>&1 \
        && sudo docker exec caddy caddy reload --config "$inner" --adapter caddyfile; then
        echo "Now serves https://$DOMAIN (backup: $backup)."
    else
        echo "Caddy refused the new site; putting the previous Caddyfile back." >&2
        sudo sh -c "cat '$backup' > '$CADDYFILE'"
        sudo docker exec caddy caddy reload --config "$inner" --adapter caddyfile || true
        exit 1
    fi
fi
sudo docker ps --filter name=basair-web --format '{{.Names}} {{.Status}}'
