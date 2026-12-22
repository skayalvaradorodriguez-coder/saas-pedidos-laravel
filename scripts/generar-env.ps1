# Crea el archivo .env a partir de .env.example reemplazando las contrasenas "CAMBIAR_..."
# por valores aleatorios y generando APP_KEY. No sobrescribe un .env existente (usa -Forzar).
# Uso:  powershell -ExecutionPolicy Bypass -File .\scripts\generar-env.ps1
param([switch]$Forzar)
$raiz = Split-Path -Parent $PSScriptRoot
$origen = Join-Path $raiz '.env.example'
$destino = Join-Path $raiz '.env'

if ((Test-Path $destino) -and -not $Forzar) {
    Write-Host '.env ya existe: no se modifica (usa -Forzar para regenerarlo; se perderia el acceso a la base ya creada).' -ForegroundColor Yellow
    exit 0
}

$rng = [System.Security.Cryptography.RandomNumberGenerator]::Create()
function Aleatorio([int]$Bytes) {
    $b = New-Object byte[] $Bytes
    $rng.GetBytes($b)
    return $b
}
function Clave([int]$Bytes = 24) {
    return ((Aleatorio $Bytes) | ForEach-Object { $_.ToString('x2') }) -join ''
}

$lineas = Get-Content $origen -Encoding UTF8
$salida = foreach ($l in $lineas) {
    if ($l -match '^APP_KEY=\s*$') { 'APP_KEY=base64:' + [Convert]::ToBase64String((Aleatorio 32)) }
    elseif ($l -match '^([A-Z_]+)=CAMBIAR_') { $Matches[1] + '=' + (Clave 24) }
    else { $l }
}
# Saltos de linea LF (formato estandar de los archivos .env)
[IO.File]::WriteAllText($destino, (([string[]]$salida) -join "`n") + "`n", (New-Object System.Text.UTF8Encoding $false))
Write-Host ".env creado con contrasenas aleatorias en $destino" -ForegroundColor Green
exit 0
