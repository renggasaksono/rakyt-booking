# Self-hosted Rakyt Booking (F-018 slice B, ADR-0043).
# One image runs the web app, the queue worker and the scheduler
# (docker-compose.yml picks the command). PHP 8.4 + FrankenPHP (Caddy).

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
RUN composer install --no-dev --no-interaction --no-progress --prefer-dist --optimize-autoloader --no-scripts

# --- Runtime ----------------------------------------------------------------
FROM dunglas/frankenphp:1-php8.4 AS app
WORKDIR /app

RUN install-php-extensions pdo_pgsql gd exif intl mbstring zip pcntl opcache

ENV SERVER_NAME=":80" \
    APP_ENV=production \
    APP_DEBUG=false \
    LOG_CHANNEL=stderr

COPY . .
COPY --from=vendor /app/vendor ./vendor
COPY --from=assets /app/public/build ./public/build
COPY docker/entrypoint.sh /usr/local/bin/rakyt-entrypoint

RUN chmod +x /usr/local/bin/rakyt-entrypoint \
    && php artisan package:discover --ansi \
    && chown -R www-data:www-data storage bootstrap/cache

ENTRYPOINT ["rakyt-entrypoint"]
CMD ["frankenphp", "run", "--config", "/etc/caddy/Caddyfile"]
