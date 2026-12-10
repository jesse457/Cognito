# syntax=docker/dockerfile:1

# --- Frontend assets ---------------------------------------------------------
FROM node:22-alpine AS assets
WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci --ignore-scripts
COPY . .
RUN npm run build

# --- PHP dependencies --------------------------------------------------------
FROM php:8.4-cli-alpine AS vendor
RUN apk add --no-cache $PHPIZE_DEPS postgresql-dev zip libzip-dev icu-dev oniguruma-dev \
    && docker-php-ext-install pdo_pgsql zip intl mbstring bcmath exif pcntl
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-interaction --prefer-dist

# --- Application -------------------------------------------------------------
FROM php:8.4-fpm-alpine AS app

RUN apk add --no-cache postgresql-dev zip libzip-dev icu-dev oniguruma-dev \
        libpng-dev libjpeg-turbo-dev freetype-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install pdo_pgsql zip intl mbstring bcmath exif pcntl gd \
    && apk add --no-cache --virtual .build-deps $PHPIZE_DEPS \
    && pecl install redis \
    && docker-php-ext-enable redis \
    && apk del .build-deps

WORKDIR /var/www/html

COPY --from=vendor /app/vendor ./vendor
COPY . .
COPY --from=assets /app/public/build ./public/build
# Kept outside public/ so the entrypoint can re-sync it into the shared
# public volume nginx serves from (a mounted volume hides image content).
COPY --from=assets /app/public/build /opt/public/build
RUN composer dump-autoload --optimize --no-dev \
    && mkdir -p storage/app storage/framework/cache storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache \
    && chmod -R ug+rw storage bootstrap/cache

COPY docker/php/entrypoint.sh /usr/local/bin/entrypoint
RUN chmod +x /usr/local/bin/entrypoint

EXPOSE 9000
ENTRYPOINT ["entrypoint"]
CMD ["php-fpm"]
