#!/bin/sh
# Arranque del contenedor de la API.
set -e

echo "[entrypoint] $(date '+%H:%M:%S') Aplicando migraciones..."
php artisan migrate --force --no-interaction

echo "[entrypoint] $(date '+%H:%M:%S') Cargando datos de prueba (solo si la base está vacía)..."
php artisan db:seed --force --no-interaction

echo "[entrypoint] $(date '+%H:%M:%S') Servidor en http://0.0.0.0:8000 con ${PHP_CLI_SERVER_WORKERS} workers"
exec php artisan serve --host=0.0.0.0 --port=8000 --no-reload
