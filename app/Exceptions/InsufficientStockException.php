<?php

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use RuntimeException;

class InsufficientStockException extends RuntimeException
{
    /**
     * @param  list<array{product_id:int, sku:string, name:string, requested:int, available:int}>  $shortages
     */
    public function __construct(public readonly array $shortages)
    {
        parent::__construct('Stock insuficiente para uno o más productos. No se creó el pedido.');
    }

    /** API: 409 JSON. Web: vuelve al carrito con el detalle de lo que falta. */
    public function render(Request $request): JsonResponse|RedirectResponse
    {
        if (! $request->is('api/*') && ! $request->expectsJson()) {
            $detail = collect($this->shortages)
                ->map(fn ($s) => "{$s['name']}: pediste {$s['requested']}, quedan {$s['available']}")
                ->implode('; ');

            return back()->with('error', $this->getMessage().' '.$detail);
        }

        return response()->json([
            'message' => $this->getMessage(),
            'shortages' => $this->shortages,
        ], 409);
    }
}
