<?php

namespace App\Exceptions;

use App\Enums\OrderStatus;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use RuntimeException;

class InvalidOrderTransitionException extends RuntimeException
{
    public function __construct(
        public readonly OrderStatus $from,
        public readonly OrderStatus $to,
    ) {
        parent::__construct("Transición inválida: un pedido '{$from->value}' no puede pasar a '{$to->value}'.");
    }

    public function render(Request $request): JsonResponse|RedirectResponse
    {
        if (! $request->is('api/*') && ! $request->expectsJson()) {
            return back()->with('error', $this->getMessage());
        }

        return response()->json([
            'message' => $this->getMessage(),
            'current_status' => $this->from->value,
            'requested_status' => $this->to->value,
            'allowed_transitions' => array_map(fn (OrderStatus $s) => $s->value, $this->from->allowedTransitions()),
        ], 409);
    }
}
