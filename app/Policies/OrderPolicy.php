<?php

namespace App\Policies;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/** Autorización por pedido (complementa al middleware role:admin y a los scopes del token). */
class OrderPolicy
{
    /** Ver el detalle o la factura: el dueño del pedido o un administrador de la tienda. */
    public function view(User $user, Order $order): Response
    {
        return $this->ownsOrIsAdmin($user, $order)
            ? Response::allow()
            : Response::deny('No tienes permiso para ver este pedido.');
    }

    /** Pagar: el dueño del pedido (o el admin, que registra un pago en efectivo). */
    public function pay(User $user, Order $order): Response
    {
        return $this->ownsOrIsAdmin($user, $order)
            ? Response::allow()
            : Response::deny('No puedes pagar un pedido que no es tuyo.');
    }

    /**
     * Cancelar: el administrador siempre (si el estado lo permite);
     * el cliente solo los suyos, y no si ya se está preparando (procesando).
     */
    public function cancel(User $user, Order $order): Response
    {
        if ($user->isAdmin()) {
            return Response::allow();
        }
        if ((int) $order->user_id !== (int) $user->id) {
            return Response::deny('No tienes permiso para cancelar este pedido.');
        }

        // Si ya está en preparación solo la tienda puede cancelarlo; en estados finales
        // (enviado, cancelado) responde la máquina de estados con 409.
        return $order->status === OrderStatus::Procesando
            ? Response::deny('El pedido ya se está procesando: solo la tienda puede cancelarlo.')
            : Response::allow();
    }

    /** Procesar y enviar: solo administradores. */
    public function manage(User $user, Order $order): Response
    {
        return $user->isAdmin()
            ? Response::allow()
            : Response::deny('Solo un administrador puede avanzar el pedido a procesando o enviado.');
    }

    private function ownsOrIsAdmin(User $user, Order $order): bool
    {
        return $user->isAdmin() || (int) $order->user_id === (int) $user->id;
    }
}
