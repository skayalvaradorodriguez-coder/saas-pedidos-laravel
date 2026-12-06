<?php

namespace App\Support\Cart;

use App\Models\Product;
use App\Support\Tenancy\TenantManager;
use Illuminate\Support\Collection;

/**
 * Carrito en sesión, separado por tienda: la clave incluye el tenant_id,
 * así el carrito de tienda-norte nunca se mezcla con el de tienda-sur.
 */
class Cart
{
    public function __construct(private readonly TenantManager $tenants) {}

    private function key(): string
    {
        return 'cart.'.$this->tenants->getOrFail()->id;
    }

    /** @return array<int,int> product_id => cantidad */
    public function lines(): array
    {
        return session($this->key(), []);
    }

    public function count(): int
    {
        return array_sum($this->lines());
    }

    public function isEmpty(): bool
    {
        return $this->lines() === [];
    }

    public function add(int $productId, int $quantity): void
    {
        $lines = $this->lines();
        $lines[$productId] = min(($lines[$productId] ?? 0) + $quantity, (int) config('pedidos.pedido.max_cantidad_por_linea'));
        session([$this->key() => $lines]);
    }

    /** @param array<int|string,int|string> $quantities */
    public function update(array $quantities): void
    {
        $lines = $this->lines();
        foreach ($quantities as $productId => $qty) {
            $qty = (int) $qty;
            if ($qty <= 0) {
                unset($lines[(int) $productId]);
            } elseif (isset($lines[(int) $productId])) {
                $lines[(int) $productId] = min($qty, (int) config('pedidos.pedido.max_cantidad_por_linea'));
            }
        }
        session([$this->key() => $lines]);
    }

    public function clear(): void
    {
        session()->forget($this->key());
    }

    /**
     * Productos del carrito (solo de esta tienda, por el global scope) con cantidad y subtotal.
     *
     * @return Collection<int, array{product:Product, quantity:int, subtotal:string}>
     */
    public function items(): Collection
    {
        $lines = $this->lines();
        if ($lines === []) {
            return collect();
        }

        return Product::query()->whereIn('id', array_keys($lines))->orderBy('name')->get()
            ->map(fn (Product $p) => [
                'product' => $p,
                'quantity' => $lines[$p->id],
                'subtotal' => number_format((float) $p->price * $lines[$p->id], 2, '.', ''),
            ]);
    }

    /** @return list<array{product_id:int, quantity:int}> */
    public function toOrderLines(): array
    {
        return collect($this->lines())->map(fn ($q, $id) => ['product_id' => (int) $id, 'quantity' => (int) $q])->values()->all();
    }
}
