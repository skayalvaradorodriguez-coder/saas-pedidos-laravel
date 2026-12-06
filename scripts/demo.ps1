# Demostracion para clase (multitenant):
#   tiendas -> aislamiento (403 / 404 / 422) -> pedido -> stock baja -> admin confirma -> cancelar no permitido
#   -> otro pedido cancelado -> stock repuesto una sola vez -> vistas web por tienda
param([string]$BaseUrl = 'http://127.0.0.1:8080', [switch]$SinPausas, [int]$Cantidad = 3)
$Global:BaseUrl = $BaseUrl
. "$PSScriptRoot\comun.ps1"
Set-Location $Global:Raiz

$log = New-Object System.Collections.Generic.List[string]
$checks = New-Object System.Collections.Generic.List[bool]
function Mostrar([string]$Texto, [string]$Color = 'White') { Write-Host $Texto -ForegroundColor $Color; $log.Add($Texto) }
function Pausa { if (-not $SinPausas) { Read-Host '   (Enter para continuar)' | Out-Null } }
function Check([bool]$Ok, [string]$Texto) { $checks.Add($Ok); if ($Ok) { Mostrar "   OK  $Texto" 'Green' } else { Mostrar "   NO  $Texto" 'Red' } }
function Stock([string]$Token, [int]$Id) { return [int](Api 'GET' "/api/tienda-norte/productos/$Id" $Token).Json.data.stock }
function Web([string]$Ruta) {
    $out = @(& curl.exe -s --noproxy '*' -w "`n%{http_code}" ($Global:BaseUrl + $Ruta))
    return [pscustomobject]@{ Codigo = [int]("" + $out[-1]).Trim(); Html = ($out[0..($out.Count - 2)] -join "`n") }
}

Mostrar '1) Tiendas registradas en el SaaS  GET /api/tenants' 'Cyan'
$t = Api 'GET' '/api/tenants'
foreach ($x in $t.Json.data) { Mostrar ("   /{0}  {1}  (plan {2})" -f $x.slug, $x.name, $x.plan) }
Check ($t.Codigo -eq 200 -and @($t.Json.data).Count -ge 2) 'hay al menos dos tiendas'
Check ((Api 'GET' '/api/tienda-fantasma').Codigo -eq 404) 'una tienda inexistente responde 404 (middleware IdentifyTenant)'
Pausa

Mostrar '2) Login de Juan (cliente de tienda-norte) y de Maria (cliente de tienda-sur)' 'Cyan'
$juan = Iniciar-Sesion 'juan@tienda-norte.test' 'password' 'tienda-norte'
$maria = Iniciar-Sesion 'maria@tienda-sur.test' 'password' 'tienda-sur'
$adminNorte = Iniciar-Sesion 'admin@tienda-norte.test' 'password' 'tienda-norte'
Mostrar ('   Tokens recibidos: juan ' + $juan.Substring(0, 8) + '..., maria ' + $maria.Substring(0, 8) + '...')
$cruzado = Api 'POST' '/api/tienda-sur/login' '' '{"email":"juan@tienda-norte.test","password":"password"}'
Check ($cruzado.Codigo -eq 422) 'las credenciales de Juan no sirven en tienda-sur (422)'
Pausa

Mostrar '3) Aislamiento de datos entre tiendas' 'Cyan'
$pn = (Api 'GET' '/api/tienda-norte/productos?q=DEMO-001' $juan).Json.data | Select-Object -First 1
$ps = (Api 'GET' '/api/tienda-sur/productos?q=DEMO-001' $maria).Json.data | Select-Object -First 1
Mostrar ("   DEMO-001 en tienda-norte: id {0}, stock {1}" -f $pn.id, $pn.stock)
Mostrar ("   DEMO-001 en tienda-sur:   id {0}, stock {1}  (mismo SKU, otro registro)" -f $ps.id, $ps.stock)
Check ((Api 'GET' '/api/tienda-sur/productos' $juan).Codigo -eq 403) 'el token de Juan en /api/tienda-sur responde 403 (EnsureTenantMember)'
Check ((Api 'GET' "/api/tienda-norte/productos/$($ps.id)" $juan).Codigo -eq 404) 'el id del producto de tienda-sur no existe en tienda-norte: 404 (global scope)'
$robo = Api 'POST' '/api/tienda-norte/pedidos' $juan ('{"items":[{"product_id":' + $ps.id + ',"quantity":1}]}')
Check ($robo.Codigo -eq 422) 'pedir en tienda-norte un producto de tienda-sur se rechaza (422)'
Check ((Api 'GET' '/api/tienda-norte/admin/dashboard' $juan).Codigo -eq 403) 'un cliente no entra al panel de admin (middleware role:admin)'
Pausa

