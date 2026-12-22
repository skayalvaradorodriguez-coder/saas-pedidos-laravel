# VERIFICACION DEL ENDURECIMIENTO (Fases 1 a 4) y prueba End-to-End.
# Sirve para el autor (Seccion A del informe) y para el REVISOR en su propia maquina (Seccion B):
#   1) git clone https://github.com/skayalvaradorodriguez-coder/saas-pedidos-laravel.git
#   2) cd saas-pedidos-laravel ;  copy .env.example .env
#   3) docker compose up -d --build
#   4) powershell -ExecutionPolicy Bypass -File .\scripts\verificar-endurecimiento.ps1 -SinReconstruir
# Guarda todo en resultados\endurecimiento\ (verificacion-<equipo>.txt y resumen-<equipo>.md).
param(
    [switch]$SinReconstruir,     # no ejecuta "docker compose up -d --build" (ya lo hizo el revisor)
    [switch]$SinPruebaReinicio,  # omite la caida simulada de contenedores
    [switch]$SinPersistencia     # omite docker compose down / up
)
. "$PSScriptRoot\comun.ps1"
Set-Location $Global:Raiz
Asegurar-Env

$equipo = $env:COMPUTERNAME
$dir = Join-Path $Global:Resultados 'endurecimiento'
New-Item -ItemType Directory -Force -Path $dir | Out-Null
$archivo = Join-Path $dir ("verificacion-" + $equipo + ".txt")
$utf8 = New-Object System.Text.UTF8Encoding $false
[IO.File]::WriteAllText($archivo, '', $utf8)
$criterios = New-Object System.Collections.Generic.List[object]

function Anotar([string]$Texto, [string]$Color = '') {
    [IO.File]::AppendAllText($archivo, $Texto + "`r`n", $utf8)
    if ($Color) { Write-Host $Texto -ForegroundColor $Color } else { Write-Host $Texto }
}
function Titulo([string]$Texto) {
    Anotar ''
    Anotar ('=' * 78) 'Cyan'
    Anotar $Texto 'Cyan'
    Anotar ('=' * 78) 'Cyan'
}
# Ejecuta docker con una lista de argumentos (sin pasar por cmd) y anota comando y salida
function D([string]$Titulo, [string[]]$Argumentos) {
    Anotar ''
    if ($Titulo) { Anotar ('### ' + $Titulo) 'Yellow' }
    Anotar ('PS> docker ' + ($Argumentos -join ' ')) 'DarkGray'
    $salida = @(& docker @Argumentos 2>&1 | ForEach-Object { "" + $_ })
    foreach ($l in $salida) { Anotar $l }
    return ($salida -join "`n")
}
function Silencioso([string[]]$Argumentos) { return ((@(& docker @Argumentos 2>&1 | ForEach-Object { "" + $_ })) -join "`n").Trim() }
function Marcar([int]$N, [string]$Criterio, [bool]$Ok, [string]$Detalle) {
    $criterios.Add([pscustomobject]@{ N = $N; Criterio = $Criterio; Ok = $Ok; Detalle = $Detalle })
    $txt = if ($Ok) { 'CUMPLE' } else { 'NO CUMPLE' }
    $color = if ($Ok) { 'Green' } else { 'Red' }
    Anotar ("  >> [{0}] {1}: {2}  ({3})" -f $N, $Criterio, $txt, $Detalle) $color
}
function Info([string]$Servicio, [string]$Formato) {
    $id = Id-Servicio $Servicio
    if (-not $id) { return '' }
    return (Silencioso @('inspect', '-f', $Formato, $id))
}
function Esperar-Saludable([string[]]$Servicios, [int]$TimeoutSeg = 300) {
    $reloj = [System.Diagnostics.Stopwatch]::StartNew()
    while ($reloj.Elapsed.TotalSeconds -lt $TimeoutSeg) {
        $pendientes = @($Servicios | Where-Object { (Estado-Servicio $_) -ne 'healthy' })
        if ($pendientes.Count -eq 0 -and (Probar-Health)) { return $true }
        Start-Sleep -Seconds 2
    }
    return $false
}
function Conteos-Db {
    return (Silencioso @('compose', 'exec', '-T', 'db', 'sh', '-c', 'psql -U $POSTGRES_USER -d $POSTGRES_DB -tA -c ''select (select count(*) from tenants), (select count(*) from orders), (select count(*) from order_items), (select count(*) from payments)'''))
}

