# Funciones compartidas por los scripts. Compatible con Windows PowerShell 5.1 y PowerShell 7.
$ErrorActionPreference = 'Continue'
[Console]::OutputEncoding = [System.Text.Encoding]::UTF8
$OutputEncoding = [System.Text.Encoding]::UTF8

$Global:Raiz = Split-Path -Parent $PSScriptRoot
$Global:Resultados = Join-Path $Global:Raiz 'resultados'
New-Item -ItemType Directory -Force -Path $Global:Resultados | Out-Null
$Global:Inv = [Globalization.CultureInfo]::InvariantCulture
# Puerto de Nginx: APP_PORT del archivo .env (8080 si no esta definido)
$Global:PuertoApp = 8080
$envArchivo = Join-Path $Global:Raiz '.env'
if (Test-Path $envArchivo) {
    $linea = Select-String -Path $envArchivo -Pattern '^\s*APP_PORT\s*=\s*(\d+)' | Select-Object -First 1
    if ($linea) { $Global:PuertoApp = [int]$linea.Matches[0].Groups[1].Value }
}
if (-not $Global:BaseUrl) { $Global:BaseUrl = 'http://127.0.0.1:' + $Global:PuertoApp }
# Tienda (tenant) usada por defecto en mediciones y demo
if (-not $Global:Tienda) { $Global:Tienda = 'tienda-norte' }

function Escribir-Paso([string]$Texto) {
    Write-Host ''
    Write-Host ("==> " + $Texto) -ForegroundColor Cyan
}

function Num([double]$Valor, [int]$Decimales = 1) {
    return [Math]::Round($Valor, $Decimales).ToString("F$Decimales", $Global:Inv)
}

function Guardar-Json($Objeto, [string]$Nombre) {
    $ruta = Join-Path $Global:Resultados $Nombre
    $json = $Objeto | ConvertTo-Json -Depth 8
    [IO.File]::WriteAllText($ruta, $json, (New-Object System.Text.UTF8Encoding $false))
    return $ruta
}

function Guardar-Texto([string]$Texto, [string]$Nombre) {
    $ruta = Join-Path $Global:Resultados $Nombre
    [IO.File]::WriteAllText($ruta, $Texto, (New-Object System.Text.UTF8Encoding $false))
    return $ruta
}

# Ejecuta un comando de consola a traves de cmd (evita que PowerShell 5.1 trate stderr como error)
# y guarda la salida en resultados\<Log>. Devuelve el codigo de salida.
function Ejecutar([string]$Comando, [string]$Log = '') {
    if ($Log) {
        # Se escribe en UTF-8 (Tee-Object de PowerShell 5.1 usaria UTF-16)
        $ruta = Join-Path $Global:Resultados $Log
        $utf8 = New-Object System.Text.UTF8Encoding $false
        [IO.File]::WriteAllText($ruta, '', $utf8)
        cmd /c "$Comando 2>&1" | ForEach-Object {
            [IO.File]::AppendAllText($ruta, ("" + $_) + "`r`n", $utf8)
            Write-Host $_
        }
    } else {
        cmd /c "$Comando 2>&1" | Out-Host
    }
    return $LASTEXITCODE
}

# Llamada HTTP con curl.exe. Devuelve Codigo, Json (objeto) y Texto.
function Api([string]$Metodo, [string]$Ruta, [string]$Token = '', [string]$Json = '') {
    $a = @('-s', '--noproxy', '*', '-X', $Metodo, '-H', 'Accept: application/json', '-w', "`n%{http_code}")
    if ($Token) { $a += @('-H', "Authorization: Bearer $Token") }
    if ($Json) {
        $tmp = Join-Path $Global:Resultados 'tmp-body.json'
        [IO.File]::WriteAllText($tmp, $Json, (New-Object System.Text.UTF8Encoding $false))
        $a += @('-H', 'Content-Type: application/json', '--data-binary', "@$tmp")
    }
    $salida = @(& curl.exe @a ($Global:BaseUrl + $Ruta))
    $codigo = 0
    if ($salida.Count -gt 0) { [void][int]::TryParse(("" + $salida[-1]).Trim(), [ref]$codigo) }
    $texto = ''
    if ($salida.Count -gt 1) { $texto = ($salida[0..($salida.Count - 2)] -join "`n") }
    $obj = $null
    if ($texto.Trim()) { try { $obj = $texto | ConvertFrom-Json } catch { } }
    return [pscustomobject]@{ Codigo = $codigo; Json = $obj; Texto = $texto }
}

function Iniciar-Sesion([string]$Email, [string]$Password = 'password', [string]$Tienda = $Global:Tienda) {
    $r = Api 'POST' "/api/$Tienda/login" '' ('{"email":"' + $Email + '","password":"' + $Password + '"}')
    if ($r.Codigo -ne 200 -or -not $r.Json.token) { throw "No se pudo iniciar sesion como $Email (HTTP $($r.Codigo)): $($r.Texto)" }
    return $r.Json.token
}

