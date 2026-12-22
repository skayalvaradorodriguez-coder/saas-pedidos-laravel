# Sube los cambios del endurecimiento al repositorio de GitHub (saas-pedidos-laravel).
# Comprueba antes que ningun secreto (.env) vaya en el commit.
# Uso:  powershell -ExecutionPolicy Bypass -File .\scripts\subir-a-github.ps1 [-Mensaje "texto"]
param([string]$Mensaje = 'Endurecimiento y orquestacion segura con Docker Compose (multi-stage sin root, Redis, red aislada, healthchecks)')
$ErrorActionPreference = 'Continue'
Set-Location (Split-Path -Parent $PSScriptRoot)
function Fallo([string]$t) { Write-Host $t -ForegroundColor Red; exit 1 }

Write-Host '==> Preparando el commit' -ForegroundColor Cyan
git add -A
$staged = @(git diff --cached --name-only)
if ($staged | Where-Object { $_ -match '(^|/)\.env$' }) { Fallo 'ERROR: el archivo .env esta en el commit. No se subio nada.' }
if ($staged | Where-Object { $_ -match '\.docx$' }) { Fallo 'ERROR: hay un .docx en el commit. No se subio nada.' }
if ($staged.Count -eq 0) { Write-Host 'No hay cambios para subir.' -ForegroundColor Yellow; exit 0 }
Write-Host ("{0} archivos cambiados" -f $staged.Count)
git commit -q -m $Mensaje
if ($LASTEXITCODE -ne 0) { Fallo 'No se pudo crear el commit.' }

Write-Host '==> Subiendo a GitHub' -ForegroundColor Cyan
git push origin main
if ($LASTEXITCODE -ne 0) { Fallo 'No se pudo subir (git push).' }
$url = ("" + (git remote get-url origin)).Trim() -replace '\.git$', ''
Write-Host ''
Write-Host ("LISTO: " + $url) -ForegroundColor Green
git log -1 --format='%h %an <%ae>%n%s'
exit 0
