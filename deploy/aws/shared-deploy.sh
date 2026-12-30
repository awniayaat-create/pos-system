#!/usr/bin/env bash
# Runs on the shared AWS server after the image is loaded (called by .github/workflows/deploy-aws.yml).
#   bash deploy/aws/shared-deploy.sh pos.azoclinic.duckdns.org
# First run: makes deploy/aws/.env with random secrets, adds the site to the shared Caddy, creates the
# owner and keeps the first password in ~/nuqta-owner-password.txt (server only). Later runs: update.
set -euo pipefail
DOMAIN="${1:-pos.azoclinic.duckdns.org}"
OWNER_EMAIL="${OWNER_EMAIL:-owner@nuqta.local}"
CADDYFILE="${CADDYFILE:-/home/ubuntu/headscale/Caddyfile}"
HERE="$(cd "$(dirname "$0")" && pwd)"
cd "$HERE"
dc() { sudo docker compose -f docker-compose.shared.yml "$@"; }
# /download serves this folder; the app builds are uploaded into it by GitHub Actions.
mkdir -p "$HERE/../../downloads" "$HERE/../../webapps"
[ -f "$HERE/../../downloads/releases.json" ] || echo '{}' > "$HERE/../../downloads/releases.json"
set_env() { sed -i "s#^$1=.*#$1=$2#" .env; }

if [ ! -f .env ]; then
    echo "==> Settings (deploy/aws/.env)"
    cp .env.production.example .env
    set_env APP_KEY "base64:$(openssl rand -base64 32)"
    set_env DB_PASSWORD "$(openssl rand -hex 16)"
    set_env DB_ROOT_PASSWORD "$(openssl rand -hex 16)"
    set_env SEED_DEMO false
fi
set_env SITE_ADDRESS "$DOMAIN"
set_env APP_URL "https://$DOMAIN"
set_env SESSION_SECURE_COOKIE true
chmod 600 .env

echo "==> Database backup before updating"
mkdir -p /home/ubuntu/nuqta-backups
if sudo docker ps --format '{{.Names}}' | grep -qx nuqta-db; then
    dc exec -T db sh -c 'exec mysqldump --single-transaction -uroot -p"$MYSQL_ROOT_PASSWORD" "$MYSQL_DATABASE"' \
        | gzip > "/home/ubuntu/nuqta-backups/nuqta-$(date +%F_%H%M).sql.gz" || echo "backup failed (continuing)"
fi

echo "==> Starting"
dc up -d --remove-orphans
sudo docker image prune -f >/dev/null

echo "==> Daily database backup (03:30, last 14 days in /home/ubuntu/nuqta-backups)"
sudo tee /etc/cron.d/nuqta-backup >/dev/null <<CRON
30 3 * * * root cd $HERE && docker compose -f docker-compose.shared.yml exec -T db sh -c 'exec mysqldump --single-transaction -uroot -p"\$MYSQL_ROOT_PASSWORD" "\$MYSQL_DATABASE"' | gzip > /home/ubuntu/nuqta-backups/nuqta-\$(date +\%F).sql.gz && find /home/ubuntu/nuqta-backups -name '*.sql.gz' -mtime +14 -delete
CRON

echo "==> Shared Caddy"
if grep -q "^$DOMAIN" "$CADDYFILE"; then
    echo "Caddy already serves $DOMAIN."
else
    inner=""
    for m in $(sudo docker inspect -f '{{range .Mounts}}{{.Source}}={{.Destination}} {{end}}' caddy); do
        src="${m%%=*}"; dst="${m#*=}"
        if [ "$src" = "$CADDYFILE" ]; then inner="$dst"; break; fi
        case "$CADDYFILE" in "$src"/*) inner="$dst${CADDYFILE#"$src"}";; esac
    done
    [ -n "$inner" ] || inner=/etc/caddy/Caddyfile
    backup="$CADDYFILE.bak-nuqta-$(date +%Y%m%d_%H%M%S)"
    sudo cp -p "$CADDYFILE" "$backup"
    printf '\n# Nuqta POS (deploy/aws in awniayaat-create/pos-system)\n%s {\n\tencode zstd gzip\n\treverse_proxy nuqta-app:80\n}\n' "$DOMAIN" \
        | sudo tee -a "$CADDYFILE" >/dev/null
    if sudo docker exec caddy caddy validate --config "$inner" --adapter caddyfile >/dev/null 2>&1 \
        && sudo docker exec caddy caddy reload --config "$inner" --adapter caddyfile; then
        echo "Caddy now serves https://$DOMAIN (backup: $backup)."
    else
        echo "Caddy rejected the new site; restoring the previous Caddyfile." >&2
        sudo sh -c "cat '$backup' > '$CADDYFILE'"
        sudo docker exec caddy caddy reload --config "$inner" --adapter caddyfile || true
        exit 1
    fi
fi

echo "==> Waiting for the app"
ok=false
for i in $(seq 1 60); do
    if dc exec -T app php -r 'exit(@file_get_contents("http://127.0.0.1/login") ? 0 : 1);' >/dev/null 2>&1; then ok=true; break; fi
    sleep 5
done
$ok || { echo "App not answering."; dc ps; dc logs --tail 80 app; exit 1; }

PWFILE=/home/ubuntu/nuqta-owner-password.txt
out="$(dc exec -T app php artisan pos:owner "$OWNER_EMAIL" --if-none)"
if echo "$out" | grep -q '^Password:'; then
    printf '%s\n' "https://$DOMAIN" "$out" > "$PWFILE" && chmod 600 "$PWFILE"
    # This repository is private, so the first password is shown once here as well. Change it after signing in.
    echo "Owner created (also saved on the server in $PWFILE):"; echo "$out"
else
    echo "$out"
fi
free -m
dc ps