# True si /api/health responde 200 con status=ok y database=ok.
function Probar-Health {
    $salida = @(& curl.exe -s --noproxy '*' -m 3 -w "`n%{http_code}" ($Global:BaseUrl + '/api/health') 2>$null)
    if ($salida.Count -lt 2) { return $false }
    $codigo = ("" + $salida[-1]).Trim()
    $cuerpo = ($salida[0..($salida.Count - 2)] -join '')
    return ($codigo -eq '200' -and $cuerpo -match '"status":"ok"' -and $cuerpo -match '"database":"ok"')
}

# Id del contenedor de un servicio de compose.yaml (api, worker, web, db, redis)
function Id-Servicio([string]$Servicio) {
    return ("" + (docker compose ps -q $Servicio 2>$null)).Trim()
}

function Estado-Servicio([string]$Servicio) {
    $id = Id-Servicio $Servicio
    if (-not $id) { return '' }
    $e = (docker inspect -f '{{if .State.Health}}{{.State.Health.Status}}{{else}}{{.State.Status}}{{end}}' $id 2>$null)
    return ("" + $e).Trim()
}

function Estado-Db { return (Estado-Servicio 'db') }

# Crea .env a partir de .env.example (con contrasenas aleatorias) si todavia no existe
function Asegurar-Env {
    if (-not (Test-Path (Join-Path $Global:Raiz '.env'))) {
        Write-Host 'No existe .env: se crea a partir de .env.example con contrasenas aleatorias' -ForegroundColor Yellow
        & (Join-Path $PSScriptRoot 'generar-env.ps1')
    }
}

# Quien escucha en un puerto del host (proceso de Windows y, si aplica, contenedor que lo publica)
function Duenio-Puerto([int]$Puerto) {
    $c = Get-NetTCPConnection -LocalPort $Puerto -State Listen -ErrorAction SilentlyContinue | Select-Object -First 1
    $cont = (@(docker ps --filter "publish=$Puerto" --format '{{.Names}}' 2>$null) -join ', ')
    $propio = (@(docker ps --filter "publish=$Puerto" --filter ('label=com.docker.compose.project=' + $(if ($Global:ProyectoCompose) { $Global:ProyectoCompose } else { 'saas-pedidos' })) --format '{{.Names}}' 2>$null) -join ', ')
    $proc = ''
    if ($c) { $p = Get-Process -Id $c.OwningProcess -ErrorAction SilentlyContinue; if ($p) { $proc = $p.ProcessName } }
    return [pscustomobject]@{ Proceso = $proc; Contenedores = $cont; DeEsteProyecto = $propio }
}

# Prueba una conexion TCP desde el host. Devuelve $true si el puerto acepta conexiones.
function Puerto-Abierto([string]$HostName, [int]$Puerto, [int]$TimeoutMs = 2000) {
    $c = New-Object System.Net.Sockets.TcpClient
    try {
        $t = $c.BeginConnect($HostName, $Puerto, $null, $null)
        if ($t.AsyncWaitHandle.WaitOne($TimeoutMs) -and $c.Connected) { $c.EndConnect($t); return $true }
        return $false
    } catch { return $false } finally { $c.Close() }
}

# Espera a que /api/health responda correctamente. Registra tambien cuando PostgreSQL paso a "healthy".
function Esperar-Health([System.Diagnostics.Stopwatch]$Reloj, [int]$TimeoutSeg = 900) {
    $intentos = 0
    $dbSeg = $null
    while ($Reloj.Elapsed.TotalSeconds -lt $TimeoutSeg) {
        $intentos++
        if ($null -eq $dbSeg -and (Estado-Db) -eq 'healthy') { $dbSeg = $Reloj.Elapsed.TotalSeconds }
        if (Probar-Health) {
            $t = $Reloj.Elapsed.TotalSeconds
            if ($null -eq $dbSeg) { $dbSeg = $t }
            return [pscustomobject]@{ Segundos = $t; DbHealthySeg = $dbSeg; Intentos = $intentos }
        }
        Start-Sleep -Milliseconds 200
    }
    throw "Se agoto el tiempo ($TimeoutSeg s) esperando $($Global:BaseUrl)/api/health"
}

# docker compose up -d en segundo plano mientras se mide el tiempo hasta /api/health.
function Arrancar-Y-Esperar([System.Diagnostics.Stopwatch]$Reloj, [string[]]$Servicios = @()) {
    $argumentos = @('compose', 'up', '-d') + $Servicios
    $p = Start-Process -FilePath 'docker.exe' -ArgumentList $argumentos -NoNewWindow -PassThru
    $h = Esperar-Health $Reloj
    $p.WaitForExit()
    return $h
}

function Estadisticas([double[]]$Valores) {
    $orden = $Valores | Sort-Object
    $n = $orden.Count
    if ($n % 2 -eq 1) { $mediana = $orden[[int][Math]::Floor($n / 2)] }
    else { $mediana = ($orden[$n / 2 - 1] + $orden[$n / 2]) / 2 }
    $p95 = $orden[[int][Math]::Ceiling(0.95 * $n) - 1]
    return [ordered]@{
        n = $n
        min_ms = [Math]::Round($orden[0], 2)
        mediana_ms = [Math]::Round($mediana, 2)
        p95_ms = [Math]::Round($p95, 2)
        max_ms = [Math]::Round($orden[-1], 2)
        promedio_ms = [Math]::Round((($orden | Measure-Object -Average).Average), 2)
    }
}
