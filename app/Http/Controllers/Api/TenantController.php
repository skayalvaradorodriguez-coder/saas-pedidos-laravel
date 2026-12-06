<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Tenant;
use App\Support\Tenancy\TenantManager;
use Illuminate\Http\JsonResponse;

class TenantController extends Controller
{
    /** GET /api/tenants — tiendas registradas (público). */
    public function index(): JsonResponse
    {
        return response()->json([
            'data' => Tenant::query()->where('active', true)->orderBy('name')->get(['slug', 'name', 'plan']),
        ]);
    }

    /** GET /api/{tenant} — datos de la tienda actual. */
    public function show(TenantManager $tenants): JsonResponse
    {
        $t = $tenants->getOrFail();

        return response()->json(['data' => $t->only(['slug', 'name', 'plan'])]);
    }
}
