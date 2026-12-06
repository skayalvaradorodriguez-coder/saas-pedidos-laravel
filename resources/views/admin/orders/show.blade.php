@extends('layouts.app')
@section('title', "Pedido #{$order->id}")
@section('content')
    @include('admin._nav')
    <h1>Pedido #{{ $order->id }} @include('partials.status', ['status' => $order->status])</h1>
    <p class="muted">Cliente: {{ $order->user->name }} ({{ $order->user->email }}) · creado el {{ $order->created_at->format('d/m/Y H:i') }}</p>

    @if ($order->status->allowedTransitions() !== [])
        <form class="card form-row" method="POST" action="{{ route('admin.orders.transition', $order) }}" style="margin-bottom:16px">
            @csrf
            <div><label for="status">Cambiar estado</label>
                <select id="status" name="status">
                    @foreach ($order->status->allowedTransitions() as $next)
                        <option value="{{ $next->value }}">{{ $next->actionLabel() }}</option>
                    @endforeach
                </select>
            </div>
            <div><label for="comment">Comentario (opcional)</label><input id="comment" name="comment" maxlength="255"></div>
            <button class="btn" type="submit" style="flex:0">Aplicar</button>
        </form>
    @endif

    @include('orders._detail')

    <div class="card" style="margin-top:16px">
        <h2>Stock actual de los productos del pedido</h2>
        <table>
            @foreach ($order->items as $item)
                <tr><td>{{ $item->product->sku }}</td><td>{{ $item->product_name }}</td><td class="num">{{ $item->product->stock }}</td>
                    <td><a href="{{ route('admin.products.kardex', $item->product_id) }}">Kardex</a></td></tr>
            @endforeach
        </table>
    </div>

    <div class="card" style="margin-top:16px">
        <h2>Bitácora del pedido (morphMany)</h2>
        <table>
            @forelse ($order->activities as $log)
                <tr><td>{{ $log->created_at?->format('d/m/Y H:i') }}</td><td>{{ $log->user?->name ?? 'sistema' }}</td><td>{{ $log->description }}</td></tr>
            @empty
                <tr><td class="muted">Sin registros (pedido histórico generado por el seeder).</td></tr>
            @endforelse
        </table>
    </div>
@endsection
