# Production-like image for the API. PHP's built-in server with PHP_CLI_SERVER_WORKERS serves
# requests in parallel, which is enough for local load and the concurrency demo; put php-fpm +
# nginx (or Laravel Octane) in front for real production traffic.
FROM php:8.4-cli-alpine

RUN apk add --no-cache postgresql-libs libzip \
    && apk add --no-cache --virtual .build-deps $PHPIZE_DEPS postgresql-dev libzip-dev \
    && docker-php-ext-install pdo_pgsql zip pcntl \
    && pecl install redis \
    && docker-php-ext-enable redis \
    && apk del .build-deps

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction

COPY . .
# --no-scripts: the app refuses to boot without its runtime env, which a build does not have.
# Laravel builds the package manifest on first boot instead.
RUN composer dump-autoload --optimize --no-dev --no-scripts \
    && rm -f .env \
    && chown -R www-data:www-data storage bootstrap/cache

USER www-data
ENV PHP_CLI_SERVER_WORKERS=24
EXPOSE 8000
CMD ["php", "artisan", "serve", "--host=0.0.0.0", "--port=8000"]
