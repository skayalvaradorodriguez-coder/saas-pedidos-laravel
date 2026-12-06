@extends('layouts.app')
@section('title', $product->name)
@section('content')
    <p><a href="{{ route('catalog') }}">← Volver al catálogo</a></p>
    <div class="card">
        <span class="muted">{{ $product->sku }}</span>
        <h1>{{ $product->name }}</h1>
        <div>@foreach ($product->categories as $c)<a class="tag" href="{{ route('catalog', ['categoria' => $c->slug]) }}">{{ $c->name }}</a>@endforeach</div>
        <p>{{ $product->description }}</p>
        <p class="price">${{ $product->price }}</p>
        <p class="muted">{{ $product->stock > 0 ? "Disponibles: {$product->stock}" : 'Agotado' }}</p>
        @if ($product->stock > 0)
            <form method="POST" action="{{ route('cart.add') }}" class="form-row" style="max-width:360px">
                @csrf
                <input type="hidden" name="product_id" value="{{ $product->id }}">
                <div><label for="quantity">Cantidad</label><input id="quantity" type="number" name="quantity" value="1" min="1" max="{{ $product->stock }}"></div>
                <button class="btn" type="submit">Agregar al carrito</button>
            </form>
        @endif
    </div>

    @if ($related->isNotEmpty())
        <h2 style="margin-top:24px">También en estas categorías</h2>
        <div class="grid grid-4">
            @foreach ($related as $r)
                <div class="card product-card">
                    <a href="{{ route('products.show', $r) }}"><strong>{{ $r->name }}</strong></a>
                    <span class="price">${{ $r->price }}</span>
                </div>
            @endforeach
        </div>
    @endif
@endsection