# ---------------------------------------------------------------------------
Titulo '0. EQUIPO DONDE SE EJECUTA LA VERIFICACION'
$so = (Get-CimInstance Win32_OperatingSystem -ErrorAction SilentlyContinue)
Anotar ("Fecha y hora : " + (Get-Date).ToString('yyyy-MM-dd HH:mm:ss'))
Anotar ("Equipo       : " + $equipo + "   Usuario: " + $env:USERNAME)
if ($so) { Anotar ("Sistema      : " + $so.Caption + " " + $so.Version) }
Anotar ("Carpeta      : " + $Global:Raiz)
[void](D 'Version de Docker y Docker Compose' @('version', '--format', 'Docker Engine {{.Server.Version}} ({{.Server.Os}}/{{.Server.Arch}})'))
[void](D '' @('compose', 'version'))
$commit = ("" + (git -C $Global:Raiz log -1 --format='%h %ad' --date=format:'%Y-%m-%d %H:%M' 2>$null)).Trim()
if ($commit) { Anotar ("Commit       : " + $commit) }

# ---------------------------------------------------------------------------
Titulo '1. DESPLIEGUE: docker compose up -d --build'
$okUp = $true
if (-not $SinReconstruir) {
    $reloj = [System.Diagnostics.Stopwatch]::StartNew()
    $codigo = Ejecutar 'docker compose up -d --build' 'endurecimiento\log-up-build.txt'
    Anotar ("docker compose up -d --build termino con codigo {0} en {1} s (log: resultados\endurecimiento\log-up-build.txt)" -f $codigo, (Num $reloj.Elapsed.TotalSeconds))
    $okUp = ($codigo -eq 0)
} else {
    Anotar 'Se omite la construccion (-SinReconstruir): se verifica el despliegue que ya esta levantado.'
}
Anotar 'Esperando a que todos los servicios esten healthy...'
$okSalud = Esperar-Saludable @('db', 'redis', 'api', 'worker', 'web') 600
[void](D 'Estado de los contenedores (docker compose ps)' @('compose', 'ps'))
[void](D 'Servicios, estado y puertos publicados' @('compose', 'ps', '--format', 'table {{.Service}}\t{{.Status}}\t{{.Ports}}'))
Marcar 2 'Despliegue limpio reproducible' ($okUp -and $okSalud) ("up --build " + $(if ($okUp) { 'OK' } else { 'con error' }) + "; servicios healthy: " + $(if ($okSalud) { 'si' } else { 'no' }))

# Configuracion efectiva de compose.yaml (para revisar puertos, volumenes, redes y dependencias)
$cfg = $null
try { $cfg = ((& docker compose config --format json 2>$null) -join "`n") | ConvertFrom-Json } catch { }
# Nombre del proyecto de Compose (saas-pedidos, o el de COMPOSE_PROJECT_NAME si se definio)
$proyecto = if ($cfg -and $cfg.name) { $cfg.name } else { 'saas-pedidos' }
$Global:ProyectoCompose = $proyecto

