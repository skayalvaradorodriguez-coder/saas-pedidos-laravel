# Ejecuta la suite de PHPUnit (usa la base saas_pedidos_test).
# La imagen de produccion NO tiene PHPUnit (--no-dev): las pruebas se ejecutan en un contenedor
# temporal de la etapa "dev" (compose.dev.yaml) conectado a la misma red interna.
. "$PSScriptRoot\comun.ps1"
Set-Location $Global:Raiz
Escribir-Paso 'Ejecutando pruebas automaticas (php artisan test)'
$codigo = Ejecutar 'docker compose -f compose.yaml -f compose.dev.yaml run --rm --build --no-deps -e CONTAINER_ROLE=worker api php artisan test' 'pruebas.txt'
if ($codigo -eq 0) { Write-Host 'Todas las pruebas pasaron.' -ForegroundColor Green }
else { Write-Host "Hay pruebas que fallaron (codigo $codigo). Ver resultados\pruebas.txt" -ForegroundColor Red }
exit $codigo
