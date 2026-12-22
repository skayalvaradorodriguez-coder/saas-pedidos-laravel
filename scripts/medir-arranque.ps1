# Mide el arranque en frio: desde el comando de arranque hasta que GET /api/health responde
# 200 con la base de datos lista.
#   -Modo primera   : borra contenedores, volumen e imagenes y construye desde cero
#   -Modo posterior : arranques con las imagenes ya construidas (docker compose down + up -d)
#   -Modo todo      : ambos
param(
    [ValidateSet('todo', 'primera', 'posterior')][string]$Modo = 'todo',
    [int]$Repeticiones = 3,
    [switch]$ConservarImagenesBase,
    [string]$BaseUrl = 'http://127.0.0.1:8080'
)
$Global:BaseUrl = $BaseUrl
. "$PSScriptRoot\comun.ps1"
Set-Location $Global:Raiz
Asegurar-Env

$archivo = Join-Path $Global:Resultados 'arranque.json'
$res = [ordered]@{
    fecha = (Get-Date).ToString('yyyy-MM-dd HH:mm:ss')
    equipo = $env:COMPUTERNAME
    docker = ("" + (docker version --format '{{.Server.Version}}' 2>$null)).Trim()
    primera_construccion = $null
    arranques_posteriores = @()
}
if (Test-Path $archivo) {
    $previo = Get-Content $archivo -Raw -Encoding UTF8 | ConvertFrom-Json
    if ($Modo -eq 'posterior' -and $previo.primera_construccion) { $res.primera_construccion = $previo.primera_construccion }
    if ($Modo -eq 'primera' -and $previo.arranques_posteriores) { $res.arranques_posteriores = @($previo.arranques_posteriores) }
}

if ($Modo -in @('todo', 'primera')) {
    Escribir-Paso 'PRIMERA CONSTRUCCION: borrando contenedores, volumen, imagenes y cache de construccion'
    [void](Ejecutar 'docker compose down -v --remove-orphans')
    [void](Ejecutar 'docker image rm -f saas-pedidos-api:1.0 saas-pedidos-web:1.0 saas-pedidos-db:1.0')
    if (-not $ConservarImagenesBase) { [void](Ejecutar 'docker image rm -f php:8.4-fpm-alpine composer:2 nginxinc/nginx-unprivileged:1.27-alpine postgres:16-alpine redis:7.4-alpine') }
    [void](Ejecutar 'docker builder prune -af')

    Escribir-Paso 'Construyendo las imagenes (docker compose build)'
    $reloj = [System.Diagnostics.Stopwatch]::StartNew()
    $codigo = Ejecutar 'docker compose build' 'log-build.txt'
    if ($codigo -ne 0) { Write-Host 'ERROR en docker compose build. Ver resultados\log-build.txt' -ForegroundColor Red; exit 1 }
    $tBuild = $reloj.Elapsed.TotalSeconds

    Escribir-Paso 'Arrancando (docker compose up -d) y esperando /api/health'
    $h = Arrancar-Y-Esperar $reloj
    $res.primera_construccion = [ordered]@{
        construccion_imagen_seg = [Math]::Round($tBuild, 2)
        arranque_tras_construccion_seg = [Math]::Round($h.Segundos - $tBuild, 2)
        total_hasta_health_seg = [Math]::Round($h.Segundos, 2)
        postgres_healthy_desde_inicio_seg = [Math]::Round($h.DbHealthySeg, 2)
        nota = 'Incluye descarga de imagenes base, creacion del volumen de PostgreSQL, migraciones y seed inicial.'
    }
    Write-Host ("Construccion: {0} s | Arranque tras construir: {1} s | TOTAL hasta health: {2} s" -f (Num $tBuild), (Num ($h.Segundos - $tBuild)), (Num $h.Segundos)) -ForegroundColor Green
    [void](Guardar-Json $res 'arranque.json')
}

if ($Modo -in @('todo', 'posterior')) {
    $lista = @()
    for ($i = 1; $i -le $Repeticiones; $i++) {
        Escribir-Paso "ARRANQUE POSTERIOR $i/$Repeticiones (imagenes listas, datos conservados)"
        [void](Ejecutar 'docker compose down')
        $reloj = [System.Diagnostics.Stopwatch]::StartNew()
        $h = Arrancar-Y-Esperar $reloj
        $lista += [ordered]@{
            repeticion = $i
            total_hasta_health_seg = [Math]::Round($h.Segundos, 2)
            postgres_healthy_seg = [Math]::Round($h.DbHealthySeg, 2)
        }
        Write-Host ("Listo en {0} s (PostgreSQL healthy a los {1} s)" -f (Num $h.Segundos 2), (Num $h.DbHealthySeg 2)) -ForegroundColor Green
    }
    $res.arranques_posteriores = $lista
    $tiempos = [double[]]($lista | ForEach-Object { $_.total_hasta_health_seg })
    $res['arranque_posterior_mediana_seg'] = (Estadisticas $tiempos).mediana_ms
}

$ruta = Guardar-Json $res 'arranque.json'
Write-Host ''
Write-Host "Resultados guardados en $ruta" -ForegroundColor Green

exit 0
