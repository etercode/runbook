# PHP 8.5.7 (latest) — FPM on Alpine, compatible with Symfony 8.1 (requires PHP >= 8.4)
FROM php:8.5.7-fpm-alpine3.24 AS base

# Build/runtime system dependencies
RUN apk add --no-cache \
        git \
        unzip \
        bash

# Convenient, reliable PHP extension installer
COPY --from=mlocati/php-extension-installer:latest /usr/bin/install-php-extensions /usr/local/bin/

# Extensions: Symfony-recommended (intl) + opcache + zip + PostgreSQL (pdo_pgsql)
RUN install-php-extensions \
        intl \
        opcache \
        zip \
        pdo_pgsql

# Composer (latest)
COPY --from=composer:latest /usr/bin/composer /usr/local/bin/composer

# Recommended PHP settings for Symfony
RUN { \
        echo 'opcache.enable=1'; \
        echo 'opcache.preload_user=www-data'; \
        echo 'opcache.max_accelerated_files=20000'; \
        echo 'realpath_cache_ttl=600'; \
        echo 'memory_limit=256M'; \
        # Media uploads: app caps images at 5M and videos at 50M; keep PHP
        # limits above that so the app validator (not PHP) returns a clean 422.
        # post_max_size must exceed upload_max_filesize for multipart overhead.
        echo 'upload_max_filesize=55M'; \
        echo 'post_max_size=60M'; \
    } > /usr/local/etc/php/conf.d/symfony.ini

WORKDIR /var/www/app

# Local dev: code is bind-mounted from the host.
FROM base AS dev

EXPOSE 9000
CMD ["php-fpm"]

# Production: bake the app into the image.
FROM base AS prod

COPY composer.json composer.lock symfony.lock ./
COPY bin/ bin/
COPY config/ config/
COPY migrations/ migrations/
COPY public/ public/
COPY src/ src/
COPY templates/ templates/
COPY docs/ docs/
COPY .env .env

ENV APP_ENV=prod

RUN composer install --no-dev --optimize-autoloader --no-interaction --no-scripts \
    && mkdir -p var/cache var/log public/uploads \
    && chown -R www-data:www-data var public/uploads

EXPOSE 9000
CMD ["php-fpm"]