# ---------------------------------------------------------------------------
Titulo '2. ESTRUCTURA DECLARATIVA Y SECRETOS (Fase 1)'
$compose = Join-Path $Global:Raiz 'compose.yaml'
$bloques = @('services:', 'networks:', 'volumes:', 'env_file:') | ForEach-Object { [pscustomobject]@{ Bloque = $_; Presente = [bool](Select-String -Path $compose -Pattern ('^\s*' + [regex]::Escape($_)) -Quiet) } }
foreach ($b in $bloques) { Anotar ("compose.yaml contiene {0,-10} {1}" -f $b.Bloque, $(if ($b.Presente) { 'si' } else { 'NO' })) }
$envVersionado = ("" + (git -C $Global:Raiz ls-files .env 2>$null)).Trim()
$envIgnorado = ("" + (git -C $Global:Raiz check-ignore .env 2>$null)).Trim()
Anotar (".env.example en el repositorio: " + $(if (Test-Path (Join-Path $Global:Raiz '.env.example')) { 'si' } else { 'NO' }))
Anotar (".env versionado en Git: " + $(if ($envVersionado) { 'SI (ERROR)' } else { 'no' }) + " | ignorado por .gitignore: " + $(if ($envIgnorado) { 'si' } else { 'no' }))
$secretos = @(git -C $Global:Raiz grep -n -I -E 'saas_secre[t]|saas_app_secre[t]|base64:[A-Za-z0-9+/]{40,}=' -- . ':!resultados' ':!*.md' 2>$null)
Anotar ("Credenciales reales escritas en archivos versionados: " + $(if ($secretos.Count -eq 0) { 'ninguna' } else { ($secretos -join '; ') }))
$okDecl = (@($bloques | Where-Object { -not $_.Presente }).Count -eq 0) -and (-not $envVersionado) -and ($secretos.Count -eq 0)
Marcar 1 'Estructura declarativa y secretos' $okDecl 'services/networks/volumes/env_file; .env fuera de Git; sin credenciales en el codigo'

# ---------------------------------------------------------------------------
Titulo '3. MULTI-STAGE BUILD (Fase 2)'
Anotar '### Etapas del Dockerfile'
Select-String -Path (Join-Path $Global:Raiz 'Dockerfile') -Pattern '^(FROM|USER) ' | ForEach-Object { Anotar ("  linea {0,3}: {1}" -f $_.LineNumber, $_.Line.Trim()) }
$etapas = @(Select-String -Path (Join-Path $Global:Raiz 'Dockerfile') -Pattern '^FROM ').Count
[void](D 'Tamano de las imagenes construidas' @('image', 'ls', '--filter', 'reference=saas-pedidos-*', '--format', 'table {{.Repository}}:{{.Tag}}\t{{.Size}}'))
# Tamano en disco tal como lo muestra "docker image ls" (columna SIZE)
function Tamano-MB([string]$Texto) {
    if ($Texto -match '([\d\.]+)\s*(GB|MB|kB)') {
        $n = [double]::Parse($Matches[1], $Global:Inv)
        switch ($Matches[2]) { 'GB' { return $n * 1000 } 'MB' { return $n } default { return $n / 1000 } }
    }
    return 0
}
$mbApi = Tamano-MB (Silencioso @('image', 'ls', 'saas-pedidos-api:1.0', '--format', '{{.Size}}'))
$antesTxt = Join-Path $dir 'auditoria-antes.txt'
$reduccion = ''
$mbAntes = 0
$actualViejo = Silencioso @('image', 'ls', 'saas-pedidos-laravel:latest', '--format', '{{.Size}}')
if ($actualViejo) { $mbAntes = Tamano-MB $actualViejo }
elseif (Test-Path $antesTxt) {
    $m = Select-String -Path $antesTxt -Pattern 'saas-pedidos-laravel:latest\s+([\d\.]+\s*(GB|MB))' | Select-Object -First 1
    if ($m) { $mbAntes = Tamano-MB $m.Matches[0].Groups[1].Value }
}
if ($mbAntes -gt 0 -and $mbApi -gt 0) {
    $reduccion = "{0} MB -> {1} MB (reduccion del {2} %)" -f (Num $mbAntes 0), (Num $mbApi 0), (Num ((1 - $mbApi / $mbAntes) * 100))
    Anotar ("Imagen de la API ANTES (saas-pedidos-laravel:latest) vs DESPUES (saas-pedidos-api:1.0): " + $reduccion) 'Green'
} else { Anotar ("Imagen de la API: {0} MB" -f (Num $mbApi 0)) }
$dev = D 'Dependencias de desarrollo y herramientas de compilacion en la imagen final' @('compose', 'exec', '-T', 'api', 'sh', '-c', 'ls -d vendor/phpunit vendor/mockery vendor/fakerphp vendor/laravel/sail 2>&1; for h in composer git gcc make unzip; do command -v $h || echo $h: no instalado; done')
$okMulti = ($etapas -ge 2) -and (Test-Path (Join-Path $Global:Raiz '.dockerignore')) -and ($dev -match 'phpunit: No such file') -and ($dev -match 'composer: no instalado')
Marcar 3 'Multi-stage build optimizado' $okMulti ("$etapas etapas FROM; sin PHPUnit ni Composer en la imagen final" + $(if ($reduccion) { "; $reduccion" } else { '' }))