$stockInicial = [int]$pn.stock
if ($stockInicial -lt $Cantidad) {
    Mostrar "   El stock de DEMO-001 ($stockInicial) es menor que $Cantidad. Reinicia los datos con:" 'Yellow'
    Mostrar '   docker compose exec app php artisan migrate:fresh --seed --force' 'Yellow'
    exit 1
}

Mostrar "4) Juan crea un pedido de $Cantidad unidades con direccion de envio" 'Cyan'
$cuerpo = '{"items":[{"product_id":' + $pn.id + ',"quantity":' + $Cantidad + '}],"shipping":{"recipient":"Juan Perez","address":"Av. Amazonas 123","city":"Quito","phone":"0991234567"}}'
$r = Api 'POST' '/api/tienda-norte/pedidos' $juan $cuerpo
$pedido = $r.Json.data
Mostrar ("   HTTP {0} -> pedido #{1}, estado '{2}', total {3}, envio a {4}" -f $r.Codigo, $pedido.id, $pedido.status, $pedido.total, $pedido.shipping_address.city) 'Green'
$stockTrasPedido = Stock $juan $pn.id
Check ($stockTrasPedido -eq $stockInicial - $Cantidad) ("stock de DEMO-001 en tienda-norte: {0} -> {1}" -f $stockInicial, $stockTrasPedido)
$stockSur = [int]((Api 'GET' "/api/tienda-sur/productos/$($ps.id)" $maria).Json.data.stock)
Check ($stockSur -eq [int]$ps.stock) ("el stock de DEMO-001 en tienda-sur no cambio ({0})" -f $stockSur)
Pausa

Mostrar '5) Pago simulado  POST /pedidos/{id}/pago  (pendiente -> pagado)' 'Cyan'
$rech = Api 'POST' "/api/tienda-norte/pedidos/$($pedido.id)/pago" $juan '{"metodo":"tarjeta","numero_tarjeta":"4000000000000002"}'
Check ($rech.Codigo -eq 402) ("tarjeta 4000...0002 rechazada (HTTP 402): {0}" -f $rech.Json.message)
$pago = Api 'POST' "/api/tienda-norte/pedidos/$($pedido.id)/pago" $juan '{"metodo":"tarjeta","numero_tarjeta":"4111111111111111"}'
Check ($pago.Codigo -eq 200 -and $pago.Json.data.status -eq 'pagado') ("tarjeta 4111...1111 aprobada -> estado '{0}'" -f $pago.Json.data.status)
Check ((Api 'PUT' "/api/tienda-norte/pedidos/$($pedido.id)/estado" $juan '{"estado":"procesando"}').Codigo -eq 403) 'el cliente no puede avanzar el flujo (falta el alcance pedidos:gestionar)'
Pausa

Mostrar '6) El administrador avanza el flujo  PUT /pedidos/{id}/estado' 'Cyan'
$noEnviar = Api 'PUT' "/api/tienda-norte/pedidos/$($pedido.id)/estado" $adminNorte '{"estado":"enviado"}'
Check ($noEnviar.Codigo -eq 409) 'pagado -> enviado sin procesar se rechaza (409, maquina de estados)'
$proc = Api 'PUT' "/api/tienda-norte/pedidos/$($pedido.id)/estado" $adminNorte '{"estado":"procesando","comentario":"Preparando el paquete"}'
Check ($proc.Codigo -eq 200 -and $proc.Json.data.status -eq 'procesando') 'pagado -> procesando'
foreach ($h in $proc.Json.data.status_history) { Mostrar ("   historial: {0} -> {1} por {2}" -f $h.from, $h.to, $h.by) }
Pausa

