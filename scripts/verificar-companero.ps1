# AUDITORIA DEL PROYECTO DE UN COMPANERO (Seccion C del informe / Ficha de verificacion).
# Clona su repositorio en una carpeta limpia, crea .env desde .env.example, lo levanta con
# "docker compose up -d --build" y revisa automaticamente los criterios 1 a 8 de la lista de cotejo.
# El criterio 9 (flujo E2E de SU API) se prueba a mano con Postman/Bruno siguiendo su README.
#
# Uso (ajusta los nombres de servicio si su compose.yaml usa otros):
#   powershell -ExecutionPolicy Bypass -File .\scripts\verificar-companero.ps1 `
#       -Repo https://github.com/usuario/proyecto.git -Nombre "Nombre Apellido" `
#       -Api api -Worker worker -Db db -Redis redis -UrlSalud http://127.0.0.1:8080/api/health
param(
    [string]$Repo = '',
    [string]$Nombre = 'Estudiante verificado',
    [string]$Carpeta = '',
    [string]$Api = 'api',
    [string]$Worker = 'worker',
    [string]$Db = 'db',
    [string]$Redis = 'redis',
    [string]$UrlSalud = 'http://127.0.0.1:8080/api/health',
    [switch]$SinPruebaReinicio,
    [switch]$SinPersistencia
)
$ErrorActionPreference = 'Continue'
[Console]::OutputEncoding = [System.Text.Encoding]::UTF8
$propio = Split-Path -Parent $PSScriptRoot
$salidaDir = Join-Path $propio 'resultados\companero'
New-Item -ItemType Directory -Force -Path $salidaDir | Out-Null
$archivo = Join-Path $salidaDir 'verificacion-companero.txt'
$utf8 = New-Object System.Text.UTF8Encoding $false
[IO.File]::WriteAllText($archivo, '', $utf8)
$criterios = New-Object System.Collections.Generic.List[object]

function Anotar([string]$Texto, [string]$Color = '') {
    [IO.File]::AppendAllText($archivo, $Texto + "`r`n", $utf8)
    if ($Color) { Write-Host $Texto -ForegroundColor $Color } else { Write-Host $Texto }
}
function Titulo([string]$Texto) { Anotar ''; Anotar ('=' * 78) 'Cyan'; Anotar $Texto 'Cyan'; Anotar ('=' * 78) 'Cyan' }
function D([string]$Titulo, [string[]]$Argumentos) {
    Anotar ''
    if ($Titulo) { Anotar ('### ' + $Titulo) 'Yellow' }
    Anotar ('PS> docker ' + ($Argumentos -join ' ')) 'DarkGray'
    $s = @(& docker @Argumentos 2>&1 | ForEach-Object { "" + $_ })
    foreach ($l in $s) { Anotar $l }
    return ($s -join "`n")
}
function Silencioso([string[]]$Argumentos) { return ((@(& docker @Argumentos 2>&1 | ForEach-Object { "" + $_ })) -join "`n").Trim() }
function Marcar([int]$N, [string]$Criterio, [string]$Cumple, [string]$Obs) {
    $criterios.Add([pscustomobject]@{ N = $N; Criterio = $Criterio; Cumple = $Cumple; Obs = $Obs })
    $color = switch ($Cumple) { 'Sí' { 'Green' } 'No' { 'Red' } default { 'Yellow' } }
    Anotar ("  >> [{0}] {1}: {2}  ({3})" -f $N, $Criterio, $Cumple, $Obs) $color
}
function Id([string]$S) { return (Silencioso @('compose', 'ps', '-q', $S)) }
function Info([string]$S, [string]$F) { $i = Id $S; if (-not $i) { return '' }; return (Silencioso @('inspect', '-f', $F, $i)) }
function Salud([string]$S) { return (Info $S '{{if .State.Health}}{{.State.Health.Status}}{{else}}{{.State.Status}}{{end}}') }
function Puerto-Abierto([int]$P) {
    $c = New-Object System.Net.Sockets.TcpClient
    try { $t = $c.BeginConnect('127.0.0.1', $P, $null, $null); return ($t.AsyncWaitHandle.WaitOne(2000) -and $c.Connected) } catch { return $false } finally { $c.Close() }
}
function Http([string]$Url) { return ("" + (& curl.exe -s --noproxy '*' -m 5 -o NUL -w '%{http_code}' $Url)).Trim() }
function Filas-Db {
    $sql = "select coalesce(sum((xpath('/row/c/text()', query_to_xml(format('select count(*) as c from %I.%I', table_schema, table_name), false, true, '')))[1]::text::bigint), 0) from information_schema.tables where table_schema = 'public' and table_type = 'BASE TABLE';"
    return (("" + ($sql | & docker compose exec -T $Db sh -c 'psql -U ${POSTGRES_USER:-postgres} -d ${POSTGRES_DB:-${POSTGRES_USER:-postgres}} -tA' 2>&1)).Trim())
}
function Esperar([int]$Seg = 600) {
    $r = [System.Diagnostics.Stopwatch]::StartNew()
    while ($r.Elapsed.TotalSeconds -lt $Seg) {
        $estados = @((Silencioso @('compose', 'ps', '-q')) -split "`n" | Where-Object { $_ } | ForEach-Object { Silencioso @('inspect', '-f', '{{if .State.Health}}{{.State.Health.Status}}{{else}}{{.State.Status}}{{end}}', $_) })
        if ($estados.Count -gt 0 -and @($estados | Where-Object { $_ -notin @('healthy', 'running') }).Count -eq 0 -and (Http $UrlSalud) -eq '200') { return $true }
        Start-Sleep -Seconds 3
    }
    return $false
}

