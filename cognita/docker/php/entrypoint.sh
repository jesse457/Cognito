#!/bin/sh
set -e

# Migrations run once, from the app container only (RUN_MIGRATIONS=1);
# queue workers sharing this image must not race them.
if [ "${RUN_MIGRATIONS:-0}" = "1" ]; then
    php artisan migrate --force --no-interaction
fi

# Public storage symlink expects the local disk layout; S3 deployments
# do not use it, and the guard keeps restarts idempotent either way.
if [ ! -e public/storage ]; then
    php artisan storage:link --no-interaction || true
fi

# Sync the baked frontend build into the public volume nginx serves.
if [ -d /opt/public/build ]; then
    mkdir -p public/build
    cp -a /opt/public/build/. public/build/
fi

exec "$@"
