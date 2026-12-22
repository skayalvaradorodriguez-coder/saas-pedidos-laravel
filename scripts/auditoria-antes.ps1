# AUDITORIA INICIAL (ANTES del endurecimiento).
# Se ejecuta UNA sola vez con la configuracion original (docker-compose.yml de la tarea U3 T4).
# Guarda la evidencia en resultados\endurecimiento\auditoria-antes.txt
# Uso:  powershell -ExecutionPolicy Bypass -File .\scripts\auditoria-antes.ps1
. "$PSScriptRoot\comun.ps1"
Set-Location $Global:Raiz

if (-not (Test-Path 'docker-compose.yml')) {
    Write-Host 'No existe docker-compose.yml: la configuracion original ya fue reemplazada. No se puede auditar el "antes".' -ForegroundColor Red
    exit 1
}

$dir = Join-Path $Global:Resultados 'endurecimiento'
New-Item -ItemType Directory -Force -Path $dir | Out-Null
$archivo = Join-Path $dir 'auditoria-antes.txt'
$utf8 = New-Object System.Text.UTF8Encoding $false
[IO.File]::WriteAllText($archivo, '', $utf8)

function Anotar([string]$Texto) {
    [IO.File]::AppendAllText($archivo, $Texto + "`r`n", $utf8)
    Write-Host $Texto
}
function Seccion([string]$Titulo, [string]$Comando) {
    Anotar ''
    Anotar ('### ' + $Titulo)
    Anotar ('PS> ' + $Comando)
    cmd /c "$Comando 2>&1" | ForEach-Object { Anotar ("" + $_) }
}
function Probar-Puerto([string]$HostName, [int]$Puerto) {
    $c = New-Object System.Net.Sockets.TcpClient
    try {
        $t = $c.BeginConnect($HostName, $Puerto, $null, $null)
        if ($t.AsyncWaitHandle.WaitOne(2000) -and $c.Connected) { return 'ABIERTO (acepta conexiones desde el host)' }
        return 'CERRADO (conexion rechazada o sin respuesta)'
    } catch { return 'CERRADO (conexion rechazada)' } finally { $c.Close() }
}

Anotar ('AUDITORIA INICIAL - ' + (Get-Date).ToString('yyyy-MM-dd HH:mm:ss') + ' - equipo ' + $env:COMPUTERNAME + ' - usuario ' + $env:USERNAME)

Escribir-Paso 'Levantando la configuracion ORIGINAL para auditarla'
[void](Ejecutar 'docker compose -f docker-compose.yml up -d')
try { [void](Esperar-Health ([System.Diagnostics.Stopwatch]::StartNew()) 300) } catch { Anotar ('AVISO: ' + $_) }

Seccion 'Version de Docker' 'docker version --format "Cliente {{.Client.Version}} / Servidor {{.Server.Version}}"'
Seccion 'Contenedores y puertos publicados (docker compose ps)' 'docker compose -f docker-compose.yml ps'
Seccion 'Tamano de la imagen original' 'docker image ls saas-pedidos-laravel --format "{{.Repository}}:{{.Tag}}  {{.Size}}"'
Seccion 'Imagen base y capas' 'docker image inspect saas-pedidos-laravel:latest --format "Tamano en bytes: {{.Size}} | Usuario configurado: [{{.Config.User}}] | Entrypoint: {{.Config.Entrypoint}}"'
Seccion 'Usuario del proceso en la API (app)' 'docker compose -f docker-compose.yml exec -T app sh -c "whoami; id"'
Seccion 'Usuario del proceso en el worker (queue)' 'docker compose -f docker-compose.yml exec -T queue sh -c "whoami; id"'
Seccion 'Servidor HTTP usado por la API (proceso principal)' 'docker compose -f docker-compose.yml exec -T app sh -c "cat /proc/1/cmdline | tr ''\000'' '' ''; echo"'
Seccion 'Dependencias de DESARROLLO dentro de la imagen' 'docker compose -f docker-compose.yml exec -T app sh -c "ls -d vendor/phpunit vendor/mockery vendor/fakerphp vendor/laravel/sail vendor/laravel/pint 2>&1"'
Seccion 'Herramientas de compilacion dentro de la imagen' 'docker compose -f docker-compose.yml exec -T app sh -c "for h in composer git unzip gcc curl; do command -v $h || echo $h-no-instalado; done"'
Seccion 'Permisos de storage y bootstrap/cache' 'docker compose -f docker-compose.yml exec -T app sh -c "ls -ld storage bootstrap/cache"'
Seccion 'Politicas de reinicio' 'docker inspect -f "{{.Name}}  restart={{.HostConfig.RestartPolicy.Name}}" saas-app saas-queue saas-db'
Seccion 'Redes usadas por los contenedores' 'docker inspect -f "{{.Name}}  redes={{range $k, $v := .NetworkSettings.Networks}}{{$k}} {{end}}" saas-app saas-queue saas-db'
Seccion 'Credenciales escritas en docker-compose.yml' 'findstr /n /i "PASSWORD APP_KEY" docker-compose.yml'
Seccion 'Credenciales escritas en el script SQL de PostgreSQL' 'findstr /n /i "PASSWORD" docker\postgres\init\01-crear-base-de-pruebas.sql'
Seccion 'Bind mounts declarados' 'findstr /n /c:"./" docker-compose.yml'
Seccion 'Servicio Redis' 'findstr /n /i "redis" docker-compose.yml'

Anotar ''
Anotar '### Prueba de puertos desde el HOST'
Anotar ('PostgreSQL localhost:5434 -> ' + (Probar-Puerto '127.0.0.1' 5434))
Anotar ('PostgreSQL localhost:5432 -> ' + (Probar-Puerto '127.0.0.1' 5432))
Anotar ('Redis      localhost:6379 -> ' + (Probar-Puerto '127.0.0.1' 6379))
Anotar ('API        localhost:8080 -> ' + (Probar-Puerto '127.0.0.1' 8080))

Seccion 'Consumo de recursos (docker stats)' 'docker stats --no-stream --format "table {{.Name}}\t{{.CPUPerc}}\t{{.MemUsage}}" saas-app saas-queue saas-db'

Write-Host ''
Write-Host "Auditoria guardada en $archivo" -ForegroundColor Green
exit 0