Titulo ("0. VERIFICACION DEL PROYECTO DE: " + $Nombre)
$so = Get-CimInstance Win32_OperatingSystem -ErrorAction SilentlyContinue
Anotar ("Auditor (equipo/usuario): " + $env:COMPUTERNAME + " / " + $env:USERNAME)
Anotar ("Fecha y hora: " + (Get-Date).ToString('yyyy-MM-dd HH:mm:ss'))
if ($so) { Anotar ("Sistema: " + $so.Caption + " " + $so.Version) }
[void](D 'Docker' @('version', '--format', 'Docker Engine {{.Server.Version}}'))
[void](D '' @('compose', 'version'))

if (-not $Carpeta) {
    $nombreRepo = if ($Repo) { [IO.Path]::GetFileNameWithoutExtension($Repo.TrimEnd('/')) } else { 'proyecto-companero' }
    $Carpeta = Join-Path 'C:\verificacion' $nombreRepo
}
Titulo '1. CLONACION EN ENTORNO LIMPIO'
if ($Repo -and -not (Test-Path $Carpeta)) {
    New-Item -ItemType Directory -Force -Path (Split-Path -Parent $Carpeta) | Out-Null
    Anotar ("git clone " + $Repo + " " + $Carpeta)
    git clone $Repo $Carpeta 2>&1 | ForEach-Object { Anotar ("" + $_) }
}
if (-not (Test-Path $Carpeta)) { Anotar ("No existe la carpeta " + $Carpeta + ". Indica -Repo o -Carpeta.") 'Red'; exit 1 }
Set-Location $Carpeta
Anotar ("Repositorio: " + $Repo + "   Carpeta: " + $Carpeta)
Anotar ("Ultimo commit: " + ("" + (git log -1 --format='%h %ad %s' --date=format:'%Y-%m-%d %H:%M' 2>$null)))
$composeFile = @('compose.yaml', 'compose.yml', 'docker-compose.yml', 'docker-compose.yaml') | Where-Object { Test-Path $_ } | Select-Object -First 1
Anotar ("Archivo de orquestacion: " + $composeFile)
foreach ($f in @('Dockerfile', '.dockerignore', '.env.example', 'README.md')) { Anotar ("{0,-14} {1}" -f $f, $(if (Test-Path $f) { 'presente' } else { 'NO existe' })) }
$envGit = @(git ls-files 2>$null | Where-Object { $_ -match '(^|/)\.env$' })
Anotar ("Archivos .env versionados en Git: " + $(if ($envGit.Count) { $envGit -join ', ' } else { 'ninguno' }))
if (-not (Test-Path '.env') -and (Test-Path '.env.example')) { Copy-Item '.env.example' '.env'; Anotar 'Se creo .env copiando .env.example (sin editar codigo fuente)' 'Green' }

