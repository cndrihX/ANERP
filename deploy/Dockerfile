FROM composer:2 AS composer-bin
FROM php:8.4-fpm-bookworm AS app

RUN apt-get update && apt-get upgrade -y && apt-get install -y --no-install-recommends git unzip curl gnupg ca-certificates iputils-ping dnsutils libpq-dev libsqlite3-dev libzip-dev libicu-dev libonig-dev \
 && curl -fsSL https://www.postgresql.org/media/keys/ACCC4CF8.asc | gpg --dearmor -o /usr/share/keyrings/postgresql.gpg \
 && echo 'deb [signed-by=/usr/share/keyrings/postgresql.gpg] https://apt.postgresql.org/pub/repos/apt bookworm-pgdg main' > /etc/apt/sources.list.d/pgdg.list \
 && apt-get update && apt-get install -y --no-install-recommends postgresql-client-17 \
 && docker-php-ext-install pdo_pgsql pdo_sqlite pgsql intl mbstring bcmath opcache zip \
 && pecl install redis && docker-php-ext-enable redis \
 && rm -rf /var/lib/apt/lists/*

COPY --from=composer-bin /usr/bin/composer /usr/bin/composer
WORKDIR /var/www/html
ENV COMPOSER_ALLOW_SUPERUSER=1
RUN composer create-project laravel/laravel:^13.0 . --no-interaction --prefer-dist --no-progress --no-security-blocking
COPY app/ app/
COPY config/anerp.php config/anerp.php
COPY config/industry_blueprints.php config/industry_blueprints.php
COPY deploy/license-public-key.pem config/anerp-license-public-key.pem
COPY deploy/license-staging-public-key.pem config/anerp-license-staging-public-key.pem
COPY routes/ routes/
COPY database/ database/
COPY resources/ resources/
COPY deploy/php/zz-anerp.ini /usr/local/etc/php/conf.d/zz-anerp.ini
RUN mkdir -p storage/framework/cache storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
 && chown -R www-data:www-data storage bootstrap/cache
EXPOSE 9000
CMD ["php-fpm"]

FROM nginx:stable-alpine3.24 AS web
RUN apk update && apk upgrade --no-cache
COPY --from=app /var/www/html/public /var/www/html/public
COPY deploy/nginx/default.conf /etc/nginx/conf.d/default.conf
EXPOSE 80
