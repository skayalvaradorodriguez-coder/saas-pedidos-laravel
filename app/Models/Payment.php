<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Pago (o intento de pago) de un pedido. */
class Payment extends Model
{
    use BelongsToTenant;

    public const METHODS = ['tarjeta', 'transferencia', 'efectivo'];

    public const APROBADO = 'aprobado';
    public const RECHAZADO = 'rechazado';
    public const REEMBOLSADO = 'reembolsado';

    protected $fillable = ['order_id', 'method', 'amount', 'status', 'reference', 'card_last4', 'failure_reason', 'refunded_at'];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'refunded_at' => 'datetime',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
