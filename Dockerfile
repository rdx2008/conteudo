# syntax=docker/dockerfile:1

# ── 1. Front-end (Vite + Vue + Tailwind) ─────────────────────────────
FROM node:22-alpine AS assets
WORKDIR /app

COPY package.json package-lock.json ./
RUN npm ci --no-audit --no-fund

COPY vite.config.js ./
COPY scripts ./scripts
COPY resources ./resources
RUN npm run build

# ── 2. Aplicação (PHP-FPM + Nginx) ───────────────────────────────────
# serversideup/php: imagem de produção para Laravel, roda sem root na
# porta 8080 e já traz healthchecks para Horizon e Scheduler.
FROM serversideup/php:8.4-fpm-nginx-alpine AS app

USER root
RUN install-php-extensions intl pcntl bcmath gd exif redis pdo_pgsql
# pg_dump/pg_restore/psql para o backup (backup:database, backup:verify).
RUN apk add --no-cache postgresql16-client

COPY --chmod=755 docker/entrypoint.d/ /etc/entrypoint.d/

USER www-data
WORKDIR /var/www/html

# Dependências primeiro para aproveitar o cache de camadas.
COPY --chown=www-data:www-data composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction --no-progress

COPY --chown=www-data:www-data . .
COPY --from=assets --chown=www-data:www-data /app/public/build ./public/build

RUN composer dump-autoload --optimize --classmap-authoritative --no-dev \
    && php artisan package:discover --ansi \
    && php artisan filament:assets \
    && rm -rf tests .github docker

ENV PHP_OPCACHE_ENABLE=1 \
    HEALTHCHECK_PATH=/up \
    LOG_CHANNEL=stderr
