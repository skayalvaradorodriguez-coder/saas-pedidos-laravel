#!/bin/sh
# Crea .env a partir de .env.example con contraseñas aleatorias y APP_KEY (Linux / macOS).
# Uso: sh scripts/generar-env.sh   (no sobrescribe un .env existente; usa --forzar)
set -e
cd "$(dirname "$0")/.."
if [ -f .env ] && [ "${1:-}" != "--forzar" ]; then
    echo ".env ya existe: no se modifica (usa --forzar para regenerarlo)."
    exit 0
fi
aleatorio() { od -An -tx1 -N24 /dev/urandom | tr -d ' \n'; }
clave_app="base64:$(head -c 32 /dev/urandom | base64 | tr -d '\n')"
: > .env
while IFS= read -r linea || [ -n "$linea" ]; do
    linea="$(printf '%s' "$linea" | tr -d '\r')"
    case "$linea" in
        APP_KEY=) echo "APP_KEY=$clave_app" >> .env ;;
        *=CAMBIAR_*) echo "${linea%%=*}=$(aleatorio)" >> .env ;;
        *) printf '%s\n' "$linea" >> .env ;;
    esac
done < .env.example
chmod 600 .env
echo ".env creado con contraseñas aleatorias."