# ---------------------------------------------------------------------------
Titulo '4. EJECUCION SIN USUARIO ROOT (Fase 2)'
$uApi = D 'API: whoami e id' @('compose', 'exec', '-T', 'api', 'sh', '-c', 'whoami; id')
$uWorker = D 'Worker: whoami e id' @('compose', 'exec', '-T', 'worker', 'sh', '-c', 'whoami; id')
[void](D 'Web (Nginx): whoami e id' @('compose', 'exec', '-T', 'web', 'sh', '-c', 'whoami; id'))
[void](D 'Procesos de la API y su usuario' @('compose', 'exec', '-T', 'api', 'ps', '-o', 'user,pid,args'))
[void](D 'Procesos del worker y su usuario' @('compose', 'exec', '-T', 'worker', 'ps', '-o', 'user,pid,args'))
$perm = D 'Permisos minimos: el codigo es de root (solo lectura) y appuser solo escribe en storage/ y bootstrap/cache/' @('compose', 'exec', '-T', 'api', 'sh', '-c', 'ls -ld app vendor storage bootstrap/cache; touch app/prueba 2>&1 || echo RESULTADO: appuser NO puede escribir en app/; touch storage/logs/prueba && rm storage/logs/prueba && echo RESULTADO: appuser SI puede escribir en storage/')
$okRoot = ($uApi -match 'appuser') -and ($uWorker -match 'appuser') -and ($uApi -notmatch 'uid=0') -and ($uWorker -notmatch 'uid=0') -and ($perm -match 'NO puede escribir en app')
Marcar 4 'Ejecucion sin usuario root' $okRoot 'api y worker corren como appuser (uid 1000); codigo de solo lectura'

# ---------------------------------------------------------------------------
Titulo '5. RED AISLADA Y CIERRE DE PUERTOS (Fases 1 y 3)'
$publicados = @()
if ($cfg) {
    foreach ($p in $cfg.services.PSObject.Properties) {
        $lista = @($p.Value.ports | Where-Object { $_ } | ForEach-Object { "{0}->{1}" -f $_.published, $_.target })
        Anotar ("Servicio {0,-7} ports: {1}" -f $p.Name, $(if ($lista.Count) { $lista -join ', ' } else { '(ninguno)' }))
        if ($lista.Count -and $p.Name -in @('db', 'redis')) { $publicados += $p.Name }
    }
}
Anotar ''
Anotar ('### Prueba de conexion desde el HOST (debe estar cerrado salvo ' + $Global:PuertoApp + ')') 'Yellow'
$pruebas = @(
    @{ N = 'PostgreSQL'; P = 5432; Esperado = $false }, @{ N = 'PostgreSQL (puerto anterior)'; P = 5434; Esperado = $false },
    @{ N = 'Redis'; P = 6379; Esperado = $false }, @{ N = 'Nginx / API'; P = $Global:PuertoApp; Esperado = $true })
