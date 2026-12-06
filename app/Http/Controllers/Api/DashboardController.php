<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\TenantDashboard;
use Illuminate\Http\JsonResponse;

class DashboardController extends Controller
{
    /** GET /api/{tenant}/admin/dashboard — métricas de la tienda (solo admin). */
    public function __invoke(TenantDashboard $dashboard): JsonResponse
    {
        $data = $dashboard->build();

        return response()->json([
            'tenant' => $data['tenant']->only(['slug', 'name', 'plan']),
            'totals' => $data['totals'],
            'orders_by_status' => $data['byStatus'],
            'top_products' => $data['topProducts']->map(fn ($p) => [
                'sku' => $p->sku, 'name' => $p->name, 'units_sold' => (int) $p->units_sold, 'orders_count' => $p->orders_count,
            ]),
            'top_customers' => $data['topCustomers']->map(fn ($u) => [
                'name' => $u->name, 'orders_count' => $u->orders_count, 'total_spent' => $u->orders_sum_total ?? '0.00',
            ]),
            'low_stock' => $data['lowStock']->map->only(['sku', 'name', 'stock']),
        ]);
    }
}
