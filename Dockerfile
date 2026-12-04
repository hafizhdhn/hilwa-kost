# Hilwa Kost untuk Vercel Container Runtime (FrankenPHP, PHP 8.4).
# Variabel lingkungan dari Vercel dipasang saat container dijalankan, jadi config TIDAK di-cache saat build.

# 1. Dependensi PHP tanpa paket pengembangan
FROM dunglas/frankenphp:1-php8.4-bookworm AS dasar
RUN install-php-extensions pdo_pgsql gd intl zip bcmath exif opcache
ENV COMPOSER_ALLOW_SUPERUSER=1
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
WORKDIR /app

FROM dasar AS vendor
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-interaction --prefer-dist --optimize-autoloader

# 2. Aset front-end (Tailwind, font lokal) dengan Vite. Tema Filament butuh vendor/filament dan kelas di app/Filament.
FROM node:22-bookworm-slim AS aset
WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci --no-audit --no-fund
COPY --from=vendor /app/vendor/filament ./vendor/filament
COPY .gitignore vite.config.js ./
COPY resources ./resources
COPY app ./app
RUN npm run build

# 3. Image akhir
FROM dasar
ENV APP_ENV=production \
    APP_DEBUG=false \
    LOG_CHANNEL=stderr \
    LOG_LEVEL=warning \
    PORT=80
COPY --from=vendor /app/vendor ./vendor
COPY . .
COPY --from=aset /app/public/build ./public/build
COPY deploy/php.ini /usr/local/etc/php/conf.d/zz-hilwa.ini
COPY deploy/Caddyfile /etc/frankenphp/Caddyfile
RUN composer dump-autoload --no-dev --classmap-authoritative \
    && php artisan package:discover --ansi \
    && php artisan filament:assets \
    && php artisan view:cache \
    && php artisan event:cache \
    && php artisan icons:cache \
    && rm -f .env \
    && mkdir -p storage/framework/cache storage/framework/sessions storage/framework/views storage/logs \
    && chown -R www-data:www-data storage bootstrap/cache /config/caddy /data/caddy
USER www-data
EXPOSE 80
CMD ["frankenphp", "run", "--config", "/etc/frankenphp/Caddyfile"]
