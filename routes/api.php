<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\HealthController;
use App\Http\Controllers\Api\InventoryController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\PedidoController;
use App\Http\Controllers\Api\ProductController;
use App\Http\Controllers\Api\TenantController;
use Illuminate\Support\Facades\Route;

/*
| Prefijo /api (bootstrap/app.php). Cada tienda tiene su propio espacio:
|   /api/{tenant}/pedidos   ej. /api/tienda-norte/pedidos
|
| Cadena de middlewares ("Seguridad y Middlewares", T4):
|   tenant        → IdentifyTenant: resuelve la tienda e inyecta el contexto (scope + RLS)
|   auth:sanctum  → valida el token Bearer (401 si falta o es inválido)
|   tenant.member → el token/usuario debe ser de ESTA tienda (403)
|   abilities:*   → alcances del token (scopes, 403)
|   role:admin    → RBAC (403)
*/

Route::get('/health', HealthController::class);
Route::get('/tenants', [TenantController::class, 'index']);

Route::prefix('{tenant}')
    ->where(['tenant' => '[a-z0-9-]+'])
    ->middleware('tenant')
    ->group(function () {
        Route::get('/', [TenantController::class, 'show']);

        Route::middleware('throttle:30,1')->group(function () {
            Route::post('/register', [AuthController::class, 'register']);
            Route::post('/login', [AuthController::class, 'login']);
        });

        Route::middleware(['auth:sanctum', 'tenant.member'])->group(function () {
            Route::post('/logout', [AuthController::class, 'logout']);
            Route::get('/me', [AuthController::class, 'me']);
            Route::get('/notificaciones', [NotificationController::class, 'index']);

            Route::get('/productos', [ProductController::class, 'index'])->middleware('abilities:productos:leer');
            Route::get('/productos/{product}', [ProductController::class, 'show'])->whereNumber('product')->middleware('abilities:productos:leer');

            Route::get('/pedidos', [PedidoController::class, 'index'])->middleware('abilities:pedidos:leer');
            Route::post('/pedidos', [PedidoController::class, 'store'])->middleware('abilities:pedidos:crear');
            Route::get('/pedidos/{order}', [PedidoController::class, 'show'])->whereNumber('order')->middleware('abilities:pedidos:leer');
            Route::put('/pedidos/{order}/estado', [PedidoController::class, 'updateStatus'])->whereNumber('order');
            Route::post('/pedidos/{order}/pago', [PedidoController::class, 'pay'])->whereNumber('order')->middleware('abilities:pedidos:pagar');
            Route::get('/pedidos/{order}/factura', [PedidoController::class, 'invoice'])->whereNumber('order')->middleware('abilities:pedidos:leer');

            Route::middleware('role:admin')->group(function () {
                Route::get('/productos/{product}/movimientos', [InventoryController::class, 'index'])
                    ->whereNumber('product')->middleware('abilities:productos:gestionar');
                Route::get('/admin/dashboard', DashboardController::class)->middleware('abilities:reportes:leer');
            });
        });
    });
