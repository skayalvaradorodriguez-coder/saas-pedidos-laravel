<?php

namespace App\Providers;

use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Support\Cart\Cart;
use App\Support\QueryOptimizations;
use App\Support\Tenancy\TenantManager;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Una sola instancia por solicitud: la tienda activa es compartida por middleware, scopes y servicios.
        $this->app->scoped(TenantManager::class);

        // Inyección de dependencias: OrderService pide la interfaz y el contenedor entrega el simulador.
        $this->app->bind(\App\Contracts\PaymentGateway::class, \App\Services\Payments\SimulatedPaymentGateway::class);
    }

    public function boot(): void
    {
        // Con las optimizaciones activas, cualquier carga diferida (posible N+1) lanza
        // una excepción fuera de producción: así las pruebas detectan regresiones.
        Model::preventLazyLoading(QueryOptimizations::enabled() && ! $this->app->isProduction());

        // Nombres cortos en las columnas polimórficas (subject_type / tokenable_type).
        Relation::enforceMorphMap([
            'order' => Order::class,
            'product' => Product::class,
            'user' => User::class,
        ]);

        Paginator::defaultView('partials.pagination');

        // Contador del carrito en la barra superior (solo dentro de una tienda).
        View::composer('layouts.app', function ($view) {
            $tenants = $this->app->make(TenantManager::class);
            $view->with('cartCount', $tenants->check() ? $this->app->make(Cart::class)->count() : 0);
            $view->with('unreadCount', auth()->check() ? auth()->user()->unreadNotifications()->count() : 0);
        });
    }
}
