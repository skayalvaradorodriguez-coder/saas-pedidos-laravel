@extends('layouts.app')
@section('title', "Pedido #{$order->id}")
@section('content')
    <p><a href="{{ route('orders.index') }}">← Mis pedidos</a></p>
    <h1>Pedido #{{ $order->id }} @include('partials.status', ['status' => $order->status])</h1>
    <p class="muted">Creado el {{ $order->created_at->format('d/m/Y H:i') }} · {{ $order->status->description() }}</p>

    <div class="form-row" style="margin-bottom:16px;justify-content:flex-start">
        @if ($order->invoice_path)
            <a class="btn btn-outline" style="flex:0;white-space:nowrap" href="{{ route('orders.invoice', $order) }}">Descargar factura PDF</a>
        @elseif ($order->paid_at)
            <span class="muted">La factura PDF se está generando en segundo plano (cola). Recarga en unos segundos.</span>
        @endif
        @can('cancel', $order)
            @if ($order->status->canTransitionTo(\App\Enums\OrderStatus::Cancelado))
                <form method="POST" action="{{ route('orders.cancel', $order) }}" style="flex:0">
                    @csrf
                    <button class="btn btn-danger" type="submit" style="white-space:nowrap">Cancelar pedido</button>
                </form>
            @endif
        @endcan
    </div>

    @if ($order->status === \App\Enums\OrderStatus::Pendiente)
        <form class="card" method="POST" action="{{ route('orders.pay', $order) }}" style="margin-bottom:16px;max-width:620px">
            @csrf
            <h2>Pagar ${{ $order->total }}</h2>
            <div class="form-row">
                <div><label for="metodo">Método</label>
                    <select id="metodo" name="metodo">
                        <option value="tarjeta" @selected(old('metodo') === 'tarjeta')>Tarjeta</option>
                        <option value="transferencia" @selected(old('metodo') === 'transferencia')>Transferencia</option>
                    </select>
                </div>
                <div><label for="numero_tarjeta">Número de tarjeta</label><input id="numero_tarjeta" name="numero_tarjeta" placeholder="4111 1111 1111 1111" autocomplete="off"></div>
                <button class="btn" type="submit" style="flex:0">Pagar</button>
            </div>
            @error('numero_tarjeta')<div class="error">{{ $message }}</div>@enderror
            <p class="hint" style="margin-top:10px">Pasarela simulada: 4111 1111 1111 1111 se aprueba; 4000 0000 0000 0002 se rechaza (fondos insuficientes). Solo se guardan los 4 últimos dígitos.</p>
        </form>
    @endif

    @include('orders._detail')
@endsection
