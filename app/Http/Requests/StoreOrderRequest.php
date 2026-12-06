<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * La existencia y disponibilidad de cada producto se comprueba en OrderService
     * con una sola consulta (y bloqueando las filas), en lugar de una regla "exists"
     * que haría una consulta por cada línea.
     */
    public function rules(): array
    {
        $maxLines = config('pedidos.pedido.max_lineas');
        $maxQty = config('pedidos.pedido.max_cantidad_por_linea');

        return [
            'items' => ['required', 'array', 'min:1', "max:{$maxLines}"],
            'items.*' => ['required', 'array'],
            'items.*.product_id' => ['required', 'integer', 'min:1', 'distinct'],
            'items.*.quantity' => ['required', 'integer', 'min:1', "max:{$maxQty}"],
            'notes' => ['nullable', 'string', 'max:500'],
            // Dirección de envío (relación hasOne). Opcional en la API, obligatoria en el checkout web.
            'shipping' => [$this->shippingRequired() ? 'required' : 'nullable', 'array'],
            'shipping.recipient' => ['required_with:shipping', 'string', 'max:120'],
            'shipping.address' => ['required_with:shipping', 'string', 'max:200'],
            'shipping.city' => ['required_with:shipping', 'string', 'max:80'],
            'shipping.phone' => ['required_with:shipping', 'string', 'max:30'],
        ];
    }

    public function messages(): array
    {
        return [
            'items.required' => 'Debes enviar al menos un producto en "items".',
            'items.min' => 'Debes enviar al menos un producto en "items".',
            'items.max' => 'Un pedido admite como máximo :max líneas.',
            'items.*.product_id.required' => 'Cada línea necesita un product_id.',
            'items.*.product_id.integer' => 'El product_id debe ser un número entero.',
            'items.*.product_id.distinct' => 'El producto está repetido: agrupa las cantidades en una sola línea.',
            'items.*.quantity.required' => 'Cada línea necesita una cantidad (quantity).',
            'items.*.quantity.integer' => 'La cantidad debe ser un número entero.',
            'items.*.quantity.min' => 'La cantidad mínima es 1.',
            'items.*.quantity.max' => 'La cantidad máxima por línea es :max.',
        ];
    }

    protected function shippingRequired(): bool
    {
        return false;
    }

    /** @return array{recipient:string,address:string,city:string,phone:string}|null */
    public function shipping(): ?array
    {
        return $this->validated('shipping') ?: null;
    }

    /** @return list<array{product_id:int, quantity:int}> */
    public function lines(): array
    {
        return array_map(
            fn (array $line) => ['product_id' => (int) $line['product_id'], 'quantity' => (int) $line['quantity']],
            array_values($this->validated('items'))
        );
    }
}