Titulo '2. DESPLIEGUE: docker compose up -d --build'
$reloj = [System.Diagnostics.Stopwatch]::StartNew()
$log = Join-Path $salidaDir 'log-up-build-companero.txt'
cmd /c "docker compose up -d --build 2>&1" | ForEach-Object { [IO.File]::AppendAllText($log, ("" + $_) + "`r`n", $utf8); Write-Host $_ }
$codigoUp = $LASTEXITCODE
Anotar ("up -d --build: codigo {0}, {1} s (log completo en {2})" -f $codigoUp, [Math]::Round($reloj.Elapsed.TotalSeconds, 1), $log)
$okSalud = Esperar 600
[void](D 'docker compose ps' @('compose', 'ps'))
Marcar 2 'Despliegue limpio reproducible' $(if ($codigoUp -eq 0 -and $okSalud) { 'Sí' } else { 'No' }) ("up --build codigo $codigoUp; servicios listos: " + $(if ($okSalud) { 'si' } else { 'no' }))

$cfg = $null
try { $cfg = ((& docker compose config --format json 2>$null) -join "`n") | ConvertFrom-Json } catch { }

Titulo '3. ESTRUCTURA DECLARATIVA Y SECRETOS'
$bloques = @('services:', 'networks:', 'volumes:', 'env_file:') | ForEach-Object { [pscustomobject]@{ B = $_; Ok = [bool](Select-String -Path $composeFile -Pattern ('^\s*' + [regex]::Escape($_)) -Quiet) } }
foreach ($b in $bloques) { Anotar ("{0,-11} {1}" -f $b.B, $(if ($b.Ok) { 'presente' } else { 'NO' })) }
$credCompose = @(Select-String -Path $composeFile -Pattern '(PASSWORD|SECRET|APP_KEY)\s*[:=]\s*["'']?[A-Za-z0-9+/=_-]{4,}' | Where-Object { $_.Line -notmatch '\$\{' })
foreach ($c in $credCompose) { Anotar ("  Posible credencial en {0} linea {1}: {2}" -f $composeFile, $c.LineNumber, $c.Line.Trim()) 'Red' }
$ok1 = (@($bloques | Where-Object { -not $_.Ok }).Count -eq 0) -and (Test-Path '.env.example') -and ($envGit.Count -eq 0) -and ($credCompose.Count -eq 0)
Marcar 1 'Estructura declarativa y secretos' $(if ($ok1) { 'Sí' } else { 'No' }) ("bloques: " + (($bloques | Where-Object { $_.Ok } | ForEach-Object { $_.B.TrimEnd(':') }) -join '/') + "; .env en Git: " + $envGit.Count + "; credenciales en compose: " + $credCompose.Count)

Titulo '4. MULTI-STAGE BUILD'
$froms = @()
if (Test-Path 'Dockerfile') { Select-String -Path 'Dockerfile' -Pattern '^\s*(FROM|USER|RUN composer)' | ForEach-Object { Anotar ("  linea {0,3}: {1}" -f $_.LineNumber, $_.Line.Trim()) }; $froms = @(Select-String -Path 'Dockerfile' -Pattern '^\s*FROM ') }
[void](D 'Imagenes del proyecto' @('compose', 'images'))
$dev = D 'Dependencias de desarrollo / herramientas en la imagen de la API' @('compose', 'exec', '-T', $Api, 'sh', '-c', 'cd /var/www/html 2>/dev/null || cd /app 2>/dev/null; ls -d vendor/phpunit 2>&1; for h in composer git gcc; do command -v $h || echo $h: no instalado; done')
$noDev = ($dev -match 'No such file') -and ($dev -match 'composer: no instalado')
Marcar 3 'Multi-stage build optimizado' $(if ($froms.Count -ge 2 -and (Test-Path '.dockerignore') -and $noDev) { 'Sí' } elseif ($froms.Count -ge 2) { 'Parcial' } else { 'No' }) ("{0} etapas FROM; .dockerignore: {1}; sin dev/herramientas: {2}" -f $froms.Count, (Test-Path '.dockerignore'), $noDev)

Titulo '5. EJECUCION SIN USUARIO ROOT'
$uA = D "whoami / id en $Api" @('compose', 'exec', '-T', $Api, 'sh', '-c', 'whoami; id')
$uW = D "whoami / id en $Worker" @('compose', 'exec', '-T', $Worker, 'sh', '-c', 'whoami; id')
$ok4 = ($uA -notmatch 'uid=0') -and ($uW -notmatch 'uid=0') -and ($uA -match 'uid=') -and ($uW -match 'uid=')
Marcar 4 'Ejecucion sin usuario root' $(if ($ok4) { 'Sí' } else { 'No' }) (("api: " + (($uA -split "`n") | Select-Object -Last 1)) + " | worker: " + (($uW -split "`n") | Select-Object -Last 1))

