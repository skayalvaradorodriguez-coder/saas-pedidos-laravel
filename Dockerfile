# syntax=docker/dockerfile:1
# =============================================================================
# Imagen del SaaS de pedidos (Laravel 12 + PHP 8.4) construida en VARIAS ETAPAS.
# Solo la etapa "runtime" (y "web") llegan a producción: las herramientas de
# compilación, Composer y las dependencias de desarrollo quedan en las etapas
# intermedias y no forman parte de la imagen final.
#
#   php-ext  → compila extensiones de PHP (pdo_pgsql, redis, pcntl, opcache)
#   vendor   → instala dependencias con Composer (--no-dev --optimize-autoloader)
#   runtime  → PHP-FPM Alpine mínimo, usuario sin privilegios "appuser"   (servicios api y worker)
#   web      → Nginx sin privilegios, único punto de entrada HTTP          (servicio web)
#   dev      → solo para desarrollo local y pruebas (compose.dev.yaml)
# =============================================================================
ARG PHP_VERSION=8.4
ARG NGINX_VERSION=1.27

# -----------------------------------------------------------------------------
# Etapa 1 (builder): extensiones de PHP compiladas con las cabeceras y gcc.
# -----------------------------------------------------------------------------
FROM php:${PHP_VERSION}-fpm-alpine AS php-ext
RUN apk add --no-cache --virtual .build-deps $PHPIZE_DEPS postgresql-dev linux-headers \
    && docker-php-ext-install -j"$(nproc)" pdo_pgsql pcntl opcache \
    && pecl install redis \
    && docker-php-ext-enable redis \
    && apk del .build-deps \
    && rm -rf /tmp/pear

# -----------------------------------------------------------------------------
# Etapa 2 (builder): dependencias de Composer SIN paquetes de desarrollo.
# -----------------------------------------------------------------------------
FROM composer:2 AS vendor
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --no-progress --prefer-dist \
        --no-scripts --no-autoloader --ignore-platform-reqs
COPY . .
RUN composer dump-autoload --no-dev --optimize --no-scripts

# -----------------------------------------------------------------------------
# Base de ejecución: PHP-FPM Alpine + solo las bibliotecas que las extensiones
# necesitan en tiempo de ejecución (libpq para PostgreSQL, fcgi para el healthcheck).
# -----------------------------------------------------------------------------
FROM php:${PHP_VERSION}-fpm-alpine AS php-base
RUN apk add --no-cache libpq fcgi \
    && addgroup -S -g 1000 appuser \
    && adduser -S -D -H -u 1000 -G appuser -h /var/www/html -s /sbin/nologin appuser
COPY --from=php-ext /usr/local/lib/php/extensions/ /usr/local/lib/php/extensions/
COPY --from=php-ext /usr/local/etc/php/conf.d/ /usr/local/etc/php/conf.d/
RUN mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"
COPY docker/app/php.ini /usr/local/etc/php/conf.d/zz-saas.ini
COPY docker/app/zz-www.conf /usr/local/etc/php-fpm.d/zz-www.conf
COPY docker/app/entrypoint.sh /usr/local/bin/entrypoint
COPY docker/app/healthcheck.sh /usr/local/bin/healthcheck
RUN sed -i 's/\r$//' /usr/local/bin/entrypoint /usr/local/bin/healthcheck \
    && chmod 755 /usr/local/bin/entrypoint /usr/local/bin/healthcheck
WORKDIR /var/www/html

# -----------------------------------------------------------------------------
# Etapa final (runtime): API Laravel con PHP-FPM, sin root.
# El código pertenece a root y es de solo lectura para appuser; appuser solo
# puede escribir en storage/ y bootstrap/cache/ (lo mínimo que Laravel necesita).
# -----------------------------------------------------------------------------
FROM php-base AS runtime
ENV APP_ENV=production \
    APP_DEBUG=false \
    LOG_CHANNEL=stderr
COPY --from=vendor /app /var/www/html
RUN php artisan package:discover --ansi \
    && mkdir -p storage/app/private storage/app/public storage/logs \
        storage/framework/cache/data storage/framework/sessions storage/framework/views storage/framework/testing \
        bootstrap/cache \
    && chown -R appuser:appuser storage bootstrap/cache \
    && chmod -R u=rwX,g=rX,o= storage bootstrap/cache
USER appuser
EXPOSE 9000
ENTRYPOINT ["entrypoint"]
CMD ["php-fpm", "--nodaemonize"]

# -----------------------------------------------------------------------------
# Servidor web: Nginx sin privilegios (usuario nginx, puerto 8080). Solo contiene
# la carpeta public/ (CSS, openapi.yaml); el PHP lo ejecuta el servicio api por FastCGI.
# -----------------------------------------------------------------------------
FROM nginxinc/nginx-unprivileged:${NGINX_VERSION}-alpine AS web
COPY docker/nginx/default.conf /etc/nginx/conf.d/default.conf
COPY --from=vendor /app/public /var/www/html/public
EXPOSE 8080

# -----------------------------------------------------------------------------
# Desarrollo local (NO se usa en el perfil endurecido): agrega Composer y las
# dependencias de desarrollo (PHPUnit) para ejecutar las pruebas automáticas.
# -----------------------------------------------------------------------------
FROM runtime AS dev
USER root
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
RUN composer install --no-interaction --no-progress --prefer-dist --no-scripts \
    && composer dump-autoload --optimize --no-scripts \
    && chown -R appuser:appuser vendor
USER appuser
