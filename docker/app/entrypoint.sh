#!/bin/sh
# Arranque de los contenedores api y worker (usuario appuser, sin root).
#   CONTAINER_ROLE=api    → prepara la aplicación (clave, cachés, migraciones, datos demo) y arranca PHP-FPM
#   CONTAINER_ROLE=worker → espera la clave de la API y arranca el comando recibido (php artisan queue:work ...)
set -e
cd /var/www/html

ROLE="${CONTAINER_ROLE:-api}"
log() { echo "[entrypoint:${ROLE}] $(date '+%H:%M:%S') $*"; }

mkdir -p storage/app/private storage/framework/cache/data storage/framework/sessions storage/framework/views

# APP_KEY: se toma del archivo .env (env_file). Si quedó vacía (despliegue limpio a partir de
# .env.example), se genera una clave aleatoria UNA sola vez y se guarda en el volumen privado
# app_storage (permisos 600), compartido con el worker. Nunca se escribe en el repositorio.
if [ -z "${APP_KEY:-}" ]; then
    KEY_FILE=storage/app/private/.app_key
    if [ ! -s "$KEY_FILE" ]; then
        if [ "$ROLE" = "api" ]; then
            umask 077
            php -r 'echo "base64:".base64_encode(random_bytes(32));' > "$KEY_FILE"
            umask 022
            log "APP_KEY vacía en .env: se generó una clave aleatoria en el volumen privado"
        else
            log "Esperando la clave generada por el servicio api..."
            i=0
            while [ ! -s "$KEY_FILE" ] && [ "$i" -lt 60 ]; do sleep 1; i=$((i + 1)); done
        fi
    fi
    APP_KEY="$(cat "$KEY_FILE")"
    export APP_KEY
fi

# En producción la configuración y las vistas se compilan una vez al arrancar.
# (En desarrollo no: las pruebas automáticas necesitan leer su propia configuración.)
if [ "${APP_ENV:-production}" = "production" ]; then
    php artisan config:cache --no-interaction > /dev/null
    [ "$ROLE" = "api" ] && php artisan view:cache --no-interaction > /dev/null
else
    php artisan config:clear --no-interaction > /dev/null
fi

if [ "$ROLE" = "api" ] && [ "${RUN_MIGRATIONS:-true}" = "true" ]; then
    log "Aplicando migraciones"
    php artisan migrate --force --no-interaction
    log "Cargando datos de demostración (solo si la base está vacía)"
    php artisan db:seed --force --no-interaction
fi

log "Iniciando: $*"
exec "$@"
