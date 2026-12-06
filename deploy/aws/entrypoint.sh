#!/bin/sh
# web: migrate, cache config, serve. worker / scheduler: the same image running the queue or the schedule.
set -e
cd /var/www/html
role="${1:-web}"

if [ "$role" = "web" ]; then
    php artisan storage:link --force >/dev/null 2>&1 || true
    php artisan migrate --force
    if [ "${SEED_DEMO:-false}" = "true" ] && [ ! -f storage/.seeded ]; then
        php artisan db:seed --force && touch storage/.seeded
    fi
fi
php artisan config:cache
php artisan route:cache
php artisan view:cache
chown -R www-data:www-data storage bootstrap/cache

case "$role" in
    web) exec supervisord -c /etc/supervisor/supervisord.conf ;;
    worker) exec gosu www-data php artisan queue:work --sleep=3 --tries=3 --max-time=3600 ;;
    scheduler) exec gosu www-data php artisan schedule:work ;;
    *) exec "$@" ;;
esac
