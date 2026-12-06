# Nuqta POS: one image for the web app, the queue worker and the scheduler.
# Build from the repository root: docker build -f deploy/aws/Dockerfile -t nuqta-pos .

FROM composer:2 AS vendor
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction --ignore-platform-reqs
COPY . .
RUN composer dump-autoload --optimize --no-dev --no-scripts

FROM node:22-alpine AS assets
WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci --no-audit --no-fund
COPY . .
COPY --from=vendor /app/vendor ./vendor
RUN npm run build

FROM ubuntu:24.04
ENV DEBIAN_FRONTEND=noninteractive
RUN apt-get update && apt-get install -y --no-install-recommends \
        php8.3-fpm php8.3-cli php8.3-mysql php8.3-mbstring php8.3-xml php8.3-intl php8.3-bcmath php8.3-zip php8.3-gd php8.3-curl \
        nginx supervisor ca-certificates gosu \
    && rm -rf /var/lib/apt/lists/* /etc/nginx/sites-enabled/default \
    && sed -i 's#^listen = .*#listen = 127.0.0.1:9000#; s#^;clear_env = no#clear_env = no#' /etc/php/8.3/fpm/pool.d/www.conf
COPY deploy/aws/php.ini /etc/php/8.3/fpm/conf.d/99-nuqta.ini
COPY deploy/aws/php.ini /etc/php/8.3/cli/conf.d/99-nuqta.ini
COPY deploy/aws/nginx.conf /etc/nginx/conf.d/nuqta.conf
COPY deploy/aws/supervisord.conf /etc/supervisor/supervisord.conf
COPY deploy/aws/entrypoint.sh /usr/local/bin/nuqta-entrypoint
WORKDIR /var/www/html
COPY --chown=www-data:www-data . .
COPY --chown=www-data:www-data --from=vendor /app/vendor ./vendor
COPY --chown=www-data:www-data --from=assets /app/public/build ./public/build
RUN rm -rf node_modules tests .env bootstrap/cache/*.php && chmod +x /usr/local/bin/nuqta-entrypoint && php artisan package:discover \
    && mkdir -p storage/framework/cache storage/framework/sessions storage/framework/views storage/logs bootstrap/cache /run/php && chown -R www-data:www-data storage bootstrap/cache
EXPOSE 80
ENTRYPOINT ["nuqta-entrypoint"]
CMD ["web"]
