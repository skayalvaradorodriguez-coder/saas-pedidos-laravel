<?php

namespace App\Services\Payments;

use App\Contracts\PaymentGateway;
use App\Models\Order;
use App\Models\Payment;
use Illuminate\Support\Str;

/**
 * Pasarela SIMULADA para el caso práctico (no se conecta a ningún banco).
 * Reglas de prueba:
 *   - tarjeta: el número debe pasar el algoritmo de Luhn; si termina en 0002 se rechaza
 *     ("fondos insuficientes"). Ejemplo aprobado: 4111 1111 1111 1111.
 *   - transferencia / efectivo: se aprueban.
 * Solo se conservan los 4 últimos dígitos de la tarjeta.
 */
class SimulatedPaymentGateway implements PaymentGateway
{
    public function charge(Order $order, string $method, ?string $cardNumber = null): PaymentResult
    {
        $reference = 'PAY-'.strtoupper(Str::random(12));

        if ($method !== 'tarjeta') {
            return new PaymentResult(true, $reference);
        }

        $digits = preg_replace('/\D/', '', (string) $cardNumber);
        $last4 = $digits !== '' ? substr($digits, -4) : null;

        if (strlen($digits) < 13 || ! $this->luhn($digits)) {
            return new PaymentResult(false, $reference, $last4, 'Número de tarjeta inválido.');
        }
        if (str_ends_with($digits, '0002')) {
            return new PaymentResult(false, $reference, $last4, 'Fondos insuficientes.');
        }

        return new PaymentResult(true, $reference, $last4);
    }

    public function refund(Payment $payment): bool
    {
        return true;
    }

    private function luhn(string $digits): bool
    {
        $sum = 0;
        $double = false;
        for ($i = strlen($digits) - 1; $i >= 0; $i--) {
            $d = (int) $digits[$i];
            if ($double) {
                $d *= 2;
                if ($d > 9) {
                    $d -= 9;
                }
            }
            $sum += $d;
            $double = ! $double;
        }

        return $sum % 10 === 0;
    }
}
