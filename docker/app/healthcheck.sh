#!/bin/sh
# Healthcheck del servicio api: llama a GET /api/health DIRECTAMENTE por FastCGI (sin pasar
# por Nginx) y exige HTTP 200 con "status":"ok" (PostgreSQL y Redis respondiendo).
export SCRIPT_NAME=/index.php \
       SCRIPT_FILENAME=/var/www/html/public/index.php \
       REQUEST_URI=/api/health \
       QUERY_STRING= \
       REQUEST_METHOD=GET \
       SERVER_NAME=localhost \
       SERVER_PORT=80 \
       HTTP_ACCEPT=application/json
respuesta="$(cgi-fcgi -bind -connect 127.0.0.1:9000 2>/dev/null)" || exit 1
echo "$respuesta" | grep -q '"status":"ok"' || exit 1
echo "$respuesta" | grep -qi '^Status: 5' && exit 1
exit 0
