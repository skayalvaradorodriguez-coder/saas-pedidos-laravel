# Genera la base de Laravel 12 dentro de esta carpeta SIN pisar los archivos del proyecto.
# Solo hace falta la primera vez (cuando todavia no existe composer.json). Requiere Docker.
. "$PSScriptRoot\comun.ps1"
Set-Location $Global:Raiz

if (Test-Path (Join-Path $Global:Raiz 'composer.json')) {
    Write-Host 'composer.json ya existe: la base de Laravel ya esta instalada.' -ForegroundColor Yellow
    exit 0
}

Escribir-Paso 'Descargando Laravel 12 + Sanctum + DomPDF con la imagen oficial de Composer (no hace falta PHP en Windows)'
$montaje = (Get-Location).Path + ':/app'
$script = 'set -e; ' +
    'composer create-project laravel/laravel:^12.0 /tmp/base --prefer-dist --no-interaction --no-scripts --no-progress; ' +
    'cd /tmp/base; ' +
    'composer require laravel/sanctum:^4.0 barryvdh/laravel-dompdf --no-interaction --no-scripts --no-progress; ' +
    'rm -rf /tmp/base/vendor /tmp/base/database/database.sqlite; ' +
    'cp -rn /tmp/base/. /app/; ' +
    'echo BASE_LARAVEL_OK'

$log = Join-Path $Global:Resultados 'log-preparar-proyecto.txt'
$utf8 = New-Object System.Text.UTF8Encoding $false
[IO.File]::WriteAllText($log, '', $utf8)
& docker run --rm -v $montaje composer:2 sh -c $script 2>&1 | ForEach-Object { [IO.File]::AppendAllText($log, ("" + $_) + "`r`n", $utf8); Write-Host $_ }
$codigo = $LASTEXITCODE
if ($codigo -ne 0 -or -not (Test-Path (Join-Path $Global:Raiz 'composer.lock'))) {
    Write-Host 'ERROR: no se pudo generar la base de Laravel. Revisa resultados\log-preparar-proyecto.txt' -ForegroundColor Red
    exit 1
}
Write-Host 'Base de Laravel lista (composer.json y composer.lock creados).' -ForegroundColor Green

exit 0