Mostrar '7) La tienda cancela el pedido en proceso: stock repuesto y pago reembolsado (rollback)' 'Cyan'
$x = Api 'PUT' "/api/tienda-norte/pedidos/$($pedido.id)/estado" $adminNorte '{"estado":"cancelado","comentario":"Sin transporte disponible"}'
Check ($x.Codigo -eq 200 -and $x.Json.data.status -eq 'cancelado') 'pedido cancelado'
$reemb = @($x.Json.data.payments | Where-Object { $_.status -eq 'reembolsado' }).Count
Check ($reemb -eq 1) 'el pago aprobado quedo reembolsado'
$stockFinal = Stock $juan $pn.id
Check ($stockFinal -eq $stockInicial) ("stock repuesto: {0} -> {1}" -f $stockTrasPedido, $stockFinal)
$x2 = Api 'PUT' "/api/tienda-norte/pedidos/$($pedido.id)/estado" $adminNorte '{"estado":"cancelado"}'
Check ($x2.Codigo -eq 409 -and (Stock $juan $pn.id) -eq $stockInicial) 'cancelar otra vez responde 409 y el stock no se repone dos veces'
Pausa

Mostrar '8) Tareas en segundo plano (cola): notificaciones al cliente' 'Cyan'
Start-Sleep -Seconds 3
$notifs = Api 'GET' '/api/tienda-norte/notificaciones' $juan
$deEste = @($notifs.Json.data | Where-Object { $_.data.order_id -eq $pedido.id })
foreach ($n in ($deEste | Select-Object -First 4)) { Mostrar ("   {0}" -f $n.data.message) }
Check ($deEste.Count -ge 4) ("el worker de la cola entrego {0} notificaciones de este pedido" -f $deEste.Count)
Pausa

Mostrar '9) Vistas web (Blade) de cada tienda' 'Cyan'
$portada = Web '/'
Check ($portada.Codigo -eq 200 -and $portada.Html -match 'Tienda Norte' -and $portada.Html -match 'Tienda Sur') "GET /  lista las tiendas"
$wn = Web '/tienda-norte?q=LAP-001'
$wnSilla = Web '/tienda-norte?q=SIL-001'
Check ($wn.Codigo -eq 200 -and $wn.Html -match 'Laptop' -and $wnSilla.Html -notmatch 'Silla ergon') 'GET /tienda-norte  encuentra su laptop y NO la silla de tienda-sur'
$ws = Web '/tienda-sur?q=SIL-001'
$wsLaptop = Web '/tienda-sur?q=LAP-001'
Check ($ws.Codigo -eq 200 -and $ws.Html -match 'Silla ergon' -and $wsLaptop.Html -notmatch 'Laptop 14') 'GET /tienda-sur  encuentra su silla y NO la laptop de tienda-norte'
Check ((Web '/tienda-sur/admin').Codigo -eq 302) 'GET /tienda-sur/admin sin sesion redirige al login de esa tienda'
Mostrar "   Abre en el navegador: $BaseUrl/tienda-norte  y  $BaseUrl/tienda-sur" 'Gray'

$ok = -not ($checks -contains $false)
Mostrar ''
if ($ok) { Mostrar ("DEMO CORRECTA: {0} comprobaciones superadas." -f $checks.Count) 'Green' }
else { Mostrar ("DEMO CON DIFERENCIAS: {0} de {1} comprobaciones fallaron." -f @($checks | Where-Object { -not $_ }).Count, $checks.Count) 'Red' }
[void](Guardar-Texto ($log -join "`r`n") 'demo.txt')

if ($ok) { exit 0 } else { exit 1 }
