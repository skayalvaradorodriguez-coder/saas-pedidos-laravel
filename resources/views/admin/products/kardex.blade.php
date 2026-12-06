@extends('layouts.app')
@section('title', "Kardex {$product->sku}")
@section('content')
    @include('admin._nav')
    <h1>Kardex de {{ $product->sku }} · {{ $product->name }}</h1>
    <p>Stock actual: <strong>{{ $product->stock }}</strong></p>
    <table>
        <thead><tr><th>Fecha</th><th>Tipo</th><th>Pedido</th><th class="num">Cantidad</th><th class="num">Antes</th><th class="num">Después</th></tr></thead>
        <tbody>
        @forelse ($movements as $m)
            <tr>
                <td>{{ $m->created_at->format('d/m/Y H:i:s') }}</td>
                <td><span class="badge {{ ['venta' => 'badge-blue', 'reposicion' => 'badge-green', 'ajuste' => 'badge-amber'][$m->type] }}">{{ $m->type }}</span></td>
                <td>@if ($m->order_id)<a href="{{ route('admin.orders.show', $m->order_id) }}">#{{ $m->order_id }}</a>@else — @endif</td>
                <td class="num">{{ $m->quantity > 0 ? '+' : '' }}{{ $m->quantity }}</td>
                <td class="num">{{ $m->stock_before }}</td>
                <td class="num">{{ $m->stock_after }}</td>
            </tr>
        @empty
            <tr><td colspan="6" class="muted">Sin movimientos.</td></tr>
        @endforelse
        </tbody>
    </table>
    {{ $movements->links() }}
@endsection