$okPuertos = $true
$ajenos = @()
foreach ($t in $pruebas) {
    $abierto = Puerto-Abierto '127.0.0.1' $t.P
    $txt = if ($abierto) { 'ABIERTO' } else { 'CERRADO (conexion rechazada)' }
    if ($abierto -and -not $t.Esperado) {
        # Puede ser OTRO programa del equipo (un PostgreSQL instalado, otro proyecto de Docker...)
        $d = Duenio-Puerto $t.P
        if ($d.DeEsteProyecto) { $okPuertos = $false; $txt = 'ABIERTO por este proyecto: ' + $d.DeEsteProyecto }
        else {
            $txt = 'ocupado por OTRO programa ajeno a este proyecto: ' + $(if ($d.Contenedores) { 'contenedor ' + $d.Contenedores } else { 'proceso ' + $d.Proceso })
            $ajenos += $t.P
        }
    } elseif ($abierto -ne $t.Esperado) { $okPuertos = $false }
    Anotar ("  localhost:{0,-5} {1,-30} -> {2}" -f $t.P, $t.N, $txt)
}
if ($ajenos.Count) { Anotar ('  AVISO: para una captura limpia, deten los programas que ocupan ' + ($ajenos -join ', ') + ' y vuelve a ejecutar.') 'Yellow' }
foreach ($s2 in @('db', 'redis')) { Anotar ("  docker compose port {0}: {1}" -f $s2, $(if ((Silencioso @('compose', 'port', $s2, $(if ($s2 -eq 'db') { '5432' } else { '6379' }))) -match '^\S+:\d+$') { 'PUBLICADO' } else { 'sin puerto publicado en el host' })) }
$dns = D 'Comunicacion INTERNA por nombre de servicio (DNS de Docker) desde la API' @('compose', 'exec', '-T', 'api', 'php', '-r', 'foreach ([''db'' => 5432, ''redis'' => 6379] as $h => $p) { $s = @fsockopen($h, $p, $en, $em, 3); echo $h, '' ('', gethostbyname($h), ''):'', $p, '' -> '', ($s ? ''conecta'' : ''NO conecta''), PHP_EOL; }')
[void](D 'Red privada backend' @('network', 'inspect', ($proyecto + '_backend'), '--format', 'red={{.Name}} driver={{.Driver}} internal={{.Internal}} contenedores={{range .Containers}}{{.Name}} {{end}}'))
[void](D 'Red publica frontend' @('network', 'inspect', ($proyecto + '_frontend'), '--format', 'red={{.Name}} driver={{.Driver}} internal={{.Internal}} contenedores={{range .Containers}}{{.Name}} {{end}}'))
$okRed = $okPuertos -and ($publicados.Count -eq 0) -and (([regex]::Matches($dns, '-> conecta')).Count -ge 2)
Marcar 5 'Red aislada y cierre de puertos' $okRed '5432/5434/6379 cerrados desde el host; api conecta a db y redis por DNS interno'

