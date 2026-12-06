<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \App\Models\Order */
class OrderResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'tenant' => $this->whenLoaded('tenant', fn () => $this->tenant->slug),
            'status' => $this->status->value,
            'allowed_transitions' => array_map(fn ($s) => $s->value, $this->status->allowedTransitions()),
            'total' => $this->total,
            'notes' => $this->notes,
            // Cliente y líneas siempre se devuelven: con QUERY_OPTIMIZATIONS=true llegan precargados
            // (eager loading); con false se cargan uno por uno (N+1) para poder medir la diferencia.
            'customer' => ['id' => $this->user->id, 'name' => $this->user->name, 'email' => $this->user->email],
            'items_count' => $this->items_count ?? $this->items->count(),
            'items' => $this->items->map(fn ($i) => [
                'product_id' => $i->product_id,
                'product_name' => $i->product_name,
                'unit_price' => $i->unit_price,
                'quantity' => $i->quantity,
                'subtotal' => $i->subtotal,
            ])->values(),
            'payments' => $this->whenLoaded('payments', fn () => $this->payments->map(fn ($p) => [
                'method' => $p->method,
                'amount' => $p->amount,
                'status' => $p->status,
                'reference' => $p->reference,
                'card_last4' => $p->card_last4,
                'failure_reason' => $p->failure_reason,
                'refunded_at' => $p->refunded_at?->toIso8601String(),
            ])->values()),
            'paid' => $this->whenLoaded('successfulPayment', fn () => $this->successfulPayment !== null),
            'invoice_available' => $this->invoice_path !== null,
            'shipping_address' => $this->whenLoaded('shippingAddress', fn () => $this->shippingAddress?->only(['recipient', 'address', 'city', 'phone'])),
            'status_history' => $this->whenLoaded('statusHistory', fn () => $this->statusHistory->map(fn ($h) => [
                'from' => $h->from_status?->value,
                'to' => $h->to_status->value,
                'by' => $h->relationLoaded('changedBy') ? $h->changedBy?->name : $h->changed_by,
                'comment' => $h->comment,
                'at' => $h->created_at?->toIso8601String(),
            ])->values()),
            'created_at' => $this->created_at?->toIso8601String(),
            'paid_at' => $this->paid_at?->toIso8601String(),
            'processing_at' => $this->processing_at?->toIso8601String(),
            'shipped_at' => $this->shipped_at?->toIso8601String(),
            'cancelled_at' => $this->cancelled_at?->toIso8601String(),
        ];
    }
}
