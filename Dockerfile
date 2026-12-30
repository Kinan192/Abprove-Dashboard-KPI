# Image produksi untuk Dokploy (atau Docker biasa): satu container berisi Nginx + PHP-FPM (Laravel),
# server login Better Auth (Node, hanya di loopback) dan scheduler Laravel, diatur oleh supervisord.
# Panduan: docs/deploy/DEPLOY-DOKPLOY.md

# 1. Aset front-end (Vite + Tailwind)
FROM node:22-alpine AS assets
WORKDIR /app
COPY package.json package-lock.json ./
COPY services/auth/package.json services/auth/package.json
RUN npm ci
COPY vite.config.js ./
COPY resources resources
RUN npm run build

# 2. Dependensi produksi server login (tanpa paket pengembangan)
FROM node:22-alpine AS authdeps
WORKDIR /app
COPY package.json package-lock.json ./
COPY services/auth/package.json services/auth/package.json
RUN npm ci --omit=dev

# 3. Runtime
FROM php:8.4-fpm-alpine

RUN apk add --no-cache nginx supervisor nodejs icu-libs libzip \
    && apk add --no-cache --virtual .build-deps $PHPIZE_DEPS icu-dev libzip-dev \
    && docker-php-ext-install -j"$(nproc)" bcmath intl opcache pdo_mysql zip \
    && apk del .build-deps

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY docker/php.ini /usr/local/etc/php/conf.d/zz-app.ini
COPY docker/nginx.conf /etc/nginx/http.d/default.conf
COPY docker/supervisord.conf /etc/supervisord.conf
COPY docker/entrypoint.sh /usr/local/bin/entrypoint
RUN chmod +x /usr/local/bin/entrypoint

WORKDIR /var/www/html

COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction

COPY . .
COPY --from=assets /app/public/build public/build
COPY --from=authdeps /app/node_modules node_modules

RUN composer dump-autoload --optimize --no-dev --no-scripts \
    && mkdir -p storage/app/private storage/framework/cache storage/framework/sessions \
        storage/framework/views storage/logs bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache

EXPOSE 80
HEALTHCHECK --interval=30s --timeout=5s --start-period=60s --retries=3 \
    CMD wget -qO- http://127.0.0.1/up >/dev/null || exit 1

ENTRYPOINT ["entrypoint"]