Titulo '6. RED AISLADA Y CIERRE DE PUERTOS'
$pubDatos = @()
if ($cfg) {
    foreach ($p in $cfg.services.PSObject.Properties) {
        $l = @($p.Value.ports | Where-Object { $_ } | ForEach-Object { "{0}->{1}" -f $_.published, $_.target })
        Anotar ("{0,-10} ports: {1}   redes: {2}" -f $p.Name, $(if ($l.Count) { $l -join ', ' } else { '(ninguno)' }), (($p.Value.networks.PSObject.Properties | ForEach-Object { $_.Name }) -join ', '))
        if ($l.Count -and $p.Name -in @($Db, $Redis)) { $pubDatos += $p.Name }
    }
    foreach ($n in $cfg.networks.PSObject.Properties) { Anotar ("red {0}: driver={1} internal={2}" -f $n.Name, $n.Value.driver, $n.Value.internal) }
}
$p5432 = Puerto-Abierto 5432; $p6379 = Puerto-Abierto 6379
Anotar ("Desde el host: localhost:5432 -> {0} | localhost:6379 -> {1}" -f $(if ($p5432) { 'ABIERTO' } else { 'CERRADO' }), $(if ($p6379) { 'ABIERTO' } else { 'CERRADO' }))
$interno = D "Conexion interna desde $Api a $Db y $Redis por nombre DNS (OK = conecta)" @('compose', 'exec', '-T', $Api, 'sh', '-c', "for h in ${Db}:5432 ${Redis}:6379; do php -r 'list(`$a, `$b) = explode(chr(58), `$argv[1]); echo `$argv[1], chr(32), gethostbyname(`$a), (@fsockopen(`$a, (int) `$b, `$e, `$m, 3) ? chr(32).chr(79).chr(75) : chr(32).chr(78).chr(79)), PHP_EOL;' `$h; done")
$ok5 = ($pubDatos.Count -eq 0) -and (-not $p5432) -and (-not $p6379)
Marcar 5 'Red aislada y cierre de puertos' $(if ($ok5) { 'Sí' } else { 'No' }) ("ports en BD/Redis: " + $(if ($pubDatos.Count) { $pubDatos -join ',' } else { 'ninguno' }) + "; 5432/6379 desde host: " + $(if ($p5432 -or $p6379) { 'abierto' } else { 'cerrados' }))

Titulo '7. HEALTHCHECKS Y ORDEN DE ARRANQUE'
foreach ($s in @($Db, $Redis, $Api, $Worker)) { Anotar ("{0,-10} estado={1,-10} sonda={2}" -f $s, (Salud $s), (Info $s '{{json .Config.Healthcheck.Test}}')) }
$depsOk = 0
if ($cfg) {
    foreach ($s in @($Api, $Worker)) {
        $d = $cfg.services.$s.depends_on
        if ($d) { foreach ($q in $d.PSObject.Properties) { Anotar ("{0} depends_on {1}: {2}" -f $s, $q.Name, $q.Value.condition); if ($q.Value.condition -eq 'service_healthy' -and $q.Name -in @($Db, $Redis)) { $depsOk++ } } }
    }
}
$hc = @(@($Db, $Redis, $Api) | Where-Object { (Salud $_) -eq 'healthy' }).Count
Marcar 7 'Healthchecks y orden de arranque' $(if ($hc -eq 3 -and $depsOk -ge 4) { 'Sí' } elseif ($hc -ge 2) { 'Parcial' } else { 'No' }) ("servicios healthy (bd/redis/api): $hc de 3; dependencias service_healthy: $depsOk")

