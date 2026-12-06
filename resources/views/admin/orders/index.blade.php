@extends('layouts.app')
@section('title', 'Pedidos')
@section('content')
    <h1>Pedidos de {{ $currentTenant->name }}</h1>
    @include('admin._nav')

    <form method="GET" class="form-row card" style="margin-bottom:16px">
        <div><label for="estado">Estado</label>
            <select id="estado" name="estado">
                <option value="">Todos</option>
                @foreach ($statuses as $s)
                    <option value="{{ $s->value }}" @selected($selected === $s->value)>{{ $s->label() }}</option>
                @endforeach
            </select>
        </div>
        <div><label for="cliente">Cliente (nombre o email)</label><input id="cliente" name="cliente" value="{{ $customer }}"></div>
        <button class="btn" type="submit" style="flex:0">Filtrar</button>
    </form>

    <table>
        <thead><tr><th>#</th><th>Fecha</th><th>Cliente</th><th>Estado</th><th class="num">Líneas</th><th class="num">Total</th><th>Acciones</th></tr></thead>
        <tbody>
        @forelse ($orders as $order)
            <tr>
                <td><a href="{{ route('admin.orders.show', $order) }}">{{ $order->id }}</a></td>
                <td>{{ $order->created_at->format('d/m/Y H:i') }}</td>
                <td>{{ $order->user->name }}<div class="muted">{{ $order->user->email }}</div></td>
                <td>@include('partials.status', ['status' => $order->status])</td>
                <td class="num">{{ $order->items_count }}</td>
                <td class="num">${{ $order->total }}</td>
                <td>
                    @foreach ($order->status->allowedTransitions() as $next)
                        <form class="inline" method="POST" action="{{ route('admin.orders.transition', $order) }}">
                            @csrf
                            <input type="hidden" name="status" value="{{ $next->value }}">
                            <button class="btn btn-sm {{ $next === \App\Enums\OrderStatus::Cancelado ? 'btn-danger' : '' }}" type="submit">{{ $next->actionLabel() }}</button>
                        </form>
                    @endforeach
                </td>
            </tr>
        @empty
            <tr><td colspan="7" class="muted">No hay pedidos con ese filtro.</td></tr>
        @endforelse
        </tbody>
    </table>
    {{ $orders->links() }}
@endsection
