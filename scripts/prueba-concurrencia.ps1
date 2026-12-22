# Lanza pedidos simultaneos contra el servidor real para un producto con poco stock.
param([int]$Solicitudes = 30, [int]$Stock = 5, [string]$Tienda = 'tienda-norte')
. "$PSScriptRoot\comun.ps1"
Set-Location $Global:Raiz
Escribir-Paso "Prueba de concurrencia en ${Tienda}: $Solicitudes pedidos simultaneos, stock $Stock"
$codigo = Ejecutar "docker compose exec -T api php artisan pedidos:concurrencia --tienda=$Tienda --solicitudes=$Solicitudes --stock=$Stock --url=http://web:8080" 'concurrencia.txt'
exit $codigo
