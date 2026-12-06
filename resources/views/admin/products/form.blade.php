@extends('layouts.app')
@section('title', $product->exists ? 'Editar producto' : 'Nuevo producto')
@section('content')
    @include('admin._nav')
    <div class="card" style="max-width:720px">
        <h1>{{ $product->exists ? "Editar {$product->sku}" : 'Nuevo producto' }}</h1>
        <form method="POST" action="{{ $product->exists ? route('admin.products.update', $product) : route('admin.products.store') }}">
            @csrf
            @if ($product->exists) @method('PUT') @endif
            <div class="form-row">
                <div><label for="sku">SKU</label><input id="sku" name="sku" value="{{ old('sku', $product->sku) }}" required>@error('sku')<div class="error">{{ $message }}</div>@enderror</div>
                <div><label for="price">Precio</label><input id="price" type="number" step="0.01" min="0" name="price" value="{{ old('price', $product->price) }}" required>@error('price')<div class="error">{{ $message }}</div>@enderror</div>
                <div><label for="stock">Stock</label><input id="stock" type="number" min="0" name="stock" value="{{ old('stock', $product->stock) }}" required>@error('stock')<div class="error">{{ $message }}</div>@enderror</div>
            </div>
            <label for="name">Nombre</label>
            <input id="name" name="name" value="{{ old('name', $product->name) }}" required>
            @error('name')<div class="error">{{ $message }}</div>@enderror
            <label for="description">Descripción</label>
            <textarea id="description" name="description" rows="3">{{ old('description', $product->description) }}</textarea>

            <label>Categorías (relación muchos a muchos)</label>
            <div class="grid grid-4" style="gap:4px">
                @foreach ($categories as $c)
                    <label class="checkbox"><input type="checkbox" name="categories[]" value="{{ $c->id }}" @checked(in_array($c->id, old('categories', $selected)))> {{ $c->name }}</label>
                @endforeach
            </div>
            @error('categories.*')<div class="error">{{ $message }}</div>@enderror

            <label class="checkbox"><input type="checkbox" name="active" value="1" @checked(old('active', $product->active))> Activo (visible en el catálogo)</label>
            <p class="muted">Si cambias el stock se registra un movimiento de "ajuste" en el kardex.</p>
            <p><button class="btn" type="submit">Guardar</button> <a href="{{ route('admin.products.index') }}">Cancelar</a></p>
        </form>
    </div>
@endsection
