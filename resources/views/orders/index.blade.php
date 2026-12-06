@extends('layouts.app')
@section('title', 'Mis pedidos')
@section('content')
    <h1>Mis pedidos</h1>
    @if ($orders->isEmpty())
        <div class="card">Todavía no tienes pedidos en esta tienda. <a href="{{ route('catalog') }}">Ir al catálogo</a></div>
    @else
        <table>
            <thead><tr><th>#</th><th>Fecha</th><th>Estado</th><th class="num">Productos</th><th class="num">Total</th><th></th></tr></thead>
            <tbody>
            @foreach ($orders as $order)
                <tr>
                    <td>{{ $order->id }}</td>
                    <td>{{ $order->created_at->format('d/m/Y H:i') }}</td>
                    <td>@include('partials.status', ['status' => $order->status])</td>
                    <td class="num">{{ $order->items_count }}</td>
                    <td class="num">${{ $order->total }}</td>
                    <td><a href="{{ route('orders.show', $order) }}">Ver detalle</a></td>
                </tr>
            @endforeach
            </tbody>
        </table>
        {{ $orders->links() }}
    @endif
@endsection
