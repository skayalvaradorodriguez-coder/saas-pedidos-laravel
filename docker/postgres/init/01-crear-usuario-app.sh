#!/bin/sh
# Se ejecuta SOLO la primera vez que se crea el volumen de PostgreSQL.
# Las credenciales llegan por variables de entorno (archivo .env inyectado con env_file);
# no hay ninguna contraseña escrita en el repositorio.
#
# 1) Usuario de la aplicación SIN privilegios de superusuario. Importante para la
#    Row Level Security: PostgreSQL ignora las políticas RLS para los superusuarios.
# 2) La base de la demo pasa a ser de ese usuario (puede crear tablas en public).
# 3) Base separada para las pruebas automáticas (php artisan test).
set -e
: "${DB_USERNAME:?Falta DB_USERNAME en .env}"
: "${DB_PASSWORD:?Falta DB_PASSWORD en .env}"

psql -v ON_ERROR_STOP=1 --username "$POSTGRES_USER" --dbname "$POSTGRES_DB" \
     -v app_user="$DB_USERNAME" -v app_pass="$DB_PASSWORD" -v app_db="$POSTGRES_DB" <<'EOSQL'
CREATE ROLE :"app_user" LOGIN PASSWORD :'app_pass' NOSUPERUSER NOCREATEDB NOCREATEROLE;
ALTER DATABASE :"app_db" OWNER TO :"app_user";
CREATE DATABASE saas_pedidos_test OWNER :"app_user";
EOSQL
