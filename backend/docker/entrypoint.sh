#!/usr/bin/env bash
set -euo pipefail

PORT="${PORT:-10000}"

# Configure Apache to listen on Render's assigned PORT
sed -i "s/Listen 80/Listen ${PORT}/g" /etc/apache2/ports.conf
sed -i "s/<VirtualHost \*:[0-9]\+>/<VirtualHost *:${PORT}>/g" /etc/apache2/sites-available/000-default.conf

# Ensure APP_KEY is a valid 32-byte base64 key for Laravel AES-256-CBC
if [ -n "${APP_KEY:-}" ] && [[ "${APP_KEY}" != base64:* ]] && [ "${#APP_KEY}" -ne 32 ]; then
    export APP_KEY="base64:$(printf '%s' "${APP_KEY}" | openssl dgst -sha256 -binary | base64)"
fi

# Ensure SQLite database file exists when using sqlite driver
if [ "${DB_CONNECTION:-sqlite}" = "sqlite" ]; then
    DB_FILE="${DB_DATABASE:-/var/www/html/database/database.sqlite}"
    mkdir -p "$(dirname "${DB_FILE}")"
    touch "${DB_FILE}"
    chown -R www-data:www-data "$(dirname "${DB_FILE}")"
fi

# Run migrations cleanly
php artisan migrate --force --no-interaction

# Optionally seed demo data once when users table is empty
if [ "${SEED_DEMO_DATA:-false}" = "true" ]; then
    USER_COUNT=$(php -r '
        require "vendor/autoload.php";
        $app = require "bootstrap/app.php";
        $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
        echo App\Models\User::query()->count();
    ')
    if [ "${USER_COUNT}" = "0" ]; then
        php artisan db:seed --force --no-interaction
    fi
fi

# Optimize Laravel caches for production
php artisan config:cache --no-interaction
php artisan route:cache --no-interaction

exec apache2-foreground
