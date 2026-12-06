<?php

use App\Http\Controllers\Web\Admin\DashboardController;
use App\Http\Controllers\Web\Admin\OrderController as AdminOrderController;
use App\Http\Controllers\Web\Admin\ProductController as AdminProductController;
use App\Http\Controllers\Web\AuthController;
use App\Http\Controllers\Web\CartController;
use App\Http\Controllers\Web\CatalogController;
use App\Http\Controllers\Web\HomeController;
use App\Http\Controllers\Web\OrderController;
use Illuminate\Support\Facades\Route;

/*
| Vistas Blade (patrón MVC). Igual que la API, cada tienda vive bajo su slug:
|   /tienda-norte, /tienda-norte/carrito, /tienda-norte/admin ...
*/

Route::get('/', HomeController::class)->name('home');
// Documentación viva de la API (OpenAPI + Swagger UI)
Route::view('/docs', 'docs')->name('docs');

Route::prefix('{tenant}')
    ->where(['tenant' => '[a-z0-9-]+'])
    ->middleware(['tenant', 'tenant.member'])
    ->group(function () {
        // Público: catálogo y carrito (el carrito se guarda en la sesión, separado por tienda)
        Route::get('/', [CatalogController::class, 'index'])->name('catalog');
        Route::get('/productos/{product}', [CatalogController::class, 'show'])->whereNumber('product')->name('products.show');

        Route::get('/carrito', [CartController::class, 'show'])->name('cart.show');
        Route::post('/carrito', [CartController::class, 'add'])->name('cart.add');
        Route::post('/carrito/actualizar', [CartController::class, 'update'])->name('cart.update');
        Route::post('/carrito/vaciar', [CartController::class, 'clear'])->name('cart.clear');

        Route::middleware('guest')->group(function () {
            Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
            Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:20,1')->name('login.attempt');
            Route::get('/registro', [AuthController::class, 'showRegister'])->name('register');
            Route::post('/registro', [AuthController::class, 'register'])->name('register.store');
        });

        Route::middleware('auth')->group(function () {
            Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

            Route::get('/checkout', [CartController::class, 'checkout'])->name('checkout');
            Route::post('/checkout', [OrderController::class, 'store'])->name('orders.store');
            Route::get('/mis-pedidos', [OrderController::class, 'index'])->name('orders.index');
            Route::get('/mis-pedidos/{order}', [OrderController::class, 'show'])->whereNumber('order')->name('orders.show');
            Route::post('/mis-pedidos/{order}/cancelar', [OrderController::class, 'cancel'])->whereNumber('order')->name('orders.cancel');
            Route::post('/mis-pedidos/{order}/pagar', [OrderController::class, 'pay'])->whereNumber('order')->name('orders.pay');
            Route::get('/mis-pedidos/{order}/factura', [OrderController::class, 'invoice'])->whereNumber('order')->name('orders.invoice');
            Route::get('/notificaciones', [OrderController::class, 'notifications'])->name('notifications');

            Route::prefix('admin')->name('admin.')->middleware('role:admin')->group(function () {
                Route::get('/', DashboardController::class)->name('dashboard');
                Route::get('/pedidos', [AdminOrderController::class, 'index'])->name('orders.index');
                Route::get('/pedidos/{order}', [AdminOrderController::class, 'show'])->whereNumber('order')->name('orders.show');
                Route::post('/pedidos/{order}/estado', [AdminOrderController::class, 'transition'])->whereNumber('order')->name('orders.transition');
                Route::get('/productos', [AdminProductController::class, 'index'])->name('products.index');
                Route::get('/productos/nuevo', [AdminProductController::class, 'create'])->name('products.create');
                Route::post('/productos', [AdminProductController::class, 'store'])->name('products.store');
                Route::get('/productos/{product}/editar', [AdminProductController::class, 'edit'])->whereNumber('product')->name('products.edit');
                Route::put('/productos/{product}', [AdminProductController::class, 'update'])->whereNumber('product')->name('products.update');
                Route::get('/productos/{product}/kardex', [AdminProductController::class, 'kardex'])->whereNumber('product')->name('products.kardex');
            });
        });
    });
