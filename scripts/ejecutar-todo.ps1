# Ejecuta TODO en orden y deja los resultados en la carpeta resultados\:
#   1. Prepara la base de Laravel (solo si falta composer.json)
#   2. Primera construccion + arranque en frio
#   3. Pruebas automaticas
#   4. Prueba de concurrencia
#   5. Arranques posteriores (imagenes listas)
#   6. Medicion de la API antes/despues de la optimizacion
#   7. Demostracion automatica
# Uso:  powershell -ExecutionPolicy Bypass -File .\scripts\ejecutar-todo.ps1
param([int]$N = 50, [switch]$SinPrimeraConstruccion)
. "$PSScriptRoot\comun.ps1"
Set-Location $Global:Raiz
$inicio = Get-Date
$estado = [ordered]@{}

function Paso([string]$Nombre, [scriptblock]$Bloque) {
    Escribir-Paso "PASO: $Nombre"
    $t = [System.Diagnostics.Stopwatch]::StartNew()
    $global:LASTEXITCODE = 0
    & $Bloque
    $ok = ($LASTEXITCODE -eq 0 -or $null -eq $LASTEXITCODE)
    $estado[$Nombre] = [ordered]@{ ok = $ok; codigo = $LASTEXITCODE; duracion_seg = [Math]::Round($t.Elapsed.TotalSeconds, 1) }
    [void](Guardar-Json $estado 'estado-ejecucion.json')
    if (-not $ok) { Write-Host "El paso '$Nombre' termino con codigo $LASTEXITCODE" -ForegroundColor Yellow }
    return $ok
}

Asegurar-Env
docker version --format '{{.Server.Version}}' *> $null
if ($LASTEXITCODE -ne 0) { Write-Host 'Docker no responde. Abre Docker Desktop, espera a que diga "Engine running" y vuelve a ejecutar.' -ForegroundColor Red; exit 1 }

if (-not (Paso 'preparar-proyecto' { & "$PSScriptRoot\preparar-proyecto.ps1" })) { exit 1 }

if ($SinPrimeraConstruccion) {
    [void](Paso 'arranque' {
        [void](Ejecutar 'docker compose up -d --build')
        [void](Esperar-Health ([System.Diagnostics.Stopwatch]::StartNew()))
        $global:LASTEXITCODE = 0
    })
} else {
    if (-not (Paso 'arranque-primera-construccion' { & "$PSScriptRoot\medir-arranque.ps1" -Modo primera })) { exit 1 }
}

[void](Paso 'pruebas' { & "$PSScriptRoot\ejecutar-pruebas.ps1" })
[void](Paso 'concurrencia' { & "$PSScriptRoot\prueba-concurrencia.ps1" })
[void](Paso 'arranques-posteriores' { & "$PSScriptRoot\medir-arranque.ps1" -Modo posterior -Repeticiones 3 })
[void](Paso 'comparar-optimizacion' { & "$PSScriptRoot\comparar-optimizacion.ps1" -N $N })
[void](Paso 'demo' { & "$PSScriptRoot\demo.ps1" -SinPausas })

$estado['duracion_total_min'] = [Math]::Round(((Get-Date) - $inicio).TotalMinutes, 1)
[void](Guardar-Json $estado 'estado-ejecucion.json')
Escribir-Paso 'TERMINADO. Resultados en la carpeta resultados\'
Get-ChildItem $Global:Resultados | Format-Table Name, Length -AutoSize
