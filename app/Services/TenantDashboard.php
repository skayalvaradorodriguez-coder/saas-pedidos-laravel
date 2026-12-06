<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Models\ActivityLog;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Role;
use App\Support\Tenancy\TenantManager;

/**
 * Métricas del panel de administración. Muestra las consultas ORM "complejas":
 * hasManyThrough, withSum/withCount con restricciones, agrupaciones y morphTo con eager loading.
 * Todas quedan limitadas a la tienda activa por el global scope (o por tenant_id explícito).
 */
class TenantDashboard
{
    public function __construct(private readonly TenantManager $tenants) {}

    public function build(): array
    {
        $tenant = $this->tenants->getOrFail();
        $notCancelled = fn ($q) => $q->where('status', '!=', OrderStatus::Cancelado->value);

        $totals = [
            'products' => Product::query()->count(),
            'customers' => $tenant->users()->whereHas('roles', fn ($q) => $q->where('slug', Role::CLIENTE))->count(),
            'orders' => Order::query()->count(),
            'revenue' => (string) (Order::query()->where($notCancelled)->sum('total') ?: '0.00'),
            // Cobrado de verdad: pagos aprobados (los reembolsados no cuentan).
            'collected' => (string) (Payment::query()->where('status', Payment::APROBADO)->sum('amount') ?: '0.00'),
            'refunded' => (string) (Payment::query()->where('status', Payment::REEMBOLSADO)->sum('amount') ?: '0.00'),
            'rejected_payments' => Payment::query()->where('status', Payment::RECHAZADO)->count(),
            // hasManyThrough: tenants → orders → order_items (el JOIN con orders lo arma Eloquent).
            'units_sold' => (int) $tenant->orderItems()->where('orders.status', '!=', OrderStatus::Cancelado->value)->sum('order_items.quantity'),
        ];

        $byStatus = Order::query()
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status')
            ->map(fn ($n) => (int) $n);
        $byStatus = collect(OrderStatus::values())->mapWithKeys(fn ($s) => [$s => $byStatus[$s] ?? 0])->all();

        // Top 5 por unidades vendidas: una sola agregación (JOIN + GROUP BY) sobre las líneas...
        $topIds = OrderItem::query()
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->where('orders.tenant_id', $tenant->id)
            ->where('orders.status', '!=', OrderStatus::Cancelado->value)
            ->groupBy('order_items.product_id')
            ->orderByRaw('sum(order_items.quantity) desc')
            ->orderBy('order_items.product_id')
            ->limit(5)
            ->pluck('order_items.product_id');

        // ...y luego withSum (con alias y restricción) + withCount solo para esos 5 productos.
        $topProducts = Product::query()
            ->whereIn('id', $topIds)
            ->withSum(['orderItems as units_sold' => fn ($q) => $q->whereHas('order', $notCancelled)], 'quantity')
            ->withCount('orders')
            ->get(['id', 'sku', 'name', 'stock'])
            ->sortByDesc('units_sold')
            ->values();

        $topCustomers = $tenant->users()
            ->whereHas('roles', fn ($q) => $q->where('slug', Role::CLIENTE))   // tabla puente role_user
            ->withCount('orders')
            ->withSum(['orders' => $notCancelled], 'total')
            ->orderByRaw('orders_sum_total desc nulls last')
            ->orderBy('id')
            ->limit(5)
            ->get(['id', 'name', 'email']);

        $lowStock = Product::query()->active()->lowStock()->orderBy('stock')->orderBy('id')->limit(8)->get(['id', 'sku', 'name', 'stock']);

        // morphTo con eager loading: el sujeto puede ser un Order o un Product.
        $activity = ActivityLog::query()->with(['subject', 'user:id,name'])->latest('id')->limit(10)->get();

        return compact('tenant', 'totals', 'byStatus', 'topProducts', 'topCustomers', 'lowStock', 'activity');
    }
}