Titulo '8. PERSISTENCIA CON VOLUMENES NOMBRADOS'
$binds = @()
if ($cfg) { foreach ($p in $cfg.services.PSObject.Properties) { foreach ($v in @($p.Value.volumes | Where-Object { $_ })) { Anotar ("{0,-10} {1,-6} {2} -> {3}" -f $p.Name, $v.type, $v.source, $v.target); if ($v.type -eq 'bind') { $binds += $p.Name } } } }
$pers = 'No probado'
if (-not $SinPersistencia) {
    $antes = Filas-Db
    Anotar ("Filas totales en la base ANTES: " + $antes) 'Green'
    [void](D 'docker compose down (sin -v)' @('compose', 'down'))
    [void](D 'docker compose up -d' @('compose', 'up', '-d'))
    [void](Esperar 300)
    $despues = Filas-Db
    Anotar ("Filas totales en la base DESPUES: " + $despues) 'Green'
    $pers = if ($antes -and $antes -eq $despues -and $antes -match '^\d+$') { 'Sí' } else { 'No' }
}
Marcar 6 'Persistencia con volumenes nombrados' $(if ($pers -eq 'Sí' -and $binds.Count -eq 0) { 'Sí' } elseif ($pers -eq 'Sí') { 'Parcial' } else { $pers }) ("datos tras down/up: $pers; bind mounts: " + $(if ($binds.Count) { $binds -join ',' } else { 'ninguno' }))

Titulo '9. REINICIO AUTOMATICO'
foreach ($s in @($Api, $Worker, $Db, $Redis)) { Anotar ("{0,-10} restart: {1}" -f $s, (Info $s '{{.HostConfig.RestartPolicy.Name}}')) }
$reinicio = 'No probado'
if (-not $SinPruebaReinicio) {
    $antesN = [int](Info $Api '{{.RestartCount}}')
    Anotar ("Caida simulada de $Api (kill del proceso principal). RestartCount antes: $antesN") 'Yellow'
    $null = Silencioso @('compose', 'exec', '-T', $Api, 'sh', '-c', 'kill -9 $(pgrep -o php-fpm 2>/dev/null || echo 1) 2>/dev/null; kill 1')
    $r = [System.Diagnostics.Stopwatch]::StartNew(); $ok = $false
    while ($r.Elapsed.TotalSeconds -lt 120) { Start-Sleep 2; if ([int](Info $Api '{{.RestartCount}}') -gt $antesN -and (Salud $Api) -in @('healthy', 'running')) { $ok = $true; break } }
    Anotar ("RestartCount despues: {0} ({1} s) -> {2}" -f (Info $Api '{{.RestartCount}}'), [Math]::Round($r.Elapsed.TotalSeconds, 1), $(if ($ok) { 'reiniciado automaticamente' } else { 'no se reinicio' })) $(if ($ok) { 'Green' } else { 'Red' })
    $reinicio = if ($ok) { 'Sí' } else { 'No' }
}
Marcar 8 'Reinicio automatico (resiliencia)' $reinicio ("politicas: " + ((@($Api, $Worker, $Db, $Redis) | ForEach-Object { $_ + '=' + (Info $_ '{{.HostConfig.RestartPolicy.Name}}') }) -join ', '))

Titulo '10. DIAGNOSTICO EN VIVO'
[void](D 'docker compose ps' @('compose', 'ps'))
$st = D 'docker compose stats --no-stream' @('compose', 'stats', '--no-stream')
if ($st -cmatch 'unknown command|Usage:') { [void](D 'docker stats --no-stream' @('stats', '--no-stream')) }
[void](D "Log del worker ($Worker)" @('compose', 'logs', '--no-color', '--tail', '15', $Worker))
Anotar ("GET " + $UrlSalud + " -> HTTP " + (Http $UrlSalud))
Marcar 9 'Flujo E2E y diagnostico en vivo' 'Revisar' 'probar a mano con Postman/Bruno: login, POST /pedidos, PUT /pedidos/{id}/estado y ver el job en docker compose logs -f'

Titulo 'RESUMEN PARA LA FICHA (lista de cotejo)'
$md = "**Estudiante verificado:** $Nombre  `n**Repositorio:** $Repo  `n**Auditor:** $($env:COMPUTERNAME) / $($env:USERNAME), $((Get-Date).ToString('yyyy-MM-dd HH:mm'))`n`n| N.° | Criterio | Cumple | Observaciones |`n|---|---|---|---|`n"
foreach ($c in ($criterios | Sort-Object N)) { $md += "| {0} | {1} | {2} | {3} |`n" -f $c.N, $c.Criterio, $c.Cumple, $c.Obs; Anotar ("[{0}] {1,-38} {2}" -f $c.N, $c.Criterio, $c.Cumple) }
[IO.File]::WriteAllText((Join-Path $salidaDir 'resumen-companero.md'), $md, $utf8)
Anotar ''
Anotar ("Evidencia: " + $archivo) 'Green'
Anotar 'Recuerda: el criterio 9 (E2E) se completa con tus capturas de Postman/Bruno.' 'Yellow'
exit 0
