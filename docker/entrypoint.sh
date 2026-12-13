#!/bin/sh
# Runs before the web app, queue worker or scheduler (F-018 slice B).
set -e

php artisan storage:link --force >/dev/null 2>&1 || true

# Only the web server migrates (RAKYT_RUN_MIGRATIONS=true on the app service in
# docker-compose.yml), so the worker and scheduler never race it, and one-off
# commands such as `docker compose run --rm --no-deps app php artisan key:generate`
# run without a database.
if [ "${RAKYT_RUN_MIGRATIONS:-false}" = "true" ] && [ "$1" = "frankenphp" ]; then
    php artisan migrate --force
fi

php artisan optimize

exec "$@"
