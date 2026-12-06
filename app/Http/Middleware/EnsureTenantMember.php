<?php

namespace App\Http\Middleware;

use App\Support\Tenancy\TenantManager;
use Closure;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

/**
 * Aislamiento de usuarios ("Algoritmo Middleware Multitenant", T3):
 *   1-3. Sanctum ya extrajo el token del header Authorization y validó su hash.
 *   4.   Aquí se extrae el claim "tenant:<id>" del token (o el tenant_id del usuario en sesión web)
 *        y se compara con la tienda de la URL.
 *   5.   La tienda ya está inyectada en la BD (TenantManager → app.tenant_id, RLS).
 * Un token o una sesión de tienda-norte usados en /tienda-sur responden 403.
 */
class EnsureTenantMember
{
    public function __construct(private readonly TenantManager $tenants) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        // Cerrar sesión siempre está permitido (para poder salir desde la página 403).
        if ($user === null || $request->routeIs('logout')) {
            return $next($request);
        }

        $tenantId = (int) $this->tenants->id();

        if ((int) $user->tenant_id !== $tenantId) {
            abort(403, 'Tu cuenta pertenece a otra tienda.');
        }

        // Tokens de API: el claim de tienda va dentro del propio token.
        $token = $user->currentAccessToken();
        if ($token instanceof PersonalAccessToken && ! $token->can("tenant:{$tenantId}")) {
            abort(403, 'El token no fue emitido para esta tienda.');
        }

        return $next($request);
    }
}
