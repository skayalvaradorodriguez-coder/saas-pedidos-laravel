# Pasa del despliegue original (docker-compose.yml de la U3 T4) al perfil ENDURECIDO (compose.yaml).
# Ejecutar UNA vez, DESPUES de scripts\auditoria-antes.ps1.
#   1. Detiene los contenedores originales (sus volumenes e imagen se conservan para comparar)
#   2. Retira del repositorio los archivos con credenciales escritas (docker-compose.yml y el .sql)
#   3. Crea .env con contrasenas aleatorias a partir de .env.example
# Uso:  powershell -ExecutionPolicy Bypass -File .\scripts\aplicar-endurecimiento.ps1
. "$PSScriptRoot\comun.ps1"
Set-Location $Global:Raiz

if (Test-Path 'docker-compose.yml') {
    Escribir-Paso 'Deteniendo el despliegue original (docker-compose.yml)'
    [void](Ejecutar 'docker compose -f docker-compose.yml down --remove-orphans')
    Escribir-Paso 'Retirando archivos con credenciales escritas en el codigo'
    git rm -q --cached docker-compose.yml 2>$null
    Remove-Item 'docker-compose.yml' -Force
    Write-Host '  docker-compose.yml eliminado (reemplazado por compose.yaml)'
}
$sqlViejo = 'docker\postgres\init\01-crear-base-de-pruebas.sql'
if (Test-Path $sqlViejo) {
    git rm -q --cached $sqlViejo 2>$null
    Remove-Item $sqlViejo -Force
    Write-Host '  01-crear-base-de-pruebas.sql eliminado (reemplazado por 01-crear-usuario-app.sh, sin contrasenas)'
}

Escribir-Paso 'Creando .env (no se sube a Git)'
Asegurar-Env

Escribir-Paso 'Listo. Siguiente paso:'
Write-Host '  powershell -ExecutionPolicy Bypass -File .\scripts\verificar-endurecimiento.ps1' -ForegroundColor Green
exit 0
