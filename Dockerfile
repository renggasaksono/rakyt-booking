# Self-hosted Rakyt Booking (F-018 slice B, ADR-0043).
# One image runs the web app, the queue worker and the scheduler
# (docker-compose.yml picks the command). PHP 8.4 + FrankenPHP (Caddy).
# It is the open core edition: the rakyt.id cloud package (packages/cloud,
# excluded in .dockerignore) is removed, as in CI's `core` job.

# --- Front-end assets -------------------------------------------------------
FROM node:24-alpine AS assets
WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci --ignore-scripts
COPY . .
RUN npm run build

# --- PHP dependencies -------------------------------------------------------
FROM composer:2 AS vendor
WORKDIR /app
COPY . .
RUN composer config --unset repositories.rakyt-cloud \
    && composer remove rakyt/cloud --no-update --no-interaction \
    && composer update rakyt/cloud --no-install --no-interaction --no-progress --no-scripts \
       --ignore-platform-req='ext-*'
# The composer image lacks the app's PHP extensions (intl, gd, …); the runtime
# stage installs them and Composer's platform check verifies them there.
RUN composer install --no-dev --no-interaction --no-progress --prefer-dist --optimize-autoloader --no-scripts \
    --ignore-platform-req='ext-*'

# --- Runtime ----------------------------------------------------------------
FROM dunglas/frankenphp:1-php8.4 AS app
WORKDIR /app

RUN install-php-extensions pdo_pgsql gd exif intl mbstring zip pcntl opcache

ENV SERVER_NAME=":80" \
    APP_ENV=production \
    APP_DEBUG=false \
    LOG_CHANNEL=stderr

COPY . .
COPY --from=vendor /app/composer.json /app/composer.lock ./
COPY --from=vendor /app/vendor ./vendor
COPY --from=assets /app/public/build ./public/build
COPY docker/entrypoint.sh /usr/local/bin/rakyt-entrypoint

RUN chmod +x /usr/local/bin/rakyt-entrypoint \
    && php artisan package:discover --ansi \
    && chown -R www-data:www-data storage bootstrap/cache

ENTRYPOINT ["rakyt-entrypoint"]
CMD ["frankenphp", "run", "--config", "/etc/caddy/Caddyfile"]
