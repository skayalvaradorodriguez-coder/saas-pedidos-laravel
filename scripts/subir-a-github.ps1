# Crea un repositorio PUBLICO en GitHub y sube el proyecto.
# Requisitos: Git y GitHub CLI (gh) instalados.
# Uso:  powershell -ExecutionPolicy Bypass -File .\scripts\subir-a-github.ps1 [-Nombre saas-pedidos-laravel]
param([string]$Nombre = 'saas-pedidos-laravel')
$ErrorActionPreference = 'Continue'
Set-Location (Split-Path -Parent $PSScriptRoot)

function Paso([string]$t) { Write-Host ''; Write-Host "==> $t" -ForegroundColor Cyan }
function Fallo([string]$t) { Write-Host $t -ForegroundColor Red; exit 1 }

Paso 'Comprobando Git y GitHub CLI'
git --version; if ($LASTEXITCODE -ne 0) { Fallo 'Git no esta instalado.' }
gh --version | Select-Object -First 1; if ($LASTEXITCODE -ne 0) { Fallo 'GitHub CLI (gh) no esta instalado.' }

gh auth status *> $null
if ($LASTEXITCODE -ne 0) {
    Paso 'Inicia sesion en GitHub (se abrira el navegador)'
    gh auth login --hostname github.com --git-protocol https --web
    if ($LASTEXITCODE -ne 0) { Fallo 'No se pudo iniciar sesion en GitHub.' }
}
gh auth setup-git *> $null

if (-not (git config user.name)) {
    $n = Read-Host 'Tu nombre para los commits (ej. Juan Perez)'
    git config --global user.name "$n"
}
if (-not (git config user.email)) {
    $e = Read-Host 'Tu correo de GitHub'
    git config --global user.email "$e"
}

Paso 'Preparando el repositorio local'
if (-not (Test-Path .git)) { git init -b main | Out-Host }
git status *> $null
if ($LASTEXITCODE -ne 0) {
    # Carpeta creada por otro usuario de Windows: Git pide marcarla como segura
    git config --global --add safe.directory ((Get-Location).Path -replace '\\', '/')
}

git add -A
Paso 'Archivos que se van a subir (resumen)'
git status --short | Measure-Object | ForEach-Object { Write-Host "$($_.Count) archivos" }
if (git status --short | Select-String -Pattern '\.docx$|\.env$') { Fallo 'Se colo un .docx o .env: revisa .gitignore antes de subir.' }

git commit -m "SaaS de pedidos multitenant (Laravel 12, MVC con Blade, Eloquent, middleware de tenancy, PostgreSQL 16, Docker Compose)" | Out-Host

Paso "Creando el repositorio publico '$Nombre' en GitHub y subiendo"
gh repo create $Nombre --public --source . --remote origin --push --description 'SaaS multitenant de pedidos: Laravel 12 (MVC + Blade), Eloquent ORM, middleware de tenancy, PostgreSQL 16 y Docker Compose'
if ($LASTEXITCODE -ne 0) { Fallo "No se pudo crear o subir el repositorio (quiza ya existe uno llamado '$Nombre'). Prueba con -Nombre otro-nombre." }

$url = gh repo view --json url -q .url
Write-Host ''
Write-Host "LISTO: $url" -ForegroundColor Green
