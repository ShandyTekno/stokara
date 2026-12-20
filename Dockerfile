# syntax=docker/dockerfile:1

FROM php:8.3-apache-bookworm AS base

WORKDIR /var/www/html

# Install required PHP extensions (PostgreSQL/Supabase, DomPDF, PhpSpreadsheet, OPcache)
COPY --from=mlocati/php-extension-installer:2 /usr/bin/install-php-extensions /usr/local/bin/
RUN install-php-extensions pdo_pgsql pgsql gd zip intl bcmath opcache

# Enable Apache mod_rewrite and configure Laravel public DocumentRoot
RUN a2enmod rewrite headers
COPY docker/apache-vhost.conf /etc/apache2/sites-available/000-default.conf

# Production PHP & Apache tuning (safe for 256MB free containers)
RUN { \
        echo "memory_limit=128M"; \
        echo "upload_max_filesize=10M"; \
        echo "post_max_size=12M"; \
        echo "opcache.enable=1"; \
        echo "opcache.memory_consumption=48"; \
        echo "opcache.max_accelerated_files=8000"; \
        echo "opcache.validate_timestamps=0"; \
    } > /usr/local/etc/php/conf.d/99-stokara.ini \
    && { \
        echo "<IfModule mpm_prefork_module>"; \
        echo "    StartServers 2"; \
        echo "    MinSpareServers 1"; \
        echo "    MaxSpareServers 3"; \
        echo "    MaxRequestWorkers 10"; \
        echo "    MaxConnectionsPerChild 500"; \
        echo "</IfModule>"; \
    } > /etc/apache2/mods-available/mpm_prefork.conf

# Stage 1: Install PHP production dependencies
FROM base AS vendor
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --prefer-dist --no-scripts --optimize-autoloader

# Stage 2: Build Vue + Tailwind production assets via Vite
FROM node:22-alpine AS assets
WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci
COPY resources/ ./resources/
COPY public/ ./public/
COPY vite.config.js tailwind.config.js postcss.config.js jsconfig.json ./
COPY --from=vendor /var/www/html/vendor/tightenco/ziggy ./vendor/tightenco/ziggy
RUN npm run build

# Stage 3: Final production runtime image
FROM base AS runtime
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY . .
COPY --from=vendor /var/www/html/vendor ./vendor
COPY --from=assets /app/public/build ./public/build

# Discover Laravel packages without requiring runtime secrets
RUN composer dump-autoload --optimize --no-dev --no-interaction \
    && php artisan package:discover --ansi \
    && rm -f /usr/bin/composer

COPY docker/entrypoint.sh /usr/local/bin/entrypoint.sh
RUN sed -i 's/\r$//' /usr/local/bin/entrypoint.sh \
    && chmod +x /usr/local/bin/entrypoint.sh

EXPOSE 3000

ENTRYPOINT ["/usr/local/bin/entrypoint.sh"]
