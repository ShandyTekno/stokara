#!/usr/bin/env bash
set -euo pipefail

PORT="${PORT:-3000}"

# Bind Apache to Render's dynamic PORT
sed -ri "s/^Listen [0-9]+/Listen ${PORT}/" /etc/apache2/ports.conf
sed -ri "s/<VirtualHost \*:[0-9]+>/<VirtualHost *:${PORT}>/" /etc/apache2/sites-available/000-default.conf

# Ensure writable Laravel runtime directories exist
mkdir -p \
    /var/www/html/storage/app/public \
    /var/www/html/storage/framework/cache/data \
    /var/www/html/storage/framework/sessions \
    /var/www/html/storage/framework/views \
    /var/www/html/storage/logs \
    /var/www/html/bootstrap/cache

chown -R www-data:www-data /var/www/html/storage /var/www/html/bootstrap/cache
chmod -R 775 /var/www/html/storage /var/www/html/bootstrap/cache

# Create public storage symlink if missing
php artisan storage:link --force || true

# Cache configuration, routes, and views for fast production responses
php artisan config:cache
php artisan route:cache
php artisan view:cache

# Apply any pending database migrations safely
if [ "${RUN_MIGRATIONS:-true}" = "true" ]; then
    php artisan migrate --force
fi

# Optionally seed presentation demo data once if empty
if [ "${SEED_DEMO:-false}" = "true" ]; then
    php artisan stokara:seed-demo-if-empty
fi

exec apache2-foreground
