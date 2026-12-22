# Compara la API ANTES y DESPUES de las optimizaciones con las mismas condiciones
# (mismos datos, misma cantidad de solicitudes, mismo equipo).
#   ANTES  : QUERY_OPTIMIZATIONS=false (sin carga anticipada -> N+1) y sin la migracion de indices
#   DESPUES: QUERY_OPTIMIZATIONS=true y con los indices
param([int]$N = 50, [string]$BaseUrl = 'http://127.0.0.1:8080')
$Global:BaseUrl = $BaseUrl
. "$PSScriptRoot\comun.ps1"
Set-Location $Global:Raiz

function Reiniciar-App([string]$Optimizar) {
    $env:QUERY_OPTIMIZATIONS = $Optimizar
    # Sincrono: compose recrea el contenedor (cambio de variable) antes de devolver el control
    [void](Ejecutar 'docker compose up -d api')
    $reloj = [System.Diagnostics.Stopwatch]::StartNew()
    [void](Esperar-Health $reloj)
    $valor = ("" + (docker compose exec -T api printenv QUERY_OPTIMIZATIONS)).Trim()
    Write-Host "  App reiniciada con QUERY_OPTIMIZATIONS=$valor" -ForegroundColor Gray
}

Escribir-Paso 'ANTES: sin carga anticipada y sin indices de rendimiento'
Reiniciar-App 'false'
[void](Ejecutar 'docker compose exec -T api php artisan migrate:rollback --step=1 --force')
& "$PSScriptRoot\medir-api.ps1" -N $N -BaseUrl $BaseUrl -Etiqueta 'antes'

Escribir-Paso 'DESPUES: con carga anticipada (eager loading) e indices'
[void](Ejecutar 'docker compose exec -T api php artisan migrate --force')
Reiniciar-App 'true'
& "$PSScriptRoot\medir-api.ps1" -N $N -BaseUrl $BaseUrl -Etiqueta 'despues'
Remove-Item Env:QUERY_OPTIMIZATIONS -ErrorAction SilentlyContinue

$antes = Get-Content (Join-Path $Global:Resultados 'api-antes.json') -Raw -Encoding UTF8 | ConvertFrom-Json
$despues = Get-Content (Join-Path $Global:Resultados 'api-despues.json') -Raw -Encoding UTF8 | ConvertFrom-Json

$md = "| Endpoint | n | Mediana antes (ms) | Mediana despues (ms) | Max antes (ms) | Max despues (ms) | Consultas antes | Consultas despues |`n"
$md += "|---|---|---|---|---|---|---|---|`n"
foreach ($a in $antes.resultados) {
    $d = $despues.resultados | Where-Object { $_.nombre -eq $a.nombre }
    $md += "| $($a.endpoint) | $($a.n) | $(Num $a.mediana_ms 2) | $(Num $d.mediana_ms 2) | $(Num $a.max_ms 2) | $(Num $d.max_ms 2) | $($a.consultas_sql) | $($d.consultas_sql) |`n"
}
$ruta = Guardar-Texto $md 'comparacion-optimizacion.md'
Write-Host ''
Write-Host $md
Write-Host "Tabla guardada en $ruta" -ForegroundColor Green

exit 0
