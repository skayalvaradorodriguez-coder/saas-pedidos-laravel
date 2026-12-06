# Ejecuta la suite de PHPUnit dentro del contenedor (usa la base saas_pedidos_test).
. "$PSScriptRoot\comun.ps1"
Set-Location $Global:Raiz
Escribir-Paso 'Ejecutando pruebas automaticas (php artisan test)'
$codigo = Ejecutar 'docker compose exec -T app php artisan test' 'pruebas.txt'
if ($codigo -eq 0) { Write-Host 'Todas las pruebas pasaron.' -ForegroundColor Green }
else { Write-Host "Hay pruebas que fallaron (codigo $codigo). Ver resultados\pruebas.txt" -ForegroundColor Red }
exit $codigo