# ---------------------------------------------------------------------------
Titulo '6. FLUJO END-TO-END Y COLA EN REDIS (Fase 5)'
$okE2E = $false; $pedidoId = $null; $admin = $null
try {
    $juan = Iniciar-Sesion 'juan@tienda-norte.test' 'password' 'tienda-norte'
    $admin = Iniciar-Sesion 'admin@tienda-norte.test' 'password' 'tienda-norte'
    Anotar 'Login (Sanctum) de juan@tienda-norte.test y admin@tienda-norte.test: token recibido'
    $prod = (Api 'GET' '/api/tienda-norte/productos?q=DEMO-001' $juan).Json.data | Select-Object -First 1
    Anotar ("Producto DEMO-001 en tienda-norte: id {0}, stock {1}" -f $prod.id, $prod.stock)

    Anotar ''
    Anotar '### Se detiene el worker para ver los trabajos esperando en Redis' 'Yellow'
    [void](D '' @('compose', 'stop', 'worker'))
    $cuerpo = '{"items":[{"product_id":' + $prod.id + ',"quantity":1}],"shipping":{"recipient":"Juan Perez","address":"Av. Amazonas 123","city":"Quito","phone":"0991234567"}}'
    $c = Api 'POST' '/api/tienda-norte/pedidos' $juan $cuerpo
    $pedidoId = $c.Json.data.id
    Anotar ("POST /api/tienda-norte/pedidos (token Bearer + tienda en la URL) -> HTTP {0}, pedido #{1}, estado '{2}'" -f $c.Codigo, $pedidoId, $c.Json.data.status)
    $pg = Api 'POST' "/api/tienda-norte/pedidos/$pedidoId/pago" $juan '{"metodo":"tarjeta","numero_tarjeta":"4111111111111111"}'
    Anotar ("POST /api/tienda-norte/pedidos/$pedidoId/pago -> HTTP {0}, estado '{1}'" -f $pg.Codigo, $pg.Json.data.status)
    $cola = D 'Trabajos encolados en Redis (worker detenido)' @('compose', 'exec', '-T', 'redis', 'sh', '-c', 'export REDISCLI_AUTH=$REDIS_PASSWORD; for k in $(redis-cli --scan --pattern \*queues:\*); do t=$(redis-cli type $k); if [ $t = list ]; then echo $k: $(redis-cli llen $k) trabajo/s en espera; fi; done')

    Anotar ''
    Anotar '### Se vuelve a iniciar el worker: procesa los trabajos desde Redis' 'Yellow'
    [void](D '' @('compose', 'start', 'worker'))
    $factura = 0
    for ($i = 0; $i -lt 30 -and $factura -ne 200; $i++) {
        Start-Sleep -Seconds 2
        $factura = [int]("" + (& curl.exe -s --noproxy '*' -o NUL -w '%{http_code}' -H "Authorization: Bearer $juan" ($Global:BaseUrl + "/api/tienda-norte/pedidos/$pedidoId/factura"))).Trim()
    }
    Anotar ("GET /api/tienda-norte/pedidos/$pedidoId/factura (PDF generado por el Background Job) -> HTTP {0}" -f $factura)
    [void](D 'Cola en Redis despues de procesar' @('compose', 'exec', '-T', 'redis', 'sh', '-c', 'export REDISCLI_AUTH=$REDIS_PASSWORD; for k in $(redis-cli --scan --pattern \*queues:\*); do t=$(redis-cli type $k); if [ $t = list ]; then echo $k: $(redis-cli llen $k) trabajo/s en espera; fi; done; echo claves totales en Redis: $(redis-cli dbsize)'))
    [void](D 'Log del worker (trabajos procesados)' @('compose', 'logs', '--no-color', '--tail', '12', 'worker'))

    $p1 = Api 'PUT' "/api/tienda-norte/pedidos/$pedidoId/estado" $admin '{"estado":"procesando","comentario":"Verificacion del despliegue"}'
    Anotar ("PUT /api/tienda-norte/pedidos/$pedidoId/estado procesando (admin) -> HTTP {0}, estado '{1}'" -f $p1.Codigo, $p1.Json.data.status)
    $p2 = Api 'PUT' "/api/tienda-norte/pedidos/$pedidoId/estado" $admin '{"estado":"enviado"}'
    Anotar ("PUT /api/tienda-norte/pedidos/$pedidoId/estado enviado (admin) -> HTTP {0}, estado '{1}'" -f $p2.Codigo, $p2.Json.data.status)
} catch { Anotar ("ERROR en el flujo E2E: " + $_) 'Red' }
try {
    $tokSur = Iniciar-Sesion 'maria@tienda-sur.test' 'password' 'tienda-sur'
    $iso = Api 'GET' "/api/tienda-sur/pedidos/$pedidoId" $tokSur
    Anotar ("Aislamiento: el pedido #$pedidoId pedido desde tienda-sur con el token de maria -> HTTP {0}" -f $iso.Codigo)
} catch { }
$okE2E = ($c.Codigo -eq 201) -and ($pg.Codigo -eq 200) -and ($factura -eq 200) -and ($p1.Codigo -eq 200) -and ($p2.Json.data.status -eq 'enviado') -and ($cola -match 'en espera')
Marcar 9 'Flujo E2E y diagnostico en vivo' $okE2E ("POST /pedidos {0}, PUT /estado {1}/{2}, factura del job {3}" -f $c.Codigo, $p1.Codigo, $p2.Codigo, $factura)

# ---------------------------------------------------------------------------
Titulo '7. PERSISTENCIA CON VOLUMENES NOMBRADOS (Fase 1)'
$binds = @()
if ($cfg) {
    foreach ($p in $cfg.services.PSObject.Properties) {
        foreach ($v in @($p.Value.volumes | Where-Object { $_ })) {
            Anotar ("Servicio {0,-7} volumen tipo {1,-6} {2} -> {3}" -f $p.Name, $v.type, $v.source, $v.target)
            if ($v.type -eq 'bind') { $binds += $p.Name }
        }
    }
}
[void](D 'Volumenes nombrados gestionados por Docker' @('volume', 'ls', '--filter', ('label=com.docker.compose.project=' + $proyecto)))
$okPers = ($binds.Count -eq 0)
$detallePers = 'sin bind mounts'
if (-not $SinPersistencia) {
    $antes = Conteos-Db
    Anotar ("Registros ANTES (tiendas|pedidos|items|pagos): " + $antes) 'Green'
    [void](D 'Destruccion de contenedores (sin -v: los volumenes se conservan)' @('compose', 'down'))
    [void](D 'Recreacion de contenedores' @('compose', 'up', '-d'))
    $okSubio = Esperar-Saludable @('db', 'redis', 'api', 'worker', 'web') 300
    $despues = Conteos-Db
    Anotar ("Registros DESPUES (tiendas|pedidos|items|pagos): " + $despues) 'Green'
    $ped = $null
    if ($pedidoId) {
        $ped = Api 'GET' "/api/tienda-norte/pedidos/$pedidoId" (Iniciar-Sesion 'admin@tienda-norte.test' 'password' 'tienda-norte')
        Anotar ("El pedido #$pedidoId sigue existiendo tras down/up -> HTTP {0}, estado '{1}'" -f $ped.Codigo, $ped.Json.data.status)
    }
    $okPers = $okPers -and $okSubio -and ($antes -ne '') -and ($antes -eq $despues) -and ($ped.Codigo -eq 200)
    $detallePers = "conteos antes=$antes despues=$despues"
}
Marcar 6 'Persistencia con volumenes nombrados' $okPers $detallePers

