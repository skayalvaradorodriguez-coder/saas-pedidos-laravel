<?php

namespace App\Http\Middleware;

use App\Models\Tenant;
use App\Support\Tenancy\TenantManager;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Identifica la tienda a partir del primer segmento de la URL:
 *   /tienda-norte/...      (web)
 *   /api/tienda-norte/...  (API)
 * Responde 404 si la tienda no existe o está inactiva.
 */
class IdentifyTenant
{
    public function __construct(private readonly TenantManager $tenants) {}

    public function handle(Request $request, Closure $next): Response
    {
        $route = $request->route();
        $slug = (string) $route->parameter('tenant');

        $tenant = Tenant::query()->where('slug', $slug)->where('active', true)->first();
        abort_if($tenant === null, 404, 'Tienda no encontrada.');

        $this->tenants->set($tenant);

        // Los controladores no reciben {tenant}: la tienda se lee del TenantManager.
        $route->forgetParameter('tenant');

        // route('...') completa {tenant} solo, y las vistas reciben $currentTenant.
        URL::defaults(['tenant' => $tenant->slug]);
        View::share('currentTenant', $tenant);

        try {
            $response = $next($request);
        } finally {
            // La tienda vive solo durante la solicitud (importante en pruebas y servidores persistentes).
            $this->tenants->forget();
        }
        $response->headers->set('X-Tenant', $tenant->slug);

        return $response;
    }
}
