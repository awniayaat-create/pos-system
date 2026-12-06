#!/usr/bin/env bash
# Nuqta POS on a fresh Ubuntu server (AWS Lightsail or EC2): Docker, secrets, HTTPS, daily backups.
#   sudo bash deploy/aws/install.sh pos.example.com        # your domain → HTTPS by itself
#   sudo bash deploy/aws/install.sh                        # no domain yet → http://<server IP>
#   --email=you@example.com   the owner's login (a password is made up and printed once)
#   --demo                    load the demo shop instead (owner@nuqta.test / password)
# Running it again is safe: it keeps deploy/aws/.env and updates the app.
set -euo pipefail

DOMAIN=""; DEMO=false; EMAIL=""
for arg in "$@"; do
    case "$arg" in
        --demo) DEMO=true ;;
        --email=*) EMAIL="${arg#--email=}" ;;
        *) DOMAIN="$arg" ;;
    esac
done
[ "$(id -u)" = 0 ] || { echo "Run with sudo."; exit 1; }
HERE="$(cd "$(dirname "$0")" && pwd)"
cd "$HERE"

echo "==> Docker"
if ! command -v docker >/dev/null || ! docker compose version >/dev/null 2>&1; then
    apt-get update -qq
    apt-get install -y -qq docker.io docker-compose-v2 git openssl >/dev/null
    systemctl enable --now docker
fi

# Building the app needs ~2 GB of memory: small servers get swap.
if [ "$(awk '/MemTotal/ {print int($2/1024)}' /proc/meminfo)" -lt 3000 ] && ! swapon --show | grep -q swapfile; then
    echo "==> Swap (2 GB)"
    fallocate -l 2G /swapfile && chmod 600 /swapfile && mkswap /swapfile >/dev/null && swapon /swapfile
    grep -q '^/swapfile' /etc/fstab || echo '/swapfile none swap sw 0 0' >> /etc/fstab
fi

if [ ! -f .env ]; then
    echo "==> Settings (deploy/aws/.env)"
    cp .env.production.example .env
    set_env() { sed -i "s#^$1=.*#$1=$2#" .env; }
    set_env APP_KEY "base64:$(openssl rand -base64 32)"
    set_env DB_PASSWORD "$(openssl rand -hex 16)"
    set_env DB_ROOT_PASSWORD "$(openssl rand -hex 16)"
    set_env SEED_DEMO "$DEMO"
fi
set_env() { sed -i "s#^$1=.*#$1=$2#" .env; }
if [ -n "$DOMAIN" ]; then
    set_env SITE_ADDRESS "$DOMAIN"; set_env APP_URL "https://$DOMAIN"; set_env SESSION_SECURE_COOKIE true
elif grep -q '^SITE_ADDRESS=pos.example.com' .env; then
    IP="$(curl -s --max-time 5 https://checkip.amazonaws.com || hostname -I | awk '{print $1}')"
    set_env SITE_ADDRESS ":80"; set_env APP_URL "http://$IP"; set_env SESSION_SECURE_COOKIE false
fi
chmod 600 .env

echo "==> Building and starting (the first time takes 5–10 minutes)"
docker compose up -d --build
docker image prune -f >/dev/null

echo "==> Daily database backup (03:30, last 14 days in /var/backups/nuqta)"
mkdir -p /var/backups/nuqta
cat > /etc/cron.d/nuqta-backup <<CRON
30 3 * * * root cd $HERE && docker compose exec -T db sh -c 'exec mysqldump --single-transaction -uroot -p"\$MYSQL_ROOT_PASSWORD" "\$MYSQL_DATABASE"' | gzip > /var/backups/nuqta/nuqta-\$(date +\%F).sql.gz && find /var/backups/nuqta -name '*.sql.gz' -mtime +14 -delete
CRON

echo "==> Waiting for the app"
ok=false
for i in $(seq 1 90); do
    if docker compose exec -T app php -r 'exit(@file_get_contents("http://127.0.0.1/login") ? 0 : 1);' >/dev/null 2>&1; then ok=true; break; fi
    sleep 5
done
URL="$(grep '^APP_URL=' .env | cut -d= -f2)"
echo
if $ok; then
    echo "Nuqta POS is running: $URL"
    if grep -q '^SEED_DEMO=true' .env; then
        echo "Demo login: owner@nuqta.test / password (change it now)."
    else
        docker compose exec -T app php artisan pos:owner "${EMAIL:-owner@${DOMAIN:-nuqta.local}}" --if-none
    fi
else
    echo "Not answering yet. Check: cd $HERE && docker compose logs app"
fi
echo "Update later: cd $(cd ../.. && pwd) && git pull && sudo bash deploy/aws/install.sh"
