#!/bin/sh
set -e

# Default the queue worker off; production compose sets it true.
export SUPERVISOR_WORKER="${SUPERVISOR_WORKER:-false}"

# Migrate before Octane serves traffic (app container only).
if [ "${RUN_MIGRATIONS:-0}" = "1" ]; then
    php artisan migrate --force --no-interaction
fi

# Link local storage when it is not already linked (S3 deploys skip this).
if [ ! -e public/storage ]; then
    php artisan storage:link --no-interaction || true
fi

# Cache configuration, routes, events, and views for production.
if [ "${APP_ENV:-production}" = "production" ]; then
    php artisan optimize --no-interaction
fi

# Explicit command wins; otherwise run the supervised processes.
if [ "$#" -gt 0 ]; then
    exec "$@"
fi

exec supervisord -c /etc/supervisord.conf
