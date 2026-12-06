<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * Añade a cada respuesta de la API:
 *   X-Response-Time-Ms : tiempo de procesamiento dentro de Laravel
 *   X-Query-Count      : número de consultas SQL ejecutadas (sirve para detectar N+1)
 */
class RequestMetrics
{
    public function handle(Request $request, Closure $next): Response
    {
        $start = hrtime(true);
        $queries = 0;

        DB::listen(function () use (&$queries) {
            $queries++;
        });

        $response = $next($request);

        $elapsedMs = (hrtime(true) - $start) / 1_000_000;
        $response->headers->set('X-Response-Time-Ms', number_format($elapsedMs, 2, '.', ''));
        $response->headers->set('X-Query-Count', (string) $queries);

        return $response;
    }
}
