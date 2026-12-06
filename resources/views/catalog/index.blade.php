@extends('layouts.app')
@section('title', 'Catálogo')
@section('content')
    <div class="layout-side">
        <aside class="card">
            <h2>Categorías</h2>
            <ul class="cat-list">
                <li><a class="{{ $selected === '' ? 'active' : '' }}" href="{{ route('catalog', array_filter(['q' => $search])) }}">Todas</a></li>
                @foreach ($categories as $category)
                    <li>
                        <a class="{{ $selected === $category->slug ? 'active' : '' }}" href="{{ route('catalog', array_filter(['categoria' => $category->slug, 'q' => $search])) }}">
                            {{ $category->name }} <span class="muted">{{ $category->products_count }}</span>
                        </a>
                    </li>
                @endforeach
            </ul>
        </aside>

        <section>
            <form method="GET" action="{{ route('catalog') }}" class="form-row" style="margin-bottom:16px">
                @if ($selected !== '')<input type="hidden" name="categoria" value="{{ $selected }}">@endif
                <input type="search" name="q" value="{{ $search }}" placeholder="Buscar por nombre o SKU">
                <button class="btn" type="submit" style="flex:0">Buscar</button>
            </form>

            <p class="muted">{{ $products->total() }} productos encontrados</p>

            <div class="grid grid-4">
                @forelse ($products as $product)
                    <div class="card product-card">
                        <span class="muted">{{ $product->sku }}</span>
                        <a href="{{ route('products.show', $product) }}"><strong>{{ $product->name }}</strong></a>
                        <div>@foreach ($product->categories as $c)<span class="tag">{{ $c->name }}</span>@endforeach</div>
                        <span class="price">${{ $product->price }}</span>
                        <span class="muted">{{ $product->stock > 0 ? "Stock: {$product->stock}" : 'Agotado' }}</span>
                        <div class="actions">
                            @if ($product->stock > 0)
                                <form method="POST" action="{{ route('cart.add') }}">
                                    @csrf
                                    <input type="hidden" name="product_id" value="{{ $product->id }}">
                                    <button class="btn btn-sm" type="submit">Agregar al carrito</button>
                                </form>
                            @endif
                        </div>
                    </div>
                @empty
                    <p>No hay productos con ese filtro.</p>
                @endforelse
            </div>

            {{ $products->links() }}
        </section>
    </div>
@endsection
