# Ejecuta la suite de PHPUnit (usa la base saas_pedidos_test).
# La imagen de produccion NO tiene PHPUnit (--no-dev): las pruebas se ejecutan en un contenedor
# temporal de la etapa "dev" (compose.dev.yaml) conectado a la misma red interna.
# Se usa -u root solo en este contenedor de pruebas: en Windows la carpeta montada del
# codigo no es escribible por appuser (bootstrap/cache). Produccion sigue sin root.
. "$PSScriptRoot\comun.ps1"
Set-Location $Global:Raiz
Escribir-Paso 'Ejecutando pruebas automaticas (php artisan test)'
$codigo = Ejecutar 'docker compose -f compose.yaml -f compose.dev.yaml run --rm --build --no-deps -u root -e CONTAINER_ROLE=worker api php artisan test' 'pruebas.txt'
if ($codigo -eq 0) { Write-Host 'Todas las pruebas pasaron.' -ForegroundColor Green }
else { Write-Host "Hay pruebas que fallaron (codigo $codigo). Ver resultados\pruebas.txt" -ForegroundColor Red }
exit $codigo
