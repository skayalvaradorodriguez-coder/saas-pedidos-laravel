@extends('layouts.app')
@section('title', 'Tiendas')
@section('content')
    <h1>Tiendas registradas en el SaaS</h1>
    <p class="muted">Cada tienda (tenant) tiene sus propios usuarios, catálogo, carrito y pedidos. Los datos de una tienda nunca se ven en otra.</p>

    <p><a href="{{ route('docs') }}">Documentación de la API (Swagger / OpenAPI)</a></p>

    <div class="grid grid-4">
        @foreach ($tenants as $tenant)
            <div class="card tenant-card" style="--tc: {{ $tenant->primary_color }}">
                <h2>{{ $tenant->name }}</h2>
                <p class="muted">/{{ $tenant->slug }} · plan {{ $tenant->plan }}</p>
                <p>{{ $tenant->products_count }} productos activos · {{ $tenant->orders_count }} pedidos</p>
                <a class="btn" style="background: {{ $tenant->primary_color }}" href="{{ route('catalog', ['tenant' => $tenant->slug]) }}">Entrar a la tienda</a>
            </div>
        @endforeach
    </div>
@endsection
