#!/usr/bin/env bash

set -euo pipefail

cd /var/www/html

if [ -z "${APP_KEY:-}" ]; then
    echo "APP_KEY не задан. Создайте .env через ./deploy/docker/init.sh." >&2
    exit 1
fi

mkdir -p \
    storage/framework/cache/data \
    storage/framework/sessions \
    storage/framework/views \
    storage/logs \
    storage/app/public \
    storage/app/private \
    bootstrap/cache \
    /var/lib/equipment-tracker \
    /var/backups/equipment-tracker

touch /var/lib/equipment-tracker/database.sqlite

chown -R www-data:www-data \
    storage \
    bootstrap/cache \
    /var/lib/equipment-tracker \
    /var/backups/equipment-tracker

run_as_app() {
    su-exec www-data "$@"
}

run_as_app php artisan package:discover --ansi --no-interaction
run_as_app php artisan migrate --force --no-interaction
run_as_app php artisan optimize
run_as_app php artisan filament:optimize

exec "$@"
