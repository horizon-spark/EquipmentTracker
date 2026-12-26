# syntax=docker/dockerfile:1

# --- PHP-зависимости ---------------------------------------------------------
FROM composer:2 AS vendor

WORKDIR /app

COPY composer.json composer.lock ./
COPY artisan ./
COPY app ./app
COPY bootstrap ./bootstrap
COPY config ./config
COPY database ./database
COPY lang ./lang
COPY public ./public
COPY resources ./resources
COPY routes ./routes

# ext-intl нужен Filament в runtime, но не требуется для скачивания пакетов.
RUN composer install \
    --no-dev \
    --no-interaction \
    --no-progress \
    --prefer-dist \
    --no-scripts \
    --optimize-autoloader \
    --classmap-authoritative \
    --ignore-platform-req=ext-intl

# --- Сборка фронтенда --------------------------------------------------------
FROM node:24-alpine AS assets

WORKDIR /app

COPY package.json package-lock.json ./
RUN npm ci --no-audit --no-fund

COPY vite.config.js ./
COPY resources ./resources
COPY app ./app
COPY public ./public
COPY --from=vendor /app/vendor ./vendor

RUN npm run build

# --- Runtime: PHP-FPM + приложение -------------------------------------------
FROM php:8.4-fpm-alpine AS app

ENV COMPOSER_ALLOW_SUPERUSER=1

RUN apk add --no-cache \
        bash \
        sqlite \
        su-exec \
        icu-libs \
        libzip \
        libpng \
        libjpeg-turbo \
        freetype \
    && apk add --no-cache --virtual .build-deps \
        $PHPIZE_DEPS \
        icu-dev \
        libzip-dev \
        libpng-dev \
        libjpeg-turbo-dev \
        freetype-dev \
        sqlite-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j"$(nproc)" bcmath gd intl opcache pcntl pdo_sqlite zip \
    && apk del .build-deps

WORKDIR /var/www/html

COPY --from=vendor /app/vendor ./vendor
COPY . .
COPY --from=assets /app/public/build ./public/build

# Публикуем статические JS/CSS/шрифты Filament в public/ (они не хранятся в git).
RUN php artisan filament:assets --no-interaction

COPY deploy/docker/php.ini /usr/local/etc/php/conf.d/99-app.ini
COPY deploy/docker/zzz-app.conf /usr/local/etc/php-fpm.d/zzz-app.conf
COPY deploy/docker/entrypoint.sh deploy/docker/backup-entrypoint.sh deploy/docker/healthcheck.sh /usr/local/bin/

# Публикуем статические JS/CSS/шрифты Filament в public/ (они не хранятся в git).
# Команда запускается после создания каталогов storage: они исключены из build-контекста.
RUN chmod +x \
        /usr/local/bin/entrypoint.sh \
        /usr/local/bin/backup-entrypoint.sh \
        /usr/local/bin/healthcheck.sh \
    && mkdir -p \
        storage/framework/cache/data \
        storage/framework/sessions \
        storage/framework/views \
        storage/logs \
        storage/app/public \
        storage/app/private \
        bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache \
    && php artisan filament:assets --no-interaction \
    && chown -R www-data:www-data storage bootstrap/cache

EXPOSE 9000

ENTRYPOINT ["/usr/local/bin/entrypoint.sh"]

CMD ["php-fpm"]

# --- Веб-сервер: Caddy -------------------------------------------------------
FROM caddy:2-alpine AS web

COPY --from=app /var/www/html/public /var/www/html/public
COPY deploy/docker/Caddyfile /etc/caddy/Caddyfile
