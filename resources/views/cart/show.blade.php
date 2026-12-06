@extends('layouts.app')
@section('title', 'Carrito')
@section('content')
    <h1>Carrito</h1>
    @if ($items->isEmpty())
        <div class="card">Tu carrito está vacío. <a href="{{ route('catalog') }}">Ver el catálogo</a></div>
    @else
        <form method="POST" action="{{ route('cart.update') }}">
            @csrf
            <table>
                <thead><tr><th>Producto</th><th class="num">Precio</th><th class="num">Cantidad</th><th class="num">Subtotal</th></tr></thead>
                <tbody>
                @foreach ($items as $item)
                    <tr>
                        <td>{{ $item['product']->name }} <div class="muted">{{ $item['product']->sku }} · stock {{ $item['product']->stock }}</div></td>
                        <td class="num">${{ $item['product']->price }}</td>
                        <td class="num" style="width:120px"><input type="number" min="0" name="quantities[{{ $item['product']->id }}]" value="{{ $item['quantity'] }}"></td>
                        <td class="num">${{ $item['subtotal'] }}</td>
                    </tr>
                @endforeach
                </tbody>
                <tfoot><tr><th colspan="3" class="num">Total</th><th class="num">${{ $total }}</th></tr></tfoot>
            </table>
            <p class="muted">Pon 0 para quitar un producto.</p>
            <div class="form-row" style="justify-content:flex-end">
                <button class="btn btn-outline" type="submit" style="flex:0">Actualizar</button>
                <a class="btn" href="{{ route('checkout') }}" style="flex:0;white-space:nowrap">Finalizar compra</a>
            </div>
        </form>
        <form method="POST" action="{{ route('cart.clear') }}" style="margin-top:10px">@csrf<button class="linklike" style="color:#b91c1c" type="submit">Vaciar carrito</button></form>
    @endif
@endsection
