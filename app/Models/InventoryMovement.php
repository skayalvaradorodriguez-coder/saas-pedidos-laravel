<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Kardex: cada cambio de stock (venta, reposición por cancelación o ajuste manual). */
class InventoryMovement extends Model
{
    use BelongsToTenant;

    public const TYPE_SALE = 'venta';
    public const TYPE_RESTOCK = 'reposicion';
    public const TYPE_ADJUSTMENT = 'ajuste';

    protected $fillable = ['product_id', 'order_id', 'type', 'quantity', 'stock_before', 'stock_after'];

    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'stock_before' => 'integer',
            'stock_after' => 'integer',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
