#!/bin/sh
# Runs before the web app, queue worker or scheduler (F-018 slice B).
set -e

php artisan storage:link --force >/dev/null 2>&1 || true

# Only the web container migrates (RAKYT_RUN_MIGRATIONS=true in docker-compose.yml),
# so the worker and scheduler never race it.
if [ "${RAKYT_RUN_MIGRATIONS:-false}" = "true" ]; then
    php artisan migrate --force
fi

php artisan optimize

exec "$@"
