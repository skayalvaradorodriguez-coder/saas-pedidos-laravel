# Mide tiempos de respuesta de la API en ejecucion con curl.exe (time_total).
# Endpoints: listado de productos, creacion de pedido, detalle de pedido e historial.
param(
    [int]$N = 50,
    [int]$Calentamiento = 5,
    [string]$BaseUrl = 'http://127.0.0.1:8080',
    [string]$Tienda = 'tienda-norte',
    [string]$Etiqueta = 'actual'
)
$Global:BaseUrl = $BaseUrl
$Global:Tienda = $Tienda
. "$PSScriptRoot\comun.ps1"
Set-Location $Global:Raiz

if (-not (Probar-Health)) { Write-Host "La API no responde en $BaseUrl/api/health. Ejecuta: docker compose up -d" -ForegroundColor Red; exit 1 }

$T = "/api/$Tienda"
$token = Iniciar-Sesion "medicion@$Tienda.test"
$productos = (Api 'GET' "$T/productos?q=MED-&per_page=10" $token).Json.data | Where-Object { $_.sku -like 'MED-*' }
if (@($productos).Count -lt 3) { Write-Host 'No se encontraron los productos MED-001..003 del seed.' -ForegroundColor Red; exit 1 }

$items = ($productos | Select-Object -First 3 | ForEach-Object { '{"product_id":' + $_.id + ',"quantity":1}' }) -join ','
$cuerpoPedido = '{"items":[' + $items + ']}'
$archivoCuerpo = Join-Path $Global:Resultados 'tmp-pedido.json'
[IO.File]::WriteAllText($archivoCuerpo, $cuerpoPedido, (New-Object System.Text.UTF8Encoding $false))

# Pedido fijo para medir el detalle (3 lineas)
$pedido = Api 'POST' "$T/pedidos" $token $cuerpoPedido
if ($pedido.Codigo -ne 201) { Write-Host "No se pudo crear el pedido de referencia: HTTP $($pedido.Codigo) $($pedido.Texto)" -ForegroundColor Red; exit 1 }
$idPedido = $pedido.Json.data.id
$tokenAdmin = Iniciar-Sesion "admin@$Tienda.test"

function Medir([string]$Nombre, [string]$Metodo, [string]$Ruta, [string]$Archivo, [int]$Esperado, [string]$Tok = $token, [string]$Accept = 'application/json') {
    Write-Host ("  {0,-44} " -f "$Metodo $Ruta") -NoNewline
    $url = $Global:BaseUrl + $Ruta
    $base = @('-s', '--noproxy', '*', '-X', $Metodo, '-H', "Accept: $Accept")
    if ($Tok) { $base += @('-H', "Authorization: Bearer $Tok") }
    if ($Archivo) { $base += @('-H', 'Content-Type: application/json', '--data-binary', "@$Archivo") }

    $tiempos = New-Object System.Collections.Generic.List[double]
    $errores = 0
    for ($i = 1; $i -le ($Calentamiento + $N); $i++) {
        $out = ("" + (& curl.exe @base -o NUL -w '%{http_code} %{time_total}' $url)).Trim().Split(' ')
        if ([int]$out[0] -ne $Esperado) { $errores++ }
        if ($i -gt $Calentamiento) { $tiempos.Add([double]::Parse($out[1], $Global:Inv) * 1000) }
    }
    # Una solicitud extra para leer las cabeceras de diagnostico del servidor
    $cab = & curl.exe @base -o NUL -D - $url
    $consultas = ($cab | Select-String -Pattern '^X-Query-Count:\s*(\d+)' | Select-Object -First 1)
    $servidor = ($cab | Select-String -Pattern '^X-Response-Time-Ms:\s*([\d.]+)' | Select-Object -First 1)

    $e = Estadisticas $tiempos.ToArray()
    $e['endpoint'] = "$Metodo $Ruta"
    $e['nombre'] = $Nombre
    $e['calentamiento'] = $Calentamiento
    $e['errores'] = $errores
    $e['consultas_sql'] = if ($consultas) { [int]$consultas.Matches[0].Groups[1].Value } else { $null }
    $e['tiempo_servidor_ms_muestra'] = if ($servidor) { [double]::Parse($servidor.Matches[0].Groups[1].Value, $Global:Inv) } else { $null }
    Write-Host ("mediana {0} ms | max {1} ms | {2} consultas | errores {3}" -f (Num $e.mediana_ms 2), (Num $e.max_ms 2), $e.consultas_sql, $errores)
    return $e
}

Escribir-Paso "Midiendo API de $Tienda ($Etiqueta): $N solicitudes por endpoint + $Calentamiento de calentamiento (no se cuentan)"
$resultados = @(
    (Medir 'listado_productos' 'GET' "$T/productos" '' 200),
    (Medir 'crear_pedido' 'POST' "$T/pedidos" $archivoCuerpo 201),
    (Medir 'detalle_pedido' 'GET' "$T/pedidos/$idPedido" '' 200),
    (Medir 'historial_pedidos' 'GET' "$T/pedidos" '' 200),
    (Medir 'panel_admin' 'GET' "$T/admin/dashboard" '' 200 $tokenAdmin),
    (Medir 'vista_catalogo_web' 'GET' "/$Tienda" '' 200 '' 'text/html')
)

$salida = [ordered]@{
    etiqueta = $Etiqueta
    fecha = (Get-Date).ToString('yyyy-MM-dd HH:mm:ss')
    base_url = $BaseUrl
    solicitudes_por_endpoint = $N
    calentamiento = $Calentamiento
    optimizaciones = ("" + (docker compose exec -T api printenv QUERY_OPTIMIZATIONS 2>$null)).Trim()
    resultados = $resultados
}
$ruta = Guardar-Json $salida "api-$Etiqueta.json"
Write-Host "Guardado en $ruta" -ForegroundColor Green
Remove-Item -ErrorAction SilentlyContinue (Join-Path $Global:Resultados 'tmp-*.json')

exit 0
