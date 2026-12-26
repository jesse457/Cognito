# syntax=docker/dockerfile:1

# PHP dependencies (installed without scripts; runtime image adds extensions).
FROM composer:2.7 AS vendor
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install \
    --no-dev \
    --no-interaction \
    --no-plugins \
    --no-scripts \
    --prefer-dist \
    --ignore-platform-reqs

# Frontend assets.
FROM node:20-alpine AS frontend
WORKDIR /app
COPY . .
RUN npm ci && npm run build

# Runtime: FrankenPHP serving Laravel Octane on port 8000.
FROM dunglas/frankenphp:1.13.4-php8.4.27-alpine AS runner

RUN apk add --no-cache supervisor curl && \
    install-php-extensions \
    pdo_pgsql \
    pdo_mysql \
    pcntl \
    bcmath \
    gd \
    intl \
    zip \
    opcache \
    redis-6.3.0 \
    exif

RUN mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini" && \
    printf 'opcache.validate_timestamps=0\n' > "$PHP_INI_DIR/conf.d/99-opcache-production.ini"

WORKDIR /var/www/html

# Writable by the www-data runtime user (Octane writes its worker file in public/).
COPY . .
COPY --from=vendor /app/vendor ./vendor
COPY --from=frontend /app/public/build ./public/build
COPY docker/supervisord.conf /etc/supervisord.conf
COPY docker/php/entrypoint.sh /usr/local/bin/entrypoint
RUN chmod +x /usr/local/bin/entrypoint

RUN mkdir -p /var/log/supervisor /run storage/logs storage/app storage/framework/cache storage/framework/sessions storage/framework/views bootstrap/cache && \
    chown -R www-data:www-data \
    storage \
    bootstrap/cache \
    vendor \
    public \
    /var/log/supervisor \
    /run \
    /tmp

USER www-data

HEALTHCHECK --interval=30s --timeout=5s --start-period=10s --retries=3 \
    CMD curl -f http://localhost:8000/up || exit 1

EXPOSE 8000

ENTRYPOINT ["/usr/local/bin/entrypoint"]
