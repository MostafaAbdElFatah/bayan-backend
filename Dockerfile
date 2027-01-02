# syntax=docker/dockerfile:1.7

ARG PHP_VERSION=8.5
ARG NODE_VERSION=22

FROM node:${NODE_VERSION}-bookworm-slim AS node-binary
FROM composer:2 AS composer-binary

# -----------------------------------------------------------------------------
# Stage 1: base — Shared PHP 8.5 FPM runtime and extensions
# -----------------------------------------------------------------------------
FROM php:${PHP_VERSION}-fpm-bookworm AS base

WORKDIR /var/www/html

COPY --from=ghcr.io/mlocati/php-extension-installer:latest /usr/bin/install-php-extensions /usr/local/bin/

RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        ca-certificates \
        curl \
        git \
        libfcgi-bin \
        procps \
        unzip \
    && install-php-extensions \
        bcmath \
        intl \
        pcntl \
        pdo_pgsql \
        pgsql \
        redis \
        sockets \
        zip \
    && rm -rf /var/lib/apt/lists/*

COPY docker/php/zz-fpm-pool.conf /usr/local/etc/php-fpm.d/zz-fpm-pool.conf
COPY docker/entrypoint.sh /usr/local/bin/entrypoint.sh
RUN chmod +x /usr/local/bin/entrypoint.sh

EXPOSE 9000

ENTRYPOINT ["/usr/local/bin/entrypoint.sh"]
CMD ["php-fpm"]

# -----------------------------------------------------------------------------
# Stage 2: vendor — Production PHP dependencies via Composer
# -----------------------------------------------------------------------------
FROM base AS vendor

COPY --from=composer-binary /usr/bin/composer /usr/bin/composer

COPY composer.json composer.lock ./
RUN composer install \
    --no-dev \
    --no-interaction \
    --no-progress \
    --no-scripts \
    --prefer-dist

COPY . .

RUN composer dump-autoload --optimize --no-dev --no-scripts --classmap-authoritative \
    && php artisan package:discover --ansi

# -----------------------------------------------------------------------------
# Stage 3: assets — Vite+ production build with PHP 8.5 for Wayfinder
# -----------------------------------------------------------------------------
FROM vendor AS assets

COPY --from=node-binary /usr/local/bin/node /usr/local/bin/node
COPY --from=node-binary /usr/local/lib/node_modules /usr/local/lib/node_modules
RUN ln -sf /usr/local/lib/node_modules/npm/bin/npm-cli.js /usr/local/bin/npm \
    && ln -sf /usr/local/lib/node_modules/npm/bin/npx-cli.js /usr/local/bin/npx

COPY package.json package-lock.json ./
RUN npm ci

ARG VITE_APP_NAME=BAYAN
ENV VITE_APP_NAME=${VITE_APP_NAME}

RUN npm run build

# -----------------------------------------------------------------------------
# Stage 4: dev — Local development runtime (PHP 8.5 + Composer + Node 22)
# -----------------------------------------------------------------------------
FROM base AS dev

ARG WWWUSER=1000
ARG WWWGROUP=1000

COPY --from=composer-binary /usr/bin/composer /usr/bin/composer
COPY --from=node-binary /usr/local/bin/node /usr/local/bin/node
COPY --from=node-binary /usr/local/lib/node_modules /usr/local/lib/node_modules
RUN ln -sf /usr/local/lib/node_modules/npm/bin/npm-cli.js /usr/local/bin/npm \
    && ln -sf /usr/local/lib/node_modules/npm/bin/npx-cli.js /usr/local/bin/npx

COPY docker/php/php.dev.ini /usr/local/etc/php/conf.d/99-bayan.ini

RUN groupmod -o -g "${WWWGROUP}" www-data \
    && usermod -o -u "${WWWUSER}" -g "${WWWGROUP}" www-data \
    && mkdir -p /var/www/html/storage /var/www/html/bootstrap/cache \
    && chown -R www-data:www-data /var/www/html/storage /var/www/html/bootstrap/cache

# -----------------------------------------------------------------------------
# Stage 5: prod — Hardened non-root production PHP-FPM runtime
# -----------------------------------------------------------------------------
FROM base AS prod

ENV APP_ENV=production \
    APP_DEBUG=false \
    CONTAINER_ROLE=app

COPY docker/php/php.prod.ini /usr/local/etc/php/conf.d/99-bayan.ini

COPY --from=vendor --chown=www-data:www-data /var/www/html /var/www/html
COPY --from=assets --chown=www-data:www-data /var/www/html/public/build /var/www/html/public/build

RUN mkdir -p \
        storage/app/private \
        storage/app/public \
        storage/framework/cache/data \
        storage/framework/sessions \
        storage/framework/views \
        storage/logs \
        bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache \
    && chmod -R ug+rwx storage bootstrap/cache

USER www-data

# -----------------------------------------------------------------------------
# Stage 6: nginx — Production web server with baked static Vite assets
# -----------------------------------------------------------------------------
FROM nginx:1.27-alpine AS nginx

COPY docker/nginx/prod.conf /etc/nginx/conf.d/default.conf
COPY --from=assets /var/www/html/public /var/www/html/public

EXPOSE 80

HEALTHCHECK --interval=30s --timeout=5s --start-period=10s --retries=3 \
    CMD wget -qO- http://127.0.0.1/up >/dev/null || exit 1
