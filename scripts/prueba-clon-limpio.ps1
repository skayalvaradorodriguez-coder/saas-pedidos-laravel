# PRUEBA DE CLON LIMPIO: simula exactamente lo que hara el revisor en otra maquina.
#   1. Detiene (sin borrar) tu despliegue normal para liberar el puerto 8080
#   2. Clona el repositorio DESDE GITHUB en una carpeta nueva
#   3. Copia .env.example a .env (APP_KEY vacia y contrasenas de ejemplo, como el revisor)
#   4. Lo levanta como un proyecto aparte (saas-limpio): volumenes nuevos, tus datos no se tocan
#   5. Ejecuta la verificacion completa (9 criterios)
#   6. Borra el proyecto de prueba y vuelve a encender tu despliegue normal
# Uso:  powershell -ExecutionPolicy Bypass -File .\scripts\prueba-clon-limpio.ps1
param([string]$Repo = 'https://github.com/skayalvaradorodriguez-coder/saas-pedidos-laravel.git')
$ErrorActionPreference = 'Continue'
$original = Split-Path -Parent $PSScriptRoot
$destino = 'C:\prueba-clon-limpio-' + (Get-Date -Format 'yyyyMMdd-HHmm')

Write-Host '==> 1. Deteniendo tu despliegue normal (no se borra nada)' -ForegroundColor Cyan
Push-Location $original
docker compose stop
Pop-Location

Write-Host "==> 2. Clonando desde GitHub en $destino" -ForegroundColor Cyan
git clone $Repo $destino
if ($LASTEXITCODE -ne 0) { Write-Host 'No se pudo clonar.' -ForegroundColor Red; Push-Location $original; docker compose start; Pop-Location; exit 1 }
Set-Location $destino

Write-Host '==> 3. copy .env.example .env (sin editar nada)' -ForegroundColor Cyan
Copy-Item '.env.example' '.env'

Write-Host '==> 4 y 5. docker compose up -d --build + verificacion completa (proyecto saas-limpio)' -ForegroundColor Cyan
$env:COMPOSE_PROJECT_NAME = 'saas-limpio'
powershell -ExecutionPolicy Bypass -File .\scripts\verificar-endurecimiento.ps1
$codigo = $LASTEXITCODE
$resumen = Get-ChildItem (Join-Path $destino 'resultados\endurecimiento\resumen-*.md') -ErrorAction SilentlyContinue | Select-Object -First 1
if ($resumen) { Copy-Item $resumen.FullName (Join-Path $original 'resultados\endurecimiento\resumen-clon-limpio.md') -Force }
$texto = Get-ChildItem (Join-Path $destino 'resultados\endurecimiento\verificacion-*.txt') -ErrorAction SilentlyContinue | Select-Object -First 1
if ($texto) { Copy-Item $texto.FullName (Join-Path $original 'resultados\endurecimiento\verificacion-clon-limpio.txt') -Force }

Write-Host '==> 6. Borrando el proyecto de prueba (contenedores y volumenes de saas-limpio)' -ForegroundColor Cyan
docker compose down -v --remove-orphans
Remove-Item Env:COMPOSE_PROJECT_NAME
Set-Location $original
docker compose start
Write-Host ''
if ($codigo -eq 0) { Write-Host 'CLON LIMPIO CORRECTO: el proyecto se despliega desde GitHub solo con copy .env.example .env' -ForegroundColor Green }
else { Write-Host 'El clon limpio tuvo observaciones: pega la salida para revisarla.' -ForegroundColor Red }
Write-Host "Evidencia: resultados\endurecimiento\verificacion-clon-limpio.txt   (carpeta de prueba: $destino)"
exit $codigo
