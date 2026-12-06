<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Product;
use Illuminate\Http\JsonResponse;

class InventoryController extends Controller
{
    /** GET /api/{tenant}/productos/{product}/movimientos — kardex (solo admin). */
    public function index(Product $product): JsonResponse
    {
        $movements = $product->movements()->latest('id')->limit(100)
            ->get(['id', 'order_id', 'type', 'quantity', 'stock_before', 'stock_after', 'created_at']);

        return response()->json([
            'product' => $product->only(['id', 'sku', 'name', 'stock']),
            'data' => $movements,
        ]);
    }
}
