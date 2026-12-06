# Imagen del SaaS (Laravel 12 + PHP 8.4): API REST + vistas Blade.
FROM php:8.4-cli-bookworm

RUN apt-get update \
    && apt-get install -y --no-install-recommends libpq-dev libzip-dev unzip git curl \
    && docker-php-ext-install -j"$(nproc)" pdo_pgsql pgsql zip pcntl opcache \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY docker/app/php.ini /usr/local/etc/php/conf.d/zz-saas.ini

WORKDIR /var/www/html

# 1) Dependencias (capa en caché mientras composer.lock no cambie)
COPY composer.json composer.lock ./
RUN composer install --no-interaction --prefer-dist --no-scripts --no-autoloader --no-progress

# 2) Código de la aplicación
COPY . .
RUN composer dump-autoload --optimize --no-interaction \
    && touch .env \
    && mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
    && chmod -R 777 storage bootstrap/cache \
    && sed -i 's/\r$//' docker/app/entrypoint.sh

ENV PHP_CLI_SERVER_WORKERS=4
EXPOSE 8000

ENTRYPOINT ["sh", "/var/www/html/docker/app/entrypoint.sh"]
