<?php

namespace App\Contracts;

use App\Models\Order;
use App\Models\Payment;
use App\Services\Payments\PaymentResult;

/**
 * Pasarela de pago. El servicio de pedidos depende de esta interfaz, no de una clase concreta:
 * el Service Container de Laravel inyecta la implementación (inversión de dependencias).
 * Hoy es un simulador; mañana podría ser Stripe o PayPhone sin tocar OrderService.
 */
interface PaymentGateway
{
    public function charge(Order $order, string $method, ?string $cardNumber = null): PaymentResult;

    public function refund(Payment $payment): bool;
}
