#!/usr/bin/env bash
set -e

PORT="${PORT:-10000}"

# Update Apache listening port to match Render's $PORT
sed -i "s/Listen 80/Listen ${PORT}/g" /etc/apache2/ports.conf
sed -i "s/<VirtualHost \*:80>/<VirtualHost *:${PORT}>/g" /etc/apache2/sites-available/000-default.conf

# Clear stale caches (especially routes-v7.php) and ensure storage link
php artisan optimize:clear || true
php artisan storage:link || true

# Run pending migrations safely if DB is reachable
if [ -n "${DB_HOST}" ]; then
  php artisan migrate --force || echo "Warning: migrate failed or skipped"
fi

# Cache config, routes (933 routes!), and events for fast production boot
php artisan config:cache || true
php artisan route:cache || true
php artisan event:cache || true

exec apache2-foreground