# ---------------------------------------------------------------------------
Titulo '8. HEALTHCHECKS Y ARRANQUE ORDENADO (Fase 4)'
foreach ($s in @('db', 'redis', 'api', 'worker', 'web')) {
    Anotar ("{0,-7} health={1,-9} sonda: {2}" -f $s, (Estado-Servicio $s), (Info $s '{{json .Config.Healthcheck.Test}}'))
}
$deps = @()
if ($cfg) {
    foreach ($s in @('api', 'worker', 'web')) {
        $d = $cfg.services.$s.depends_on
        if ($d) {
            foreach ($q in $d.PSObject.Properties) {
                Anotar ("{0,-7} depends_on {1,-6} condition: {2}" -f $s, $q.Name, $q.Value.condition)
                $deps += [pscustomobject]@{ S = $s; D = $q.Name; C = $q.Value.condition }
            }
        }
    }
}
$saludables = @('db', 'redis', 'api') | Where-Object { (Estado-Servicio $_) -eq 'healthy' }
$depsOk = @($deps | Where-Object { $_.S -in @('api', 'worker') -and $_.D -in @('db', 'redis') -and $_.C -eq 'service_healthy' }).Count -ge 4
Marcar 7 'Healthchecks y orden de arranque' ((@($saludables).Count -eq 3) -and $depsOk) 'db (pg_isready), redis (redis-cli ping) y api (/api/health) healthy; api y worker esperan service_healthy'

