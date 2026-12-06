<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Autorización por rol (RBAC, roles en la tabla puente role_user): ->middleware('role:admin'). */
class EnsureRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        abort_unless(
            $request->user()?->hasRole(...$roles) === true,
            403,
            'Esta sección es solo para: '.implode(', ', $roles).'.'
        );

        return $next($request);
    }
}
