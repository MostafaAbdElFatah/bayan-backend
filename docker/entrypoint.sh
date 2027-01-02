#!/bin/sh
set -eu

role="${CONTAINER_ROLE:-app}"
env_name="${APP_ENV:-local}"

ensure_directories() {
    mkdir -p \
        /var/www/html/storage/app/private \
        /var/www/html/storage/app/public \
        /var/www/html/storage/framework/cache/data \
        /var/www/html/storage/framework/sessions \
        /var/www/html/storage/framework/views \
        /var/www/html/storage/logs \
        /var/www/html/bootstrap/cache

    if [ "$(id -u)" -eq 0 ]; then
        chown -R www-data:www-data /var/www/html/storage /var/www/html/bootstrap/cache 2>/dev/null || true
    fi
}

ensure_directories

if [ "${role}" = "app" ] && [ "${env_name}" = "production" ]; then
    if [ ! -L /var/www/html/public/storage ]; then
        php artisan storage:link --no-interaction || true
    fi

    if [ "${RUN_MIGRATIONS:-false}" = "true" ]; then
        echo "[entrypoint] Running database migrations..."
        php artisan migrate --force --no-interaction
    fi

    echo "[entrypoint] Warming Laravel and Spatie caches..."
    php artisan config:cache --no-interaction
    php artisan route:cache --no-interaction
    php artisan view:cache --no-interaction
    php artisan event:cache --no-interaction
    php artisan permission:cache-reset --no-interaction || true
fi

exec "$@"
