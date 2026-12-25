#!/bin/sh
set -e
cd /var/www/html
if [ -z "$APP_KEY" ]; then echo "APP_KEY is required"; exit 1; fi
php artisan config:cache
php artisan route:cache
php artisan view:cache
if [ "$RUN_MIGRATIONS" = "true" ]; then php artisan migrate --force; fi
if [ "$SEED_DEMO" = "true" ]; then php artisan db:seed --force; fi
exec "$@"
