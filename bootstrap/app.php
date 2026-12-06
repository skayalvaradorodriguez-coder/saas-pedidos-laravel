<?php

use App\Exceptions\InsufficientStockException;
use App\Exceptions\InvalidOrderTransitionException;
use App\Http\Middleware\EnsureRole;
use App\Http\Middleware\EnsureTenantMember;
use App\Http\Middleware\ForceJsonResponse;
use App\Http\Middleware\IdentifyTenant;
use App\Http\Middleware\RequestMetrics;
use App\Support\Tenancy\TenantManager;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->api(prepend: [
            RequestMetrics::class,
            ForceJsonResponse::class,
        ]);
        $middleware->web(append: [
            RequestMetrics::class,
        ]);

        $middleware->alias([
            'tenant' => IdentifyTenant::class,
            'tenant.member' => EnsureTenantMember::class,
            'role' => EnsureRole::class,
            // Alcances del token de Sanctum (equivalente a los scopes de OAuth2)
            'abilities' => \Laravel\Sanctum\Http\Middleware\CheckAbilities::class,
            'ability' => \Laravel\Sanctum\Http\Middleware\CheckForAnyAbility::class,
        ]);

        /*
         * Orden garantizado del pipeline (aunque se declaren en otro orden en las rutas):
         *   IdentifyTenant → Authenticate → EnsureTenantMember → SubstituteBindings
         * Así el route-model binding ({product}, {order}) ya consulta con el global scope
         * de la tienda: un id de otra tienda da 404.
         */
        $middleware->prependToPriorityList(AuthenticatesRequests::class, IdentifyTenant::class);
        $middleware->prependToPriorityList(SubstituteBindings::class, EnsureTenantMember::class);

        // Invitado: la API responde 401 JSON; la web redirige al login de SU tienda.
        $middleware->redirectGuestsTo(function (Request $request) {
            if ($request->is('api/*')) {
                return null;
            }
            $tenants = app(TenantManager::class);

            return $tenants->check() ? route('login') : route('home');
        });
        $middleware->redirectUsersTo(fn () => app(TenantManager::class)->check() ? route('catalog') : route('home'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Respuestas de negocio esperadas (409), no errores del sistema: no se registran en el log.
        $exceptions->dontReport([
            InsufficientStockException::class,
            InvalidOrderTransitionException::class,
            \App\Exceptions\PaymentRejectedException::class,
        ]);

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson()
        );

        // Mensaje 404 uniforme en la API (no revela el nombre interno del modelo).
        $exceptions->render(function (NotFoundHttpException $e, Request $request) {
            if ($request->is('api/*')) {
                $message = str_contains($e->getMessage(), 'No query results') || $e->getMessage() === ''
                    ? 'Recurso no encontrado.'
                    : $e->getMessage();

                return response()->json(['message' => $message], 404);
            }
        });
    })->create();
