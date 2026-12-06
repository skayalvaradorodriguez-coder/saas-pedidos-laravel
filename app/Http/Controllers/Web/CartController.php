<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Support\Cart\Cart;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CartController extends Controller
{
    public function __construct(private readonly Cart $cart) {}

    public function show(): View
    {
        $items = $this->cart->items();

        return view('cart.show', [
            'items' => $items,
            'total' => number_format($items->sum(fn ($i) => (float) $i['subtotal']), 2, '.', ''),
        ]);
    }

    public function add(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'product_id' => ['required', 'integer'],
            'quantity' => ['nullable', 'integer', 'min:1', 'max:'.config('pedidos.pedido.max_cantidad_por_linea')],
        ]);

        // findOrFail con global scope: un producto de otra tienda da 404.
        $product = Product::query()->active()->findOrFail($data['product_id']);
        $this->cart->add($product->id, $data['quantity'] ?? 1);

        return back()->with('success', "Agregado al carrito: {$product->name}");
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'quantities' => ['required', 'array'],
            'quantities.*' => ['integer', 'min:0', 'max:'.config('pedidos.pedido.max_cantidad_por_linea')],
        ]);
        $this->cart->update($data['quantities']);

        return redirect()->route('cart.show')->with('success', 'Carrito actualizado.');
    }

    public function clear(): RedirectResponse
    {
        $this->cart->clear();

        return redirect()->route('cart.show')->with('success', 'Carrito vaciado.');
    }

    public function checkout(Request $request): View|RedirectResponse
    {
        if ($this->cart->isEmpty()) {
            return redirect()->route('catalog')->with('error', 'Tu carrito está vacío.');
        }
        $items = $this->cart->items();

        return view('cart.checkout', [
            'items' => $items,
            'total' => number_format($items->sum(fn ($i) => (float) $i['subtotal']), 2, '.', ''),
            'user' => $request->user(),
        ]);
    }
}
