<?php

namespace App\Exceptions;

use App\Models\Payment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use RuntimeException;

/** El pago fue rechazado: el intento queda registrado y el pedido sigue pendiente. */
class PaymentRejectedException extends RuntimeException
{
    public function __construct(public readonly Payment $payment)
    {
        parent::__construct('Pago rechazado: '.$payment->failure_reason);
    }

    public function render(Request $request): JsonResponse|RedirectResponse
    {
        if (! $request->is('api/*') && ! $request->expectsJson()) {
            return back()->with('error', $this->getMessage());
        }

        return response()->json([
            'message' => $this->getMessage(),
            'payment' => ['reference' => $this->payment->reference, 'status' => $this->payment->status],
        ], 402);
    }
}
