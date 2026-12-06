@extends('layouts.app')
@section('title', 'Productos')
@section('content')
    <h1>Productos de {{ $currentTenant->name }}</h1>
    @include('admin._nav')

    <div class="form-row" style="margin-bottom:16px">
        <form method="GET" class="form-row">
            <input type="search" name="q" value="{{ $search }}" placeholder="Buscar por nombre o SKU">
            <button class="btn btn-outline" type="submit" style="flex:0">Buscar</button>
        </form>
        <a class="btn" href="{{ route('admin.products.create') }}" style="flex:0;white-space:nowrap">+ Nuevo producto</a>
    </div>

    <table>
        <thead><tr><th>SKU</th><th>Nombre</th><th>Categorías</th><th class="num">Precio</th><th class="num">Stock</th><th class="num">Vendidos</th><th>Estado</th><th></th></tr></thead>
        <tbody>
        @foreach ($products as $p)
            <tr>
                <td>{{ $p->sku }}</td>
                <td>{{ $p->name }}</td>
                <td>@foreach ($p->categories as $c)<span class="tag">{{ $c->name }}</span>@endforeach</td>
                <td class="num">${{ $p->price }}</td>
                <td class="num">{{ $p->stock }}</td>
                <td class="num">{{ (int) $p->units_sold }}</td>
                <td>{!! $p->active ? '<span class="badge badge-green">Activo</span>' : '<span class="badge badge-gray">Inactivo</span>' !!}</td>
                <td><a href="{{ route('admin.products.edit', $p) }}">Editar</a> · <a href="{{ route('admin.products.kardex', $p) }}">Kardex</a></td>
            </tr>
        @endforeach
        </tbody>
    </table>
    {{ $products->links() }}
@endsection