# ---------------------------------------------------------------------------
Titulo '9. REINICIO AUTOMATICO ANTE CAIDA ABRUPTA (Fase 4)'
foreach ($s in @('web', 'api', 'worker', 'db', 'redis')) { Anotar ("{0,-7} restart: {1}" -f $s, (Info $s '{{.HostConfig.RestartPolicy.Name}}')) }
$okReinicio = $true
$detalleReinicio = 'omitida'
if (-not $SinPruebaReinicio) {
    $casos = @(
        @{ S = 'api'; Cmd = @('compose', 'exec', '-T', 'api', 'sh', '-c', 'kill -9 $(pgrep -o php-fpm)'); Desc = 'kill -9 al proceso maestro de PHP-FPM' },
        @{ S = 'worker'; Cmd = @('compose', 'exec', '-T', 'worker', 'sh', '-c', 'kill -9 $(pgrep -f ''^php artisan queue:work'')'); Desc = 'kill -9 al proceso queue:work' },
        @{ S = 'db'; Cmd = @('compose', 'exec', '-T', '-u', 'postgres', 'db', 'sh', '-c', 'kill -9 $(head -1 $PGDATA/postmaster.pid)'); Desc = 'kill -9 al proceso principal de PostgreSQL' })
    $resumenes = @()
    foreach ($caso in $casos) {
        $antesN = [int](Info $caso.S '{{.RestartCount}}')
        Anotar ''
        Anotar ("### Caida simulada de {0}: {1}" -f $caso.S, $caso.Desc) 'Yellow'
        Anotar ("Antes : RestartCount={0}  inicio={1}" -f $antesN, (Info $caso.S '{{.State.StartedAt}}'))
        $null = Silencioso $caso.Cmd
        $reloj = [System.Diagnostics.Stopwatch]::StartNew()
        $recuperado = $false
        while ($reloj.Elapsed.TotalSeconds -lt 180) {
            Start-Sleep -Seconds 2
            $n = [int](Info $caso.S '{{.RestartCount}}')
            if ($n -gt $antesN -and (Estado-Servicio $caso.S) -eq 'healthy') { $recuperado = $true; break }
        }
        $t = Num $reloj.Elapsed.TotalSeconds
        Anotar ("Despues: RestartCount={0}  inicio={1}  estado={2}  ({3} s)" -f (Info $caso.S '{{.RestartCount}}'), (Info $caso.S '{{.State.StartedAt}}'), (Estado-Servicio $caso.S), $t)
        Anotar ("Docker reinicio {0} automaticamente: {1}" -f $caso.S, $(if ($recuperado) { 'SI' } else { 'NO' })) $(if ($recuperado) { 'Green' } else { 'Red' })
        if (-not $recuperado) { $okReinicio = $false }
        $resumenes += ("{0} {1}s" -f $caso.S, $t)
    }
    [void](Esperar-Saludable @('db', 'redis', 'api', 'worker', 'web') 180)
    [void](D 'Estado despues de las caidas simuladas' @('compose', 'ps', '--format', 'table {{.Service}}\t{{.Status}}'))
    Anotar ("La API responde de nuevo: " + $(if (Probar-Health) { 'si' } else { 'NO' }))
    $detalleReinicio = 'recuperados: ' + ($resumenes -join ', ')
}
$politicas = @('web', 'api', 'worker', 'db', 'redis') | Where-Object { (Info $_ '{{.HostConfig.RestartPolicy.Name}}') -in @('unless-stopped', 'always', 'on-failure') }
Marcar 8 'Reinicio automatico (resiliencia)' ($okReinicio -and @($politicas).Count -eq 5) $detalleReinicio

# ---------------------------------------------------------------------------
Titulo '10. CONSUMO DE RECURSOS Y LOGS'
$st = D 'docker compose stats --no-stream' @('compose', 'stats', '--no-stream')
if ($st -cmatch 'unknown command|not a docker command|Usage:') {
    [void](D 'docker stats --no-stream (alternativa)' @('stats', '--no-stream', '--format', 'table {{.Name}}\t{{.CPUPerc}}\t{{.MemUsage}}\t{{.NetIO}}\t{{.PIDs}}'))
}
[void](D 'Ultimas lineas de log (arranque sin errores)' @('compose', 'logs', '--no-color', '--tail', '8', 'db', 'redis', 'api', 'web'))

# ---------------------------------------------------------------------------
Titulo 'RESUMEN (Lista de cotejo de la Ficha de Validacion Cruzada)'
$md = "| N.° | Criterio | Cumple | Evidencia |`n|---|---|---|---|`n"
foreach ($c2 in ($criterios | Sort-Object N)) {
    $md += "| {0} | {1} | {2} | {3} |`n" -f $c2.N, $c2.Criterio, $(if ($c2.Ok) { 'Sí' } else { 'No' }), $c2.Detalle
    Anotar ("[{0}] {1,-40} {2}" -f $c2.N, $c2.Criterio, $(if ($c2.Ok) { 'SI' } else { 'NO' })) $(if ($c2.Ok) { 'Green' } else { 'Red' })
}
$md = "Verificacion en el equipo **$equipo** (usuario $($env:USERNAME)), $((Get-Date).ToString('yyyy-MM-dd HH:mm'))`n`n" + $md
[IO.File]::WriteAllText((Join-Path $dir ("resumen-" + $equipo + ".md")), $md, $utf8)
$fallos = @($criterios | Where-Object { -not $_.Ok }).Count
Anotar ''
if ($fallos -eq 0) { Anotar ("VERIFICACION CORRECTA: {0} de {0} criterios cumplidos." -f $criterios.Count) 'Green' }
else { Anotar ("VERIFICACION CON OBSERVACIONES: {0} de {1} criterios no se cumplieron." -f $fallos, $criterios.Count) 'Red' }
Anotar ("Evidencia completa: " + $archivo)
if ($fallos -eq 0) { exit 0 } else { exit 1 }
